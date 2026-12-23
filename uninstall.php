<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'ordelist_settings' );
delete_option( 'ordelist_bulk_actions' );
delete_option( 'ordelist_warranty_db' );
delete_option( 'ordelist_print_stock_db' );
delete_option( 'ordelist_fc_tuning' );
delete_transient( 'ordelist_duplicates' );
wp_clear_scheduled_hook( 'ordelist_warranty_daily' );

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- removing the plugin's own tables and locks; there is no API for it.
foreach ( array( 'ordelist_consumable', 'ordelist_consumable_product', 'ordelist_consume_log', 'ordelist_batch' ) as $ordelist_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $ordelist_table ) );
}
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'ordelist_lock_' ) . '%' ) );
// phpcs:enable WordPress.DB.DirectDatabaseQuery
