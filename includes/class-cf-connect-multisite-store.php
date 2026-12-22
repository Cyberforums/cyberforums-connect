<?php
/**
 * Multisite M1 option store adapter for Cyberforums Connect (MULTISITE-STD-2026-20).
 *
 * Wraps WenPai\PluginCore\Storage\MultisiteOptionStore in MODE_NETWORK_DEFAULT_SITE_OVERRIDE
 * while keeping 100% backward compatibility with single-site `cf_connect_settings`.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'Cyberforums_Connect_Multisite_Store', false ) ) {

	/**
	 * Multisite M1 governance, lock enforcement, subsite menu visibility, and site-delete cleanup.
	 */
	final class Cyberforums_Connect_Multisite_Store {

		const SLUG                   = 'cyberforums-connect';
		const OPTION_KEY             = 'cf_connect_settings';
		const NETWORK_ENABLED_OPTION = 'cf_connect_network_enabled';
		const LOCK_META_KEY          = '_network_locked';

		/**
		 * Cached MultisiteOptionStore instance.
		 *
		 * @var \WenPai\PluginCore\Storage\MultisiteOptionStore|null
		 */
		private static $store = null;

		/**
		 * Whether wp_delete_site cleanup hook has been registered.
		 *
		 * @var bool
		 */
		private static $cleanup_registered = false;

		/**
		 * Default settings schema.
		 *
		 * @return array<string, mixed>
		 */
		public static function defaults(): array {
			return class_exists( 'Cyberforums_Connect_Settings', false )
				? Cyberforums_Connect_Settings::defaults()
				: array();
		}

		/**
		 * Optional wp-config.php constant overrides.
		 *
		 * @return array<string, string>
		 */
		public static function constant_map(): array {
			return array(
				'forum_url'            => 'CF_CONNECT_FORUM_URL',
				'comments_service_url' => 'CF_CONNECT_COMMENTS_SERVICE_URL',
				'deerlogin_sso_url'    => 'CF_CONNECT_DEERLOGIN_SSO_URL',
				'whitelabel'           => 'CF_CONNECT_WHITELABEL',
			);
		}

		/**
		 * Keys belonging to a specific settings tab for scoped lock updates.
		 *
		 * @param string $tab Tab slug.
		 * @return string[]
		 */
		public static function tab_keys( string $tab ): array {
			$groups = array(
				'general'  => array(
					'forum_url',
					'comments_enabled',
					'feed_enabled',
					'feedback_enabled',
					'oidc_bridge_enabled',
				),
				'content'  => array(
					'comments_mode',
					'comments_service_url',
					'comments_post_types',
					'comments_category_map',
					'feed_default_category',
					'feed_cache_ttl',
				),
				'feedback' => array(
					'feedback_category_id',
					'feedback_tags',
					'feedback_label',
					'feedback_auto_append',
					'whitelabel',
					'whitelabel_feedback_url',
					'deerlogin_sso_url',
					'delete_data_on_uninstall',
				),
			);
			return isset( $groups[ $tab ] ) ? $groups[ $tab ] : array_keys( self::defaults() );
		}

		/**
		 * Return shared MultisiteOptionStore (M1: MODE_NETWORK_DEFAULT_SITE_OVERRIDE).
		 *
		 * @return \WenPai\PluginCore\Storage\MultisiteOptionStore|null
		 */
		public static function store(): ?\WenPai\PluginCore\Storage\MultisiteOptionStore {
			if ( null !== self::$store ) {
				return self::$store;
			}
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
				return null;
			}
			self::$store = new \WenPai\PluginCore\Storage\MultisiteOptionStore(
				self::SLUG,
				self::OPTION_KEY,
				\WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
				array(
					'defaults'      => self::defaults(),
					'constant_map'  => self::constant_map(),
					'autoload'      => true,
					'lock_meta_key' => self::LOCK_META_KEY,
				)
			);
			return self::$store;
		}

		/**
		 * Reset cached store state for isolated unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests(): void {
			self::$store              = null;
			self::$cleanup_registered = false;
		}

		/**
		 * Whether Multisite network baseline governance is enabled.
		 *
		 * @return bool
		 */
		public static function is_network_enabled(): bool {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return false;
			}
			if ( ! function_exists( 'get_site_option' ) ) {
				return true;
			}
			return (bool) get_site_option( self::NETWORK_ENABLED_OPTION, 1 );
		}

		/**
		 * Read raw network settings array from sitemeta.
		 *
		 * @return array<string, mixed>
		 */
		public static function read_network_raw(): array {
			if ( ! function_exists( 'get_site_option' ) ) {
				return array();
			}
			$raw = get_site_option( self::OPTION_KEY, array() );
			return is_array( $raw ) ? $raw : array();
		}

		/**
		 * Read raw subsite settings array from wp_options.
		 *
		 * @return array<string, mixed>
		 */
		public static function read_site_raw(): array {
			if ( ! function_exists( 'get_option' ) ) {
				return array();
			}
			$raw = get_option( self::OPTION_KEY, array() );
			return is_array( $raw ) ? $raw : array();
		}

		/**
		 * Get list of field keys locked by the Network Super Admin.
		 *
		 * @return string[]
		 */
		public static function get_locked_keys(): array {
			if ( ! self::is_network_enabled() ) {
				return array();
			}
			$net     = self::read_network_raw();
			$list    = isset( $net[ self::LOCK_META_KEY ] ) && is_array( $net[ self::LOCK_META_KEY ] )
				? $net[ self::LOCK_META_KEY ]
				: array();
			$allowed = array_keys( self::defaults() );
			if ( in_array( '*', $list, true ) ) {
				return $allowed;
			}
			$clean = array();
			foreach ( $list as $key ) {
				if ( is_string( $key ) && in_array( $key, $allowed, true ) ) {
					$clean[] = $key;
				}
			}
			return array_values( array_unique( $clean ) );
		}

		/**
		 * Update network-locked keys via MultisiteOptionStore (Super Admin only).
		 *
		 * @param string[] $keys Keys to lock across all subsites.
		 * @return bool|\WP_Error
		 */
		public static function set_locked_keys( array $keys ) {
			$allowed = array_keys( self::defaults() );
			$clean   = array();
			foreach ( $keys as $k ) {
				if ( '*' === $k ) {
					$clean = array( '*' );
					break;
				}
				if ( is_string( $k ) && in_array( $k, $allowed, true ) ) {
					$clean[] = $k;
				}
			}
			$store = self::store();
			if ( null !== $store ) {
				return $store->set_network_locked_keys( $clean );
			}
			if ( ! function_exists( 'update_site_option' ) ) {
				return false;
			}
			$net                        = self::read_network_raw();
			$net[ self::LOCK_META_KEY ] = array_values( array_unique( $clean ) );
			return (bool) update_site_option( self::OPTION_KEY, $net );
		}

		/**
		 * Check whether a specific field is locked by constant or Network Admin.
		 *
		 * @param string $key Field key.
		 * @return bool
		 */
		public static function is_key_locked( string $key ): bool {
			$consts = self::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return true;
			}
			return in_array( $key, self::get_locked_keys(), true );
		}

		/**
		 * Read effective merged settings array (constant > network lock > subsite override > network default > default).
		 *
		 * @param bool $as_network True to read Network Admin baseline values.
		 * @return array<string, mixed>
		 */
		public static function get_all( bool $as_network = false ): array {
			$defaults = self::defaults();
			$consts   = self::constant_map();

			if ( $as_network ) {
				$net = self::read_network_raw();
				unset( $net[ self::LOCK_META_KEY ] );
				$merged = array_merge( $defaults, $net );
				foreach ( $consts as $field => $cname ) {
					if ( defined( $cname ) ) {
						$merged[ $field ] = constant( $cname );
					}
				}
				return $merged;
			}

			if ( self::is_network_enabled() ) {
				$store = self::store();
				if ( null !== $store ) {
					return $store->get_all();
				}
			}

			$merged = array_merge( $defaults, self::read_site_raw() );
			foreach ( $consts as $field => $cname ) {
				if ( defined( $cname ) ) {
					$merged[ $field ] = constant( $cname );
				}
			}
			return $merged;
		}

		/**
		 * Persist Network Admin baseline settings via MultisiteOptionStore.
		 *
		 * @param array<string, mixed> $values Sanitized network settings.
		 * @return bool|\WP_Error
		 */
		public static function save_network_values( array $values ) {
			unset( $values[ self::LOCK_META_KEY ], $values['_active_tab'] );
			$store = self::store();
			if ( null !== $store ) {
				return $store->save( $values, true );
			}
			if ( ! function_exists( 'update_site_option' ) ) {
				return false;
			}
			$current                      = self::read_network_raw();
			$locks                        = isset( $current[ self::LOCK_META_KEY ] ) ? $current[ self::LOCK_META_KEY ] : array();
			$merged                       = array_merge( $current, $values );
			$merged[ self::LOCK_META_KEY ] = $locks;
			return (bool) update_site_option( self::OPTION_KEY, $merged );
		}

		/**
		 * Server-side tamper protection on subsite saves: strip/revert any network-locked or constant-locked field.
		 *
		 * @param array<string, mixed> $sanitized     Candidate sanitized output.
		 * @param array<string, mixed> $previous_site Raw previous subsite option array.
		 * @return array<string, mixed>
		 */
		public static function enforce_subsite_save( array $sanitized, array $previous_site ): array {
			if ( ! self::is_network_enabled() ) {
				return $sanitized;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return $sanitized;
			}
			unset( $sanitized[ self::LOCK_META_KEY ] );
			$net_all = self::get_all( true );
			foreach ( array_keys( self::defaults() ) as $key ) {
				if ( self::is_key_locked( $key ) ) {
					if ( array_key_exists( $key, $previous_site ) ) {
						$sanitized[ $key ] = $previous_site[ $key ];
					} else {
						unset( $sanitized[ $key ] );
					}
				} elseif ( ! array_key_exists( $key, $previous_site ) && array_key_exists( $key, $net_all ) && array_key_exists( $key, $sanitized ) && $sanitized[ $key ] === $net_all[ $key ] ) {
					unset( $sanitized[ $key ] );
				}
			}
			return $sanitized;
		}

		/**
		 * Check whether Network Admin hid the plugin menu for subsite admins.
		 *
		 * @return bool
		 */
		public static function is_subsite_menu_hidden(): bool {
			$store = self::store();
			if ( null !== $store ) {
				return $store->is_subsite_menu_hidden();
			}
			return function_exists( 'is_multisite' ) && is_multisite()
				&& function_exists( 'get_site_option' )
				&& (bool) get_site_option( 'wenpai_core_hide_subsite_menu_' . self::SLUG, false );
		}

		/**
		 * Toggle subsite menu hide policy (Super Admin only).
		 *
		 * @param bool $hidden Whether to hide subsite menu from regular site admins.
		 * @return bool|\WP_Error
		 */
		public static function set_subsite_menu_hidden( bool $hidden ) {
			$store = self::store();
			if ( null !== $store ) {
				return $store->set_subsite_menu_hidden( $hidden );
			}
			return function_exists( 'update_site_option' )
				&& (bool) update_site_option( 'wenpai_core_hide_subsite_menu_' . self::SLUG, $hidden );
		}

		/**
		 * Whether current admin user should have the subsite settings menu hidden.
		 *
		 * @return bool
		 */
		public static function should_hide_subsite_menu(): bool {
			$store = self::store();
			if ( null !== $store ) {
				return $store->should_hide_subsite_menu();
			}
			return false;
		}

		/**
		 * Register `wp_delete_site` hook to clean deleted subsite options and scoped cache directory.
		 *
		 * @return void
		 */
		public static function register_cleanup_hook(): void {
			if ( self::$cleanup_registered ) {
				return;
			}
			$store = self::store();
			if ( null === $store ) {
				return;
			}
			$extra_keys = array(
				'cf_connect_telemetry_opt_in',
				'_cf_connect_demo_backup',
				'_cf_connect_demo_state',
				'_cf_connect_demo_stats',
			);
			$store->register_site_delete_cleanup(
				static function ( int $blog_id ) use ( $store, $extra_keys ): void {
					$store->cleanup_deleted_site( $blog_id, $extra_keys );
				}
			);
			self::$cleanup_registered = true;
		}
	}
}
