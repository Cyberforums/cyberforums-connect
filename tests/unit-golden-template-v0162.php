<?php
/**
 * Offline unit tests for Cyberforums Connect Golden Template (v0.16.2 + core v0.2.0):
 * 1. SuiteRegistrar + D-54 Help page UsageBeacon telemetry opt-in (default OFF, zero PII, white-label suppression)
 * 2. MULTISITE-STD-2026-20 M1 store, lock enforcement, provenance badges, hide-subsite-menu, wp_delete_site cleanup
 * 3. DEMO-STD-2026-21 DemoFixtures (prod guard, idempotent backup/seed, empty/demo/error/multisite, exact reset)
 * 4. Declarative .tushuo/cyberforums-connect.json selectors, masks, .distignore, and <=500L/<=320L line budgets
 *
 * Run: php tests/unit-golden-template-v0162.php
 *
 * @package CyberforumsConnect
 */

declare(strict_types=1);

error_reporting( E_ALL );

$root     = dirname( __DIR__ );
$tmp_base = sys_get_temp_dir() . '/cf-connect-golden-' . getmypid();
$content  = $tmp_base . '/wp-content';
if ( ! is_dir( $content ) ) {
	mkdir( $content, 0777, true );
}

define( 'ABSPATH', $tmp_base . '/' );
define( 'WP_CONTENT_DIR', $content );
define( 'WENPAI_CORE_UNIT_TEST', true );

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}

$GLOBALS['cf_gt'] = array(
	'blog_options'  => array( 1 => array(), 2 => array() ),
	'site_options'  => array(),
	'filters'       => array(),
	'actions'       => array(),
	'crons'         => array(),
	'menus'         => array(),
	'is_multisite'  => false,
	'is_network'    => false,
	'current_blog'  => 1,
	'blog_stack'    => array(),
	'env_type'      => 'local',
	'caps'          => array(
		'manage_options'         => true,
		'manage_network_options' => true,
	),
	'sites'         => array(
		1 => (object) array( 'blog_id' => 1 ),
		2 => (object) array( 'blog_id' => 2 ),
	),
);

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_get_environment_type() { return (string) $GLOBALS['cf_gt']['env_type']; }
function is_multisite() { return (bool) $GLOBALS['cf_gt']['is_multisite']; }
function is_network_admin() { return (bool) $GLOBALS['cf_gt']['is_network']; }
function get_current_blog_id() { return (int) $GLOBALS['cf_gt']['current_blog']; }
function get_site( $blog_id ) { return $GLOBALS['cf_gt']['sites'][ (int) $blog_id ] ?? null; }
function get_sites( $args = array() ) { unset( $args ); return array( 1, 2 ); }
function switch_to_blog( $blog_id ) {
	$GLOBALS['cf_gt']['blog_stack'][] = $GLOBALS['cf_gt']['current_blog'];
	$GLOBALS['cf_gt']['current_blog'] = (int) $blog_id;
	if ( ! isset( $GLOBALS['cf_gt']['blog_options'][ (int) $blog_id ] ) ) {
		$GLOBALS['cf_gt']['blog_options'][ (int) $blog_id ] = array();
	}
	return true;
}
function restore_current_blog() {
	$prev = array_pop( $GLOBALS['cf_gt']['blog_stack'] );
	if ( null !== $prev ) {
		$GLOBALS['cf_gt']['current_blog'] = (int) $prev;
	}
	return true;
}
function get_option( $name, $default = false ) {
	$bid = get_current_blog_id();
	return array_key_exists( $name, $GLOBALS['cf_gt']['blog_options'][ $bid ] )
		? $GLOBALS['cf_gt']['blog_options'][ $bid ][ $name ]
		: $default;
}
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$bid = get_current_blog_id();
	$GLOBALS['cf_gt']['blog_options'][ $bid ][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	$bid = get_current_blog_id();
	unset( $GLOBALS['cf_gt']['blog_options'][ $bid ][ $name ] );
	return true;
}
function delete_blog_option( $blog_id, $name ) {
	unset( $GLOBALS['cf_gt']['blog_options'][ (int) $blog_id ][ $name ] );
	return true;
}
function get_site_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['cf_gt']['site_options'] )
		? $GLOBALS['cf_gt']['site_options'][ $name ]
		: $default;
}
function update_site_option( $name, $value ) {
	$GLOBALS['cf_gt']['site_options'][ $name ] = $value;
	return true;
}
function delete_site_option( $name ) {
	unset( $GLOBALS['cf_gt']['site_options'][ $name ] );
	return true;
}
function delete_transient( $key ) { unset( $key ); return true; }
function delete_site_transient( $key ) { unset( $key ); return true; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['cf_gt']['caps'][ $cap ] ); }
function is_super_admin() { return ! empty( $GLOBALS['cf_gt']['caps']['manage_network_options'] ); }
function plugin_dir_path( $file ) { return rtrim( dirname( (string) $file ), '/\\' ) . '/'; }
function plugin_dir_url( $file ) { unset( $file ); return ''; }
function plugin_basename( $file ) { unset( $file ); return 'cyberforums-connect/cyberforums-connect.php'; }
function admin_url( $path = '' ) { return 'options-general.php' === $path ? 'options-general.php' : ltrim( (string) $path, '/' ); }
function network_admin_url( $path = '' ) { return 'network/' . ltrim( (string) $path, '/' ); }
function add_query_arg( $key, $value = null, $url = '' ) {
	$params = is_array( $key ) ? $key : array( $key => $value );
	$target = is_array( $key ) ? (string) $value : (string) $url;
	$sep    = false !== strpos( $target, '?' ) ? '&' : '?';
	return $target . $sep . http_build_query( $params );
}
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( (array) $defaults, is_array( $args ) ? $args : array() ); }
function wp_json_encode( $data, $flags = 0, $depth = 512 ) { return json_encode( $data, $flags, max( 1, $depth ) ); }
function __( $text, $domain = 'default' ) { unset( $domain ); return (string) $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $text, $domain = 'default' ) { unset( $domain ); return esc_html( $text ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text, $domain = 'default' ) { unset( $domain ); return esc_attr( $text ); }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( trim( (string) $url ), ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url ) { return trim( (string) $url ); }
function sanitize_key( $key ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
function sanitize_html_class( $cls, $fallback = '' ) {
	$clean = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $cls );
	return '' !== $clean ? $clean : (string) $fallback;
}
function wp_strip_all_tags( $text ) { return strip_tags( (string) $text ); }
function wp_kses_post( $text ) { return (string) $text; }
function wp_unslash( $val ) { return $val; }
function absint( $val ) { return abs( (int) $val ); }
function checked( $checked, $current = true, $display = true ) {
	$res = ( (bool) $checked === (bool) $current ) ? ' checked="checked"' : '';
	if ( $display ) {
		echo $res;
	}
	return $res;
}
function disabled( $disabled, $current = true, $display = true ) {
	$res = ( (bool) $disabled === (bool) $current ) ? ' disabled="disabled"' : '';
	if ( $display ) {
		echo $res;
	}
	return $res;
}
function selected( $selected, $current = true, $display = true ) {
	$res = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
	if ( $display ) {
		echo $res;
	}
	return $res;
}
function settings_fields( $group ) { echo '<input type="hidden" name="option_page" value="' . esc_attr( (string) $group ) . '" />'; }
function settings_errors() {}
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	unset( $referer );
	$html = '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( 'nonce-' . (string) $action ) . '" />';
	if ( $display ) {
		echo $html;
	}
	return $html;
}
function wp_create_nonce( $action = -1 ) { return 'nonce-' . (string) $action; }
function register_setting( $g, $n, $a = array() ) { unset( $g, $n, $a ); return true; }
function register_deactivation_hook( $f, $c ) { unset( $f, $c ); }
function add_shortcode( $t, $c ) { unset( $t, $c ); }
function register_block_type( $n, $a = array() ) { unset( $n, $a ); return true; }
function add_options_page( $pt, $mt, $cap, $slug, $cb = '' ) {
	unset( $pt, $mt, $cap, $cb );
	$GLOBALS['cf_gt']['menus'][ $slug ] = 'options-general.php';
	return 'settings_page_' . $slug;
}
function add_submenu_page( $parent, $pt, $mt, $cap, $slug, $cb = '' ) {
	unset( $pt, $mt, $cap, $cb );
	$GLOBALS['cf_gt']['menus'][ $slug ] = $parent;
	return $parent . '_page_' . $slug;
}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['cf_gt']['filters'][ $tag ][ (int) $prio ][] = array( $cb, (int) $args );
	return true;
}
function apply_filters( $tag, $value, ...$extra ) {
	if ( empty( $GLOBALS['cf_gt']['filters'][ $tag ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['cf_gt']['filters'][ $tag ] );
	foreach ( $GLOBALS['cf_gt']['filters'][ $tag ] as $items ) {
		foreach ( $items as $item ) {
			$all   = array_merge( array( $value ), $extra );
			$slice = $item[1] > 0 ? array_slice( $all, 0, $item[1] ) : array();
			$value = call_user_func_array( $item[0], $slice );
		}
	}
	return $value;
}
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['cf_gt']['actions'][ $tag ][ (int) $prio ][] = array( $cb, (int) $args );
	return true;
}
function do_action( $tag, ...$args ) {
	if ( empty( $GLOBALS['cf_gt']['actions'][ $tag ] ) ) {
		return;
	}
	ksort( $GLOBALS['cf_gt']['actions'][ $tag ] );
	foreach ( $GLOBALS['cf_gt']['actions'][ $tag ] as $items ) {
		foreach ( $items as $item ) {
			$slice = $item[1] > 0 ? array_slice( $args, 0, $item[1] ) : array();
			call_user_func_array( $item[0], $slice );
		}
	}
}
function wp_next_scheduled( $hook ) {
	return ! empty( $GLOBALS['cf_gt']['crons'][ $hook ] ) ? 1700000000 : false;
}
function wp_schedule_event( $ts, $rec, $hook ) {
	$GLOBALS['cf_gt']['crons'][ $hook ] = array( $ts, $rec );
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['cf_gt']['crons'][ $hook ] );
	return 1;
}
function get_post_types( $args = array(), $output = 'names' ) {
	unset( $args, $output );
	return array(
		'post' => (object) array( 'name' => 'post', 'labels' => (object) array( 'singular_name' => '文章' ) ),
		'page' => (object) array( 'name' => 'page', 'labels' => (object) array( 'singular_name' => '页面' ) ),
	);
}

require_once $root . '/cyberforums-connect.php';
if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
	wenpai_admin_ui_boot();
}
do_action( 'plugins_loaded' );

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

// === 1. SuiteRegistrar + D-54 Opt-In Telemetry (UsageBeacon) ===
$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'cyberforums-connect' );
$assert( null !== $beacon, 'SuiteRegistrar registered UsageBeacon for cyberforums-connect' );
$assert( false === Cyberforums_Connect_Telemetry::is_opted_in(), 'Telemetry opt-in is strictly OFF by default' );
$assert( false === wp_next_scheduled( 'wenpai_core_usage_beacon_cyberforums_connect' ), 'UsageBeacon cron is NOT scheduled while opted out' );

Cyberforums_Connect_Telemetry::set_opt_in( true );
$assert( true === Cyberforums_Connect_Telemetry::is_opted_in(), 'Telemetry opt-in enables when explicitly set' );
$assert( false !== wp_next_scheduled( 'wenpai_core_usage_beacon_cyberforums_connect' ), 'UsageBeacon weekly cron schedules on opt-in' );

$payload      = $beacon->build_payload();
$payload_json = (string) wp_json_encode( $payload );
$assert( 'cyberforums-connect' === ( $payload['extra']['plugin_slug'] ?? '' ), 'UsageBeacon payload carries plugin slug' );
$assert( false === strpos( $payload_json, 'deerlogin' ) && false === strpos( $payload_json, '@' ), 'UsageBeacon payload contains zero PII or SSO URLs' );

Cyberforums_Connect_Telemetry::set_opt_in( false );
$assert( false === wp_next_scheduled( 'wenpai_core_usage_beacon_cyberforums_connect' ), 'Disabling telemetry unschedules UsageBeacon cron' );

$settings = cf_connect()->settings;
ob_start();
Cyberforums_Connect_Ecosystem::render_help_tab( $settings );
$help_html = (string) ob_get_clean();
$assert( false !== strpos( $help_html, 'data-wenpai-telemetry-card="1"' ), 'Help tab renders D-54 telemetry opt-in card' );
$assert( false !== strpos( $help_html, 'https://wpcy.com/document' ), 'Help tab documentation link points to https://wpcy.com/document' );

// White-label hides telemetry card and official links.
update_option( 'cf_connect_settings', array( 'whitelabel' => true ) );
ob_start();
Cyberforums_Connect_Ecosystem::render_help_tab( $settings );
$wl_help_html = (string) ob_get_clean();
$assert( false === strpos( $wl_help_html, 'data-wenpai-telemetry-card="1"' ), 'White-label suppresses telemetry card' );
delete_option( 'cf_connect_settings' );

// === 2. Multisite M1 Governance, Tamper Protection, Provenance Badges & Site Delete Cleanup ===
$GLOBALS['cf_gt']['is_multisite'] = true;
update_site_option( 'cf_connect_network_enabled', 1 );
Cyberforums_Connect_Multisite_Store::save_network_values(
	array(
		'forum_url'      => Cyberforums_Connect_Settings::DEFAULT_FORUM_URL,
		'feed_cache_ttl' => 1200,
		'feedback_label' => '全网默认反馈',
	)
);
Cyberforums_Connect_Multisite_Store::set_locked_keys( array( 'forum_url', 'deerlogin_sso_url' ) );

// Subsite inherits network default and blocks tampered write to locked forum_url.
$GLOBALS['cf_gt']['is_network'] = false;
$sanitized_tamper               = $settings->sanitize(
	array(
		'_active_tab'  => 'general',
		'forum_url'    => Cyberforums_Connect_Settings::DEFAULT_COMMENTS_SERVICE_URL,
		'feed_enabled' => '1',
	)
);
update_option( 'cf_connect_settings', $sanitized_tamper );
$effective = $settings->get_all();
$assert( Cyberforums_Connect_Settings::DEFAULT_FORUM_URL === $effective['forum_url'], 'Server-side tamper protection preserves network-locked forum_url' );
$assert( 1200 === $effective['feed_cache_ttl'], 'Subsite inherits unlocked network default feed_cache_ttl' );

// Unlocked override on subsite resolves to site_override.
$sanitized_override = $settings->sanitize(
	array(
		'_active_tab'    => 'content',
		'feed_cache_ttl' => 2400,
	)
);
update_option( 'cf_connect_settings', $sanitized_override );
$assert( 2400 === $settings->get( 'feed_cache_ttl' ), 'Unlocked field feed_cache_ttl allows subsite override' );
$assert( 'network_locked' === Cyberforums_Connect_Multisite_UI::field_provenance( 'forum_url' ), 'Locked field provenance is network_locked' );
$assert( 'site_override' === Cyberforums_Connect_Multisite_UI::field_provenance( 'feed_cache_ttl' ), 'Overridden field provenance is site_override' );
$assert( 'network_default' === Cyberforums_Connect_Multisite_UI::field_provenance( 'feedback_label' ), 'Inherited field provenance is network_default' );

$_GET['tab'] = 'general';
ob_start();
$settings->render_page( false );
$sub_general_html = (string) ob_get_clean();
$assert( false !== strpos( $sub_general_html, 'data-wenpai-ms-scope="site"' ), 'Subsite general view renders multisite_scope_banner (site)' );
$assert( false !== strpos( $sub_general_html, '全网锁定' ), 'Subsite general view renders 全网锁定 provenance badge' );

// Network Admin views render scope banner, lock toggles, and hide-subsite-menu row.
$GLOBALS['cf_gt']['is_network'] = true;
$_GET['tab']                    = 'network';
ob_start();
$settings->render_page( true );
$net_gov_html = (string) ob_get_clean();
$assert( false !== strpos( $net_gov_html, 'data-wenpai-ms-scope="network"' ), 'Network governance tab renders multisite_scope_banner (network)' );
$assert( false !== strpos( $net_gov_html, 'data-wenpai-ms-hide-menu="1"' ) || false !== strpos( $net_gov_html, '_wenpai_hide_subsite_menu' ), 'Network governance tab renders network_hide_subsite_menu_row' );
$assert( false === strpos( $net_gov_html, '\x{6587}\x{6d3e}\x{7ad9}\x{7fa4}' ), 'Zero forbidden \x{6587}\x{6d3e}\x{7ad9}\x{7fa4} copy in Network Admin view' );

$_GET['tab'] = 'general';
ob_start();
$settings->render_page( true );
$net_general_html = (string) ob_get_clean();
$assert( false !== strpos( $net_general_html, 'data-wenpai-ms-lock-key="forum_url"' ), 'Network general tab renders inline network_lock_toggle' );

// Subsite menu hide policy hides menu from subsite admin while preserving Super Admin access.
Cyberforums_Connect_Multisite_Store::set_subsite_menu_hidden( true );
$GLOBALS['cf_gt']['is_network']                     = false;
$GLOBALS['cf_gt']['caps']['manage_network_options'] = false;
$assert( true === Cyberforums_Connect_Multisite_Store::should_hide_subsite_menu(), 'should_hide_subsite_menu() is true for subsite admin' );
$GLOBALS['cf_gt']['menus'] = array();
if ( class_exists( 'Wenpai_Admin_Menu', false ) && method_exists( 'Wenpai_Admin_Menu', 'reset_for_tests' ) ) {
	Wenpai_Admin_Menu::reset_for_tests();
}
$settings->register_menu();
$assert( empty( $GLOBALS['cf_gt']['menus'] ), 'Subsite menu hidden when hide-subsite-menu policy is ON' );
$GLOBALS['cf_gt']['caps']['manage_network_options'] = true;
$assert( false === Cyberforums_Connect_Multisite_Store::should_hide_subsite_menu(), 'Super Admin retains subsite menu visibility' );
Cyberforums_Connect_Multisite_Store::set_subsite_menu_hidden( false );

// wp_delete_site cleanup removes deleted blog options.
Cyberforums_Connect_Multisite_Store::register_cleanup_hook();
$GLOBALS['cf_gt']['blog_options'][2]['cf_connect_settings']         = array( 'feed_cache_ttl' => 900 );
$GLOBALS['cf_gt']['blog_options'][2]['cf_connect_telemetry_opt_in'] = 1;
do_action( 'wp_delete_site', (object) array( 'blog_id' => 2 ) );
$assert( ! isset( $GLOBALS['cf_gt']['blog_options'][2]['cf_connect_settings'] ) && ! isset( $GLOBALS['cf_gt']['blog_options'][2]['cf_connect_telemetry_opt_in'] ), 'wp_delete_site cleans deleted subsite options' );

// === 3. DemoFixtures (DEMO-STD-2026-21) ===
$GLOBALS['cf_gt']['is_multisite'] = false;
$GLOBALS['cf_gt']['is_network']   = false;
$GLOBALS['cf_gt']['blog_options'] = array(
	1 => array(
		'cf_connect_settings' => array(
			'forum_url'      => Cyberforums_Connect_Settings::DEFAULT_FORUM_URL,
			'feed_cache_ttl' => 777,
			'feedback_label' => '原站反馈文案',
		),
	),
	2 => array(),
);
$GLOBALS['cf_gt']['site_options'] = array();

$GLOBALS['cf_gt']['env_type'] = 'production';
$prod_err                     = Cyberforums_Connect_Demo_Fixtures::seed( 'demo', false );
$assert( is_wp_error( $prod_err ) && 'cf_connect_demo_prod_blocked' === $prod_err->get_error_code(), 'DemoFixtures::seed refuses production without --allow-prod' );
$prod_ok = Cyberforums_Connect_Demo_Fixtures::seed( 'demo', true );
$assert( ! is_wp_error( $prod_ok ) && true === $prod_ok['active'] && 'demo' === $prod_ok['state'], 'DemoFixtures::seed allows production when --allow-prod is true' );
$GLOBALS['cf_gt']['env_type'] = 'local';

$err_res = Cyberforums_Connect_Demo_Fixtures::seed( 'error' );
$assert( ! is_wp_error( $err_res ) && 'error' === $err_res['state'], 'DemoFixtures::seed(error) activates controlled error state' );
$notice = Cyberforums_Connect_Demo_Fixtures::active_notice();
$assert( is_array( $notice ) && 'warn' === $notice['level'], 'Error demo state exposes zero-HTTP degraded notice' );
$backup_check = get_option( Cyberforums_Connect_Demo_Fixtures::BACKUP_OPTION );
$assert( 777 === ( $backup_check['site']['cf_connect_settings']['value']['feed_cache_ttl'] ?? 0 ), 'Second seed preserves original pre-demo backup snapshot' );

$GLOBALS['cf_gt']['is_multisite'] = true;
$ms_demo                          = Cyberforums_Connect_Demo_Fixtures::seed( 'multisite' );
$assert( ! is_wp_error( $ms_demo ) && 'multisite' === $ms_demo['state'], 'DemoFixtures::seed(multisite) activates multisite fixture' );
$assert( in_array( 'forum_url', Cyberforums_Connect_Multisite_Store::get_locked_keys(), true ), 'Multisite fixture locks forum_url' );
$assert( 1800 === ( $GLOBALS['cf_gt']['blog_options'][2]['cf_connect_settings']['feed_cache_ttl'] ?? 0 ), 'Multisite fixture seeds subsite override on blog 2' );

$reset_res = Cyberforums_Connect_Demo_Fixtures::reset();
$assert( ! is_wp_error( $reset_res ) && false === $reset_res['active'] && false === $reset_res['has_backup'], 'DemoFixtures::reset clears active status and backup' );
$restored = get_option( 'cf_connect_settings' );
$assert( 777 === ( $restored['feed_cache_ttl'] ?? 0 ) && '原站反馈文案' === ( $restored['feedback_label'] ?? '' ), 'DemoFixtures::reset restores exact pre-demo option values' );
$leftovers = array_filter(
	array_keys( $GLOBALS['cf_gt']['blog_options'][1] ),
	static function ( $k ) { return 0 === strpos( (string) $k, '_cf_connect_demo_' ); }
);
$assert( empty( $leftovers ), 'Zero _cf_connect_demo_* keys remain after reset' );

// === 4. Declarative .tushuo/cyberforums-connect.json, Masks & Line Budgets ===
$recipe_path = $root . '/.tushuo/cyberforums-connect.json';
$assert( is_file( $recipe_path ), '.tushuo/cyberforums-connect.json exists' );
$recipe = json_decode( (string) file_get_contents( $recipe_path ), true );
$assert( is_array( $recipe ) && 'tutorial' === ( $recipe['preset'] ?? '' ) && 4 === count( $recipe['shots'] ?? array() ), '.tushuo/cyberforums-connect.json has tutorial preset and 4 shots' );
$sso_shot = $recipe['shots'][2] ?? array();
$assert( ! empty( $sso_shot['masks'] ), '.tushuo/cyberforums-connect.json masks sensitive SSO/feedback URL inputs' );

$distignore = (string) file_get_contents( $root . '/.distignore' );
$assert( false !== strpos( $distignore, '.tushuo' ), '.distignore excludes .tushuo' );

$over_500 = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes' ) );
foreach ( $it as $file ) {
	if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
		continue;
	}
	$lc = count( file( $file->getPathname() ) );
	if ( $lc > 500 ) {
		$over_500[] = $file->getFilename() . ':' . $lc;
	}
}
$assert( empty( $over_500 ), 'All business PHP files under includes/ are <= 500 lines (' . implode( ', ', $over_500 ) . ')' );
$assert( count( file( $root . '/includes/demo/class-cf-connect-demo-fixtures.php' ) ) <= 320, 'DemoFixtures file <= 320 lines' );
$assert( count( file( $root . '/includes/demo/class-cf-connect-demo-cli.php' ) ) <= 320, 'DemoCli file <= 320 lines' );

echo "Cyberforums Connect Golden Template v0.16.2 unit tests: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
