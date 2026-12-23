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
