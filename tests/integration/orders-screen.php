<?php
// What the orders screens load.

/** Data given to the script of an orders screen; null when the script is not loaded. */
function screen_data( array $settings, array $query = array() ) {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	as_shop_manager();
	settings( $settings );
	set_current_screen( 'woocommerce_page_wc-orders' );
	$_GET = $query;
	$GLOBALS['wp_scripts'] = null;
	$GLOBALS['wp_styles']  = null;
	ORDELIST_Plugin::instance()->enqueue();
	$_GET   = array();
	$loaded = wp_script_is( 'ordelist-admin' ) ? wp_scripts()->get_data( 'ordelist-admin', 'data' ) : null;
	set_current_screen( 'front' );
	return $loaded ? json_decode( substr( $loaded, strpos( $loaded, '{' ), strrpos( $loaded, '}' ) - strpos( $loaded, '{' ) + 1 ), true ) : null;
}

const NOTHING_ON = array(
	'dup_enabled'              => 'no',
	'ship_enabled'             => 'no',
	'ship_color_edit'          => 'no',
	'total_color_enabled'      => 'no',
	'phone_validate_enabled'   => 'no',
	'filters_collapse_enabled' => 'no',
	'seq_open_enabled'         => 'no',
	'bulk_default_action'      => '',
	'copy_name'                => 'no',
	'copy_phone'               => 'no',
	'copy_total'               => 'no',
);

it( 'nothing is loaded while every feature is off', function () {
	same( null, screen_data( NOTHING_ON ), 'the list' );
	same( null, screen_data( NOTHING_ON, array( 'action' => 'edit' ) ), 'the order' );
} );

$list_features = array(
	'dup_enabled'              => 'yes',
	'ship_enabled'             => 'yes',
	'total_color_enabled'      => 'yes',
	'phone_validate_enabled'   => 'yes',
	'filters_collapse_enabled' => 'yes',
	'seq_open_enabled'         => 'yes',
	'bulk_default_action'      => 'mark_completed',
);
foreach ( $list_features as $feature => $value ) {
	it( "the list works with $feature alone", function () use ( $feature, $value ) {
		$data = screen_data( array_merge( NOTHING_ON, array( $feature => $value ) ) );
		same( 'list', $data['context'] ?? null, 'loaded for' );
	} );
}

foreach ( array( 'ship_color_edit', 'total_color_enabled', 'copy_name', 'copy_phone', 'copy_total', 'normalize_phone' ) as $feature ) {
	it( "the order screen works with $feature alone", function () use ( $feature ) {
		$data = screen_data( array_merge( NOTHING_ON, array( $feature => 'yes' ) ), array( 'action' => 'edit' ) );
		same( 'edit', $data['context'] ?? null, 'loaded for' );
	} );
}

it( 'the order of a repeat customer comes with their other orders', function () {
	$first  = order( array(), array( 'status' => 'completed' ) );
	$second = order( array(), array( 'status' => 'processing' ) );
	$other  = order( array(), array( 'billing_phone' => '0877000000' ) );
	$on     = array_merge( NOTHING_ON, array( 'dup_enabled' => 'yes' ) );
	$data   = screen_data( $on, array( 'action' => 'edit', 'id' => $second->get_id() ) );
	same( 2, $data['editGroup']['n'] ?? null, 'orders of the customer' );
	same( null, screen_data( $on, array( 'action' => 'edit', 'id' => $other->get_id() ) ), 'a customer with one order' );
} );

it( 'the total of an order keeps one separator, also above a thousand', function () {
	$shown = function ( $sep, $decimal, $thousand, $price ) {
		settings( array( 'total_decimal_sep' => $sep ) );
		update_option( 'woocommerce_price_decimal_sep', $decimal );
		update_option( 'woocommerce_price_thousand_sep', $thousand );
		ob_start();
		ORDELIST_Order_Total::render( order( array( array( product( 'Dear', $price ) ) ) ) );
		$html = ob_get_clean();
		preg_match( '/data-copy="([^"]*)"/', $html, $copy );
		return array( preg_replace( '/[^\d.,]/', '', wp_strip_all_tags( html_entity_decode( $html ) ) ), $copy[1] );
	};
	same( array( '1234,50', '1234,50' ), $shown( ',', '.', ',', 1234.5 ), 'comma instead of the dot of the shop' );
	same( array( '1,234.50', '1234.50' ), $shown( '.', '.', ',', 1234.5 ), 'as in the shop' );
	same( array( '12.50', '12.50' ), $shown( '.', ',', '.', 12.5 ), 'dot instead of the comma of the shop' );
} );
