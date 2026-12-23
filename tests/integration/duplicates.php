<?php
// The orders list marks the orders of one customer.

function customer_order( $phone, $name, $days_ago, $status = 'completed' ) {
	list( $first, $last ) = explode( ' ', $name, 2 );
	return order( array(), array( 'billing_phone' => $phone, 'billing_first_name' => $first, 'billing_last_name' => $last, 'date_created' => time() - $days_ago * DAY_IN_SECONDS, 'status' => $status ) )->get_id();
}

function duplicates( array $opts = array() ) {
	return ORDELIST_Duplicates::build( array_merge( ORDELIST_Settings::get(), $opts ) );
}

$modes = array(
	'phone'      => array( 1, 1, 0 ),
	'names'      => array( 1, 0, 1 ),
	'name_phone' => array( 1, 0, 0 ),
);
foreach ( $modes as $mode => $expected ) {
	it( "by $mode: which orders belong to one customer", function () use ( $mode, $expected ) {
		$base       = customer_order( '0888 123 456', 'Иван Петров', 100 );
		$both       = customer_order( '+359888123456', 'ИВАН  Петров', 80 );
		$same_phone = customer_order( '00359 888-123-456', 'Мария Петрова', 60 );
		$same_name  = customer_order( '0877000000', 'Иван Петров', 40 );
		customer_order( '0899111111', 'Георги Колев', 20 );

		$map = duplicates( array( 'match_mode' => $mode ) )['map'];
		$in  = function ( $id ) use ( $map ) {
			return isset( $map[ $id ] ) ? 1 : 0;
		};
		same( $expected, array( $in( $both ), $in( $same_phone ), $in( $same_name ) ), 'both match, phone only, name only' );
		same( array_sum( $expected ) + 1, $map[ $base ]['n'], 'orders in the group' );
		same( array_sum( $expected ) + 1, count( $map ), 'marked orders' );
	} );
}

it( 'a landline of eight digits is one number with and without the country code', function () {
	$local = customer_order( '02 812 3456', 'A B', 9 );
	$full  = customer_order( '+359 2 812 3456', 'C D', 1 );
	$ids   = array_keys( duplicates()['map'] );
	sort( $ids );
	same( array( $local, $full ), $ids, 'marked orders' );
} );

it( 'a returning customer is a duplicate only when the orders are close or both in work', function () {
	$old   = customer_order( '0888123456', 'A B', 30 );
	$close = customer_order( '0888123456', 'A B', 5 );
	$last  = customer_order( '0888123456', 'A B', 3 );
	$map   = duplicates( array( 'dup_window_days' => 3 ) )['map'];
	same( array( false, true, true ), array( isset( $map[ $old ]['dup'] ), isset( $map[ $close ]['dup'] ), isset( $map[ $last ]['dup'] ) ), 'old, close, last' );

	$one = customer_order( '0877123456', 'C D', 40, 'processing' );
	$two = customer_order( '0877123456', 'C D', 10, 'processing' );
	$map = duplicates( array( 'dup_window_days' => 3 ) )['map'];
	same( array( true, true ), array( isset( $map[ $one ]['dup'] ), isset( $map[ $two ]['dup'] ) ), 'both in work' );
} );

it( 'the group shows the latest name, the first order and how often the customer buys', function () {
	customer_order( '0888123456', 'Old Name', 20 );
	customer_order( '0888123456', 'New Name', 0 );
	customer_order( '0888123456', 'Mid Name', 10 );
	$groups = array_values( duplicates()['groups'] );
	same( 1, count( $groups ), 'groups' );
	same( array( 'New Name', 3, wp_date( 'd.m.Y', time() - 20 * DAY_IN_SECONDS ) ), array( $groups[0]['name'], $groups[0]['n'], $groups[0]['first'] ), 'name, orders, first' );
	contains( '10', $groups[0]['freq'], 'frequency' );
} );

it( 'cancelled orders count, trashed ones do not', function () {
	$live      = customer_order( '0888123456', 'A B', 2, 'processing' );
	$cancelled = customer_order( '0888123456', 'A B', 1, 'cancelled' );
	wc_get_order( customer_order( '0888123456', 'A B', 1 ) )->delete( false );
	$ids = array_keys( duplicates()['map'] );
	sort( $ids );
	same( array( $live, $cancelled ), $ids, 'marked orders' );
} );

it( 'a basket nobody ordered is not an order', function () {
	customer_order( '0888123456', 'A B', 2 );
	customer_order( '0888123456', 'A B', 1, 'checkout-draft' );
	same( array(), duplicates()['map'], 'marked orders' );
} );

it( 'the shipping phone stands in when there is no billing phone', function () {
	$one = customer_order( '0888123456', 'A B', 40 );
	$two = order( array(), array( 'billing_phone' => '', 'shipping_phone' => '+359888123456', 'status' => 'completed' ) )->get_id();
	customer_order( '', 'C D', 20 );
	$ids = array_keys( duplicates()['map'] );
	sort( $ids );
	same( array( $one, $two ), $ids, 'marked orders' );
} );

it( 'the orders are scanned again only after one of them changed', function () {
	global $wpdb;
	$queries = function () use ( $wpdb ) {
		$before = $wpdb->num_queries;
		$map    = duplicates()['map'];
		return array( count( $map ), $wpdb->num_queries - $before );
	};
	customer_order( '0888123456', 'A B', 1 );
	$second = customer_order( '0888123456', 'A B', 2 );
	$scan   = $queries();
	same( 2, $scan[0], 'marked orders' );
	$kept = $queries();
	same( array( 2, true ), array( $kept[0], $kept[1] < $scan[1] ), 'second look: marked orders, fewer queries' );

	customer_order( '0888123456', 'A B', 3 );
	same( 3, $queries()[0], 'after a new order' );
	$order = wc_get_order( $second );
	$order->set_billing_phone( '0877000000' );
	$order->save();
	same( 2, $queries()[0], 'after its phone was corrected' );
	$order->delete( false );
	same( 2, $queries()[0], 'after a trashed one' );
	same( 0, count( duplicates( array( 'match_mode' => 'phone', 'scan_limit' => 1 ) )['map'] ), 'with other settings' );
} );
