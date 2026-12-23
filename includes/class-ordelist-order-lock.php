<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One request at a time accounts for an order: the payment callback and the thank-you page
 * often move the same order at the same moment.
 */
class ORDELIST_Order_Lock {

	const PREFIX = 'ordelist_lock_';
	const STALE  = 60; // seconds: the holder died
	const WAIT   = 10; // seconds

	private static $held = array();

	/** Runs $work with the order as it is in the database once the lock is ours. */
	public static function run( $order_id, callable $work ) {
		$order_id = (int) $order_id;
		$nested   = isset( self::$held[ $order_id ] );
		$token    = $nested ? '' : self::take( $order_id );
		try {
			$order = self::fresh( $order_id );
			return $order ? $work( $order ) : null;
		} finally {
			if ( '' !== $token ) {
				self::release( $order_id, $token );
			}
		}
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock is the unique key of the options table; the options API reads its cache first and cannot say who won.
	/** @return string token of the lock, '' when it could not be had in time */
	private static function take( $order_id ) {
		global $wpdb;
		$name  = self::PREFIX . $order_id;
		$token = time() . ':' . wp_generate_password( 12, false );
		$until = microtime( true ) + self::WAIT;
		do {
			if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, $name, $token ) ) ) {
				self::$held[ $order_id ] = true;
				return $token;
			}
			$holder = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
			if ( '' !== $holder && (int) $holder < time() - self::STALE ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $name, $holder ) );
				continue;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $until );
		return ''; // still counted: losing an order from the stock is no better than counting it twice
	}

	private static function release( $order_id, $token ) {
		global $wpdb;
		unset( self::$held[ $order_id ] );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::PREFIX . $order_id, $token ) );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	/** The order past this request's caches, which may hold it as it was before the wait. */
	private static function fresh( $order_id ) {
		clean_post_cache( $order_id );
		$store = WC_Data_Store::load( 'order' );
		if ( $store->has_callable( 'clear_cached_data' ) ) {
			$store->clear_cached_data( array( $order_id ) );
		}
		if ( class_exists( '\Automattic\WooCommerce\Caches\OrderCache' ) ) {
			wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( $order_id );
		}
		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) ) {
			return null;
		}
		$order->read_meta_data( true );
		return $order;
	}
}
