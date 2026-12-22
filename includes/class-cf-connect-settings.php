<?php
/**
 * Settings management, SSRF-safe URL validation, and admin page.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-cf-connect-multisite-store.php';
require_once __DIR__ . '/class-cf-connect-multisite-ui.php';
require_once __DIR__ . '/class-cf-connect-telemetry.php';
require_once __DIR__ . '/class-cf-connect-ecosystem.php';
require_once __DIR__ . '/settings/trait-cf-connect-settings-validation.php';
require_once __DIR__ . '/settings/trait-cf-connect-settings-admin-ui.php';

/**
 * Manages plugin options and settings UI.
 */
class Cyberforums_Connect_Settings {

	use Cyberforums_Connect_Settings_Validation_Trait;
	use Cyberforums_Connect_Settings_Admin_UI_Trait;

	/**
	 * Single WordPress option key.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'cf_connect_settings';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'cyberforums-connect';

	/**
	 * Default forum base URL.
	 *
	 * @var string
	 */
	const DEFAULT_FORUM_URL = 'https://meta.cyberforums.com';

	/**
	 * Default product comments service URL.
	 *
	 * @var string
	 */
	const DEFAULT_COMMENTS_SERVICE_URL = 'https://comments.cyberforums.com';

	/**
	 * Default DeerLogin SSO URL.
	 *
	 * @var string
	 */
	const DEFAULT_DEERLOGIN_SSO_URL = 'https://sso.deerlogin.com';

	/**
	 * Register settings hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'wp_redirect', array( $this, 'preserve_tab_on_redirect' ) );
	}

	/**
	 * Keep active settings tab after options.php save redirect.
	 *
	 * @param string $location Redirect destination URL.
	 * @return string
	 */
	public function preserve_tab_on_redirect( $location ) {
		if (
			isset( $_POST['option_page'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by options.php.
			'cf_connect_settings_group' === $_POST['option_page'] && // phpcs:ignore WordPress.Security.NonceVerification.Missing
			isset( $_POST[ self::OPTION_KEY ]['_active_tab'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
		) {
			$tab = self::normalize_tab( (string) $_POST[ self::OPTION_KEY ]['_active_tab'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return add_query_arg( 'tab', $tab, $location );
		}
		return $location;
	}

	/**
	 * Normalize admin tab key.
	 *
	 * @param string $raw Raw tab query or hidden input.
	 * @return string
	 */
	public static function normalize_tab( $raw ) {
		$tab = sanitize_key( (string) $raw );
		$allowed = ( function_exists( 'is_network_admin' ) && is_network_admin() )
			? array( 'general', 'content', 'feedback', 'network', 'help' )
			: array( 'general', 'content', 'feedback', 'help' );
		return in_array( $tab, $allowed, true ) ? $tab : 'general';
	}

	/**
	 * Default settings values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'forum_url'               => self::DEFAULT_FORUM_URL,
			'comments_enabled'        => false,
			'feed_enabled'            => true,
			'feedback_enabled'        => true,
			'oidc_bridge_enabled'     => false,
			'comments_mode'           => 'product_comments',
			'comments_service_url'    => self::DEFAULT_COMMENTS_SERVICE_URL,
			'comments_post_types'     => array( 'post' ),
			'comments_category_map'   => '',
			'feed_default_category'   => '',
			'feed_cache_ttl'          => 600,
			'feedback_category_id'    => 14,
			'feedback_tags'           => 'question',
			'feedback_label'          => '去赛博论坛讨论',
			'feedback_auto_append'    => false,
			'whitelabel'              => false,
			'whitelabel_feedback_url'  => '',
			'deerlogin_sso_url'        => self::DEFAULT_DEERLOGIN_SSO_URL,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Retrieve merged settings array.
	 *
	 * @return array
	 */
	public function get_all( $as_network = false ) {
		if ( class_exists( 'Cyberforums_Connect_Multisite_Store', false ) ) {
			return Cyberforums_Connect_Multisite_Store::get_all( (bool) $as_network );
		}
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}
}
