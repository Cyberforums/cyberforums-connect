<?php
/**
 * Wave 29 M-119 modularity regression check for Cyberforums_Connect_Settings.
 *
 * Verifies:
 * 1. php -l syntax passes on the thin main class and all extracted Traits.
 * 2. Line budgets: main class <= 220L, all split files <= 500L, zero eval().
 * 3. Direct require_once loading and Reflection completeness for constants,
 *    traits, and all public/protected/private methods.
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

$root = dirname( __DIR__ );
$fail = 0;

$assert = static function ( $cond, $label ) use ( &$fail ) {
	if ( $cond ) {
		echo "ok  {$label}\n";
		return;
	}
	++$fail;
	fwrite( STDERR, "FAIL {$label}\n" );
};

$files = array(
	'includes/class-cf-connect-settings.php'                     => 220,
	'includes/settings/trait-cf-connect-settings-validation.php' => 500,
	'includes/settings/trait-cf-connect-settings-admin-ui.php'   => 500,
);

foreach ( $files as $rel => $budget ) {
	$full = $root . '/' . $rel;
	$assert( is_file( $full ), "exists: {$rel}" );
	if ( ! is_file( $full ) ) {
		continue;
	}

	$lines = count( file( $full ) );
	$assert( $lines <= $budget, "line budget ({$lines} <= {$budget}): {$rel}" );

	$src = (string) file_get_contents( $full );
	$assert( ! preg_match( '/\beval\s*\(/i', $src ), "no eval(): {$rel}" );

	$cmd  = escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $full ) . ' 2>&1';
	$out  = array();
	$code = 0;
	exec( $cmd, $out, $code );
	$assert( 0 === $code, "php -l clean: {$rel}" );
}

require_once $root . '/includes/class-cf-connect-settings.php';

$assert( class_exists( 'Cyberforums_Connect_Settings', false ), 'class loaded: Cyberforums_Connect_Settings' );

$ref    = new ReflectionClass( 'Cyberforums_Connect_Settings' );
$traits = $ref->getTraitNames();

foreach ( array(
	'Cyberforums_Connect_Settings_Validation_Trait',
	'Cyberforums_Connect_Settings_Admin_UI_Trait',
) as $trait ) {
	$assert( in_array( $trait, $traits, true ), "Cyberforums_Connect_Settings uses {$trait}" );
}

foreach ( array(
	'OPTION_KEY',
	'PAGE_SLUG',
	'DEFAULT_FORUM_URL',
	'DEFAULT_COMMENTS_SERVICE_URL',
	'DEFAULT_DEERLOGIN_SSO_URL',
) as $const_name ) {
	$assert( $ref->hasConstant( $const_name ), "Cyberforums_Connect_Settings::{$const_name}" );
}

$methods = array(
	'init'                      => array( 'public', false ),
	'preserve_tab_on_redirect'  => array( 'public', false ),
	'normalize_tab'             => array( 'public', true ),
	'defaults'                  => array( 'public', true ),
	'get_all'                   => array( 'public', false ),
	'get'                       => array( 'public', false ),
	'validate_public_https_url' => array( 'public', true ),
	'is_disallowed_host'        => array( 'public', true ),
	'parse_category_map'        => array( 'public', true ),
	'sanitize_tags'             => array( 'public', true ),
	'sanitize'                  => array( 'public', false ),
	'register_setting'          => array( 'public', false ),
	'register_menu'             => array( 'public', false ),
	'enqueue_admin_assets'      => array( 'public', false ),
	'tab_url'                   => array( 'private', false ),
	'render_page'               => array( 'public', false ),
);

foreach ( $methods as $name => $spec ) {
	list( $vis, $is_static ) = $spec;
	$has = $ref->hasMethod( $name );
	$assert( $has, "Cyberforums_Connect_Settings::{$name} exists" );
	if ( $has ) {
		$m      = $ref->getMethod( $name );
		$ok_vis = ( 'public' === $vis ? $m->isPublic() : $m->isPrivate() );
		$ok_st  = ( $is_static === $m->isStatic() );
		$assert( $ok_vis && $ok_st, "Cyberforums_Connect_Settings::{$name} signature matches ({$vis}, static=" . ( $is_static ? 'true' : 'false' ) . ')' );
	}
}

if ( $fail > 0 ) {
	fwrite( STDERR, "{$fail} assertion(s) failed\n" );
	exit( 1 );
}

echo "all m119 modularity assertions passed\n";
