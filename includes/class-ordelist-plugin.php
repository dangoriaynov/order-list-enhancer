<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Точка входу: реєстрація налаштувань + підвантаження ассетів на екрані замовлень.
 */
class ORDELIST_Plugin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		ORDELIST_Settings_Page::init();
		ORDELIST_Duplicates::init();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( 'ORDELIST_Order_Total', 'render' ) );
		add_action( 'wp_ajax_ordelist_group_details', array( $this, 'ajax_group_details' ) );
		add_action( 'wp_ajax_ordelist_save_bulk_actions', array( $this, 'ajax_save_bulk_actions' ) );

		// Нормализация на телефон - само за показване (view context); БД не се пипа.
		$opts = ORDELIST_Settings::get();
		if ( ORDELIST_Settings::is_yes( $opts, 'normalize_phone' ) ) {
			$cc   = preg_replace( '/\D+/', '', (string) $opts['phone_cc'] );
			$norm = function ( $v ) use ( $cc ) {
				return ORDELIST_Phone::normalize( $v, $cc );
			};
			add_filter( 'woocommerce_order_get_billing_phone', $norm, 20 );
			add_filter( 'woocommerce_order_get_shipping_phone', $norm, 20 );
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'extras_enabled' ) ) {
			ORDELIST_Extras::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'phone_validate_enabled' ) ) {
			ORDELIST_Phone_Checkout::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'delivery_notice_enabled' ) ) {
			ORDELIST_Delivery_Notice::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'dup_guard_enabled' ) ) {
			ORDELIST_Dup_Guard::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'print_stock_enabled' ) ) {
			ORDELIST_Print_Stock::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'warranty_enabled' ) ) {
			ORDELIST_Warranty::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'forecast_enabled' ) ) {
			ORDELIST_Forecast_Admin::init();
		}
		if ( ORDELIST_Settings::is_yes( $opts, 'list_comments_enabled' ) ) {
			ORDELIST_Order_Comments::init();
		}
	}

	/**
	 * AJAX: връща детайлите на поръчките от една група (по подадени ID-та).
	 */
	public function ajax_group_details() {
		check_ajax_referer( 'ordelist_group_details', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$raw = isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '';
		$ids = array_filter( array_map( 'intval', explode( ',', $raw ) ) );
		$ids = array_slice( $ids, 0, 200 );
		wp_send_json_success( ORDELIST_Duplicates::details_for_ids( $ids ) );
	}

	/**
	 * AJAX: зберігає список групових дій (value=>label), зібраний JS-ом з екрана замовлень,
	 * щоб сторінка налаштувань могла показати їх у випадаючому списку.
	 */
	public function ajax_save_bulk_actions() {
		check_ajax_referer( 'ordelist_bulk_actions', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$raw = isset( $_POST['actions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['actions'] ) ) : '';
		$map = json_decode( $raw, true );
		if ( ! is_array( $map ) ) {
			wp_send_json_error( array( 'message' => 'bad' ), 400 );
		}
		$clean = array();
		$i     = 0;
		foreach ( $map as $val => $label ) {
			if ( ++$i > 100 ) {
				break;
			}
			$val = sanitize_text_field( (string) $val );
			if ( '' === $val || '-1' === $val ) {
				continue;
			}
			// Labels come from other plugins and some carry emoji. On a database whose
			// option columns are still utf8mb3, wpdb rejects the whole row for a 4-byte
			// character and the cache would silently never populate; drop them instead.
			// This value only feeds a dropdown, so losing an ornament costs nothing.
			$clean[ $val ] = preg_replace( '/[\x{10000}-\x{10FFFF}]/u', '', sanitize_text_field( (string) $label ) );
		}
		update_option( ORDELIST_Settings::BULK_ACTIONS, $clean, false );
		wp_send_json_success();
	}

	/**
	 * Повертає контекст екрана: 'list' (список), 'edit' (редагування) або '' (інше).
	 * HPOS використовує один screen id для обох - розрізняємо за ?action=edit.
	 */
	private function screen_context() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return '';
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return '';
		}
		if ( 'woocommerce_page_wc-orders' === $screen->id ) {
			$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return ( 'edit' === $action || 'new' === $action ) ? 'edit' : 'list';
		}
		if ( 'edit-shop_order' === $screen->id ) {
			return 'list';
		}
		if ( 'shop_order' === $screen->id ) {
			return 'edit';
		}
		return '';
	}

	public function enqueue() {
		$context = $this->screen_context();
		if ( '' === $context || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$opts = ORDELIST_Settings::get();
		$data = ( 'list' === $context ) ? $this->list_data( $opts ) : $this->edit_data( $opts );
		if ( ! $data ) {
			return;
		}
		$total_color = ORDELIST_Settings::is_yes( $opts, 'total_color_enabled' );

		$data['context']             = $context;
		$data['phone']               = array(
			'on' => ORDELIST_Settings::is_yes( $opts, 'normalize_phone' ),
			'cc' => $opts['phone_cc'],
		);
		$data['flags']['dupColor']   = ORDELIST_Settings::is_yes( $opts, 'dup_color_enabled' );
		$data['flags']['dupBadge']   = ORDELIST_Settings::is_yes( $opts, 'dup_badge_enabled' );
		$data['palette']             = array( '#d63638', '#b26a00', '#7a4ce0', '#1a7a3c', '#0a6b9c', '#c2185b', '#00796b', '#5d4037' );
		$data['ajax']                = array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'ordelist_group_details' ),
		);
		$data['totalColor']['on']    = $total_color;
		$data['totalColor']['rules'] = $total_color ? ORDELIST_Order_Color::for_js( $opts )['rules'] : array();
		$data['priceFormat']         = array(
			'decimal'  => wc_get_price_decimal_separator(),
			'thousand' => wc_get_price_thousand_separator(),
		);
		if ( $data['flags']['shipping'] ) {
			$data['shipping'] = ORDELIST_Shipping::for_js( $opts );
		}
		$data['i18n'] = self::script_texts();

		wp_enqueue_style( 'ordelist-admin', ORDELIST_URL . 'assets/css/ole-admin.css', array(), ORDELIST_VERSION );
		$admin_deps = array();
		if ( $total_color ) {
			wp_enqueue_script( 'ordelist-order-color', ORDELIST_URL . 'assets/js/ole-order-color.js', array(), ORDELIST_VERSION, true );
			$admin_deps[] = 'ordelist-order-color';
		}
		wp_enqueue_script( 'ordelist-admin', ORDELIST_URL . 'assets/js/ole-admin.js', $admin_deps, ORDELIST_VERSION, true );
		wp_localize_script( 'ordelist-admin', 'ORDELIST_DATA', $data );
	}

	/** What only the orders list needs; null when nothing is on. */
	private function list_data( $opts ) {
		// The row coloring and the badge are separate settings. With both off there
		// is nothing to draw from a scan, so the scan itself is skipped.
		$duplicates = ORDELIST_Settings::is_yes( $opts, 'dup_enabled' )
			&& ( ORDELIST_Settings::is_yes( $opts, 'dup_color_enabled' ) || ORDELIST_Settings::is_yes( $opts, 'dup_badge_enabled' ) );
		$shipping   = ORDELIST_Settings::is_yes( $opts, 'ship_enabled' );
		$fold       = ORDELIST_Settings::is_yes( $opts, 'filters_collapse_enabled' );
		$one_by_one = ORDELIST_Settings::is_yes( $opts, 'seq_open_enabled' );
		$phones     = ORDELIST_Settings::is_yes( $opts, 'phone_validate_enabled' );
		$bulk       = (string) $opts['bulk_default_action'];
		if ( ! $duplicates && ! $shipping && ! $fold && ! $one_by_one && ! $phones && '' === $bulk && ! ORDELIST_Settings::is_yes( $opts, 'total_color_enabled' ) ) {
			return null;
		}

		$data = array(
			'flags'       => array(
				'duplicates'  => $duplicates,
				'shipping'    => $shipping,
				'foldFilters' => $fold,
			),
			'bulkDefault' => $bulk,
			'bulkCache'   => (object) ORDELIST_Settings::bulk_actions(),
			'bulkNonce'   => wp_create_nonce( 'ordelist_bulk_actions' ),
			'seqOpen'     => array(
				'enabled'  => $one_by_one,
				'interval' => (int) $opts['seq_open_interval'],
			),
		);
		if ( $duplicates ) {
			$built          = ORDELIST_Duplicates::build( $opts );
			$data['map']    = (object) $built['map'];
			$data['groups'] = (object) $built['groups'];
		}
		if ( $phones ) {
			$data['phoneInvalid'] = array_map( 'strval', ORDELIST_Phone_Checkout::invalid_order_ids() );
		}
		return $data;
	}

	/** What only the order screen needs; null when nothing is on. */
	private function edit_data( $opts ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order_id    = absint( $_GET['id'] ?? $_GET['post'] ?? 0 );
		$shipping    = ORDELIST_Settings::is_yes( $opts, 'ship_color_edit' );
		$total_color = ORDELIST_Settings::is_yes( $opts, 'total_color_enabled' );
		$copy        = array(
			'name'  => ORDELIST_Settings::is_yes( $opts, 'copy_name' ),
			'phone' => ORDELIST_Settings::is_yes( $opts, 'copy_phone' ),
			'total' => ORDELIST_Settings::is_yes( $opts, 'copy_total' ),
		);
		$group       = null;
		if ( $order_id && ORDELIST_Settings::is_yes( $opts, 'dup_enabled' ) && ORDELIST_Settings::is_yes( $opts, 'dup_badge_enabled' ) ) {
			$built = ORDELIST_Duplicates::build( $opts );
			$group = $built['groups'][ $built['map'][ $order_id ]['g'] ?? 0 ] ?? null;
		}
		$phones = ORDELIST_Settings::is_yes( $opts, 'normalize_phone' );
		if ( ! $shipping && ! $total_color && ! array_filter( $copy ) && ! $group && ! $phones ) {
			return null;
		}

		$data = array(
			'flags' => array(
				'shipping' => $shipping,
				'copy'     => $copy,
			),
		);
		if ( $group ) {
			$data['editGroup'] = $group; // за да отворим същия модал като в списъка
		}
		$order = ( $total_color && $order_id ) ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			$data['totalColor'] = array( 'orderTotal' => (float) $order->get_total() );
		}
		return $data;
	}

	private static function script_texts() {
		return array(
			/* translators: %s: number of orders. */
			'badge'       => __( 'customer · %s orders', 'ordelist' ),
			/* translators: %s: matching criteria (phone, name, etc.). */
			'badgeTitle'  => __( "Show this customer's orders. Matches: %s", 'ordelist' ),
			/* translators: %s: number of orders. */
			'dupBadge'    => __( 'duplicate · %s orders', 'ordelist' ),
			/* translators: %s: number of orders. */
			'ordersCount' => __( '%s orders', 'ordelist' ),
			/* translators: %s: date of the first order. */
			'since'       => __( 'first on %s', 'ordelist' ),
			'close'       => __( 'Close', 'ordelist' ),
			'noItems'     => __( '-', 'ordelist' ),
			/* translators: %s: delivery method label. */
			'shipTitle'   => __( 'Delivery: %s', 'ordelist' ),
			'loading'     => __( 'Loading…', 'ordelist' ),
			'error'       => __( 'Failed to load.', 'ordelist' ),
			'copy'        => __( 'Copy', 'ordelist' ),
			'copied'      => __( 'Copied', 'ordelist' ),
			'phoneBadge'  => __( 'invalid phone', 'ordelist' ),
			/* translators: %s: number of selected orders. */
			'seqOpen'     => __( 'Open selected (%s)', 'ordelist' ),
			'seqStop'     => __( 'Stop', 'ordelist' ),
			'seqSec'      => __( 'sec', 'ordelist' ),
			/* translators: %1$s: current number, %2$s: total. */
			'seqProgress' => __( 'Opening %1$s / %2$s…', 'ordelist' ),
			/* translators: %s: number of orders opened. */
			'seqDone'     => __( 'Done (%s)', 'ordelist' ),
			'filters'     => __( 'Search and filters', 'ordelist' ),
			'filtersOn'   => __( 'Search and filters (in use)', 'ordelist' ),
			'seqNone'     => __( 'Select some orders first.', 'ordelist' ),
			'seqBlocked'  => __( 'Pop-ups are blocked - allow them for this site, then try again.', 'ordelist' ),
		);
	}
}
