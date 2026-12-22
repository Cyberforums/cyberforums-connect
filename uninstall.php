<?php
/**
 * Uninstall handler for Cyberforums Connect (single-site and Multisite M1).
 *
 * Runs standalone without loading the vendored UI kit. Always cleans plugin-owned
 * scheduled cron hooks, transient caches (`cf_connect_*`), opt-in telemetry keys,
 * and demo fixture snapshots; removes stored `cf_connect_settings` ONLY when the
 * site or network administrator has explicitly opted in (`delete_data_on_uninstall`).
 *
 * @package CyberforumsConnect
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$cf_connect_clean_blog = static function ( $cf_force_purge = false ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		foreach ( array( 'cf_connect_refresh_feed', 'cf_connect_cleanup_cache', 'cyberforums_connect_cron', 'wenpai_core_usage_beacon_cyberforums_connect' ) as $cf_cron_hook ) {
			wp_clear_scheduled_hook( $cf_cron_hook );
		}
	}

	if ( function_exists( 'delete_transient' ) ) {
		delete_transient( 'cf_connect_update_metadata' );
	}

	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
		$cf_like_tr    = method_exists( $wpdb, 'esc_like' )
			? $wpdb->esc_like( '_transient_cf_connect_' ) . '%'
			: '_transient_cf_connect_%';
		$cf_like_tr_to = method_exists( $wpdb, 'esc_like' )
			? $wpdb->esc_like( '_transient_timeout_cf_connect_' ) . '%'
			: '_transient_timeout_cf_connect_%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded uninstall cleanup of plugin-owned transients.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$cf_like_tr,
				$cf_like_tr_to
			)
		);
	}

	if ( function_exists( 'delete_option' ) ) {
		foreach ( array(
			'cf_connect_telemetry_opt_in',
	'wenpai_eco_services_cyberforums-connect',
			'_cf_connect_demo_backup',
			'_cf_connect_demo_state',
			'_cf_connect_demo_stats',
		) as $cf_runtime_opt ) {
			delete_option( $cf_runtime_opt );
		}
	}

	$cf_stored = function_exists( 'get_option' ) ? get_option( 'cf_connect_settings', array() ) : array();
	$cf_purge  = (bool) $cf_force_purge
		|| ( is_array( $cf_stored ) && ! empty( $cf_stored['delete_data_on_uninstall'] ) )
		|| ( defined( 'CF_CONNECT_UNINSTALL_DELETE_ALL' ) && CF_CONNECT_UNINSTALL_DELETE_ALL );

	if ( function_exists( 'apply_filters' ) ) {
		$cf_purge = (bool) apply_filters( 'cf_connect_delete_data_on_uninstall', $cf_purge );
	}

	if ( $cf_purge && function_exists( 'delete_option' ) ) {
		delete_option( 'cf_connect_settings' );
	}
};

if ( function_exists( 'delete_site_transient' ) ) {
	delete_site_transient( 'cf_connect_update_metadata' );
}

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	$cf_net_stored = function_exists( 'get_site_option' ) ? get_site_option( 'cf_connect_settings', array() ) : array();
	$cf_net_purge  = ( is_array( $cf_net_stored ) && ! empty( $cf_net_stored['delete_data_on_uninstall'] ) )
		|| ( defined( 'CF_CONNECT_UNINSTALL_DELETE_ALL' ) && CF_CONNECT_UNINSTALL_DELETE_ALL );

	if ( function_exists( 'apply_filters' ) ) {
		$cf_net_purge = (bool) apply_filters( 'cf_connect_delete_data_on_uninstall', $cf_net_purge );
	}

	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( 'wenpai_core_hide_subsite_menu_cyberforums-connect' );
		delete_site_option( 'cf_connect_telemetry_opt_in' );
		delete_site_option( '_cf_connect_demo_backup' );
		delete_site_option( '_cf_connect_demo_state' );
		delete_site_option( '_cf_connect_demo_stats' );
		if ( $cf_net_purge ) {
			delete_site_option( 'cf_connect_settings' );
			delete_site_option( 'cf_connect_network_enabled' );
		}
	}

	if ( function_exists( 'get_sites' ) && function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
		$cf_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 500,
			)
		);
		if ( is_array( $cf_site_ids ) && ! empty( $cf_site_ids ) ) {
			foreach ( $cf_site_ids as $cf_blog_id ) {
				switch_to_blog( (int) $cf_blog_id );
				try {
					$cf_connect_clean_blog( $cf_net_purge );
				} finally {
					restore_current_blog();
				}
			}
		} else {
			$cf_connect_clean_blog( $cf_net_purge );
		}
	} else {
		$cf_connect_clean_blog( $cf_net_purge );
	}
} else {
	$cf_connect_clean_blog( false );
}
