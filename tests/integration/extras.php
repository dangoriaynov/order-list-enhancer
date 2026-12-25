<?php
// Paid extras and combos become product lines without moving a cent.

function map_extra( $label, $product_id ) {
	settings( array( 'extras_map' => array( array( 'match' => $label, 'product' => $product_id ) ) ) );
}

function map_combo( $combo, $base, $part_id, $qty = 1 ) {
	settings( array( 'combo_map' => array( array( 'combo' => $combo->get_id(), 'base' => $base->get_id(), 'product' => $part_id, 'qty' => $qty ) ) ) );
}

/** An order whose product line carries Product Add-Ons: [ label => price ]. */
function order_with_addons( $product, $line_total, array $addons ) {
	$order = order( array( array( $product ) ) );
	$item  = current( $order->get_items() );
	$item->set_props( array( 'subtotal' => $line_total, 'total' => $line_total ) );
	$ids = array();
	foreach ( $addons as $label => $price ) {
		$item->add_meta_data( 'Екстри', $label );
		$ids[] = array( 'key' => 'Екстри', 'value' => $label, 'id' => (string) count( $ids ), 'raw_value' => $label, 'raw_price' => $price, 'price_type' => 'flat_fee' );
	}
	$item->add_meta_data( '_pao_ids', $ids );
	$item->add_meta_data( '_pao_total', array_sum( $addons ) );
	$item->save();
	$order->calculate_totals( false );
	return wc_get_order( $order->get_id() );
}

/** An order with a Checkout Add-On, which arrives as a fee. */
function order_with_fee( $product, $name, $amount, $label = '' ) {
	$order = order( array( array( $product ) ) );
	$fee   = new WC_Order_Item_Fee();
	$fee->set_props( array( 'name' => $name, 'amount' => $amount, 'total' => $amount, 'tax_status' => 'none' ) );
	if ( $label ) {
		$fee->add_meta_data( '_wc_checkout_add_on_label', $label );
	}
	$order->add_item( $fee );
	$order->calculate_totals( false );
	$order->save();
	return wc_get_order( $order->get_id() );
}

/** [ [ product id, quantity, total ], ... ] */
function lines( WC_Order $order ) {
	return array_values(
		array_map(
			function ( $item ) {
				return array( $item->get_product_id(), $item->get_quantity(), wc_format_decimal( $item->get_total(), 2 ) );
			},
			wc_get_order( $order->get_id() )->get_items()
		)
	);
}

it( 'a mapped product add-on leaves its line and becomes a product', function () {
	$sold  = product( 'Sold' );
	$extra = product( 'Extra' );
	map_extra( '+ pH kit', $extra->get_id() );
	$order = place( order_with_addons( $sold, 7.5, array( '+ pH kit' => 1, '+ engraving' => 1.5 ) ) );

	same( array( array( $sold->get_id(), 1, '6.50' ), array( $extra->get_id(), 1, '1.00' ) ), lines( $order ), 'lines' );
	same( '7.50', $order->get_total(), 'order total' );
	$item = current( $order->get_items() );
	same( array( '+ engraving' ), wp_list_pluck( $item->get_meta( '_pao_ids' ), 'value' ), 'add-ons left on the line' );
	same( '+ engraving', $item->get_meta( 'Екстри' ), 'visible add-on' );
	same( 1.5, (float) $item->get_meta( '_pao_total' ), 'price of the add-ons left' );
} );

it( 'an add-on mapped later joins the ones the order screen already names', function () {
	$extra = product( 'Extra' );
	map_extra( '+ pH kit', $extra->get_id() );
	$order = place( order_with_addons( product( 'Sold' ), 7.5, array( '+ pH kit' => 1, '+ engraving' => 1.5 ) ) );
	map_extra( '+ engraving', $extra->get_id() );
	do_action( 'woocommerce_order_action_ordelist_convert_extras', $order );

	$item = current( wc_get_order( $order->get_id() )->get_items() );
	ob_start();
	ORDELIST_Extras::render_item_provenance( $item->get_id(), $item );
	$shown = ob_get_clean();
	contains( '+ pH kit', $shown, 'moved at the checkout' );
	contains( '+ engraving', $shown, 'moved by the action' );
} );

it( 'a mapped checkout add-on turns from a fee into a product', function () {
	$sold  = product( 'Sold' );
	$extra = product( 'Extra' );
	map_extra( 'Gift wrap', $extra->get_id() );
	$order = place( order_with_fee( $sold, 'Gift wrap', 5.5 ) );
	same( array( array( $sold->get_id(), 1, '10.00' ), array( $extra->get_id(), 1, '5.50' ) ), lines( $order ), 'lines' );
	same( 0, count( $order->get_items( 'fee' ) ), 'fees' );
	same( '15.50', $order->get_total(), 'order total' );
} );

it( '"2 бр" in an extra means two pieces for the price paid', function () {
	$sold  = product( 'Sold' );
	$extra = product( 'Extra' );
	map_extra( '+ 2 бр kit', $extra->get_id() );
	same( array( $extra->get_id(), 2, '3.00' ), lines( place( order_with_addons( $sold, 13, array( '+ 2 бр kit' => 3 ) ) ) )[1], 'product add-on' );
	map_extra( 'Kit', $extra->get_id() );
	same( array( $extra->get_id(), 2, '9.00' ), lines( place( order_with_fee( $sold, 'Kit', 9, '2 бр' ) ) )[1], 'checkout add-on' );
} );

it( 'the tax moves with the extra and its sum stays the same', function () {
	$sold  = product( 'Sold' );
	$extra = product( 'Extra' );
	map_extra( '+ kit', $extra->get_id() );
	$order = order_with_addons( $sold, 10, array( '+ kit' => 2.5 ) );
	$item  = current( $order->get_items() );
	$item->set_taxes( array( 'subtotal' => array( 7 => 2 ), 'total' => array( 7 => 2 ) ) );
	$item->save();
	$taxes = array_map(
		function ( $line ) {
			return wc_format_decimal( $line->get_total_tax(), 2 );
		},
		array_values( place( $order )->get_items() )
	);
	same( array( '1.50', '0.50' ), $taxes, 'tax per line' );
} );

it( 'an extra takes its share of the coupon along', function () {
	$sold  = product( 'Sold' );
	$extra = product( 'Extra' );
	map_extra( '+ kit', $extra->get_id() );
	$order = order_with_addons( $sold, 10, array( '+ kit' => 4 ) );
	$item  = current( $order->get_items() );
	$item->set_total( 5 );
	$item->save();
	$order->calculate_totals( false );
	$order = place( $order );
	same( array( array( $sold->get_id(), 1, '3.00' ), array( $extra->get_id(), 1, '2.00' ) ), lines( $order ), 'lines' );
	same( array( 6.0, 4.0 ), array_map( function ( $line ) { return (float) $line->get_subtotal(); }, array_values( $order->get_items() ) ), 'before the discount' );
	same( '5.00', $order->get_total(), 'order total' );
} );

it( 'a line the coupon made free stays free, and never goes below zero', function () {
	$sold  = product( 'Sold' );
	$extra = product( 'Extra' );
	map_extra( '+ kit', $extra->get_id() );
	$order = order_with_addons( $sold, 10, array( '+ kit' => 4 ) );
	$item  = current( $order->get_items() );
	$item->set_total( 0 );
	$item->save();
	same( array( array( $sold->get_id(), 1, '0.00' ), array( $extra->get_id(), 1, '0.00' ) ), lines( place( $order ) ), 'free line' );

	$order = place( order_with_addons( $sold, 3, array( '+ kit' => 4 ) ) );
	same( array( array( $sold->get_id(), 1, '3.00' ) ), lines( $order ), 'an extra dearer than its line' );
} );

it( 'an extra whose product is gone stays as it was sold', function () {
	$sold = product( 'Sold' );
	map_extra( '+ kit', 999999999 );
	$order = place( order_with_addons( $sold, 7.5, array( '+ kit' => 1.5 ) ) );
	same( array( array( $sold->get_id(), 1, '7.50' ) ), lines( $order ), 'lines' );
	same( '+ kit', current( $order->get_items() )->get_meta( 'Екстри' ), 'visible add-on' );

	$order = place( order_with_fee( $sold, '+ kit', 5.5 ) );
	same( 1, count( $order->get_items( 'fee' ) ), 'fees' );
	same( '15.50', $order->get_total(), 'order total' );
} );

it( 'a combo is split by catalogue prices, with its stock and cost', function () {
	$combo = product( 'Combo', 10, array( 'manage_stock' => true, 'stock_quantity' => 49 ) );
	$base  = product( 'Base', 7, array( 'manage_stock' => true, 'stock_quantity' => 50 ) );
	$part  = product( 'Part', 2.05, array( 'manage_stock' => true, 'stock_quantity' => 100 ) );
	update_post_meta( $base->get_id(), '_wc_cog_cost', '5.68' );
	update_post_meta( $part->get_id(), '_wc_cog_cost', '0.05' );
	map_combo( $combo, $base, $part->get_id() );
	$stock = function () use ( $combo, $base, $part ) {
		return array_map(
			function ( $p ) {
				return wc_get_product( $p->get_id() )->get_stock_quantity();
			},
			array( $combo, $base, $part )
		);
	};

	// WooCommerce has already taken the combo off the stock: 50 became 49.
	$order = order( array( array( $combo ) ) );
	$item  = current( $order->get_items() );
	$item->add_meta_data( '_wc_cog_item_total_cost', '5.73' );
	$item->add_meta_data( '_reduced_stock', 1 );
	$item->save();
	$order->update_meta_data( '_wc_cog_order_total_cost', '5.73' );
	$order->save();
	$order->get_data_store()->set_stock_reduced( $order, true );

	$order = place( wc_get_order( $order->get_id() ) );
	same( array( array( $base->get_id(), 1, '7.73' ), array( $part->get_id(), 1, '2.27' ) ), lines( $order ), 'lines' );
	same( '10.00', $order->get_total(), 'order total' );
	same( array( 50, 49, 99 ), $stock(), 'stock of combo, base, part' );

	list( $base_line, $part_line ) = array_values( $order->get_items() );
	same( array( 5.68, 0.05, 5.73 ), array( (float) $base_line->get_meta( '_wc_cog_item_total_cost' ), (float) $part_line->get_meta( '_wc_cog_item_total_cost' ), (float) $order->get_meta( '_wc_cog_order_total_cost' ) ), 'cost of base, part, order' );
	same( 'Combo', $part_line->get_meta( '_ordelist_addon_origin' )['label'], 'where the part came from' );

	same( 0, ORDELIST_Extras::convert( $order ), 'conversions on a repeated run' );
	same( 2, count( lines( $order ) ), 'lines after a repeated run' );

	move( move( $order, 'processing' ), 'cancelled' );
	same( array( 50, 50, 100 ), $stock(), 'stock of combo, base, part after cancelling' );
} );

it( 'two combos carry two parts and cost what they cost', function () {
	$combo = product( 'Combo', 10 );
	$base  = product( 'Base', 7 );
	$part  = product( 'Part', 2.05 );
	map_combo( $combo, $base, $part->get_id() );
	$got = lines( place( order( array( array( $combo, 2 ) ) ) ) );
	same( array( 2, 2 ), array( $got[0][1], $got[1][1] ), 'quantities' );
	same( '20.00', wc_format_decimal( $got[0][2] + $got[1][2], 2 ), 'sum of the lines' );
} );

it( 'a combo whose part is gone is left alone', function () {
	$combo = product( 'Combo', 10 );
	map_combo( $combo, product( 'Base', 7 ), 999999999 );
	same( array( array( $combo->get_id(), 1, '10.00' ) ), lines( place( order( array( array( $combo ) ) ) ) ), 'lines' );
} );

it( 'the order action splits an order placed before the mapping', function () {
	$combo = product( 'Combo', 10 );
	$part  = product( 'Part', 2 );
	$order = place( order( array( array( $combo ) ) ) );
	same( 1, count( lines( $order ) ), 'lines at checkout' );
	map_combo( $combo, product( 'Base', 7 ), $part->get_id() );
	do_action( 'woocommerce_order_action_ordelist_convert_extras', wc_get_order( $order->get_id() ) );
	same( 2, count( lines( $order ) ), 'lines after the action' );
} );

it( 'stickers and batches are taken for the products an order was split into', function () {
	$combo   = product( 'Combo', 10 );
	$base    = product( 'Base', 7 );
	$part    = product( 'Part', 2 );
	$sticker = ORDELIST_Print_Stock_Store::upsert_sticker( $part->get_id(), 'Part', 100 );
	$batch   = ORDELIST_Warranty_Store::add_batch( $part->get_id(), 0, '2031-01-01', 100, '' );
	map_combo( $combo, $base, $part->get_id(), 3 );
	place( order( array( array( $combo ) ) ) );
	same( 97, (int) ORDELIST_Print_Stock_Store::get_consumable( $sticker )['stock'], 'stickers' );
	same( 97, (int) ORDELIST_Warranty_Store::get_batch( $batch )['qty'], 'batch' );
} );

it( 'an order whose payment is tried again is split again', function () {
	$combo = product( 'Combo', 10 );
	$base  = product( 'Base', 7 );
	$part  = product( 'Part', 2 );
	map_combo( $combo, $base, $part->get_id() );
	WC()->cart->add_to_cart( $combo->get_id() );
	WC()->cart->calculate_totals();
	$checkout = function () {
		$id = WC()->checkout()->create_order( array( 'payment_method' => 'cod', 'billing_phone' => '0888123456' ) );
		WC()->session->set( 'order_awaiting_payment', $id );
		return place( wc_get_order( $id ) );
	};
	$first = $checkout();
	$again = $checkout(); // WooCommerce puts the lines of the basket back into the same order
	same( $first->get_id(), $again->get_id(), 'order' );
	same( array( $base->get_id(), $part->get_id() ), array_column( lines( $again ), 0 ), 'products' );
	same( '10.00', $again->get_total(), 'order total' );
} );

it( 'an order created over the API is split as well, one edited there is not', function () {
	wp_set_current_user( username_exists( 'admin' ) );
	$combo = product( 'Combo', 10 );
	$base  = product( 'Base', 7, array( 'manage_stock' => true, 'stock_quantity' => 50 ) );
	$part  = product( 'Part', 2, array( 'manage_stock' => true, 'stock_quantity' => 100 ) );
	map_combo( $combo, $base, $part->get_id() );
	$api = function ( $method, $path, array $body ) {
		$request = new WP_REST_Request( $method, '/wc/v3/orders' . $path );
		$request->set_body_params( $body );
		return rest_do_request( $request )->get_data();
	};
	$said = $api( 'POST', '', array( 'status' => 'pending', 'line_items' => array( array( 'product_id' => $combo->get_id(), 'quantity' => 2 ) ) ) );
	same( array( $base->get_id(), $part->get_id() ), array_column( $said['line_items'], 'product_id' ), 'products in the answer' );
	same( '20.00', $said['total'], 'order total' );
	$api( 'PUT', '/' . $said['id'], array( 'status' => 'processing' ) );
	same( array( 48, 98 ), array( wc_get_product( $base->get_id() )->get_stock_quantity(), wc_get_product( $part->get_id() )->get_stock_quantity() ), 'stock of base, part' );

	$old = order( array( array( $combo ) ) );
	$api( 'PUT', '/' . $old->get_id(), array( 'customer_note' => 'n' ) );
	same( array( $combo->get_id() ), array_column( lines( $old ), 0 ), 'an older order edited' );
} );
