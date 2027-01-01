<?php
/**
 * Removes the settings. Payment records are kept unless the shop asks WooCommerce to delete everything.
 *
 * @package OpenIzi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_openizi_settings' );

if ( defined( 'WC_REMOVE_ALL_DATA' ) && true === WC_REMOVE_ALL_DATA ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openizi_payments" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( 'openizi_db_version' );
}
