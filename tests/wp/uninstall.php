<?php
/** Removing the plugin leaves nothing of it behind, except what is written on the orders. Runs last. */
error_reporting( E_ALL & ~E_DEPRECATED );
require '/var/www/html/wp-load.php';

global $wpdb;
$own = function () use ( $wpdb ) {
	return array_merge(
		$wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', '%' . $wpdb->esc_like( 'ordelist' ) . '%' ) ),
		$wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, '%ordelist%' ) ),
		wp_next_scheduled( 'ordelist_warranty_daily' ) ? array( 'daily check' ) : array()
	);
};
ORDELIST_Warranty::ensure_scheduled();
update_option( 'ordelist_settings', array( 'dup_enabled' => 'yes' ) );
$before = count( $own() );
define( 'WP_UNINSTALL_PLUGIN', 'order-list-enhancer/order-list-enhancer.php' );
require '/plugin/uninstall.php';
wp_cache_flush();
$left = $own();
$ok   = $before >= 6 && ! $left;
echo 'uninstall: ' . ( $ok ? "$before things removed" : 'FAIL, left: ' . implode( ', ', $left ) . " of $before" ) . "\n";
exit( $ok ? 0 : 1 );
