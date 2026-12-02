<?php
/**
 * Removes everything the plugin stored: settings, connection, saved carts, queued jobs
 * and pending opt-ins.
 *
 * @package ZanooForWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'zanoo_settings' );
delete_option( 'zanoo_connection' );
delete_option( 'zanoo_connect_state' );
delete_option( 'zanoo_db_version' );
delete_metadata( 'user', 0, 'zanoo_connect_notice_dismissed', '', true );

$zanoo_table = $wpdb->prefix . 'zanoo_carts';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $zanoo_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Own table on uninstall.

// Opt-ins waiting to be sent (transients zanoo_optin_*).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_zanoo_optin_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_zanoo_optin_' ) . '%'
	)
);

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'zanoo_daily_cleanup', 'zanoo_send_cart', 'zanoo_send_optin' ) as $zanoo_hook ) {
		as_unschedule_all_actions( $zanoo_hook, null, 'zanoo' );
	}
}
