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

require_once __DIR__ . '/suites/00-wp-stubs.php';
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

require __DIR__ . '/suites/01-ssrf-feed-feedback.php';
require __DIR__ . '/suites/02-comments-updater-oidc-kit.php';
require __DIR__ . '/suites/03-l0-contracts-and-uninstall.php';

echo "Tests completed: {$passed} passed, {$failed} failed.\n";

$php_bin = defined( 'PHP_BINARY' ) && '' !== PHP_BINARY ? PHP_BINARY : 'php';
$pc_out  = array();
$pc_code = 0;
exec( escapeshellarg( $php_bin ) . ' ' . escapeshellarg( __DIR__ . '/test-plugincore-abilities.php' ) . ' 2>&1', $pc_out, $pc_code );
foreach ( $pc_out as $line ) {
	echo $line . "\n";
}
if ( 0 !== $pc_code ) {
	$failed++;
}

exit( $failed > 0 ? 1 : 0 );
