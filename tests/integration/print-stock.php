<?php
// Printed stickers and instruction sheets follow the orders.

function sticker( $product, $stock ) {
	return ORDELIST_Print_Stock_Store::upsert_sticker( $product->get_id(), $product->get_name(), $stock );
}

function printed( $id ) {
	return (int) ORDELIST_Print_Stock_Store::get_consumable( $id )['stock'];
}

it( 'an order takes a sticker per item and one instruction sheet per order', function () {
	$a       = product( 'A' );
	$b       = product( 'B' );
	$sticker = sticker( $a, 100 );
	$other   = sticker( product( 'C' ), 100 );
	$sheet   = ORDELIST_Print_Stock_Store::create_sheet( 'Sheet', array( $a->get_id(), $b->get_id() ), 50 );

	place( order( array( array( $a, 3 ), array( $b, 2 ) ) ) );

	same( 97, printed( $sticker ), 'stickers' );
	same( 49, printed( $sheet ), 'sheets' );
	same( 100, printed( $other ), 'stickers of a product that was not ordered' );
} );

it( 'a variation uses its own sticker, or the one of its product', function () {
	list( $small, $large ) = variations( 'Shirt', array( 'S', 'L' ) );
	$own    = sticker( $small, 100 );
	$shared = ORDELIST_Print_Stock_Store::upsert_sticker( $small->get_parent_id(), 'Shirt', 100 );

	place( order( array( array( $small, 2 ), array( $large, 5 ) ) ) );

	same( 98, printed( $own ), 'own' );
	same( 95, printed( $shared ), 'shared' );
} );

it( 'an order is counted once, however many times its status moves', function () {
	$p       = product();
	$sticker = sticker( $p, 100 );
	$order   = place( order( array( array( $p, 4 ) ) ) );
	$order   = move( $order, 'processing' );
	$order   = place( $order );
	move( $order, 'completed' );
	same( 96, printed( $sticker ), 'stickers' );
} );

it( 'an order whose own mark was lost is not counted again', function () {
	$p       = product();
	$sticker = sticker( $p, 100 );
	$order   = place( order( array( array( $p, 4 ) ) ) );
	$order->delete_meta_data( ORDELIST_Print_Stock::STATE_META );
	$order->save();
	move( $order, 'processing' );
	same( 96, printed( $sticker ), 'stickers' );
} );

foreach ( array( 'cancelled', 'failed', 'refunded' ) as $dead ) {
	it( "a $dead order gives everything back, and takes it again when revived", function () use ( $dead ) {
		$p       = product();
		$sticker = sticker( $p, 100 );
		$sheet   = ORDELIST_Print_Stock_Store::create_sheet( 'Sheet', array( $p->get_id() ), 50 );
		$order   = place( order( array( array( $p, 4 ) ) ) );

		$order = move( $order, $dead );
		same( array( 100, 50 ), array( printed( $sticker ), printed( $sheet ) ), 'after ' . $dead );
		$order = move( $order, 'processing' );
		same( array( 96, 49 ), array( printed( $sticker ), printed( $sheet ) ), 'after processing' );
		move( $order, $dead );
		same( array( 100, 50 ), array( printed( $sticker ), printed( $sheet ) ), 'after the second ' . $dead );
	} );
}

it( 'cancelling one order leaves what the others took', function () {
	$p       = product();
	$sticker = sticker( $p, 100 );
	$first   = place( order( array( array( $p, 4 ) ) ) );
	place( order( array( array( $p, 3 ) ) ) );
	move( $first, 'cancelled' );
	same( 97, printed( $sticker ), 'stickers' );
} );

it( 'a trashed order gives everything back', function () {
	$p       = product();
	$sticker = sticker( $p, 100 );
	$order   = place( order( array( array( $p, 4 ) ) ) );
	$order->delete( false );
	same( 100, printed( $sticker ), 'stickers' );
} );

it( 'the shop is told once when stock falls to the threshold, and again after a reprint', function () {
	settings( array( 'print_stock_threshold_sticker' => 20 ) );
	$p       = product( 'Label X' );
	$sticker = sticker( $p, 23 );

	place( order( array( array( $p, 2 ) ) ) );
	same( 0, count( Shop_Tests::$mails ), 'mails at 21' );

	$order = place( order( array( array( $p, 1 ) ) ) );
	same( 1, count( Shop_Tests::$mails ), 'mails at 20' );
	same( get_option( 'admin_email' ), Shop_Tests::$mails[0]['to'], 'recipient' );
	contains( '"Label X" - 20', Shop_Tests::$mails[0]['message'], 'mail' );
	same( array( array( 'name' => 'Label X', 'stock' => 20 ) ), $order->get_meta( ORDELIST_Print_Stock::DEPLETED_META ), 'mark on the order' );

	place( order( array( array( $p, 1 ) ) ) );
	same( 1, count( Shop_Tests::$mails ), 'mails at 19' );

	ORDELIST_Print_Stock_Store::add_stock( $sticker, 10 );
	place( order( array( array( $p, 9 ) ) ) );
	same( 2, count( Shop_Tests::$mails ), 'mails after the reprint' );
} );

it( 'sheets and stickers have their own thresholds', function () {
	settings( array( 'print_stock_threshold_sticker' => 20, 'print_stock_threshold_instruction' => 5 ) );
	$p     = product();
	$sheet = ORDELIST_Print_Stock_Store::create_sheet( 'Sheet Y', array( $p->get_id() ), 7 );
	place( order( array( array( $p ) ) ) );
	same( 0, count( Shop_Tests::$mails ), 'mails at 6' );
	place( order( array( array( $p ) ) ) );
	same( 1, count( Shop_Tests::$mails ), 'mails at 5' );
	contains( '"Sheet Y" - 5', Shop_Tests::$mails[0]['message'], 'mail' );
	same( 5, printed( $sheet ), 'sheets' );
} );

it( 'saving a product with an empty sticker field leaves its stock alone', function () {
	$p       = product();
	$sticker = sticker( $p, 12 );
	$_POST['_ordelist_sticker_stock'] = '';
	ORDELIST_Print_Stock::save_simple_field( $p->get_id() );
	same( 12, printed( $sticker ), 'empty field' );
	$_POST['_ordelist_sticker_stock'] = '40';
	ORDELIST_Print_Stock::save_simple_field( $p->get_id() );
	same( 40, printed( $sticker ), 'filled field' );
} );

it( 'saving a product form opened long ago keeps what orders took meanwhile', function () {
	$p       = product();
	$sticker = sticker( $p, 100 );
	$_POST['_ordelist_sticker_stock_was'] = '100';
	$_POST['_ordelist_sticker_stock']     = '100';
	place( order( array( array( $p, 4 ) ) ) );
	ORDELIST_Print_Stock::save_simple_field( $p->get_id() );
	same( 96, printed( $sticker ), 'field not touched' );
	$_POST['_ordelist_sticker_stock'] = '150';
	ORDELIST_Print_Stock::save_simple_field( $p->get_id() );
	same( 146, printed( $sticker ), '50 more were printed' );

	list( $v )  = variations( 'Shirt', array( 'S' ) );
	$own        = sticker( $v, 30 );
	$_POST['_ordelist_sticker_stock_var_was'] = array( 2 => '30' );
	$_POST['_ordelist_sticker_stock_var']     = array( 2 => '30' );
	place( order( array( array( $v, 1 ) ) ) );
	ORDELIST_Print_Stock::save_variation_field( $v->get_id(), 2 );
	same( 29, printed( $own ), 'variation' );
} );

it( 'the form sends the stock it was opened with', function () {
	global $post;
	$p = product();
	sticker( $p, 12 );
	require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
	$post = get_post( $p->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	ob_start();
	ORDELIST_Print_Stock::render_simple_field();
	contains( 'name="_ordelist_sticker_stock_was" value="12"', ob_get_clean(), 'field' );
} );

it( 'a correction on the stock page keeps what orders took meanwhile', function () {
	as_shop_manager();
	$p       = product();
	$sticker = sticker( $p, 100 );
	$sheet   = ORDELIST_Print_Stock_Store::create_sheet( 'Sheet', array( $p->get_id() ), 50 );
	place( order( array( array( $p, 4 ) ) ) );

	$answer = ajax( 'ordelist_ps_set_stock', 'ordelist_ps', array( 'id' => $sticker, 'stock' => '120', 'was' => '100' ) );
	same( array( 116, 116 ), array( $answer['data']['stock'], printed( $sticker ) ), 'stickers' );
	$answer = ajax( 'ordelist_ps_save_sheet', 'ordelist_ps', array( 'id' => $sheet, 'name' => 'Renamed', 'products' => array( $p->get_id() ), 'stock' => '50', 'was' => '50' ) );
	same( array( 49, 49 ), array( $answer['data']['stock'], printed( $sheet ) ), 'sheet that was only renamed' );
	same( 'Renamed', ORDELIST_Print_Stock_Store::get_consumable( $sheet )['name'], 'name' );

	$answer = ajax( 'ordelist_ps_set_stock', 'ordelist_ps', array( 'id' => $sticker, 'stock' => '7' ) );
	same( 7, $answer['data']['stock'], 'a page that does not say what it showed sets the number' );
} );

it( 'a sheet set or added low on the stock page is reported, as a sticker is', function () {
	as_shop_manager();
	settings( array( 'print_stock_threshold_instruction' => 5 ) );
	$sheet = ORDELIST_Print_Stock_Store::create_sheet( 'Sheet Z', array(), 50 );
	$save  = function ( $id, $name, $stock, $was ) {
		ajax( 'ordelist_ps_save_sheet', 'ordelist_ps', array( 'id' => $id, 'name' => $name, 'stock' => $stock, 'was' => $was ) );
	};

	$save( $sheet, 'Sheet Z', '3', '50' );
	same( 1, count( Shop_Tests::$mails ), 'mails after setting 3' );
	contains( '"Sheet Z" - 3', Shop_Tests::$mails[0]['message'], 'mail' );
	$save( $sheet, 'Renamed', '3', '3' );
	same( 1, count( Shop_Tests::$mails ), 'mails after a rename' );
	$save( 0, 'New sheet', '2', '0' );
	same( 2, count( Shop_Tests::$mails ), 'mails after adding a low one' );
	$save( 0, 'Full sheet', '60', '0' );
	same( 2, count( Shop_Tests::$mails ), 'mails after adding a full one' );
} );

it( 'saving a sheet that was deleted meanwhile is refused', function () {
	global $wpdb;
	as_shop_manager();
	$sheet = ORDELIST_Print_Stock_Store::create_sheet( 'Gone', array(), 50 );
	ORDELIST_Print_Stock_Store::delete_sheet( $sheet );
	$answer = ajax( 'ordelist_ps_save_sheet', 'ordelist_ps', array( 'id' => $sheet, 'name' => 'Gone', 'products' => array( product()->get_id() ), 'stock' => '40', 'was' => '50' ) );
	same( false, $answer['success'], 'answer' );
	same( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE consumable_id = %d', ORDELIST_Print_Stock_Store::table_link(), $sheet ) ), 'links left behind' );
} );
