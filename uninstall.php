<?php
/**
 * Uninstall handler for Cyberforums Connect.
 *
 * Runs standalone without loading the vendored UI kit. Always cleans plugin-owned
 * scheduled cron hooks and transient caches (`cf_connect_*`), and removes stored
 * plugin options (`cf_connect_settings`) ONLY when the site administrator has
 * explicitly opted in (`delete_data_on_uninstall`).
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// 1. Always clear plugin-owned scheduled cron events.
if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	foreach ( array( 'cf_connect_refresh_feed', 'cf_connect_cleanup_cache', 'cyberforums_connect_cron' ) as $cf_connect_cron_hook ) {
		wp_clear_scheduled_hook( $cf_connect_cron_hook );
	}
}

// 2. Always clear plugin-owned transient caches.
if ( function_exists( 'delete_transient' ) ) {
	delete_transient( 'cf_connect_update_metadata' );
}
if ( function_exists( 'delete_site_transient' ) ) {
	delete_site_transient( 'cf_connect_update_metadata' );
}

global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
	$cf_connect_like_tr    = method_exists( $wpdb, 'esc_like' )
		? $wpdb->esc_like( '_transient_cf_connect_' ) . '%'
		: '_transient_cf_connect_%';
	$cf_connect_like_tr_to = method_exists( $wpdb, 'esc_like' )
		? $wpdb->esc_like( '_transient_timeout_cf_connect_' ) . '%'
		: '_transient_timeout_cf_connect_%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded uninstall cleanup of plugin-owned transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$cf_connect_like_tr,
			$cf_connect_like_tr_to
		)
	);
}

// 3. Delete stored plugin options ONLY when explicitly opted in.
$cf_connect_stored = function_exists( 'get_option' ) ? get_option( 'cf_connect_settings', array() ) : array();
$cf_connect_purge  = ( is_array( $cf_connect_stored ) && ! empty( $cf_connect_stored['delete_data_on_uninstall'] ) )
	|| ( defined( 'CF_CONNECT_UNINSTALL_DELETE_ALL' ) && CF_CONNECT_UNINSTALL_DELETE_ALL );

if ( function_exists( 'apply_filters' ) ) {
	$cf_connect_purge = (bool) apply_filters( 'cf_connect_delete_data_on_uninstall', $cf_connect_purge );
}

if ( $cf_connect_purge ) {
	if ( function_exists( 'delete_option' ) ) {
		delete_option( 'cf_connect_settings' );
	}
	if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'delete_site_option' ) ) {
		delete_site_option( 'cf_connect_settings' );
	}
}
