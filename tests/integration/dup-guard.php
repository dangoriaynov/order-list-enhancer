<?php
// The checkout asks before it takes the same order twice.

/** Fills the basket and submits the checkout form; returns the refusal, or ''. */
function submit( array $lines, $phone = '0888123456', $unpaid = 0 ) {
	if ( ! WC()->cart || ! WC()->session ) {
		wc_load_cart();
	}
	WC()->cart->empty_cart();
	foreach ( $lines as $line ) {
		WC()->cart->add_to_cart( $line[0]->get_id(), $line[1] ?? 1 );
	}
	WC()->cart->calculate_totals();
	WC()->session->set( 'order_awaiting_payment', $unpaid );
	$errors = new WP_Error();
	do_action( 'woocommerce_after_checkout_validation', array( 'billing_phone' => $phone ), $errors );
	return (string) $errors->get_error_message( 'ordelist_dup_guard' );
}

/** The order the customer placed $minutes ago with what is in $lines. */
function placed( array $lines, $minutes = 2, array $props = array() ) {
	submit( $lines, '' );
	return order( $lines, array_merge( array( 'status' => 'processing', 'cart_hash' => WC()->cart->get_cart_hash(), 'date_created' => time() - $minutes * 60 ), $props ) );
}

function press_order_again() {
	$_REQUEST['nonce'] = wp_create_nonce( 'ordelist_dup_confirm' );
	$stop              = function () {
		return function () {
			throw new RuntimeException( 'answered' );
		};
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $stop );
	ob_start();
	try {
		do_action( 'wp_ajax_nopriv_ordelist_dup_confirm' );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	$answer = json_decode( ob_get_clean(), true );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $stop );
	same( true, $answer['success'], 'answer to the confirmation' );
}

it( 'the same basket from the same phone is asked about, and goes through once confirmed', function () {
	$p     = product();
	$first = placed( array( array( $p, 2 ) ), 2, array( 'billing_phone' => '+359 888 123 456' ) );

	$refusal = submit( array( array( $p, 2 ) ) );
	contains( 'OLEDUP|', $refusal, 'question' );
	contains( ' 2 min', $refusal, 'question' );
	same( 0, preg_match( '/\b' . $first->get_order_number() . '\b/', $refusal ), 'a stranger is shown the number of the order' );

	press_order_again();
	same( '', submit( array( array( $p, 2 ) ) ), 'after the confirmation' );
	contains( 'OLEDUP|', submit( array( array( $p, 2 ) ) ), 'one confirmation is good for one order' );
} );

it( 'a confirmation does not cover another basket', function () {
	$a = product( 'A' );
	$b = product( 'B' );
	placed( array( array( $a ) ) );
	placed( array( array( $b ) ) );
	submit( array( array( $a ) ) );
	press_order_again();
	contains( 'OLEDUP|', submit( array( array( $b ) ) ), 'the other basket' );
} );

it( 'in block mode the order is refused without a way to confirm', function () {
	settings( array( 'dup_guard_mode' => 'block' ) );
	$p = product();
	placed( array( array( $p ) ) );
	$refusal = submit( array( array( $p ) ) );
	contains( 'contact us', $refusal, 'refusal' );
	same( false, strpos( $refusal, 'OLEDUP|' ), 'marker of the question' );
	press_order_again();
	contains( 'contact us', submit( array( array( $p ) ) ), 'refusal after a forged confirmation' );
} );

it( 'an order without a basket hash is compared by its items and total', function () {
	$p = product();
	placed( array( array( $p, 2 ) ), 2, array( 'cart_hash' => '' ) );
	contains( 'OLEDUP|', submit( array( array( $p, 2 ) ) ), 'same items' );
	same( '', submit( array( array( $p, 3 ) ) ), 'other quantity' );
} );

$passes = array(
	'another basket'                => array( array(), 2, 3 ),
	'another phone'                 => array( array( 'billing_phone' => '0888999999' ), 2, 2 ),
	'an order older than the window' => array( array(), 6, 2 ),
	'an order that was cancelled'   => array( array( 'status' => 'cancelled' ), 2, 2 ),
);
foreach ( $passes as $case => list( $props, $minutes, $quantity ) ) {
	it( "$case is no reason to ask", function () use ( $props, $minutes, $quantity ) {
		settings( array( 'dup_guard_window_min' => 5 ) );
		$p = product();
		placed( array( array( $p, 2 ) ), $minutes, $props );
		same( '', submit( array( array( $p, $quantity ) ) ), 'refusal' );
	} );
}

it( 'retrying the payment of the same order is not a second order', function () {
	$p     = product();
	$order = placed( array( array( $p ) ), 2, array( 'status' => 'pending' ) );
	same( '', submit( array( array( $p ) ), '0888123456', $order->get_id() ), 'refusal' );
} );
