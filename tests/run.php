<?php
/**
 * Standalone zero-dependency PHP unit test suite for Cyberforums Connect.
 *
 * Usage: php tests/run.php
 *
 * @package CyberforumsConnect
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

/**
 * Minimal WordPress mock runtime state.
 */
final class CF_Test_WP_Mock {
	public static $options          = array();
	public static $transients       = array();
	public static $filters          = array();
	public static $actions          = array();
	public static $shortcodes       = array();
	public static $blocks           = array();
	public static $enqueued_styles  = array();
	public static $enqueued_scripts = array();
	public static $http_queue       = array();
	public static $http_calls       = array();
	public static $current_post     = null;
	public static $is_singular      = true;
	public static $in_the_loop      = true;
	public static $is_main_query    = true;
	public static $post_terms       = array();

	public static function reset() {
		self::$options          = array();
		self::$transients       = array();
		self::$filters          = array();
		self::$actions          = array();
		self::$shortcodes       = array();
		self::$blocks           = array();
		self::$enqueued_styles  = array();
		self::$enqueued_scripts = array();
		self::$http_queue       = array();
		self::$http_calls       = array();
		self::$current_post     = null;
		self::$is_singular      = true;
		self::$in_the_loop      = true;
		self::$is_main_query    = true;
		self::$post_terms       = array();
	}
}

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://example.org/wp-content/plugins/cyberforums-connect/';
}

function plugin_basename( $file ) {
	return 'cyberforums-connect/cyberforums-connect.php';
}

function admin_url( $path = '' ) {
	return 'https://example.org/wp-admin/' . ltrim( (string) $path, '/' );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function get_option( $key, $default = false ) {
	return array_key_exists( $key, CF_Test_WP_Mock::$options ) ? CF_Test_WP_Mock::$options[ $key ] : $default;
}

function update_option( $key, $value ) {
	CF_Test_WP_Mock::$options[ $key ] = $value;
	return true;
}

function get_transient( $key ) {
	return array_key_exists( $key, CF_Test_WP_Mock::$transients ) ? CF_Test_WP_Mock::$transients[ $key ] : false;
}

function set_transient( $key, $value, $ttl = 0 ) {
	CF_Test_WP_Mock::$transients[ $key ] = $value;
	return true;
}

function delete_transient( $key ) {
	unset( CF_Test_WP_Mock::$transients[ $key ] );
	return true;
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	CF_Test_WP_Mock::$filters[ $tag ][ $priority ][] = $callback;
	return true;
}

function apply_filters( $tag, $value ) {
	$args = func_get_args();
	array_shift( $args );
	if ( empty( CF_Test_WP_Mock::$filters[ $tag ] ) ) {
		return $value;
	}
	ksort( CF_Test_WP_Mock::$filters[ $tag ] );
	foreach ( CF_Test_WP_Mock::$filters[ $tag ] as $callbacks ) {
		foreach ( $callbacks as $cb ) {
			$args[0] = $value;
			$value   = call_user_func_array( $cb, $args );
		}
	}
	return $value;
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	CF_Test_WP_Mock::$actions[ $tag ][ $priority ][] = $callback;
	return true;
}

function add_shortcode( $tag, $callback ) {
	CF_Test_WP_Mock::$shortcodes[ $tag ] = $callback;
}

function register_block_type( $name, $args = array() ) {
	CF_Test_WP_Mock::$blocks[ $name ] = $args;
	return true;
}

function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {
	return true;
}

function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	return true;
}

function wp_enqueue_style( $handle ) {
	CF_Test_WP_Mock::$enqueued_styles[] = $handle;
}

function wp_enqueue_script( $handle ) {
	CF_Test_WP_Mock::$enqueued_scripts[] = $handle;
}

function register_setting( $group, $name, $args = array() ) {
	return true;
}

function add_options_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	return true;
}

function current_user_can( $cap ) {
	return true;
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $str ) {
	$str = wp_strip_all_tags( (string) $str );
	return trim( preg_replace( '/[\r\n\t]+/', ' ', $str ) );
}

function wp_strip_all_tags( $text ) {
	return strip_tags( (string) $text );
}

function wp_kses_post( $text ) {
	return strip_tags( (string) $text, '<p><br><ul><ol><li><strong><em><code><a>' );
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		return '';
	}
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
}

function esc_url_raw( $url ) {
	$url = trim( (string) $url );
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		return '';
	}
	return $url;
}

function is_singular() {
	return CF_Test_WP_Mock::$is_singular;
}

function in_the_loop() {
	return CF_Test_WP_Mock::$in_the_loop;
}

function is_main_query() {
	return CF_Test_WP_Mock::$is_main_query;
}

function get_post() {
	return CF_Test_WP_Mock::$current_post;
}

function get_the_ID() {
	return is_object( CF_Test_WP_Mock::$current_post ) ? (int) CF_Test_WP_Mock::$current_post->ID : 0;
}

function get_permalink( $post_id = 0 ) {
	return 'https://site.example.com/posts/' . (int) $post_id;
}

function wp_get_post_terms( $post_id, $taxonomies = array() ) {
	return isset( CF_Test_WP_Mock::$post_terms[ $post_id ] ) ? CF_Test_WP_Mock::$post_terms[ $post_id ] : array();
}

function wp_remote_get( $url, $args = array() ) {
	CF_Test_WP_Mock::$http_calls[] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( ! empty( CF_Test_WP_Mock::$http_queue ) ) {
		return array_shift( CF_Test_WP_Mock::$http_queue );
	}
	return new WP_Error( 'http_empty', 'No mocked response queued' );
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) && isset( $response['code'] ) ? (int) $response['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) && isset( $response['body'] ) ? (string) $response['body'] : '';
}

require_once dirname( __DIR__ ) . '/cyberforums-connect.php';

// Test runner helpers.
$passed = 0;
$failed = 0;

function assert_true( $cond, $msg ) {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
	} else {
		$failed++;
		fwrite( STDERR, "FAIL: {$msg}\n" );
	}
}

function assert_same( $expected, $actual, $msg ) {
	global $passed, $failed;
	if ( $expected === $actual ) {
		$passed++;
	} else {
		$failed++;
		fwrite(
			STDERR,
			"FAIL: {$msg}\n  Expected: " . var_export( $expected, true ) . "\n  Actual:   " . var_export( $actual, true ) . "\n"
		);
	}
}

// -----------------------------------------------------------------------------
// 1. SSRF URL Validation & Settings Sanitization
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();

assert_same(
	'https://meta.cyberforums.com',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://meta.cyberforums.com/' ),
	'Valid public HTTPS URL should normalize trailing slash'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'http://meta.cyberforums.com' ),
	'HTTP URL must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://localhost/api' ),
	'localhost must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://127.0.0.1/latest.json' ),
	'Loopback IPv4 must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://10.0.0.5/latest.json' ),
	'Private 10.x IPv4 must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://172.16.1.10/latest.json' ),
	'Private 172.16.x IPv4 must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://192.168.1.2/latest.json' ),
	'Private 192.168.x IPv4 must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://169.254.169.254/latest/meta-data/' ),
	'Link-local metadata IP must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://[::1]/latest.json' ),
	'IPv6 loopback must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://user:pass@meta.cyberforums.com' ),
	'URL with embedded credentials must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://internal-service/api' ),
	'Single-label internal host must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://nas.local/api' ),
	'.local hostname must be rejected'
);

$settings = new Cyberforums_Connect_Settings();
$clean    = $settings->sanitize(
	array(
		'forum_url'               => 'http://127.0.0.1:3000',
		'comments_enabled'        => '1',
		'feed_enabled'            => '1',
		'feedback_enabled'        => '1',
		'oidc_bridge_enabled'     => '',
		'comments_mode'           => 'invalid_mode',
		'feed_cache_ttl'          => 15,
		'feedback_category_id'    => 15,
		'feedback_tags'           => 'Bug, Feature-Request, <script>',
		'whitelabel'              => '1',
		'whitelabel_feedback_url' => 'http://localhost/bad',
	)
);

assert_same( 'https://meta.cyberforums.com', $clean['forum_url'], 'Invalid forum_url falls back to default' );
assert_same( 'product_comments', $clean['comments_mode'], 'Invalid comments_mode falls back to product_comments' );
assert_same( 60, $clean['feed_cache_ttl'], 'feed_cache_ttl lower bound clamped to 60' );
assert_same( 'bug,feature-request,script', $clean['feedback_tags'], 'feedback_tags sanitized cleanly' );
assert_same( '', $clean['whitelabel_feedback_url'], 'Invalid whitelabel_feedback_url cleared' );

$clean_max = $settings->sanitize( array( 'feed_cache_ttl' => 999999 ) );
assert_same( 86400, $clean_max['feed_cache_ttl'], 'feed_cache_ttl upper bound clamped to 86400' );

$parsed_lines = Cyberforums_Connect_Settings::parse_category_map( "# comment\nwordpress=15\nwpsss = 2\ninvalid\n" );
assert_same( array( 'wordpress' => 15, 'wpsss' => 2 ), $parsed_lines, 'Line category map parses cleanly' );

$parsed_json = Cyberforums_Connect_Settings::parse_category_map( '{"windfonts": 5, "bisheng": 17}' );
assert_same( array( 'windfonts' => 5, 'bisheng' => 17 ), $parsed_json, 'JSON category map parses cleanly' );

// -----------------------------------------------------------------------------
// 2. Feed Module: Parsing, Private Filtering, Caching, Degradation, XSS
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
$settings = new Cyberforums_Connect_Settings();
$feed     = new Cyberforums_Connect_Feed( $settings );

CF_Test_WP_Mock::$http_queue[] = array(
	'code' => 200,
	'body' => json_encode(
		array(
			'topic_list' => array(
				'topics' => array(
					array(
						'id'          => 101,
						'title'       => '公开主题 <script>alert(1)</script>',
						'slug'        => 'public-topic',
						'visible'     => true,
						'unlisted'    => false,
						'archived'    => false,
						'archetype'   => 'regular',
						'category_id' => 15,
						'posts_count' => 5,
						'views'       => 120,
						'vote_count'  => 9,
						'tags'        => array( 'wordpress', '<b>xss</b>' ),
					),
					array(
						'id'          => 102,
						'title'       => '私有管理板块不应泄露',
						'slug'        => 'private-manager',
						'visible'     => true,
						'category_id' => 3,
					),
					array(
						'id'          => 103,
						'title'       => '隐藏帖不应泄露',
						'slug'        => 'hidden-topic',
						'visible'     => false,
						'category_id' => 15,
					),
					array(
						'id'          => 104,
						'title'       => '标记 ai-noindex 不应泄露',
						'slug'        => 'noindex-topic',
						'visible'     => true,
						'category_id' => 15,
						'tags'        => array( 'ai-noindex' ),
					),
					array(
						'id'          => 105,
						'title'       => '私信不应泄露',
						'slug'        => 'pm-topic',
						'visible'     => true,
						'archetype'   => 'private_message',
						'category_id' => 15,
					),
				),
			),
		)
	),
);

$html_first  = $feed->render_feed( array( 'category' => 'wordpress', 'limit' => 6, 'order' => 'votes', 'title' => '热门讨论' ) );
$html_second = $feed->render_feed( array( 'category' => 'wordpress', 'limit' => 6, 'order' => 'votes', 'title' => '热门讨论' ) );

assert_same( 1, count( CF_Test_WP_Mock::$http_calls ), 'Second feed render must hit Transient cache' );
assert_same( 'https://meta.cyberforums.com/c/wordpress.json?order=votes', CF_Test_WP_Mock::$http_calls[0]['url'], 'Feed endpoint URL built correctly' );
assert_true( false !== strpos( $html_first, '&lt;script&gt;alert(1)&lt;/script&gt;' ), 'XSS in topic title must be escaped' );
assert_true( false === strpos( $html_first, '<script>alert(1)</script>' ), 'Raw script tag must never appear' );
assert_true( false === strpos( $html_first, '私有管理板块不应泄露' ), 'Private category #3 must be filtered out' );
assert_true( false === strpos( $html_first, '隐藏帖不应泄露' ), 'Non-visible topic must be filtered out' );
assert_true( false === strpos( $html_first, 'ai-noindex' ), 'ai-noindex topic must be filtered out' );
assert_true( false === strpos( $html_first, '私信不应泄露' ), 'Private message archetype must be filtered out' );
assert_true( false === strpos( $html_first, 'style=' ), 'Feed HTML must not contain inline style' );
assert_same( $html_first, $html_second, 'Cached feed render matches first render' );

// Graceful degradation on remote failure.
CF_Test_WP_Mock::$http_queue[] = new WP_Error( 'timeout', 'Operation timed out' );
$fallback_html                 = $feed->render_feed( array( 'tag' => 'bug', 'limit' => 3 ) );
assert_true( false !== strpos( $fallback_html, 'cf-connect-feed-fallback' ), 'Remote error outputs restrained fallback box' );
assert_true( false !== strpos( $fallback_html, 'https://meta.cyberforums.com/tag/bug' ), 'Fallback links to public tag page' );

// -----------------------------------------------------------------------------
// 3. Feedback Module: Redaction & White-Label Guard
// -----------------------------------------------------------------------------
CF_Test_WP_Mock::reset();
$settings = new Cyberforums_Connect_Settings();
$feedback = new Cyberforums_Connect_Feedback( $settings );

$fb_url = $feedback->build_feedback_url(
	array(
		'category_id' => 15,
		'tags'        => 'bug,wpsss',
		'title'       => '联系 user@example.com 排查 192.168.1.9',
		'body'        => '在 https://site.example.com/wp-admin/options.php 报错，密钥 sk-1234567890abcdef',
		'page_url'    => 'https://docs.example.com/guide?token=secret123&nonce=abc',
	)
);

assert_true( 0 === strpos( $fb_url, 'https://meta.cyberforums.com/new-topic?' ), 'Feedback URL points to /new-topic' );
assert_true( false === strpos( $fb_url, 'user%40example.com' ) && false === strpos( $fb_url, 'user@example.com' ), 'Email must be redacted' );
assert_true( false === strpos( $fb_url, '192.168.1.9' ), 'IPv4 must be redacted' );
assert_true( false === strpos( $fb_url, 'wp-admin' ), 'wp-admin path must be redacted' );
assert_true( false === strpos( $fb_url, 'sk-1234567890abcdef' ), 'Secret token must be redacted' );
assert_true( false === strpos( $fb_url, 'secret123' ), 'Query string token on page_url must be stripped' );
assert_true( false !== strpos( $fb_url, rawurlencode( 'https://docs.example.com/guide' ) ), 'Safe public page URL preserved without query' );

// White-label enabled without override -> hidden.
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'feedback_enabled'        => true,
		'whitelabel'              => true,
		'whitelabel_feedback_url' => '',
	)
);
assert_same( '', $feedback->build_feedback_url(), 'Whitelabel without override hides feedback URL' );
assert_same( '', $feedback->handle_shortcode( array( 'label' => '提交反馈' ) ), 'Whitelabel without override returns empty shortcode' );

// White-label enabled with valid override -> uses override.
update_option(
	Cyberforums_Connect_Settings::OPTION_KEY,
	array(
		'feedback_enabled'        => true,
		'whitelabel'              => true,
		'whitelabel_feedback_url' => 'https://support.client.com/tickets',
	)
);
assert_same( 'https://support.client.com/tickets', $feedback->build_feedback_url(), 'Whitelabel with override returns custom URL' );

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
assert_true( false === strpos( $mounted, 'style=' ), 'Comments container has zero inline styles' );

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
CF_Test_WP_Mock::$filters = array();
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

$updater = new Cyberforums_Connect_Updater( dirname( __DIR__ ) . '/cyberforums-connect.php', '1.0.0' );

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

$plugin_info = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'cyberforums-connect' ) );
assert_true( is_object( $plugin_info ) && '1.2.0' === $plugin_info->version, 'plugins_api returns metadata from cache' );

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

// 7. Tier-A Kit v0.14.0 & Tab-scoped partial save preservation
CF_Test_WP_Mock::reset();
$kit_ver = trim( (string) file_get_contents( dirname( __DIR__ ) . '/lib/wenpai-admin-ui/VERSION' ) );
assert_same( '0.14.0', $kit_ver, 'Vendored wenpai-admin-ui is 0.14.0' );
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

echo "Tests completed: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
