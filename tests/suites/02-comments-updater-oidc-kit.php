<?php
/**
 * Test sections 4-7: comments, updater, OIDC/blocks, Tier-A kit.
 */

// -----------------------------------------------------------------------------
// 4. Comments Module: Conflict Guard & Mounting Modes
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'comments_enabled'      => true,
		'comments_mode'         => 'product_comments',
		'comments_post_types'   => array( 'post' ),
		'comments_category_map' => "wpsss=15\nwindfonts=5",
	)
);
CF_Test_WP_Mock::$current_post = (object) array(
	'ID'         => 42,
	'post_type'  => 'post',
	'post_name'  => 'wpsss',
	'post_title' => '文派智储使用指南',
);

$settings = new Cyberforums_Connect_Settings();
$comments = new Cyberforums_Connect_Comments( $settings );

$mounted = $comments->append_comments_container( '<p>正文</p>' );
assert_true( false !== strpos( $mounted, 'data-cf-mode="product_comments"' ), 'Product comments container mounted' );
assert_true( false !== strpos( $mounted, 'data-cf-category-id="15"' ), 'Mapped category ID resolved from post slug' );
assert_true( false === strpos( $mounted, 'data-cf-service=' ), 'Comments container must not expose data-cf-service DOM attribute' );
assert_true( false === strpos( $mounted, 'data-cf-forum=' ), 'Comments container must not expose data-cf-forum DOM attribute' );
assert_true( false === strpos( $mounted, 'style=' ), 'Comments container has zero inline styles' );
assert_same( 1, count( CF_Test_WP_Mock::$inline_scripts ), 'Product comments mode injects inline config script' );
assert_same( 'cf-connect-comments', CF_Test_WP_Mock::$inline_scripts[0]['handle'], 'Inline config targets cf-connect-comments handle' );
assert_same( 'before', CF_Test_WP_Mock::$inline_scripts[0]['position'], 'Inline config runs before comments loader' );
$pc_json = rtrim( substr( CF_Test_WP_Mock::$inline_scripts[0]['data'], strlen( 'window.cfConnectCommentsConfig = ' ) ), ';' );
$pc_cfg  = json_decode( $pc_json, true );
assert_same( 'product_comments', $pc_cfg['mode'], 'Inline config mode is product_comments' );
assert_same( 'https://comments.cyberforums.com', $pc_cfg['serviceUrl'], 'Inline config passes validated serviceUrl' );
assert_true( ! empty( $pc_cfg['containerId'] ) && false !== strpos( $mounted, 'id="' . $pc_cfg['containerId'] . '"' ), 'Section id matches server-issued containerId' );

// Trigger conflict guard via filter.
add_filter(
	'cf_connect_comments_conflict',
	function () {
		return true;
	}
);
$skipped = $comments->append_comments_container( '<p>正文</p>' );
assert_same( '<p>正文</p>', $skipped, 'Conflict guard prevents duplicate comments mounting' );

// Test discourse_embed mode without conflict.
CF_Test_WP_Mock::$filters        = array();
CF_Test_WP_Mock::$inline_scripts = array();
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'comments_enabled'      => true,
		'comments_mode'         => 'discourse_embed',
		'comments_post_types'   => array( 'post' ),
		'comments_category_map' => '{"wpsss":15}',
	)
);
$embedded = $comments->append_comments_container( '<p>正文</p>' );
assert_true( false !== strpos( $embedded, 'data-cf-mode="discourse_embed"' ), 'Discourse embed mode container rendered' );
assert_true( false !== strpos( $embedded, 'id="discourse-comments"' ), 'Discourse embed mount element present' );
assert_true( false === strpos( $embedded, 'data-cf-forum=' ), 'Discourse embed section must not expose data-cf-forum DOM attribute' );
assert_same( 1, count( CF_Test_WP_Mock::$inline_scripts ), 'Discourse embed mode injects inline config script' );

// -----------------------------------------------------------------------------
// 5. Updater: Package Host Allowlist, Version Check & Graceful Degradation
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();

assert_true(
	Cyberforums_Connect_Updater::is_allowed_package_url( 'https://downloads.feicode.com/Cyberforums/cyberforums-connect/v1.1.0/cyberforums-connect-v1.1.0.zip' ),
	'Allowlist accepts downloads.feicode.com HTTPS'
);
assert_true(
	Cyberforums_Connect_Updater::is_allowed_package_url( 'https://updates.wenpai.net/packages/cyberforums-connect-1.1.0.zip' ),
	'Allowlist accepts updates.wenpai.net HTTPS'
);
assert_true(
	! Cyberforums_Connect_Updater::is_allowed_package_url( 'http://downloads.feicode.com/pkg.zip' ),
	'Allowlist rejects HTTP package URL'
);
assert_true(
	! Cyberforums_Connect_Updater::is_allowed_package_url( 'https://evil.example.com/pkg.zip' ),
	'Allowlist rejects untrusted domain'
);
assert_true(
	! Cyberforums_Connect_Updater::is_allowed_package_url( 'https://downloads.feicode.com.evil.com/pkg.zip' ),
	'Allowlist rejects subdomain spoofing'
);
assert_true(
	! Cyberforums_Connect_Updater::is_allowed_package_url( 'https://user:pass@downloads.feicode.com/pkg.zip' ),
	'Allowlist rejects embedded credentials'
);

$updater = new Cyberforums_Connect_Updater( dirname( __DIR__, 2 ) . '/cyberforums-connect.php', '1.0.0' );

// Hijacked package URL in remote JSON must be ignored.
CF_Test_WP_Mock::$http_queue[] = array(
	'code' => 200,
	'body' => json_encode(
		array(
			'version' => '1.2.0',
			'package' => 'https://attacker.example.com/malware.zip',
		)
	),
);
$bad_update = $updater->check_update( false, array(), 'cyberforums-connect/cyberforums-connect.php' );
assert_same( false, $bad_update, 'Updater rejects hijacked package URL' );
assert_same( true, CF_Test_WP_Mock::$http_calls[0]['safe'], 'Updater must use wp_safe_remote_get for SSRF protection' );
assert_same( 0, CF_Test_WP_Mock::$http_calls[0]['args']['redirection'], 'Updater must disable HTTP redirects (redirection => 0)' );
assert_same( 5, CF_Test_WP_Mock::$http_calls[0]['args']['timeout'], 'Updater enforces 5s short timeout' );
assert_same( 900, CF_Test_WP_Mock::$transient_ttls[ Cyberforums_Connect_Updater::TRANSIENT_KEY ], 'Updater caches negative failures for 15 minutes (900s)' );

// Negative cache hit: immediate second check makes zero additional HTTP calls.
$calls_before_neg_hit = count( CF_Test_WP_Mock::$http_calls );
$neg_cached_update    = $updater->check_update( false, array(), 'cyberforums-connect/cyberforums-connect.php' );
assert_same( false, $neg_cached_update, 'Negative cache hit returns false cleanly' );
assert_same( $calls_before_neg_hit, count( CF_Test_WP_Mock::$http_calls ), 'Negative cache suppresses duplicate outbound HTTP requests' );

// Valid update response.
delete_transient( Cyberforums_Connect_Updater::TRANSIENT_KEY );
CF_Test_WP_Mock::$http_queue[] = array(
	'code' => 200,
	'body' => json_encode(
		array(
			'version'      => '1.2.0',
			'url'          => 'https://meta.cyberforums.com/c/cyberforums/14',
			'package'      => 'https://downloads.feicode.com/Cyberforums/cyberforums-connect/v1.2.0/cyberforums-connect-v1.2.0.zip',
			'tested'       => '6.7',
			'requires_php' => '7.4',
		)
	),
);
$good_update = $updater->check_update( false, array(), 'cyberforums-connect/cyberforums-connect.php' );
assert_true( is_array( $good_update ) && '1.2.0' === $good_update['version'], 'Updater returns valid newer release' );
$last_call = end( CF_Test_WP_Mock::$http_calls );
assert_same( 'wp_safe_remote_get', $last_call['fn'], 'Updater must use wp_safe_remote_get' );
assert_same( 0, $last_call['args']['redirection'], 'Updater must disable redirects (redirection => 0)' );

$plugin_info = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'cyberforums-connect' ) );
assert_true( is_object( $plugin_info ) && '1.2.0' === $plugin_info->version, 'plugins_api returns metadata from cache' );

// Cloud Bridge `/api/v1/plugins/{slug}/info` format (`download_link` + `sections`).
delete_transient( Cyberforums_Connect_Updater::TRANSIENT_KEY );
CF_Test_WP_Mock::$http_queue[] = array(
	'code' => 200,
	'body' => json_encode(
		array(
			'name'          => 'Cyberforums Connect',
			'slug'          => 'cyberforums-connect',
			'version'       => '1.3.0',
			'homepage'      => 'https://meta.cyberforums.com/',
			'download_link' => 'https://downloads.feicode.com/Cyberforums/cyberforums-connect/v1.2.0/cyberforums-connect-v1.2.0.zip',
			'tested'        => '6.7',
			'requires_php'  => '7.4',
			'sections'      => array(
				'description' => '<p>Bridge info payload</p>',
			),
		)
	),
);
$bridge_update = $updater->check_update( false, array(), 'cyberforums-connect/cyberforums-connect.php' );
assert_true( is_array( $bridge_update ) && '1.3.0' === $bridge_update['version'], 'Updater supports Cloud Bridge download_link metadata schema' );

// Zero synchronous HTTP during admin_init (All-in-One 19-plugin regression bed bug guard).
CF_Test_WP_Mock::reset();
$admin_updater  = new Cyberforums_Connect_Updater( dirname( __DIR__, 2 ) . '/cyberforums-connect.php', '1.0.0' );
$admin_settings = new Cyberforums_Connect_Settings();
$admin_settings->init();
$admin_updater->init();
assert_true( empty( CF_Test_WP_Mock::$actions['admin_init'] ) || 1 === count( CF_Test_WP_Mock::$actions['admin_init'] ), 'Updater never hooks admin_init directly' );

// Simulate WordPress core `_maybe_update_plugins()` firing update_plugins_updates.wenpai.net synchronously inside `admin_init`.
add_action(
	'admin_init',
	function () {
		apply_filters(
			'update_plugins_updates.wenpai.net',
			false,
			array( 'Version' => '1.0.0' ),
			'cyberforums-connect/cyberforums-connect.php',
			array()
		);
	}
);
CF_Test_WP_Mock::$http_queue[] = array(
	'code' => 200,
	'body' => json_encode(
		array(
			'version' => '1.9.0',
			'package' => 'https://downloads.feicode.com/Cyberforums/cyberforums-connect/v1.2.0/cyberforums-connect-v1.2.0.zip',
		)
	),
);
do_action( 'admin_init' );
assert_same( 0, count( CF_Test_WP_Mock::$http_calls ), 'admin_init triggers 0 synchronous outbound HTTP requests even under _maybe_update_plugins' );

// `wenpai_updater_override` takeover yield (both pre-init and dynamic post-init).
CF_Test_WP_Mock::reset();
add_filter(
	'wenpai_updater_override',
	function ( $override, $slug ) {
		return 'cyberforums-connect' === $slug ? true : $override;
	},
	10,
	2
);
$overridden_updater = new Cyberforums_Connect_Updater( dirname( __DIR__, 2 ) . '/cyberforums-connect.php', '1.0.0' );
$overridden_updater->init();
assert_same( false, $overridden_updater->is_registered(), 'wenpai_updater_override prevents duplicate hook registration' );
assert_same( false, $overridden_updater->check_update( false, array(), 'cyberforums-connect/cyberforums-connect.php' ), 'wenpai_updater_override yields check_update with 0 HTTP' );
assert_same( 0, count( CF_Test_WP_Mock::$http_calls ), 'wenpai_updater_override makes 0 HTTP requests' );

// Upstream already-populated `$update` object/array yields with 0 HTTP calls.
CF_Test_WP_Mock::reset();
$yield_updater = new Cyberforums_Connect_Updater( dirname( __DIR__, 2 ) . '/cyberforums-connect.php', '1.0.0' );
$existing_obj  = (object) array( 'version' => '1.4.0' );
assert_same( $existing_obj, $yield_updater->check_update( $existing_obj, array(), 'cyberforums-connect/cyberforums-connect.php' ), 'Updater yields when upstream already populated update payload' );
assert_same( 0, count( CF_Test_WP_Mock::$http_calls ), 'Upstream payload yield performs 0 HTTP requests' );

// -----------------------------------------------------------------------------
// 6. OIDC Bridge Helpers & Gutenberg Block Registration
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
$settings = new Cyberforums_Connect_Settings();
$oidc     = new Cyberforums_Connect_OIDC( $settings );

assert_same( '', $oidc->login_url( 'https://site.example.com/account' ), 'OIDC login_url returns empty when disabled' );
assert_same( '', $oidc->profile_url( 'feibisi' ), 'OIDC profile_url returns empty when disabled' );

update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'oidc_bridge_enabled' => true,
		'deerlogin_sso_url'   => 'https://sso.deerlogin.com',
		'forum_url'           => 'https://meta.cyberforums.com',
	)
);

assert_same(
	'https://sso.deerlogin.com/oauth2/authorize?redirect_uri=https%3A%2F%2Fsite.example.com%2Faccount',
	$oidc->login_url( 'https://site.example.com/account' ),
	'OIDC login_url builds authorize URL with safe redirect'
);
assert_same(
	'https://sso.deerlogin.com/oauth2/authorize',
	$oidc->login_url( 'http://localhost/evil' ),
	'OIDC login_url strips unsafe localhost redirect'
);
assert_same(
	'https://meta.cyberforums.com/u/feibisi',
	$oidc->profile_url( 'feibisi' ),
	'OIDC profile_url builds valid Discourse user URL'
);
assert_same(
	'',
	$oidc->profile_url( '../admin' ),
	'OIDC profile_url rejects path traversal username'
);

// Shortcode & block registration check.
$feed   = new Cyberforums_Connect_Feed( $settings );
$blocks = new Cyberforums_Connect_Blocks( $settings, $feed );
$feed->init();
$blocks->register_blocks();
$feedback = new Cyberforums_Connect_Feedback( $settings );
$feedback->init();

assert_true( isset( CF_Test_WP_Mock::$shortcodes['cyberforums_feed'] ), 'cyberforums_feed shortcode registered' );
assert_true( isset( CF_Test_WP_Mock::$shortcodes['cyberforums_embed'] ), 'cyberforums_embed shortcode registered' );
assert_true( isset( CF_Test_WP_Mock::$shortcodes['cyberforums_feedback'] ), 'cyberforums_feedback shortcode registered' );
assert_true( isset( CF_Test_WP_Mock::$blocks['cyberforums/feed'] ), 'cyberforums/feed Gutenberg block registered' );

// 7. Tier-A Kit v0.15.0 & Tab-scoped partial save preservation
CF_Test_WP_Mock::reset();
$kit_ver = trim( (string) file_get_contents( dirname( __DIR__, 2 ) . '/lib/wenpai-admin-ui/VERSION' ) );
assert_true( version_compare( $kit_ver, '0.16.0', '>=' ), 'Vendored wenpai-admin-ui is >= 0.16.0' );
CF_Test_WP_Mock::$options[ Cyberforums_Connect_Settings::OPTION_KEY ] = array(
	'forum_url'             => 'https://meta.cyberforums.com',
	'comments_enabled'      => true,
	'feed_enabled'          => true,
	'feedback_enabled'      => true,
	'comments_mode'         => 'discourse_embed',
	'feed_default_category' => 'windfonts',
	'feed_cache_ttl'        => 900,
	'feedback_category_id'  => 15,
	'feedback_tags'         => 'wpslug,bug',
	'whitelabel'            => true,
);
$settings_tab = new Cyberforums_Connect_Settings();
$saved_general = $settings_tab->sanitize(
	array(
		'_active_tab'      => 'general',
		'forum_url'        => 'https://meta.cyberforums.com',
		'comments_enabled' => '1',
		'feed_enabled'     => '1',
		'feedback_enabled' => '1',
	)
);
assert_same( 'discourse_embed', $saved_general['comments_mode'], 'Saving general tab preserves content tab comments_mode' );
assert_same( 'windfonts', $saved_general['feed_default_category'], 'Saving general tab preserves content tab feed_default_category' );
assert_same( 900, $saved_general['feed_cache_ttl'], 'Saving general tab preserves content tab feed_cache_ttl' );
assert_same( 15, $saved_general['feedback_category_id'], 'Saving general tab preserves feedback tab category_id' );
assert_same( true, $saved_general['whitelabel'], 'Saving general tab preserves feedback tab whitelabel' );

