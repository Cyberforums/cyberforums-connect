<?php
/**
 * Plugin Name: Cyberforums Connect
 * Plugin URI: https://meta.cyberforums.com/
 * Description: 将 WordPress 站点与赛博论坛（Discourse）标准化对接，提供文章评论挂载、社区帖子聚合区块与短代码、轻反馈入口及可选身份桥接。
 * Version: 1.1.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: WenPai / Cyberforums
 * Author URI: https://meta.cyberforums.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cyberforums-connect
 * Update URI: https://updates.wenpai.net
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CF_CONNECT_VERSION', '1.1.1' );
if ( ! defined( 'CYBERFORUMS_CONNECT_VERSION' ) ) {
	define( 'CYBERFORUMS_CONNECT_VERSION', CF_CONNECT_VERSION );
}
define( 'CF_CONNECT_FILE', __FILE__ );
define( 'CF_CONNECT_DIR', plugin_dir_path( __FILE__ ) );
define( 'CF_CONNECT_URL', plugin_dir_url( __FILE__ ) );

if ( is_readable( CF_CONNECT_DIR . 'lib/wenpai-admin-ui/php/load.php' ) ) {
	require_once CF_CONNECT_DIR . 'lib/wenpai-admin-ui/php/load.php';
}
if ( is_readable( CF_CONNECT_DIR . 'lib/wenpai-admin-ui/core/load.php' ) ) {
	require_once CF_CONNECT_DIR . 'lib/wenpai-admin-ui/core/load.php';
}

require_once CF_CONNECT_DIR . 'includes/class-cf-connect-multisite-store.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-multisite-ui.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-telemetry.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-ecosystem.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-settings.php';
require_once CF_CONNECT_DIR . 'includes/demo/class-cf-connect-demo-catalog.php';
require_once CF_CONNECT_DIR . 'includes/demo/class-cf-connect-demo-fixtures.php';
require_once CF_CONNECT_DIR . 'includes/demo/class-cf-connect-demo-cli.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-updater.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-abilities.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-comments.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-feed.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-blocks.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-feedback.php';
require_once CF_CONNECT_DIR . 'includes/class-cf-connect-oidc.php';

/**
 * Main plugin coordinator.
 */
final class Cyberforums_Connect {

	/**
	 * Singleton instance.
	 *
	 * @var Cyberforums_Connect|null
	 */
	private static $instance = null;

	/**
	 * Settings service.
	 *
	 * @var Cyberforums_Connect_Settings
	 */
	public $settings;

	/**
	 * WenPai L0 ecosystem bridge.
	 *
	 * @var Cyberforums_Connect_Ecosystem
	 */
	public $ecosystem;

	/**
	 * Plugin updater.
	 *
	 * @var Cyberforums_Connect_Updater
	 */
	public $updater;

	/**
	 * Comments module.
	 *
	 * @var Cyberforums_Connect_Comments
	 */
	public $comments;

	/**
	 * Feed module.
	 *
	 * @var Cyberforums_Connect_Feed
	 */
	public $feed;

	/**
	 * Blocks module.
	 *
	 * @var Cyberforums_Connect_Blocks
	 */
	public $blocks;

	/**
	 * Feedback module.
	 *
	 * @var Cyberforums_Connect_Feedback
	 */
	public $feedback;

	/**
	 * OIDC bridge module.
	 *
	 * @var Cyberforums_Connect_OIDC
	 */
	public $oidc;

	/**
	 * WP 6.9+ Core Abilities and EcoServiceGuard module.
	 *
	 * @var Cyberforums_Connect_Abilities
	 */
	public $abilities;

	/**
	 * Get singleton instance.
	 *
	 * @return Cyberforums_Connect
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->settings  = new Cyberforums_Connect_Settings();
		$this->ecosystem = new Cyberforums_Connect_Ecosystem( $this->settings );
		$this->updater   = new Cyberforums_Connect_Updater( CF_CONNECT_FILE, CF_CONNECT_VERSION );
		$this->comments  = new Cyberforums_Connect_Comments( $this->settings );
		$this->feed      = new Cyberforums_Connect_Feed( $this->settings );
		$this->blocks    = new Cyberforums_Connect_Blocks( $this->settings, $this->feed );
		$this->feedback  = new Cyberforums_Connect_Feedback( $this->settings );
		$this->oidc      = new Cyberforums_Connect_OIDC( $this->settings );
		$this->abilities = new Cyberforums_Connect_Abilities( $this->settings );

		$this->register_hooks();
	}

	/**
	 * Wire core plugin hooks.
	 *
	 * @return void
	 */
	private function register_hooks() {
		Cyberforums_Connect_Telemetry::init( $this->settings );
		$this->ecosystem->init();
		$this->settings->init();
		Cyberforums_Connect_Multisite_UI::init( $this->settings );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'cyberforums-connect demo', 'Cyberforums_Connect_Demo_CLI' );
		}
		$this->updater->init();
		$this->comments->init();
		$this->feed->init();
		$this->blocks->init();
		$this->feedback->init();
		$this->oidc->init();
		$this->abilities->init();

		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CF_CONNECT_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Register shared frontend stylesheet and scripts.
	 *
	 * @return void
	 */
	public function register_frontend_assets() {
		wp_register_style(
			'cf-connect-frontend',
			CF_CONNECT_URL . 'assets/css/cyberforums-connect.css',
			array(),
			CF_CONNECT_VERSION
		);

		wp_register_script(
			'cf-connect-comments',
			CF_CONNECT_URL . 'assets/js/cyberforums-connect-comments.js',
			array(),
			CF_CONNECT_VERSION,
			true
		);
	}

	/**
	 * Add settings shortcut link on the Plugins screen using canonical suite-aware URL.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		if ( class_exists( 'Wenpai_Admin_Menu', false ) && method_exists( 'Wenpai_Admin_Menu', 'plugin_url' ) ) {
			$url = Wenpai_Admin_Menu::plugin_url( Cyberforums_Connect_Settings::PAGE_SLUG );
		} elseif ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
			$url = Wenpai_Admin_Menu::url( Cyberforums_Connect_Settings::PAGE_SLUG );
		} else {
			$url = admin_url( 'options-general.php?page=' . Cyberforums_Connect_Settings::PAGE_SLUG );
		}
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( '设置', 'cyberforums-connect' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}
}

/**
 * Retrieve plugin singleton.
 *
 * @return Cyberforums_Connect
 */
function cf_connect() {
	return Cyberforums_Connect::instance();
}

/**
 * Helper: build optional DeerLogin OIDC login URL.
 *
 * @param string $redirect Optional post-login redirect URL.
 * @return string
 */
function cf_connect_login_url( $redirect = '' ) {
	return cf_connect()->oidc->login_url( $redirect );
}

/**
 * Helper: build forum user profile URL.
 *
 * @param string $username Forum username.
 * @return string
 */
function cf_connect_profile_url( $username = '' ) {
	return cf_connect()->oidc->profile_url( $username );
}

/**
 * Clear scheduled plugin cron hooks on deactivation.
 *
 * @return void
 */
function cf_connect_deactivate() {
	if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
		return;
	}
	foreach ( array( 'cf_connect_refresh_feed', 'cf_connect_cleanup_cache', 'cyberforums_connect_cron', 'wenpai_core_usage_beacon_cyberforums_connect' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

if ( function_exists( 'register_deactivation_hook' ) ) {
	register_deactivation_hook( CF_CONNECT_FILE, 'cf_connect_deactivate' );
}

add_action( 'plugins_loaded', 'cf_connect' );
