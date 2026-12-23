<?php
/** Registers and runs the integration tests. */
class Shop_Tests {

	public static $file  = '';
	public static $mails = array();
	private static $tests = array();

	public static function add( $contract, callable $body ) {
		self::$tests[ self::$file . ': ' . $contract ] = $body;
	}

	public static function run( $only, $storage ) {
		global $wpdb;
		add_filter(
			'pre_wp_mail',
			function ( $done, $mail ) {
				Shop_Tests::$mails[] = $mail;
				return true;
			},
			10,
			2
		);
		$start = microtime( true );
		$ran   = 0;
		$bad   = 0;
		foreach ( self::$tests as $name => $body ) {
			if ( '' !== $only && false === strpos( $name, $only ) ) {
				continue;
			}
			++$ran;
			self::$mails = array();
			$wpdb->query( 'START TRANSACTION' );
			try {
				$body();
			} catch ( Throwable $e ) {
				++$bad;
				$at = $e instanceof Shop_Test_Failure ? $e->getTrace()[1] : array( 'file' => $e->getFile(), 'line' => $e->getLine() );
				echo "FAIL $name\n     {$e->getMessage()}\n     {$at['file']}:{$at['line']}\n";
			}
			$wpdb->query( 'ROLLBACK' );
			wp_cache_flush();
			$_POST    = array();
			$_REQUEST = array();
			if ( WC()->session ) {
				WC()->session->destroy_session();
				WC()->cart->empty_cart();
			}
		}
		printf( "%s orders: %d tests, %d failed, %.1f s\n", $storage, $ran, $bad, microtime( true ) - $start );
		return $bad || ! $ran ? 1 : 0;
	}
}

class Shop_Test_Failure extends Exception {}

function it( $contract, callable $body ) {
	Shop_Tests::add( $contract, $body );
}

function same( $expected, $actual, $what ) {
	if ( $expected !== $actual ) {
		fail_test( $what . ': expected ' . wp_json_encode( $expected, JSON_UNESCAPED_UNICODE ) . ', got ' . wp_json_encode( $actual, JSON_UNESCAPED_UNICODE ) );
	}
}

function contains( $needle, $haystack, $what ) {
	if ( false === strpos( (string) $haystack, (string) $needle ) ) {
		fail_test( "$what: \"$needle\" is not in \"$haystack\"" );
	}
}

function fail_test( $why ) {
	throw new Shop_Test_Failure( $why );
}

function settings( array $changes ) {
	update_option( ORDELIST_Settings::OPTION, array_merge( ORDELIST_Settings::get(), $changes ) );
}

function product( $name = 'Product', $price = 10, array $props = array() ) {
	$p = new WC_Product_Simple();
	$p->set_props( array_merge( array( 'name' => $name, 'regular_price' => $price, 'price' => $price, 'status' => 'publish' ), $props ) );
	$p->save();
	return $p;
}

/** A variable product; returns its variations. */
function variations( $name, array $options ) {
	$attribute = new WC_Product_Attribute();
	$attribute->set_name( 'Size' );
	$attribute->set_options( $options );
	$attribute->set_variation( true );
	$parent = new WC_Product_Variable();
	$parent->set_props( array( 'name' => $name, 'status' => 'publish', 'attributes' => array( $attribute ) ) );
	$parent->save();
	return array_map(
		function ( $option ) use ( $parent ) {
			$v = new WC_Product_Variation();
			$v->set_props( array( 'parent_id' => $parent->get_id(), 'attributes' => array( 'size' => $option ), 'regular_price' => 10, 'status' => 'publish' ) );
			$v->save();
			return $v;
		},
		$options
	);
}

/**
 * An order that is still being placed.
 *
 * @param array $lines [ product, quantity ] pairs.
 * @param array $props WC_Order props, e.g. billing_phone.
 */
function order( array $lines = array(), array $props = array() ) {
	$order = new WC_Order();
	foreach ( $lines as $line ) {
		$order->add_product( $line[0], $line[1] ?? 1 );
	}
	$order->set_props( array_merge( array( 'status' => 'pending', 'billing_phone' => '0888123456' ), $props ) );
	$order->calculate_totals( false );
	$order->save();
	return $order;
}

/** What the classic checkout fires once the order is created. */
function place( WC_Order $order ) {
	do_action( 'woocommerce_checkout_order_processed', $order->get_id(), array(), $order );
	return wc_get_order( $order->get_id() );
}

function move( WC_Order $order, $status ) {
	$order = wc_get_order( $order->get_id() );
	$order->update_status( $status );
	return wc_get_order( $order->get_id() );
}

/** What the server answers to an admin-ajax request. */
function ajax( $action, $nonce_of, array $fields = array() ) {
	$nonce    = wp_create_nonce( $nonce_of );
	$_POST    = array_merge( $fields, array( 'nonce' => $nonce ) );
	$_REQUEST = $_POST;
	$stop     = function () {
		return function () {
			throw new RuntimeException( 'answered' );
		};
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $stop );
	ob_start();
	try {
		do_action( 'wp_ajax_' . $action );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	$answer = json_decode( ob_get_clean(), true );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $stop );
	return $answer;
}

function as_shop_manager() {
	$id = wp_insert_user( array( 'user_login' => 'manager' . wp_rand(), 'user_pass' => 'x', 'role' => 'shop_manager' ) );
	wp_set_current_user( $id );
}
