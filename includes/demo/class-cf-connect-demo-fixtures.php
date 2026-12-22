<?php
/**
 * Standard Demo-Data Fixture Pack for Cyberforums Connect (DEMO-STD-2026-21).
 *
 * Provides deterministic, zero-PII empty/demo/error/multisite states with
 * production guard, idempotent backup snapshot, and exact zero-residue reset.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'Cyberforums_Connect_Demo_Fixtures', false ) ) {

	/**
	 * Manages idempotent demo seeding, snapshot backup, exact reset, and read-only status.
	 */
	final class Cyberforums_Connect_Demo_Fixtures {

		const BACKUP_OPTION  = '_cf_connect_demo_backup';
		const STATE_OPTION   = '_cf_connect_demo_state';
		const STATS_OPTION   = '_cf_connect_demo_stats';
		const ALLOWED_STATES = array( 'empty', 'demo', 'error', 'multisite' );
		const MISSING_MARKER = '__cf_connect_demo_missing__';

		/**
		 * Refuse mutating production sites unless `--allow-prod` is explicitly passed.
		 *
		 * @param bool $allow_prod Explicit production override.
		 * @return true|\WP_Error
		 */
		public static function check_environment_guard( bool $allow_prod = false ) {
			$env = function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'local';
			if ( 'production' === $env && ! $allow_prod ) {
				return new \WP_Error(
					'cf_connect_demo_prod_blocked',
					'当前站点环境为 production，禁止直接写入演示数据；如确需执行，请显式传入 --allow-prod。'
				);
			}
			return true;
		}

		/**
		 * Seed deterministic zero-PII demo fixtures for a target state (idempotent backup).
		 *
		 * @param string $state      Target state: empty|demo|error|multisite.
		 * @param bool   $allow_prod Allow execution in production environment.
		 * @return array<string, mixed>|\WP_Error
		 */
		public static function seed( string $state = 'demo', bool $allow_prod = false ) {
			$guard = self::check_environment_guard( $allow_prod );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
				return $guard;
			}

			$clean_state = strtolower( trim( $state ) );
			if ( ! in_array( $clean_state, self::ALLOWED_STATES, true ) ) {
				return new \WP_Error(
					'cf_connect_demo_invalid_state',
					sprintf( '无效的演示状态，支持：%s', implode( ', ', self::ALLOWED_STATES ) )
				);
			}

			self::ensure_backup_snapshot( 'multisite' === $clean_state );

			$fixture = Cyberforums_Connect_Demo_Catalog::fixture_for_state( $clean_state );
			update_option( Cyberforums_Connect_Settings::OPTION_KEY, $fixture['settings'] );
			update_option( Cyberforums_Connect_Telemetry::OPT_IN_OPTION, 0, false );

			if ( 'multisite' === $clean_state ) {
				self::apply_multisite_fixture( $fixture );
			}

			update_option(
				self::STATE_OPTION,
				array(
					'state'     => $clean_state,
					'seeded_at' => gmdate( 'c' ),
				),
				false
			);
			update_option( self::STATS_OPTION, $fixture['stats'], false );

			return self::status();
		}

		/**
		 * Restore exact pre-demo options and remove all `_cf_connect_demo_*` keys.
		 *
		 * @param bool $allow_prod Allow execution in production environment.
		 * @return array<string, mixed>|\WP_Error
		 */
		public static function reset( bool $allow_prod = false ) {
			$guard = self::check_environment_guard( $allow_prod );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
				return $guard;
			}

			$backup = get_option( self::BACKUP_OPTION, self::MISSING_MARKER );
			if ( is_array( $backup ) ) {
				if ( isset( $backup['site'] ) && is_array( $backup['site'] ) ) {
					self::restore_option_map( $backup['site'], false );
				}
				if ( isset( $backup['network'] ) && is_array( $backup['network'] ) && function_exists( 'update_site_option' ) ) {
					self::restore_option_map( $backup['network'], true );
				}
				if ( isset( $backup['blog_2'] ) && is_array( $backup['blog_2'] ) && self::has_blog( 2 ) ) {
					switch_to_blog( 2 );
					try {
						self::restore_option_map( $backup['blog_2'], false );
					} finally {
						restore_current_blog();
					}
				}
			}

			$demo_keys = array( self::BACKUP_OPTION, self::STATE_OPTION, self::STATS_OPTION );
			foreach ( $demo_keys as $dk ) {
				delete_option( $dk );
			}
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					foreach ( $demo_keys as $dk ) {
						delete_option( $dk );
					}
				} finally {
					restore_current_blog();
				}
			}

			Cyberforums_Connect_Multisite_Store::reset_for_tests();
			return self::status();
		}

		/**
		 * Return read-only status of the demo fixture pack.
		 *
		 * @return array{active: bool, state: string, has_backup: bool, environment: string, is_multisite: bool, seeded_at: string}
		 */
		public static function status(): array {
			$meta       = get_option( self::STATE_OPTION, self::MISSING_MARKER );
			$backup     = get_option( self::BACKUP_OPTION, self::MISSING_MARKER );
			$has_meta   = is_array( $meta ) && ! empty( $meta['state'] );
			$has_backup = is_array( $backup );
			$env        = function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'local';

			return array(
				'active'       => $has_meta,
				'state'        => $has_meta ? (string) $meta['state'] : 'none',
				'has_backup'   => $has_backup,
				'environment'  => $env,
				'is_multisite' => function_exists( 'is_multisite' ) && is_multisite(),
				'seeded_at'    => $has_meta && isset( $meta['seeded_at'] ) ? (string) $meta['seeded_at'] : '',
			);
		}

		/**
		 * Return optional controlled diagnostic notice for error demo state.
		 *
		 * @return array{level: string, text: string}|null
		 */
		public static function active_notice(): ?array {
			$demo = function_exists( 'get_option' ) ? get_option( self::STATS_OPTION, false ) : false;
			if ( ! is_array( $demo ) || empty( $demo['notice_text'] ) ) {
				return null;
			}
			return array(
				'level' => ! empty( $demo['notice_level'] ) ? (string) $demo['notice_level'] : 'warn',
				'text'  => (string) $demo['notice_text'],
			);
		}

		/**
		 * Capture initial pre-demo snapshot once without ever overwriting an existing backup.
		 *
		 * @param bool $include_network Whether to capture network and blog 2 options.
		 * @return void
		 */
		private static function ensure_backup_snapshot( bool $include_network ): void {
			if ( is_array( get_option( self::BACKUP_OPTION, self::MISSING_MARKER ) ) ) {
				return;
			}
			$snapshot = array(
				'captured_at' => gmdate( 'c' ),
				'site'        => self::capture_option_map( Cyberforums_Connect_Demo_Catalog::tracked_site_options(), false ),
			);
			$is_ms    = function_exists( 'is_multisite' ) && is_multisite();
			if ( ( $is_ms || $include_network ) && function_exists( 'get_site_option' ) ) {
				$snapshot['network'] = self::capture_option_map( Cyberforums_Connect_Demo_Catalog::tracked_network_options(), true );
			}
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					$snapshot['blog_2'] = self::capture_option_map( Cyberforums_Connect_Demo_Catalog::tracked_site_options(), false );
				} finally {
					restore_current_blog();
				}
			}
			update_option( self::BACKUP_OPTION, $snapshot, false );
		}

		/**
		 * Capture existence and exact values for a list of options.
		 *
		 * @param string[] $keys       Option keys.
		 * @param bool     $is_network True to read site_option.
		 * @return array<string, array{exists: bool, value: mixed}>
		 */
		private static function capture_option_map( array $keys, bool $is_network ): array {
			$map = array();
			foreach ( $keys as $key ) {
				$val         = $is_network ? get_site_option( $key, self::MISSING_MARKER ) : get_option( $key, self::MISSING_MARKER );
				$map[ $key ] = array(
					'exists' => self::MISSING_MARKER !== $val,
					'value'  => self::MISSING_MARKER !== $val ? $val : null,
				);
			}
			return $map;
		}

		/**
		 * Restore option map exactly, deleting keys that did not exist before seeding.
		 *
		 * @param array<string, array{exists: bool, value: mixed}> $map        Snapshot map.
		 * @param bool                                             $is_network True to restore site_option.
		 * @return void
		 */
		private static function restore_option_map( array $map, bool $is_network ): void {
			foreach ( $map as $key => $entry ) {
				if ( ! empty( $entry['exists'] ) ) {
					$is_network ? update_site_option( $key, $entry['value'] ) : update_option( $key, $entry['value'] );
				} elseif ( $is_network && function_exists( 'delete_site_option' ) ) {
					delete_site_option( $key );
				} else {
					delete_option( $key );
				}
			}
		}

		/**
		 * Apply network baseline, locked fields, and blog 2 override for multisite state.
		 *
		 * @param array<string, mixed> $fixture Fixture definition.
		 * @return void
		 */
		private static function apply_multisite_fixture( array $fixture ): void {
			if ( function_exists( 'update_site_option' ) ) {
				update_site_option( Cyberforums_Connect_Multisite_Store::NETWORK_ENABLED_OPTION, 1 );
				update_site_option( 'wenpai_core_hide_subsite_menu_cyberforums-connect', false );

				$net_vals = isset( $fixture['network'] ) && is_array( $fixture['network'] ) ? $fixture['network'] : array();
				$locked   = isset( $fixture['locked'] ) && is_array( $fixture['locked'] ) ? $fixture['locked'] : array();
				$net_vals[ Cyberforums_Connect_Multisite_Store::LOCK_META_KEY ] = $locked;
				update_site_option( Cyberforums_Connect_Settings::OPTION_KEY, $net_vals );
			}

			$override = isset( $fixture['blog_2_override'] ) && is_array( $fixture['blog_2_override'] ) ? $fixture['blog_2_override'] : array();
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					update_option( Cyberforums_Connect_Settings::OPTION_KEY, $override );
				} finally {
					restore_current_blog();
				}
			}
		}

		/**
		 * Check whether a target multisite blog ID exists and can be switched to.
		 *
		 * @param int $blog_id Target blog ID.
		 * @return bool
		 */
		private static function has_blog( int $blog_id ): bool {
			return function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site' )
				&& function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) && (bool) get_site( $blog_id );
		}
	}
}
