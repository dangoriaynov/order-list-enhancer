<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A page of the plugin in the WooCommerce menu. A child sets SLUG and NONCE and has render(). */
abstract class ORDELIST_Admin_Page {

	const SLUG  = '';
	const NONCE = '';

	protected static function add_to_menu( $title ) {
		add_submenu_page( 'woocommerce', $title, $title, 'manage_woocommerce', static::SLUG, array( static::class, 'render' ) );
	}

	/** Is this page the one being shown? */
	public static function is_screen() {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && false !== strpos( (string) $s->id, static::SLUG );
	}

	/** Ends an AJAX request that did not come from this page or this person may not make. */
	protected static function guard() {
		check_ajax_referer( static::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
	}

	protected static function enqueue_datepicker() {
		wp_enqueue_style( 'ordelist-datepicker', ORDELIST_URL . 'assets/css/ole-datepicker.css', array(), ORDELIST_VERSION );
		wp_enqueue_script( 'ordelist-datepicker', ORDELIST_URL . 'assets/js/ole-datepicker.js', array( 'jquery', 'jquery-ui-datepicker' ), ORDELIST_VERSION, true );
	}

	protected static function enqueue_product_search() {
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_script( 'ordelist-product-search', ORDELIST_URL . 'assets/js/ole-product-search.js', array( 'jquery', 'wc-enhanced-select' ), ORDELIST_VERSION, true );
	}
}
