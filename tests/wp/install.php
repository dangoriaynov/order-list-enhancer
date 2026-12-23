<?php
// Installs WordPress, WooCommerce and this plugin with every feature on.
define( 'WP_INSTALLING', true );
ini_set( 'error_log', '/dev/null' ); // WooCommerce looks for its tables before it has made them.
$_SERVER['HTTP_HOST'] = 'shop.test';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
add_filter( 'pre_wp_mail', '__return_true' );
wp_install( 'Shop', 'admin', 'shop@example.test', false, '', 'admin' );
update_option( 'timezone_string', 'Europe/Sofia' );
update_option( 'active_plugins', array( 'woocommerce/woocommerce.php', 'order-list-enhancer/order-list-enhancer.php' ) );
update_option(
	'ordelist_settings',
	array(
		'extras_enabled'      => 'yes',
		'dup_guard_enabled'   => 'yes',
		'print_stock_enabled' => 'yes',
		'warranty_enabled'    => 'yes',
	)
);
