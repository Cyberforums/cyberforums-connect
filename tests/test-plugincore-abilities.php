<?php
/**
 * Offline PHP CLI test for Cyberforums Connect PluginCore UpdaterClient,
 * WP 6.9+ Abilities, and EcoServiceGuard integration.
 *
 * Usage: php tests/test-plugincore-abilities.php
 *
 * @package CyberforumsConnect
 */

declare( strict_types=1 );

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

$GLOBALS['cf_pc_actions']         = array();
$GLOBALS['cf_pc_filters']         = array();
$GLOBALS['cf_pc_options']         = array();
$GLOBALS['cf_pc_site_transients'] = array();
$GLOBALS['cf_pc_can_manage']      = false;
$GLOBALS['cf_pc_ability_cats']    = array();
$GLOBALS['cf_pc_abilities']       = array();

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $text, $domain = 'default' ) { return (string) $text; }
function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( trim( (string) $url ), ENT_QUOTES, 'UTF-8' ); }
function plugin_dir_path( $file ) { return rtrim( dirname( (string) $file ), '/\\' ) . '/'; }
function plugin_dir_url( $file ) { return 'https://example.org/wp-content/plugins/cyberforums-connect/'; }
function plugin_basename( $file ) { return 'cyberforums-connect/cyberforums-connect.php'; }
function admin_url( $path = '' ) { return 'https://example.org/wp-admin/' . ltrim( (string) $path, '/' ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, max( 1, $depth ) ); }
function register_deactivation_hook( $file, $cb ) {}
function add_shortcode( $tag, $cb ) {}
function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['cf_pc_actions'][ $hook ][ (int) $priority ][] = $cb;
	return true;
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['cf_pc_filters'][ $hook ][ (int) $priority ][] = array( 'cb' => $cb, 'args' => (int) $args );
	return true;
}
function remove_all_filters( $hook ) {
	unset( $GLOBALS['cf_pc_filters'][ $hook ] );
	return true;
}
function has_filter( $hook ) {
	return ! empty( $GLOBALS['cf_pc_filters'][ $hook ] );
}
function apply_filters( $hook, $value, ...$extra ) {
	if ( empty( $GLOBALS['cf_pc_filters'][ $hook ] ) ) {
		return $value;
	}
	$prios = $GLOBALS['cf_pc_filters'][ $hook ];
	ksort( $prios );
	foreach ( $prios as $items ) {
		foreach ( $items as $item ) {
			$all       = array_merge( array( $value ), $extra );
			$call_args = $item['args'] > 0 ? array_slice( $all, 0, $item['args'] ) : array();
			$value     = call_user_func_array( $item['cb'], $call_args );
		}
	}
	return $value;
}
function do_action( $hook ) {
	if ( empty( $GLOBALS['cf_pc_actions'][ $hook ] ) ) {
		return;
	}
	$prios = $GLOBALS['cf_pc_actions'][ $hook ];
	ksort( $prios );
	foreach ( $prios as $cbs ) {
		foreach ( $cbs as $cb ) {
			call_user_func( $cb );
		}
	}
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['cf_pc_options'] ) ? $GLOBALS['cf_pc_options'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['cf_pc_options'][ $key ] = $value;
	return true;
}
function get_site_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['cf_pc_site_transients'] ) ? $GLOBALS['cf_pc_site_transients'][ $key ] : false;
}
function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['cf_pc_site_transients'][ $key ] = $value;
	return true;
}
function delete_site_transient( $key ) {
	unset( $GLOBALS['cf_pc_site_transients'][ $key ] );
	return true;
}
function current_user_can( $cap ) {
	return 'manage_options' === $cap && ! empty( $GLOBALS['cf_pc_can_manage'] );
}
function wp_register_ability_category( $slug, $args ) {
	$GLOBALS['cf_pc_ability_cats'][ $slug ] = $args;
	return true;
}
function wp_has_ability_category( $slug ) {
	return isset( $GLOBALS['cf_pc_ability_cats'][ $slug ] );
}
function wp_register_ability( $name, $args ) {
	$GLOBALS['cf_pc_abilities'][ $name ] = $args;
	return true;
}
function wp_has_ability( $name ) {
	return isset( $GLOBALS['cf_pc_abilities'][ $name ] );
}

$passed = 0;
$failed = 0;
$assert = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

require_once dirname( __DIR__ ) . '/cyberforums-connect.php';
do_action( 'plugins_loaded' );

$assert( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ), 'UpdaterClient boots via lib/wenpai-admin-ui/core/load.php' );
$assert( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ), 'EcoServiceGuard boots via lib/wenpai-admin-ui/core/load.php' );

add_filter(
	'wenpai_core_pre_resolve_host',
	static function ( $pre, $host ) {
		return 'updates.wenpai.net' === $host ? array( '93.184.216.34' ) : $pre;
	},
	10,
	2
);

// 1. UpdaterClient delegation and override behavior.
$plugin  = cf_connect();
$updater = $plugin->updater;
$assert( $updater instanceof Cyberforums_Connect_Updater && $updater->is_registered(), 'Cyberforums_Connect_Updater registers standalone hooks' );
$assert( $updater->get_client() instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'Cyberforums_Connect_Updater delegates to PluginCore UpdaterClient' );
$assert( has_filter( 'update_plugins_updates.wenpai.net' ), 'update_plugins_updates.wenpai.net filter registered' );
$assert( has_filter( 'plugins_api' ), 'plugins_api filter registered' );
$assert( has_filter( 'upgrader_pre_download' ), 'upgrader_pre_download integrity guard registered' );

add_filter( 'cf_connect_updater_override', static function () { return true; } );
$yielded = new Cyberforums_Connect_Updater( CF_CONNECT_FILE, CF_CONNECT_VERSION );
$yielded->init();
$assert( ! $yielded->is_registered(), 'Cyberforums_Connect_Updater yields when cf_connect_updater_override is true' );

$direct_yielded = new \WenPai\PluginCore\Updater\UpdaterClient(
	'cyberforums-connect/cyberforums-connect.php',
	CF_CONNECT_VERSION,
	array(
		'slug'            => Cyberforums_Connect_Updater::SLUG,
		'home_url'        => Cyberforums_Connect_Updater::HOME_URL,
		'override_filter' => 'cf_connect_updater_override',
	)
);
$assert( ! $direct_yielded->register(), 'UpdaterClient honors cf_connect_updater_override directly' );
remove_all_filters( 'cf_connect_updater_override' );

$captured_url = '';
$mock_client  = new \WenPai\PluginCore\Updater\UpdaterClient(
	'cyberforums-connect/cyberforums-connect.php',
	CF_CONNECT_VERSION,
	array(
		'slug'      => Cyberforums_Connect_Updater::SLUG,
		'home_url'  => Cyberforums_Connect_Updater::HOME_URL,
		'api_url'   => Cyberforums_Connect_Updater::API_URL,
		'transport' => static function ( string $url ) use ( &$captured_url ): array {
			$captured_url = $url;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array(
						'plugins' => array(
							'cyberforums-connect/cyberforums-connect.php' => array(
								'slug'    => 'cyberforums-connect',
								'version' => '1.2.0',
								'package' => 'https://updates.wenpai.net/downloads/cyberforums-connect-1.2.0.zip',
								'sha256'  => str_repeat( 'd', 64 ),
							),
						),
					)
				),
			);
		},
	)
);
$upd = $mock_client->check_update( false, array( 'Version' => CF_CONNECT_VERSION ), 'cyberforums-connect/cyberforums-connect.php', array() );
$assert( 'https://updates.wenpai.net/api/v1/update-check' === $captured_url, 'UpdaterClient posts to https://updates.wenpai.net/api/v1/update-check' );
$assert( is_object( $upd ) && '1.2.0' === ( $upd->new_version ?? '' ), 'UpdaterClient parses newer release payload cleanly' );

// 2. WP 6.9+ Core Ability (`cyberforums-connect/status`) and zero secret leak.
do_action( 'wp_abilities_api_categories_init' );
do_action( 'wp_abilities_api_init' );

$assert( isset( $GLOBALS['cf_pc_ability_cats']['cyberforums-connect'] ), 'cyberforums-connect ability category registered' );
$assert( isset( $GLOBALS['cf_pc_abilities']['cyberforums-connect/status'] ), 'cyberforums-connect/status ability registered' );

$ability = $GLOBALS['cf_pc_abilities']['cyberforums-connect/status'];
$ann     = $ability['meta']['annotations'] ?? array();
$assert( true === ( $ann['readonly'] ?? null ) && false === ( $ann['destructive'] ?? null ) && true === ( $ann['idempotent'] ?? null ), 'cyberforums-connect/status annotations are readonly=true, destructive=false, idempotent=true' );

$GLOBALS['cf_pc_can_manage'] = false;
$assert( false === call_user_func( $ability['permission_callback'] ), 'cyberforums-connect/status denies non-admin (manage_options = false)' );

$GLOBALS['cf_pc_can_manage'] = true;
$assert( true === call_user_func( $ability['permission_callback'] ), 'cyberforums-connect/status allows admin (manage_options = true)' );

$secret_canary = 'cf_oidc_secret_token_xyz123456';
$GLOBALS['cf_pc_options']['cf_connect_settings'] = array(
	'forum_url'           => 'https://meta.cyberforums.com',
	'comments_enabled'    => true,
	'oidc_bridge_enabled' => true,
	'api_secret'          => $secret_canary,
);
$status = call_user_func( $ability['execute_callback'], array() );
$json   = (string) wp_json_encode( $status );
$assert( 'cyberforums-connect' === ( $status['plugin'] ?? '' ) && CF_CONNECT_VERSION === ( $status['version'] ?? '' ) && true === ( $status['active'] ?? false ), 'cyberforums-connect/status returns plugin slug, version, and active=true' );
$assert( 'meta.cyberforums.com' === ( $status['forum_host'] ?? '' ), 'cyberforums-connect/status exposes safe forum_host' );
$assert( false === strpos( $json, $secret_canary ), 'cyberforums-connect/status leaks zero secrets' );

// 3. EcoServiceGuard canonical catalog check.
$guard = Cyberforums_Connect_Abilities::eco_service_guard( true );
$assert( $guard instanceof \WenPai\PluginCore\Ecosystem\EcoServiceGuard, 'Cyberforums_Connect_Abilities exposes EcoServiceGuard instance' );
foreach ( Cyberforums_Connect_Abilities::DECLARED_SERVICES as $sid ) {
	$assert( \WenPai\PluginCore\Registry\EcosystemCatalog::has( $sid ), "Declared service {$sid} exists in canonical EcosystemCatalog" );
}
$assert( true === $guard->is_service_enabled( 'deerlogin_sso' ), 'deerlogin_sso enabled by default' );
$guard->set_service_enabled( 'deerlogin_sso', false );
$assert( false === $guard->is_service_enabled( 'deerlogin_sso' ), 'EcoServiceGuard disables deerlogin_sso cleanly' );
$guard->set_service_enabled( 'deerlogin_sso', true );

echo "PluginCore & Abilities tests completed: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
