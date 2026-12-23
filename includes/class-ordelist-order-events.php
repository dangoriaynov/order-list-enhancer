<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The moments when what an order takes from the stock may change. */
class ORDELIST_Order_Events {

	/**
	 * @param callable $reconcile Gets the WC_Order; must do nothing when all is counted already.
	 */
	public static function listen( callable $reconcile, $priority ) {
		$handle = function ( $order ) use ( $reconcile ) {
			$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
			if ( $order instanceof WC_Order ) {
				$reconcile( $order );
			}
		};
		foreach ( array(
			'woocommerce_checkout_order_processed',
			'woocommerce_store_api_checkout_order_processed',
			'woocommerce_order_status_changed',
			'woocommerce_trash_order',
			'woocommerce_untrash_order',
		) as $hook ) {
			add_action( $hook, $handle, $priority, 1 );
		}
	}
}
