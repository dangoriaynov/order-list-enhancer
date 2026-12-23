<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Сторінка партій з термінами придатності + AJAX (додати / зберегти / видалити).
 */
class ORDELIST_Warranty_Admin {

	const SLUG = 'ordelist-warranty';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_ordelist_wr_add', array( __CLASS__, 'ajax_add' ) );
		add_action( 'wp_ajax_ordelist_wr_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_ordelist_wr_delete', array( __CLASS__, 'ajax_delete' ) );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Warranty dates', 'ordelist' ),
			__( 'Warranty dates', 'ordelist' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	private static function is_screen() {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && false !== strpos( (string) $s->id, self::SLUG );
	}

	public static function assets( $hook ) {
		if ( ! self::is_screen() ) {
			return;
		}
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'ordelist-warranty', ORDELIST_URL . 'assets/css/ole-warranty.css', array(), ORDELIST_VERSION );
		wp_enqueue_style( 'ordelist-datepicker', ORDELIST_URL . 'assets/css/ole-datepicker.css', array(), ORDELIST_VERSION );
		wp_enqueue_script( 'ordelist-datepicker', ORDELIST_URL . 'assets/js/ole-datepicker.js', array( 'jquery', 'jquery-ui-datepicker' ), ORDELIST_VERSION, true );
		wp_enqueue_script( 'ordelist-product-search', ORDELIST_URL . 'assets/js/ole-product-search.js', array( 'jquery', 'wc-enhanced-select' ), ORDELIST_VERSION, true );
		wp_enqueue_script( 'ordelist-warranty', ORDELIST_URL . 'assets/js/ole-warranty.js', array( 'jquery', 'wc-enhanced-select', 'ordelist-datepicker', 'ordelist-product-search' ), ORDELIST_VERSION, true );
		wp_localize_script(
			'ordelist-warranty',
			'ORDELIST_WR',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ordelist_wr' ),
				'i18n'    => array(
					'error'   => __( 'Failed.', 'ordelist' ),
					'confirm' => __( 'Delete this batch?', 'ordelist' ),
					'save'    => __( 'Save', 'ordelist' ),
					'del'     => __( 'Delete', 'ordelist' ),
				),
			)
		);
	}

	private static function guard() {
		check_ajax_referer( 'ordelist_wr', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
	}

	/** '' або валідна календарна дата Y-m-d (делегує в чистий шар). */
	private static function clean_date( $raw ) {
		return ORDELIST_Warranty_Calc::clean_date( $raw );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- every handler verifies the nonce first via self::guard() (check_ajax_referer).
	public static function ajax_add() {
		self::guard();
		$picked = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
		$expiry = isset( $_POST['expiry'] ) ? self::clean_date( sanitize_text_field( wp_unslash( $_POST['expiry'] ) ) ) : '';
		$qty    = isset( $_POST['qty'] ) ? (int) $_POST['qty'] : 0;
		$note   = isset( $_POST['note'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['note'] ) ), 0, 200 ) : '';
		$p      = $picked ? wc_get_product( $picked ) : null;
		if ( ! $p || '' === $expiry ) {
			wp_send_json_error( array( 'message' => 'bad_input' ), 400 );
		}
		if ( $p->is_type( 'variable' ) ) {
			wp_send_json_error( array( 'message' => 'variable_parent' ), 400 ); // партії ведуться на варіаціях
		}
		if ( $p->is_type( 'variation' ) ) {
			$product_id   = (int) $p->get_parent_id();
			$variation_id = (int) $p->get_id();
		} else {
			$product_id   = (int) $p->get_id();
			$variation_id = 0;
		}
		$id = ORDELIST_Warranty_Store::add_batch( $product_id, $variation_id, $expiry, $qty, $note );
		ORDELIST_Warranty::run_check(); // нова партія може вже бути у вікні - маркуємо/шлемо одразу
		$row = ORDELIST_Warranty_Store::get_batch( $id );
		wp_send_json_success(
			array(
				'id'           => $id,
				'name'         => ORDELIST_Warranty::target_name( $row ),
				'url'          => get_edit_post_link( $product_id, 'raw' ),
				'expiry'       => $row['expiry'],
				'qty'          => (int) $row['qty'],
				'note'         => $row['note'],
				'status'       => self::status_class( $row ),
				'status_label' => self::status_label( $row ),
			)
		);
	}

	public static function ajax_save() {
		self::guard();
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$expiry = isset( $_POST['expiry'] ) ? self::clean_date( sanitize_text_field( wp_unslash( $_POST['expiry'] ) ) ) : '';
		$qty    = isset( $_POST['qty'] ) ? (int) $_POST['qty'] : 0;
		$note   = isset( $_POST['note'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['note'] ) ), 0, 200 ) : '';
		$was    = isset( $_POST['was'] ) && is_numeric( $_POST['was'] ) ? (int) $_POST['was'] : null;
		if ( ! $id || '' === $expiry ) {
			wp_send_json_error( array( 'message' => 'bad_input' ), 400 );
		}
		if ( ! ORDELIST_Warranty_Store::update_batch( $id, $expiry, $qty, $note, $was ) ) {
			wp_send_json_error( array( 'message' => 'not_found' ), 404 );
		}
		ORDELIST_Warranty::run_check(); // зміна дати могла переозброїти сповіщення
		$row = ORDELIST_Warranty_Store::get_batch( $id );
		wp_send_json_success(
			array(
				'qty'          => (int) $row['qty'],
				'status'       => self::status_class( $row ),
				'status_label' => self::status_label( $row ),
			)
		);
	}

	public static function ajax_delete() {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( $id ) {
			ORDELIST_Warranty_Store::delete_batch( $id );
		}
		wp_send_json_success();
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	/**
	 * CSS-клас рядка: мінус/прострочено → червоний, нуль → сірий, у вікні → жовтий.
	 *
	 * @param array      $row   рядок партії.
	 * @param array|null $o     налаштування (щоб не мерджити їх у кожному рядку таблиці); null → підтягнути самому.
	 * @param string|null $today Y-m-d; null → current_time( 'Y-m-d' ).
	 */
	public static function status_class( $row, $o = null, $today = null ) {
		if ( (int) $row['qty'] < 0 ) {
			return 'ole-wr-expired';
		}
		if ( 0 === (int) $row['qty'] ) {
			return 'ole-wr-zero';
		}
		$o      = null === $o ? ORDELIST_Settings::get() : $o;
		$today  = null === $today ? current_time( 'Y-m-d' ) : $today;
		$status = ORDELIST_Warranty_Calc::status( (string) $row['expiry'], $today, (int) $o['warranty_days'] );
		if ( 'expired' === $status ) {
			return 'ole-wr-expired';
		}
		if ( 'soon' === $status ) {
			return 'ole-wr-soon';
		}
		return '';
	}

	/** Текстова мітка статусу (колонка «Статус» + доступність) - той самий пріоритет, що й у status_class(). */
	public static function status_label( $row, $o = null, $today = null ) {
		if ( (int) $row['qty'] < 0 ) {
			return __( 'Below zero', 'ordelist' ); // more was sold than was ever entered
		}
		if ( 0 === (int) $row['qty'] ) {
			return __( 'Sold out', 'ordelist' );
		}
		$o      = null === $o ? ORDELIST_Settings::get() : $o;
		$today  = null === $today ? current_time( 'Y-m-d' ) : $today;
		$status = ORDELIST_Warranty_Calc::status( (string) $row['expiry'], $today, (int) $o['warranty_days'] );
		if ( 'expired' === $status ) {
			return __( 'Expired', 'ordelist' );
		}
		if ( 'soon' === $status ) {
			return __( 'Expiring soon', 'ordelist' );
		}
		return '-';
	}

	public static function render() {
		ORDELIST_Warranty::run_check(); // фолбек, якщо cron не спрацював
		$rows  = ORDELIST_Warranty_Store::all_batches();
		$gaps  = self::targets_without_batches();
		$o     = ORDELIST_Settings::get(); // рахуємо один раз, а не в кожному рядку таблиці
		$today = current_time( 'Y-m-d' );
		?>
		<div class="wrap ole-wr-wrap">
			<h1><?php esc_html_e( 'Warranty dates', 'ordelist' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Batches of stock with their "valid until" dates. Sales reduce the oldest batch first; cancelled or refunded orders put the units back.', 'ordelist' ); ?></p>
			<table class="widefat striped ole-wr-table">
				<thead><tr>
					<th><?php esc_html_e( 'Product', 'ordelist' ); ?></th>
					<th style="width:160px"><?php esc_html_e( 'Valid until', 'ordelist' ); ?></th>
					<th style="width:110px"><?php esc_html_e( 'Quantity', 'ordelist' ); ?></th>
					<th><?php esc_html_e( 'Note', 'ordelist' ); ?></th>
					<th style="width:110px"><?php esc_html_e( 'Status', 'ordelist' ); ?></th>
					<th style="width:170px"><?php esc_html_e( 'Actions', 'ordelist' ); ?></th>
				</tr></thead>
				<tbody>
					<tr class="ole-wr-new">
						<td><select class="ole-psearch ole-wr-product" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'ordelist' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-exclude_type="variable" style="width:100%"></select></td>
						<td><input type="hidden" class="ole-wr-expiry ole-date"/></td>
						<td><input type="number" step="1" class="ole-wr-qty" value="0" style="width:80px"/></td>
						<td><input type="text" class="ole-wr-note regular-text" maxlength="200" placeholder="<?php esc_attr_e( 'Note (lot number…)', 'ordelist' ); ?>"/></td>
						<td></td>
						<td><button type="button" class="button button-primary ole-wr-add" disabled><?php esc_html_e( 'Add', 'ordelist' ); ?></button></td>
					</tr>
				<?php foreach ( $rows as $r ) : ?>
					<tr class="<?php echo esc_attr( self::status_class( $r, $o, $today ) ); ?>" data-id="<?php echo esc_attr( $r['id'] ); ?>">
						<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $r['product_id'], 'raw' ) ); ?>"><?php echo esc_html( ORDELIST_Warranty::target_name( $r ) ); ?></a></td>
						<td><input type="hidden" class="ole-wr-expiry ole-date" value="<?php echo esc_attr( $r['expiry'] ); ?>"/></td>
						<td><input type="number" step="1" class="ole-wr-qty" value="<?php echo esc_attr( (string) (int) $r['qty'] ); ?>" style="width:80px"/></td>
						<td><input type="text" class="ole-wr-note regular-text" maxlength="200" value="<?php echo esc_attr( $r['note'] ); ?>"/></td>
						<td class="ole-wr-status"><?php echo esc_html( self::status_label( $r, $o, $today ) ); ?></td>
						<td>
							<button type="button" class="button ole-wr-save"><?php esc_html_e( 'Save', 'ordelist' ); ?></button>
							<button type="button" class="button ole-wr-delete" aria-label="<?php esc_attr_e( 'Delete', 'ordelist' ); ?>">&times;</button>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<details class="ole-wr-gaps">
				<summary><?php echo esc_html( sprintf( /* translators: %d: number of products/variations without batches. */ __( 'Products without batch data (%d)', 'ordelist' ), count( $gaps ) ) ); ?></summary>
				<ul>
					<?php foreach ( $gaps as $g ) : ?>
						<li><a href="<?php echo esc_url( $g['url'] ); ?>"><?php echo esc_html( $g['name'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</details>
		</div>
		<?php
	}

	/** Опубліковані НЕваріативні товари та окремі опубліковані варіації без жодної партії. */
	private static function targets_without_batches() {
		$covered  = ORDELIST_Warranty_Store::covered_targets();
		$out      = array();
		$products = wc_get_products(
			array(
				'limit'  => -1,
				'status' => 'publish',
			)
		);
		foreach ( $products as $p ) {
			if ( $p->is_type( 'variable' ) ) {
				foreach ( $p->get_children() as $vid ) {
					$v = wc_get_product( $vid );
					if ( ! $v || 'publish' !== $v->get_status() || isset( $covered[ 'v' . (int) $vid ] ) ) {
						continue;
					}
					$out[] = array(
						'name' => wp_strip_all_tags( $v->get_formatted_name() ),
						'url'  => (string) get_edit_post_link( (int) $p->get_id(), 'raw' ),
					);
				}
			} elseif ( ! isset( $covered[ 'p' . (int) $p->get_id() ] ) ) {
				$out[] = array(
					'name' => wp_strip_all_tags( $p->get_formatted_name() ),
					'url'  => (string) get_edit_post_link( (int) $p->get_id(), 'raw' ),
				);
			}
		}
		return $out;
	}
}
