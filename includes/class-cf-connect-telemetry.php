<?php
/**
 * SuiteRegistrar + D-54 Help page opt-in UsageBeacon controller for Cyberforums Connect.
 *
 * Strictly opt-in (default OFF), zero PII, suppressed in white-label mode,
 * targeting https://updates.wenpai.net/api/v1/telemetry via WP-Cron only.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'Cyberforums_Connect_Telemetry', false ) ) {

	/**
	 * Manages SuiteRegistrar registration and opt-in telemetry toggle persistence.
	 */
	final class Cyberforums_Connect_Telemetry {

		const SLUG          = 'cyberforums-connect';
		const OPT_IN_OPTION = 'cf_connect_telemetry_opt_in';
		const POST_ACTION   = 'cf_connect_save_telemetry';
		const NONCE_ACTION  = 'cf_connect_telemetry_opt_in';
		const ENDPOINT_URL  = 'https://updates.wenpai.net/api/v1/telemetry';

		/**
		 * Initialization guard.
		 *
		 * @var bool
		 */
		private static $initialized = false;

		/**
		 * Settings reference.
		 *
		 * @var Cyberforums_Connect_Settings|null
		 */
		private static $settings = null;

		/**
		 * Register SuiteRegistrar and admin_post telemetry handler idempotently.
		 *
		 * @param Cyberforums_Connect_Settings|null $settings Settings service.
		 * @return void
		 */
		public static function init( ?Cyberforums_Connect_Settings $settings = null ): void {
			if ( null !== $settings ) {
				self::$settings = $settings;
			}
			self::register_suite( self::$settings );
			if ( self::$initialized || ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'admin_post_' . self::POST_ACTION, array( __CLASS__, 'handle_post_save' ) );
			self::$initialized = true;
		}

		/**
		 * Reset state for isolated unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests(): void {
			self::$initialized = false;
		}

		/**
		 * Check whether site admin explicitly opted into anonymous usage telemetry (default OFF).
		 *
		 * @return bool
		 */
		public static function is_opted_in(): bool {
			$val = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, false ) : false;
			if ( is_bool( $val ) ) {
				return $val;
			}
			if ( is_int( $val ) ) {
				return 1 === $val;
			}
			if ( is_string( $val ) ) {
				return in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
			}
			return false;
		}

		/**
		 * Update opt-in preference (non-autoload) and reconcile UsageBeacon weekly cron.
		 *
		 * @param bool $enabled Desired opt-in state.
		 * @return bool
		 */
		public static function set_opt_in( bool $enabled ): bool {
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPT_IN_OPTION, $enabled ? 1 : 0, false );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
				$guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard( self::SLUG, array( 'telemetry_usage' ) );
				$guard->set_service_enabled( 'telemetry_usage', $enabled );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( self::SLUG );
				if ( null !== $beacon ) {
					$beacon->register_cron();
				}
			}
			return true;
		}

		/**
		 * Register Cyberforums Connect with SuiteRegistrar (M1 + UsageBeacon).
		 *
		 * @param Cyberforums_Connect_Settings|null $settings Optional settings instance.
		 * @return bool
		 */
		public static function register_suite( ?Cyberforums_Connect_Settings $settings = null ): bool {
			if ( null !== $settings ) {
				self::$settings = $settings;
			}
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				return false;
			}
			\WenPai\PluginCore\Ecosystem\SuiteRegistrar::register(
				array(
					'slug'              => self::SLUG,
					'name'              => '赛博论坛连接',
					'plugin_name'       => 'Cyberforums Connect',
					'version'           => defined( 'CF_CONNECT_VERSION' ) ? (string) CF_CONNECT_VERSION : '1.1.1',
					'homepage_url'      => 'https://meta.cyberforums.com/c/cyberforums/14',
					'docs_url'          => 'https://wpcy.com/document',
					'support_url'       => 'https://meta.cyberforums.com/new-topic?category_id=2&tags=cyberforums-connect',
					'multisite_profile' => 'M1',
					'store'             => class_exists( 'Cyberforums_Connect_Multisite_Store', false )
						? Cyberforums_Connect_Multisite_Store::store()
						: null,
					'diagnostics'       => array( __CLASS__, 'diagnostics_payload' ),
					'status'            => array( __CLASS__, 'suite_status_payload' ),
					'telemetry'         => self::beacon_spec(),
				)
			);
			return true;
		}

		/**
		 * Secret-free diagnostic payload for SuiteRegistrar.
		 *
		 * @return array<string, mixed>
		 */
		public static function diagnostics_payload(): array {
			$settings = self::$settings instanceof Cyberforums_Connect_Settings
				? self::$settings
				: new Cyberforums_Connect_Settings();
			$eco      = new Cyberforums_Connect_Ecosystem( $settings );
			$s        = $settings->get_all();
			$forum    = Cyberforums_Connect_Settings::validate_public_https_url(
				isset( $s['forum_url'] ) ? (string) $s['forum_url'] : '',
				''
			);
			$any_mod  = ! empty( $s['comments_enabled'] ) || ! empty( $s['feed_enabled'] ) || ! empty( $s['feedback_enabled'] ) || ! empty( $s['oidc_bridge_enabled'] );
			return array(
				'version' => defined( 'CF_CONNECT_VERSION' ) ? (string) CF_CONNECT_VERSION : '1.1.1',
				'health'  => ( '' !== $forum && $any_mod ) ? 'ok' : 'warn',
				'summary' => $eco->build_diagnostics_summary(),
				'details' => array(
					'comments_enabled'    => ! empty( $s['comments_enabled'] ),
					'feed_enabled'        => ! empty( $s['feed_enabled'] ),
					'feedback_enabled'    => ! empty( $s['feedback_enabled'] ),
					'oidc_bridge_enabled' => ! empty( $s['oidc_bridge_enabled'] ),
					'feed_cache_ttl'      => isset( $s['feed_cache_ttl'] ) ? (int) $s['feed_cache_ttl'] : 600,
				),
			);
		}

		/**
		 * Secret-free service status payload for SuiteRegistrar.
		 *
		 * @return array<string, string>
		 */
		public static function suite_status_payload(): array {
			$settings = self::$settings instanceof Cyberforums_Connect_Settings
				? self::$settings
				: new Cyberforums_Connect_Settings();
			$eco      = new Cyberforums_Connect_Ecosystem( $settings );
			$reports  = $eco->filter_wpcy_service_status( array() );
			$entry    = isset( $reports[ self::SLUG ] ) ? $reports[ self::SLUG ] : array();
			return array(
				'status'       => isset( $entry['state'] ) ? (string) $entry['state'] : 'warn',
				'summary'      => isset( $entry['summary'] ) ? (string) $entry['summary'] : '',
				'action_label' => isset( $entry['action_label'] ) ? (string) $entry['action_label'] : '连接设置',
				'action_url'   => isset( $entry['action_url'] ) ? (string) $entry['action_url'] : '',
			);
		}

		/**
		 * UsageBeacon configuration array.
		 *
		 * @return array<string, mixed>
		 */
		public static function beacon_spec(): array {
			return array(
				'endpoint'          => self::ENDPOINT_URL,
				'opt_in_option'     => self::OPT_IN_OPTION,
				'features_callback' => array( __CLASS__, 'enabled_features' ),
			);
		}

		/**
		 * Strictly zero-PII list of enabled feature flags.
		 *
		 * @return string[]
		 */
		public static function enabled_features(): array {
			$s        = class_exists( 'Cyberforums_Connect_Multisite_Store', false )
				? Cyberforums_Connect_Multisite_Store::get_all()
				: array();
			$features = array();
			if ( ! empty( $s['comments_enabled'] ) ) {
				$features[] = 'comments_enabled';
			}
			if ( ! empty( $s['feed_enabled'] ) ) {
				$features[] = 'feed_enabled';
			}
			if ( ! empty( $s['feedback_enabled'] ) ) {
				$features[] = 'feedback_enabled';
			}
			if ( ! empty( $s['oidc_bridge_enabled'] ) ) {
				$features[] = 'oidc_bridge_enabled';
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				$features[] = 'multisite_m1';
			}
			return $features;
		}

		/**
		 * Build D-54 `help_page()` `telemetry_opt_in` config array.
		 *
		 * @param array<string, mixed> $display    Display metadata.
		 * @param bool                 $is_network Whether rendering in Network Admin.
		 * @return array<string, mixed>
		 */
		public static function help_page_config( array $display, bool $is_network = false ): array {
			unset( $is_network );
			$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$nonce      = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '';

			return array(
				'enabled'        => self::is_opted_in(),
				'option_name'    => self::OPT_IN_OPTION,
				'action_url'     => $action_url,
				'ajax_action'    => self::POST_ACTION,
				'nonce'          => $nonce,
				'nonce_name'     => '_wpnonce',
				'endpoint_label' => 'updates.wenpai.net',
				'whitelabel'     => ! empty( $display['whitelabel'] ),
				'hide_links'     => ! empty( $display['hide_links'] ),
			);
		}

		/**
		 * Handle POST save from Help page telemetry card.
		 *
		 * @return void
		 */
		public static function handle_post_save(): void {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( '您没有足够权限修改此设置。', 'cyberforums-connect' ) );
				return;
			}
			check_admin_referer( self::NONCE_ACTION );

			$raw_val = isset( $_POST[ self::OPT_IN_OPTION ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::OPT_IN_OPTION ] ) ) : '0';
			$enabled = in_array( strtolower( trim( $raw_val ) ), array( '1', 'true', 'yes', 'on' ), true );
			self::set_opt_in( $enabled );

			$referer = function_exists( 'wp_get_referer' ) ? (string) wp_get_referer() : '';
			$is_net  = '' !== $referer && false !== strpos( $referer, Cyberforums_Connect_Multisite_UI::NETWORK_PAGE_SLUG );
			if ( $is_net ) {
				$target = Cyberforums_Connect_Multisite_UI::network_settings_url(
					array(
						'tab'     => 'help',
						'updated' => 'true',
					)
				);
			} elseif ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
				$target = Wenpai_Admin_Menu::url(
					Cyberforums_Connect_Settings::PAGE_SLUG,
					array(
						'tab'              => 'help',
						'settings-updated' => 'true',
					)
				);
			} else {
				$target = admin_url( 'options-general.php?page=' . Cyberforums_Connect_Settings::PAGE_SLUG . '&tab=help&settings-updated=true' );
			}

			wp_safe_redirect( $target );
			exit;
		}
	}
}
