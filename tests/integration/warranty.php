<?php
// Batches with expiry dates: orders take the oldest first, the shop is warned in time.

function batch( $product, $expiry, $qty, $note = '' ) {
	$parent = $product->get_parent_id();
	return ORDELIST_Warranty_Store::add_batch( $parent ? $parent : $product->get_id(), $parent ? $product->get_id() : 0, $expiry, $qty, $note );
}

function left( ...$ids ) {
	return array_map(
		function ( $id ) {
			return (int) ORDELIST_Warranty_Store::get_batch( $id )['qty'];
		},
		$ids
	);
}

function in_days( $days ) {
	return ORDELIST_Warranty_Calc::add_days( current_time( 'Y-m-d' ), $days );
}

it( 'the batch that expires first is sold first, whatever order they were entered in', function () {
	$p     = product();
	$late  = batch( $p, '2031-05-01', 10 );
	$early = batch( $p, '2030-05-01', 3 );
	place( order( array( array( $p, 5 ) ) ) );
	same( array( 0, 8 ), left( $early, $late ), 'early, late' );
} );

it( 'two lines of one product share its batches', function () {
	$p     = product();
	$early = batch( $p, '2030-05-01', 3 );
	$late  = batch( $p, '2031-05-01', 10 );
	place( order( array( array( $p, 2 ), array( $p, 2 ) ) ) );
	same( array( 0, 9 ), left( $early, $late ), 'early, late' );
} );

it( 'a variation takes only from its own batches', function () {
	list( $s, $l ) = variations( 'Shirt', array( 'S', 'L' ) );
	$small = batch( $s, '2030-05-01', 10 );
	$large = batch( $l, '2030-05-01', 10 );
	place( order( array( array( $l, 4 ) ) ) );
	same( array( 10, 6 ), left( $small, $large ), 'S, L' );
} );

it( 'a cancelled order returns each item to the batch it came from', function () {
	$p     = product();
	$early = batch( $p, '2030-05-01', 3 );
	$late  = batch( $p, '2031-05-01', 10 );
	$order = move( place( order( array( array( $p, 5 ) ) ) ), 'processing' );
	same( array( 0, 8 ), left( $early, $late ), 'while live' );
	$order = move( $order, 'cancelled' );
	same( array( 3, 10 ), left( $early, $late ), 'cancelled' );
	$order = move( $order, 'processing' );
	same( array( 0, 8 ), left( $early, $late ), 'revived' );
	move( $order, 'refunded' );
	same( array( 3, 10 ), left( $early, $late ), 'refunded' );
} );

it( 'a batch deleted meanwhile does not stop the rest from returning', function () {
	$p     = product();
	$early = batch( $p, '2030-05-01', 3 );
	$late  = batch( $p, '2031-05-01', 10 );
	$order = place( order( array( array( $p, 5 ) ) ) );
	ORDELIST_Warranty_Store::delete_batch( $early );
	move( $order, 'cancelled' );
	same( array( 10 ), left( $late ), 'late' );
} );

it( 'the daily check sends one mail for what expired and what soon will, once', function () {
	settings( array( 'warranty_days' => 30 ) );
	$p = product( 'Yeast' );
	batch( $p, in_days( -1 ), 2, 'shelf 1' );
	$soon = batch( $p, in_days( 30 ), 4, 'shelf 2' );
	batch( $p, in_days( 31 ), 5, 'shelf 3' );
	batch( $p, in_days( -1 ), 0, 'shelf 4' );

	do_action( ORDELIST_Warranty::CRON_HOOK );
	same( 1, count( Shop_Tests::$mails ), 'mails' );
	$text = Shop_Tests::$mails[0]['message'];
	list( $expired, $expiring ) = explode( "\n\n", $text );
	contains( '(shelf 1) - ' . in_days( -1 ) . ', 2', $expired, 'expired' );
	contains( '(shelf 2) - ' . in_days( 30 ) . ', 4', $expiring, 'expiring' );
	same( 0, preg_match( '/shelf [34]/', $text ), 'batches that need no attention' );

	do_action( ORDELIST_Warranty::CRON_HOOK );
	same( 1, count( Shop_Tests::$mails ), 'mails after the second check' );

	ORDELIST_Warranty_Store::update_batch( $soon, in_days( 10 ), 4, 'shelf 2' );
	do_action( ORDELIST_Warranty::CRON_HOOK );
	same( 2, count( Shop_Tests::$mails ), 'mails after the date was corrected' );
} );

it( 'switching the feature off stops the daily check', function () {
	ORDELIST_Warranty::sync_schedule( array( 'warranty_enabled' => 'yes' ) );
	same( true, (bool) wp_next_scheduled( ORDELIST_Warranty::CRON_HOOK ), 'scheduled' );
	ORDELIST_Warranty::sync_schedule( array( 'warranty_enabled' => 'no' ) );
	same( false, wp_next_scheduled( ORDELIST_Warranty::CRON_HOOK ), 'scheduled after switching off' );

	settings( array( 'warranty_enabled' => 'no' ) );
	batch( product(), in_days( -1 ), 2 );
	ORDELIST_Warranty::run_check();
	same( 0, count( Shop_Tests::$mails ), 'mails' );
} );

it( 'editing a batch keeps what orders took meanwhile', function () {
	as_shop_manager();
	$p  = product();
	$id = batch( $p, '2030-05-01', 10 );
	place( order( array( array( $p, 3 ) ) ) );
	$answer = ajax( 'ordelist_wr_save', 'ordelist_wr', array( 'id' => $id, 'expiry' => '2030-06-01', 'qty' => '10', 'was' => '10', 'note' => 'shelf' ) );
	same( array( 7, 7 ), array( $answer['data']['qty'], left( $id )[0] ), 'only the date was changed' );
	same( '2030-06-01', ORDELIST_Warranty_Store::get_batch( $id )['expiry'], 'date' );
	ajax( 'ordelist_wr_save', 'ordelist_wr', array( 'id' => $id, 'expiry' => '2030-06-01', 'qty' => '12', 'was' => '7', 'note' => 'shelf' ) );
	same( array( 12 ), left( $id ), 'five more arrived' );
} );

it( 'a batch sold below zero is not called expired', function () {
	$id = batch( product(), '2030-05-01', -2 );
	same( 'Below zero', ORDELIST_Warranty_Admin::status_label( ORDELIST_Warranty_Store::get_batch( $id ) ), 'status' );
} );
