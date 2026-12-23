<?php
/**
 * Test sections 8-10: WenPai L0 suite contracts (`Wenpai_Admin_Menu::register`,
 * `wenpai_plugin_display`, `wenpai_site_diagnostics`) and `uninstall.php`.
 */

if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
	wenpai_admin_ui_boot();
}

// -----------------------------------------------------------------------------
// 8. L0 Menu Registration: Standalone Settings Menu & WPCY Suite Grouping
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
$l0_settings = new Cyberforums_Connect_Settings();
$l0_settings->register_menu();

assert_true( class_exists( 'Wenpai_Admin_Menu', false ), 'Wenpai_Admin_Menu loaded via php/load.php' );
assert_true( Wenpai_Admin_Menu::owns_page( 'cyberforums-connect' ), 'Wenpai_Admin_Menu::register owns cyberforums-connect page' );
assert_same(
	'options-general.php',
	CF_Test_WP_Mock::$registered_menus['cyberforums-connect']['parent'],
	'Standalone mode mounts under Settings (options-general.php)'
);

// When WP-China-Yes suite grouping filter is active, menu groups under `wpcy`.
CF_Test_WP_Mock::reset();
add_filter(
	'wenpai_admin_ui_suite_parent_slug',
	function ( $parent, $slug ) {
		return 'cyberforums-connect' === $slug ? 'wpcy' : $parent;
	},
	10,
	2
);
$l0_settings->register_menu();
assert_same(
	'wpcy',
	CF_Test_WP_Mock::$registered_menus['cyberforums-connect']['parent'],
	'WPCY suite mode groups cyberforums-connect under wpcy top-level menu'
);

// -----------------------------------------------------------------------------
// 9. L0 White-Label (`wenpai_plugin_display`) & Redacted Diagnostics (`wenpai_site_diagnostics`)
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
$eco_settings = new Cyberforums_Connect_Settings();
$ecosystem    = new Cyberforums_Connect_Ecosystem( $eco_settings );
$ecosystem->init();

$default_meta = Cyberforums_Connect_Ecosystem::display_meta( $eco_settings );
assert_same( '赛博论坛连接', $default_meta['brand'], 'Default brand matches 赛博论坛连接' );
assert_same( false, $default_meta['whitelabel'], 'Default whitelabel is false' );
assert_same( true, $default_meta['show_promotions'], 'Promotions allowed when not white-labeled' );
assert_true( '' !== $default_meta['docs_url'], 'Default docs URL present when not white-labeled' );

// Suite-wide white-label via `wenpai_plugin_display` hides official links & promotions.
add_filter(
	'wenpai_plugin_display',
	function ( $display, $slug ) {
		if ( 'cyberforums-connect' !== $slug ) {
			return $display;
		}
		$display['brand']      = '客户社区中心';
		$display['hide_links'] = true;
		$display['whitelabel'] = true;
		return $display;
	},
	10,
	2
);
$wl_meta = Cyberforums_Connect_Ecosystem::display_meta( $eco_settings );
assert_same( '客户社区中心', $wl_meta['brand'], 'White-label overrides brand display name' );
assert_same( '', $wl_meta['docs_url'], 'White-label strips official cyberforums.com docs link' );
assert_same( '', $wl_meta['homepage_url'], 'White-label strips official homepage link' );
assert_same( '', $wl_meta['feedback_url'], 'White-label strips official feedback link when no custom URL set' );
assert_same( false, $wl_meta['show_promotions'], 'White-label hides uninstalled plugin promotions' );

$wl_feedback = new Cyberforums_Connect_Feedback( $eco_settings );
assert_same( '', $wl_feedback->build_feedback_url(), 'Suite-wide wenpai_plugin_display white-label hides frontend feedback link' );

// Custom client HTTPS feedback URL survives white-label stripping.
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'whitelabel_feedback_url' => 'https://support.client.com/tickets',
	)
);
$wl_custom = Cyberforums_Connect_Ecosystem::display_meta( $eco_settings );
assert_same( 'https://support.client.com/tickets', $wl_custom['feedback_url'], 'White-label preserves client custom HTTPS feedback URL' );

// `wenpai_site_diagnostics` keyed by `cyberforums-connect` with strict zero-PII redaction.
CF_Test_WP_Mock::reset();
$diag_settings = new Cyberforums_Connect_Settings();
$diag_eco      = new Cyberforums_Connect_Ecosystem( $diag_settings );
$diag_eco->init();

// Inject dirty option payload containing email, API key, query secret, and IPv4 to prove zero leakage.
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'forum_url'               => 'https://meta.cyberforums.com',
		'comments_enabled'        => true,
		'feed_enabled'            => true,
		'feedback_enabled'        => false,
		'feedback_label'          => 'user@example.com sk-1234567890abcdef 192.168.1.9',
		'whitelabel_feedback_url' => 'https://docs.example.com/guide?token=secret123&nonce=abc',
	)
);

$diag_entries = apply_filters( 'wenpai_site_diagnostics', array() );
assert_true( isset( $diag_entries['cyberforums-connect'] ), 'wenpai_site_diagnostics entry is keyed by cyberforums-connect' );
$cf_diag = $diag_entries['cyberforums-connect'];
assert_same( 'cyberforums-connect', $cf_diag['slug'], 'Diagnostics slug is cyberforums-connect' );
assert_same( CF_CONNECT_VERSION, $cf_diag['version'], 'Diagnostics reports current CF_CONNECT_VERSION' );
assert_true( false !== strpos( $cf_diag['summary'], 'meta.cyberforums.com' ), 'Diagnostics includes sanitized forum hostname' );
assert_true( false !== strpos( $cf_diag['summary'], '评论挂载' ), 'Diagnostics summarizes active modules' );
assert_true( false === strpos( $cf_diag['summary'], 'user@example.com' ), 'Diagnostics never leaks email addresses' );
assert_true( false === strpos( $cf_diag['summary'], 'sk-1234567890abcdef' ), 'Diagnostics never leaks API keys' );
assert_true( false === strpos( $cf_diag['summary'], 'secret123' ), 'Diagnostics never leaks query tokens' );
assert_true( false === strpos( $cf_diag['summary'], '192.168.1.9' ), 'Diagnostics never leaks IP addresses' );
assert_same( 0, count( CF_Test_WP_Mock::$http_calls ), 'wenpai_site_diagnostics performs 0 outbound HTTP calls' );

$alias_entries = apply_filters( 'wenpai_admin_ui_site_diagnostics', array() );
assert_true( isset( $alias_entries['cyberforums-connect'] ), 'wenpai_admin_ui_site_diagnostics alias also populated' );

// -----------------------------------------------------------------------------
// 10. Uninstall Handler (`uninstall.php`): Default Cache/Cron Cleanup vs Explicit Option Purge
// -----------------------------------------------------------------------------
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', 'cyberforums-connect/cyberforums-connect.php' );
}

class CF_Test_Mock_WPDB {
	public $options = 'wp_options';
	public $queries = array();

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function prepare( $query ) {
		$args = func_get_args();
		array_shift( $args );
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%s/', "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		}
		return $query;
	}

	public function query( $sql ) {
		$this->queries[] = $sql;
		foreach ( array_keys( CF_Test_WP_Mock::$transients ) as $t_key ) {
			if ( 0 === strpos( (string) $t_key, 'cf_connect_' ) ) {
				unset( CF_Test_WP_Mock::$transients[ $t_key ] );
			}
		}
		return 1;
	}
}

// Case A: Default uninstall (`delete_data_on_uninstall` = false) cleans cron & transients, preserves settings.
CF_Test_WP_Mock::reset();
$GLOBALS['wpdb'] = new CF_Test_Mock_WPDB();
update_option(
	'cf_connect_settings',
	array(
		'forum_url'                => 'https://meta.cyberforums.com',
		'delete_data_on_uninstall' => false,
	)
);
set_transient( 'cf_connect_update_metadata', array( 'version' => '1.1.1' ), 3600 );
set_transient( 'cf_connect_feed_abc123', array( 'ok' => true, 'items' => array() ), 600 );
set_transient( 'unrelated_plugin_cache', 'keep', 600 );

require dirname( __DIR__, 2 ) . '/uninstall.php';

assert_true( is_array( get_option( 'cf_connect_settings', null ) ), 'Default uninstall preserves cf_connect_settings option' );
assert_same( false, get_transient( 'cf_connect_update_metadata' ), 'Default uninstall removes cf_connect_update_metadata transient' );
assert_same( false, get_transient( 'cf_connect_feed_abc123' ), 'Default uninstall removes cf_connect_feed_* transients' );
assert_same( 'keep', get_transient( 'unrelated_plugin_cache' ), 'Uninstall does not touch other plugins transients' );
assert_true( in_array( 'cf_connect_refresh_feed', CF_Test_WP_Mock::$cleared_crons, true ), 'Uninstall clears plugin cron hooks' );

// Case B: Explicit opt-in (`delete_data_on_uninstall` = true) also removes `cf_connect_settings`.
CF_Test_WP_Mock::reset();
$GLOBALS['wpdb'] = new CF_Test_Mock_WPDB();
update_option(
	'cf_connect_settings',
	array(
		'forum_url'                => 'https://meta.cyberforums.com',
		'delete_data_on_uninstall' => true,
	)
);
set_transient( 'cf_connect_update_metadata', array( 'version' => '1.1.1' ), 3600 );

require dirname( __DIR__, 2 ) . '/uninstall.php';

assert_same( null, get_option( 'cf_connect_settings', null ), 'Opt-in delete_data_on_uninstall removes cf_connect_settings option' );
assert_same( false, get_transient( 'cf_connect_update_metadata' ), 'Opt-in uninstall removes transients' );


// --- D-54 Help tab, affiliated_plugins allowlist, wpcy_service_status, and readme Tested up to 7.2 ---
CF_Test_WP_Mock::reset();
$readme_src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' );
assert_true( false !== strpos( $readme_src, 'Tested up to: 7.2' ), 'readme.txt declares Tested up to: 7.2' );
assert_same( 'help', Cyberforums_Connect_Settings::normalize_tab( 'help' ), 'normalize_tab accepts help tab' );

$cf_settings_l0 = new Cyberforums_Connect_Settings();
$cf_eco_l0      = new Cyberforums_Connect_Ecosystem( $cf_settings_l0 );
$cf_eco_l0->init();

// wpcy_service_status reports ok when forum_url + module enabled and leaks zero secrets/API keys.
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'forum_url'        => 'https://meta.cyberforums.com',
		'comments_enabled' => true,
		'feed_enabled'     => true,
		'api_key'          => 'SECRET-CF-API-KEY-999',
	)
);
$svc_ok = apply_filters( 'wpcy_service_status', array(), array() );
assert_true(
	isset( $svc_ok['cyberforums-connect'] )
	&& 'ok' === $svc_ok['cyberforums-connect']['state']
	&& '' !== $svc_ok['cyberforums-connect']['action_url']
	&& false === strpos( (string) json_encode( $svc_ok ), 'SECRET-CF-API-KEY-999' ),
	'wpcy_service_status reports ok state with action_url and zero secrets'
);

// wpcy_service_status reports warn when all modules disabled.
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'forum_url'           => 'https://meta.cyberforums.com',
		'comments_enabled'    => false,
		'feed_enabled'        => false,
		'feedback_enabled'    => false,
		'oidc_bridge_enabled' => false,
	)
);
$svc_warn = apply_filters( 'wpcy_service_status', array(), array() );
assert_true( isset( $svc_warn['cyberforums-connect'] ) && 'warn' === $svc_warn['cyberforums-connect']['state'], 'wpcy_service_status reports warn state when all modules disabled' );

// D-54 help_page() + affiliated_plugins (wp-china-yes, wpavatar, wpmind) + white-label auto-hide.
if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
	wenpai_admin_ui_boot();
}
ob_start();
Cyberforums_Connect_Ecosystem::render_help_tab( $cf_settings_l0 );
$cf_help_html = (string) ob_get_clean();
assert_true( false !== strpos( $cf_help_html, 'wenpai-help-page' ) && false !== strpos( $cf_help_html, '连接环境诊断摘要' ), 'render_help_tab renders Wenpai_Admin_UI::help_page()' );
assert_true( false !== strpos( $cf_help_html, '文派叶子' ) && false !== strpos( $cf_help_html, '文派头像' ) && false !== strpos( $cf_help_html, '文派心思' ), 'render_help_tab renders affiliated_plugins allowlist (wp-china-yes, wpavatar, wpmind)' );
assert_true( false === strpos( $cf_help_html, 'SECRET-CF-API-KEY-999' ), 'help_page leaks zero API keys' );

update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'forum_url'  => 'https://meta.cyberforums.com',
		'whitelabel' => true,
	)
);
ob_start();
Cyberforums_Connect_Ecosystem::render_help_tab( $cf_settings_l0 );
$cf_wl_help = (string) ob_get_clean();
assert_true( false === strpos( $cf_wl_help, 'meta.cyberforums.com' ) && false === strpos( $cf_wl_help, 'wpcy.com' ), 'render_help_tab auto-hides official links under white-label' );


// -----------------------------------------------------------------------------
// Wave-7 S2 Native unlock_gate() & Server-Side wp-china-yes Guard
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
	wenpai_admin_ui_boot();
}
$cf_s2 = new Cyberforums_Connect_Settings();
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'forum_url'               => 'https://meta.cyberforums.com',
		'comments_enabled'        => true,
		'feed_enabled'            => true,
		'feedback_enabled'        => true,
		'oidc_bridge_enabled'     => false,
		'whitelabel'              => false,
		'whitelabel_feedback_url' => '',
		'deerlogin_sso_url'       => 'https://sso.deerlogin.com',
	)
);

// 1. Locked state: wp-china-yes inactive renders locked unlock_gate + disabled controls.
add_filter( 'wenpai_is_wp_china_yes_active', static function () { return false; } );
$_GET = array( 'page' => Cyberforums_Connect_Settings::PAGE_SLUG, 'tab' => 'feedback' );
ob_start();
$cf_s2->render_page( false );
$cf_fb_locked = (string) ob_get_clean();
assert_true(
	false !== strpos( $cf_fb_locked, 'data-wenpai-unlock-gate="wp-china-yes"' ) && false !== strpos( $cf_fb_locked, 'data-wenpai-unlock-state="locked"' ),
	'S2 locked feedback tab renders native wp-china-yes unlock_gate'
);
assert_true( 1 === preg_match( '/id="cf_connect_whitelabel"[^>]*disabled/', $cf_fb_locked ), 'S2 locked feedback tab disables whitelabel switch' );
assert_true( 1 === preg_match( '/id="cf_connect_whitelabel_feedback_url"[^>]*disabled/', $cf_fb_locked ), 'S2 locked feedback tab disables whitelabel_feedback_url input' );
assert_true( 1 === preg_match( '/id="cf_connect_deerlogin_sso_url"[^>]*disabled/', $cf_fb_locked ), 'S2 locked feedback tab disables deerlogin_sso_url input' );

$_GET = array( 'page' => Cyberforums_Connect_Settings::PAGE_SLUG, 'tab' => 'general' );
ob_start();
$cf_s2->render_page( false );
$cf_gen_locked = (string) ob_get_clean();
assert_true( 1 === preg_match( '/id="cf_connect_oidc_bridge_enabled"[^>]*disabled/', $cf_gen_locked ), 'S2 locked general tab disables oidc_bridge_enabled switch' );

// 2. Server-side bypass guard: forged POST rejected & stored values preserved; free options remain writable.
$forged_fb = $cf_s2->sanitize(
	array(
		'_active_tab'             => 'feedback',
		'feedback_label'          => '社区讨论',
		'whitelabel'              => '1',
		'whitelabel_feedback_url' => 'https://agency.example.com/feedback',
		'deerlogin_sso_url'       => 'https://sso.agency.example.com',
	)
);
assert_same( '社区讨论', $forged_fb['feedback_label'], 'S2 locked: free feedback_label stays writable' );
assert_same( false, $forged_fb['whitelabel'], 'S2 locked: forged whitelabel=1 rejected' );
assert_same( '', $forged_fb['whitelabel_feedback_url'], 'S2 locked: forged whitelabel_feedback_url rejected' );
assert_same( 'https://sso.deerlogin.com', $forged_fb['deerlogin_sso_url'], 'S2 locked: forged deerlogin_sso_url rejected' );

$forged_gen = $cf_s2->sanitize(
	array(
		'_active_tab'         => 'general',
		'forum_url'           => 'https://meta.cyberforums.com',
		'comments_enabled'    => '1',
		'oidc_bridge_enabled' => '1',
	)
);
assert_same( false, $forged_gen['oidc_bridge_enabled'], 'S2 locked: forged oidc_bridge_enabled=1 rejected' );

// 3. Unlocked state: active filter unlocks gate, enables inputs, and allows saving gated options.
CF_Test_WP_Mock::$filters['wenpai_is_wp_china_yes_active'] = array();
add_filter( 'wenpai_is_wp_china_yes_active', static function () { return true; } );
$_GET = array( 'page' => Cyberforums_Connect_Settings::PAGE_SLUG, 'tab' => 'feedback' );
ob_start();
$cf_s2->render_page( false );
$cf_fb_unlocked = (string) ob_get_clean();
assert_true(
	false !== strpos( $cf_fb_unlocked, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $cf_fb_unlocked, '已联动' ),
	'S2 unlocked feedback tab renders unlocked state and 已联动 pill'
);
assert_true( 0 === preg_match( '/id="cf_connect_whitelabel"[^>]*disabled/', $cf_fb_unlocked ), 'S2 unlocked feedback tab enables whitelabel switch' );
assert_true( 0 === preg_match( '/id="cf_connect_deerlogin_sso_url"[^>]*disabled/', $cf_fb_unlocked ), 'S2 unlocked feedback tab enables deerlogin_sso_url input' );

$unlocked_fb = $cf_s2->sanitize(
	array(
		'_active_tab'             => 'feedback',
		'whitelabel'              => '1',
		'whitelabel_feedback_url' => 'https://agency.example.com/feedback',
		'deerlogin_sso_url'       => 'https://sso.agency.example.com',
	)
);
assert_same( true, $unlocked_fb['whitelabel'], 'S2 unlocked: whitelabel saves cleanly' );
assert_same( 'https://agency.example.com/feedback', $unlocked_fb['whitelabel_feedback_url'], 'S2 unlocked: whitelabel_feedback_url saves cleanly' );
assert_same( 'https://sso.agency.example.com', $unlocked_fb['deerlogin_sso_url'], 'S2 unlocked: deerlogin_sso_url saves cleanly' );

$unlocked_gen = $cf_s2->sanitize(
	array(
		'_active_tab'         => 'general',
		'forum_url'           => 'https://meta.cyberforums.com',
		'oidc_bridge_enabled' => '1',
	)
);
assert_same( true, $unlocked_gen['oidc_bridge_enabled'], 'S2 unlocked: oidc_bridge_enabled saves cleanly' );

// 4. White-label hides wpcy.com and wenpai.org links in unlock_gate.
CF_Test_WP_Mock::$filters['wenpai_is_wp_china_yes_active'] = array();
add_filter( 'wenpai_is_wp_china_yes_active', static function () { return false; } );
add_filter(
	'wenpai_plugin_display',
	static function ( $display, $slug ) {
		if ( 'cyberforums-connect' === $slug ) {
			$display['whitelabel'] = true;
			$display['hide_links'] = true;
		}
		return $display;
	},
	10,
	2
);
$_GET = array( 'page' => Cyberforums_Connect_Settings::PAGE_SLUG, 'tab' => 'feedback' );
ob_start();
$cf_s2->render_page( false );
$cf_fb_wl = (string) ob_get_clean();
assert_true(
	false === strpos( $cf_fb_wl, 'wpcy.com' ) && false === strpos( $cf_fb_wl, 'wenpai.org' ),
	'S2 white-label feedback tab hides wpcy.com and wenpai.org links'
);
CF_Test_WP_Mock::reset();
