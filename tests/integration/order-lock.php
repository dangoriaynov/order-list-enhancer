<?php
// Two requests that move one order at the same moment count it once.

/** The order as a second request read it before the first one was done. */
function stale_copy( WC_Order $order ) {
	$copy = wc_get_order( $order->get_id() );
	$copy->get_meta_data();
	return clone $copy;
}

it( 'a request that read the order before another one counted it takes nothing more', function () {
	$p       = product();
	$sticker = ORDELIST_Print_Stock_Store::upsert_sticker( $p->get_id(), 'P', 100 );
	$batch   = ORDELIST_Warranty_Store::add_batch( $p->get_id(), 0, '2030-05-01', 10, '' );
	$order   = order( array( array( $p, 4 ) ) );
	$late    = stale_copy( $order );
	place( $order );
	ORDELIST_Print_Stock::reconcile( $late );
	ORDELIST_Warranty::reconcile( $late );
	same( 96, (int) ORDELIST_Print_Stock_Store::get_consumable( $sticker )['stock'], 'stickers' );
	same( 6, (int) ORDELIST_Warranty_Store::get_batch( $batch )['qty'], 'batch' );
} );

it( 'a cancelled order is given back once, whoever cancels it', function () {
	$p       = product();
	$sticker = ORDELIST_Print_Stock_Store::upsert_sticker( $p->get_id(), 'P', 100 );
	$batch   = ORDELIST_Warranty_Store::add_batch( $p->get_id(), 0, '2030-05-01', 10, '' );
	$order   = place( order( array( array( $p, 4 ) ) ) );
	$late    = stale_copy( $order );
	$late->set_status( 'cancelled' );
	move( $order, 'cancelled' );
	ORDELIST_Print_Stock::reconcile( $late );
	ORDELIST_Warranty::reconcile( $late );
	same( 100, (int) ORDELIST_Print_Stock_Store::get_consumable( $sticker )['stock'], 'stickers' );
	same( 10, (int) ORDELIST_Warranty_Store::get_batch( $batch )['qty'], 'batch' );
} );

it( 'the lock is gone afterwards, and one left by a dead request does not stay', function () {
	global $wpdb;
	$order = order( array( array( product() ) ) );
	$name  = ORDELIST_Order_Lock::PREFIX . $order->get_id();
	$locks = function () use ( $wpdb, $name ) {
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
	};
	$inside = 0;
	ORDELIST_Order_Lock::run( $order->get_id(), function () use ( $locks, &$inside ) {
		$inside = $locks();
	} );
	same( array( 1, 0 ), array( $inside, $locks() ), 'inside, after' );

	$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => ( time() - ORDELIST_Order_Lock::STALE - 1 ) . ':dead', 'autoload' => 'no' ) );
	$start = microtime( true );
	same( 'ran', ORDELIST_Order_Lock::run( $order->get_id(), function () { return 'ran'; } ), 'work' );
	same( true, microtime( true ) - $start < 2, 'did not wait for the dead one' );
	same( 0, $locks(), 'left behind' );
} );
