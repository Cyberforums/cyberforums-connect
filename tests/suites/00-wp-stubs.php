<?php
/**
 * Minimal WordPress function and class stubs for cyberforums-connect tests.
 */

define( 'HOUR_IN_SECONDS', 3600 );

/**
 * Minimal WordPress mock runtime state.
 */
final class CF_Test_WP_Mock {
	public static $options          = array();
	public static $site_options     = array();
	public static $transients       = array();
	public static $transient_ttls   = array();
	public static $filters          = array();
	public static $actions          = array();
	public static $current_actions  = array();
	public static $did_actions      = array();
	public static $doing_cron       = false;
	public static $cleared_crons    = array();
	public static $registered_menus = array();
	public static $shortcodes       = array();
	public static $blocks           = array();
	public static $enqueued_styles  = array();
	public static $enqueued_scripts = array();
	public static $inline_scripts   = array();
	public static $http_queue       = array();
	public static $http_calls       = array();
	public static $current_post     = null;
	public static $is_singular      = true;
	public static $in_the_loop      = true;
	public static $is_main_query    = true;
	public static $post_terms       = array();

	public static function reset() {
		self::$options          = array();
		self::$site_options     = array();
		self::$transients       = array();
		self::$transient_ttls   = array();
		self::$filters          = array();
		self::$actions          = array();
		self::$current_actions  = array();
		self::$did_actions      = array();
		self::$doing_cron       = false;
		self::$cleared_crons    = array();
		self::$registered_menus = array();
		self::$shortcodes       = array();
		self::$blocks           = array();
		self::$enqueued_styles  = array();
		self::$enqueued_scripts = array();
		self::$inline_scripts   = array();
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

function delete_option( $key ) {
	unset( CF_Test_WP_Mock::$options[ $key ] );
	return true;
}

function delete_site_option( $key ) {
	unset( CF_Test_WP_Mock::$site_options[ $key ] );
	return true;
}

function get_transient( $key ) {
	return array_key_exists( $key, CF_Test_WP_Mock::$transients ) ? CF_Test_WP_Mock::$transients[ $key ] : false;
}

function set_transient( $key, $value, $ttl = 0 ) {
	CF_Test_WP_Mock::$transients[ $key ]     = $value;
	CF_Test_WP_Mock::$transient_ttls[ $key ] = (int) $ttl;
	return true;
}

function delete_transient( $key ) {
	unset( CF_Test_WP_Mock::$transients[ $key ], CF_Test_WP_Mock::$transient_ttls[ $key ] );
	return true;
}

function delete_site_transient( $key ) {
	unset( CF_Test_WP_Mock::$transients[ $key ], CF_Test_WP_Mock::$transient_ttls[ $key ] );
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

function do_action( $tag ) {
	$args = func_get_args();
	array_shift( $args );
	CF_Test_WP_Mock::$current_actions[]    = $tag;
	CF_Test_WP_Mock::$did_actions[ $tag ] = isset( CF_Test_WP_Mock::$did_actions[ $tag ] )
		? CF_Test_WP_Mock::$did_actions[ $tag ] + 1
		: 1;
	if ( ! empty( CF_Test_WP_Mock::$actions[ $tag ] ) ) {
		ksort( CF_Test_WP_Mock::$actions[ $tag ] );
		foreach ( CF_Test_WP_Mock::$actions[ $tag ] as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				call_user_func_array( $cb, $args );
			}
		}
	}
	array_pop( CF_Test_WP_Mock::$current_actions );
}

function doing_action( $tag = null ) {
	if ( null === $tag ) {
		return ! empty( CF_Test_WP_Mock::$current_actions );
	}
	return in_array( (string) $tag, CF_Test_WP_Mock::$current_actions, true );
}

function did_action( $tag ) {
	return isset( CF_Test_WP_Mock::$did_actions[ $tag ] ) ? (int) CF_Test_WP_Mock::$did_actions[ $tag ] : 0;
}

function wp_doing_cron() {
	return (bool) CF_Test_WP_Mock::$doing_cron;
}

function wp_clear_scheduled_hook( $hook ) {
	CF_Test_WP_Mock::$cleared_crons[] = (string) $hook;
	return 1;
}

function add_query_arg( $key, $value = null, $url = '' ) {
	if ( is_array( $key ) ) {
		$params = $key;
		$target = null !== $value ? (string) $value : '';
	} else {
		$params = array( $key => $value );
		$target = (string) $url;
	}
	$sep = ( false !== strpos( $target, '?' ) ) ? '&' : '?';
	return $target . $sep . http_build_query( $params );
}

function is_network_admin() {
	return false;
}

function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	$hook = sanitize_key( (string) $parent_slug ) . '_page_' . sanitize_key( (string) $menu_slug );
	CF_Test_WP_Mock::$registered_menus[ $menu_slug ] = array(
		'parent' => $parent_slug,
		'title'  => $page_title,
		'label'  => $menu_title,
		'hook'   => $hook,
	);
	return $hook;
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

function wp_add_inline_script( $handle, $data, $position = 'after' ) {
	CF_Test_WP_Mock::$inline_scripts[] = array(
		'handle'   => $handle,
		'data'     => $data,
		'position' => $position,
	);
	return true;
}

function wp_json_encode( $data, $flags = 0, $depth = 512 ) {
	return json_encode( $data, $flags, $depth );
}

function register_setting( $group, $name, $args = array() ) {
	return true;
}

function add_options_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
	$hook = 'settings_page_' . sanitize_key( (string) $menu_slug );
	CF_Test_WP_Mock::$registered_menus[ $menu_slug ] = array(
		'parent' => 'options-general.php',
		'title'  => $page_title,
		'label'  => $menu_title,
		'hook'   => $hook,
	);
	return $hook;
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
		'fn'   => 'wp_remote_get',
		'url'  => $url,
		'args' => $args,
		'safe' => false,
	);
	if ( ! empty( CF_Test_WP_Mock::$http_queue ) ) {
		return array_shift( CF_Test_WP_Mock::$http_queue );
	}
	return new WP_Error( 'http_empty', 'No mocked response queued' );
}

function wp_safe_remote_get( $url, $args = array() ) {
	CF_Test_WP_Mock::$http_calls[] = array(
		'fn'   => 'wp_safe_remote_get',
		'url'  => $url,
		'args' => $args,
		'safe' => true,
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


if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $classname, $fallback = '' ) {
		$sanitized = preg_replace( '|%[a-fA-F0-9][a-fA-F0-9]|', '', (string) $classname );
		$sanitized = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $sanitized );
		return '' === $sanitized ? (string) $fallback : $sanitized;
	}
}

if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
	function wp_kses_allowed_html( $context = 'post' ) {
		unset( $context );
		return array();
	}
}

if ( ! function_exists( 'settings_fields' ) ) {
	function settings_fields( $group ) { echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />'; }
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $display = true ) {
		$res = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
		if ( $display ) { echo $res; }
		return $res;
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $display = true ) {
		$res = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
		if ( $display ) { echo $res; }
		return $res;
	}
}
