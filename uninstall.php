<?php
/**
 * Uninstall: issued documents and settings are kept unless the store chose to delete them.
 *
 * @package DemfilzGstTaxInvoices
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$dgti_settings = get_option( 'dgti_settings', array() );
if ( is_array( $dgti_settings ) && isset( $dgti_settings['delete_data'] ) && 'yes' === $dgti_settings['delete_data'] ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'dgti_documents' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing this plugin's own table on request.
	delete_option( 'dgti_settings' );
	delete_option( 'dgti_floors' );
	delete_option( 'dgti_db_version' );
}
wp_clear_scheduled_hook( 'dgti_cleanup' );
