<?php
/**
 * Remove LAFU Lantern settings. Product and order data (the _lantern_* meta) stays, so products keep
 * their AliExpress link and orders their tracking if the plugin is installed again.
 *
 * @package Lafu_Lantern
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'lafu_lantern_license_key', 'lafu_lantern_ae_token', 'lafu_lantern_pricing', 'lafu_lantern_sync', 'lafu_lantern_log', 'lafu_lantern_migrated_from', 'lafu_lantern_settings', 'lafu_lantern_ext', 'lafu_lantern_bulk', 'lafu_lantern_bulk_lock', 'lafu_lantern_reprice', 'lafu_lantern_attr_map', 'lafu_lantern_attr_seen', 'lafu_lantern_attr_seen_scanned', 'lafu_lantern_attr_job', 'lafu_lantern_attr_scan', 'lafu_lantern_mig_alinext' ) as $lafu_lantern_option ) {
	delete_option( $lafu_lantern_option );
}
delete_transient( 'lafu_lantern_usage' );
delete_transient( 'lafu_lantern_quota_hit' );
delete_transient( 'lafu_lantern_ae_rejected' );
foreach ( array( 'lafu_lantern_feeds', 'lafu_lantern_todo', 'lafu_lantern_home_counts' ) as $lafu_lantern_transient ) {
	delete_transient( $lafu_lantern_transient );
}
wp_clear_scheduled_hook( 'lafu_lantern_refresh_token' );
wp_clear_scheduled_hook( 'lafu_lantern_tracking' );
wp_clear_scheduled_hook( 'lafu_lantern_auto_order' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'lafu_lantern_sync_batch', array(), 'lafu-lantern' );
	as_unschedule_all_actions( 'lafu_lantern_auto_order', array(), 'lafu-lantern' );
	as_unschedule_all_actions( 'lafu_lantern_bulk_step', array(), 'lafu-lantern' );
	as_unschedule_all_actions( 'lafu_lantern_reprice_step', array(), 'lafu-lantern' );
	as_unschedule_all_actions( 'lafu_lantern_attr_step', array(), 'lafu-lantern' );
	as_unschedule_all_actions( 'lafu_lantern_attr_scan_step', array(), 'lafu-lantern' );
}
delete_option( 'woocommerce_lafu_lantern_shipped_settings' );
delete_metadata( 'user', 0, 'lafu_lantern_renew_snooze', '', true );
// Transients with a variable part (per language, store, code, IP) and leftover order locks.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup on uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_lafu_lantern_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_lafu_lantern_' ) . '%',
		$wpdb->esc_like( 'lafu_lantern_lock_' ) . '%'
	)
);
