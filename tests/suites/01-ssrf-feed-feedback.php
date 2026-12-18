<?php
/**
 * Test sections 1-3: SSRF validation, feed module, feedback module.
 */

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
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://localhost./api' ),
	'Trailing-dot localhost. must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://nas.local./api' ),
	'Trailing-dot .local. hostname must be rejected'
);
assert_same(
	'',
	Cyberforums_Connect_Settings::validate_public_https_url( 'https://metadata.google.internal./api' ),
	'Trailing-dot metadata.google.internal. must be rejected'
);
assert_true(
	Cyberforums_Connect_Settings::is_disallowed_host( 'localhost.' ),
	'is_disallowed_host strips trailing dots on localhost.'
);
assert_true(
	Cyberforums_Connect_Settings::is_disallowed_host( '127.0.0.1.' ),
	'is_disallowed_host strips trailing dots on loopback IP'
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
assert_same( 'wp_safe_remote_get', CF_Test_WP_Mock::$http_calls[0]['fn'], 'Feed must use wp_safe_remote_get' );
assert_same( 0, CF_Test_WP_Mock::$http_calls[0]['args']['redirection'], 'Feed must disable redirects (redirection => 0)' );
assert_same( 'https://meta.cyberforums.com/c/wordpress.json?order=votes', CF_Test_WP_Mock::$http_calls[0]['url'], 'Feed endpoint URL built correctly' );
assert_same( true, CF_Test_WP_Mock::$http_calls[0]['safe'], 'Feed must use wp_safe_remote_get for SSRF protection' );
assert_same(
	'https://meta.cyberforums.com/tags/c/wordpress/bug.json',
	$feed->build_feed_url( 'https://meta.cyberforums.com', array( 'category' => 'wordpress', 'tag' => 'bug', 'order' => 'latest' ) ),
	'Feed supports category + tag combination'
);
assert_same(
	'https://meta.cyberforums.com/tags/c/wordpress/bug/l/top.json',
	$feed->build_feed_url( 'https://meta.cyberforums.com', array( 'category' => 'wordpress', 'tag' => 'bug', 'order' => 'top' ) ),
	'Feed supports category + tag + order=top'
);
assert_same(
	'https://meta.cyberforums.com/c/wordpress/l/top.json',
	$feed->build_feed_url( 'https://meta.cyberforums.com', array( 'category' => 'wordpress', 'tag' => '', 'order' => 'top' ) ),
	'Feed respects order=top with category'
);
assert_same(
	'https://meta.cyberforums.com/tag/bug/l/top.json',
	$feed->build_feed_url( 'https://meta.cyberforums.com', array( 'category' => '', 'tag' => 'bug', 'order' => 'top' ) ),
	'Feed respects order=top with tag'
);
assert_same(
	'https://meta.cyberforums.com/tags/c/wordpress/bug/l/top',
	$feed->build_browse_url( 'https://meta.cyberforums.com', array( 'category' => 'wordpress', 'tag' => 'bug', 'order' => 'top' ) ),
	'Browse URL supports category + tag + order=top'
);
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

