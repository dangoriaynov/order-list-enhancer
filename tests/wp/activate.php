<?php
// WooCommerce makes its tables, roles and pages; a separate step, because the first load has none of them.
ini_set( 'error_log', '/dev/null' );
$_SERVER['HTTP_HOST'] = 'shop.test';
require '/var/www/html/wp-load.php';
WC_Install::install();
