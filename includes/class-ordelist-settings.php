<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Збереження/читання налаштувань (без UI).
 */
class ORDELIST_Settings {

	const OPTION       = 'ordelist_settings';
	const BULK_ACTIONS = 'ordelist_bulk_actions'; // cached value=>label map captured from the orders screen

	/** Межі числових налаштувань: спільні для форми, збереження й читання. */
	const LIMITS = array(
		'scan_limit'                        => array( 100, 5000 ),
		'dup_window_days'                   => array( 1, 60 ),
		'dup_guard_window_min'              => array( 1, 120 ), // minutes
		'seq_open_interval'                 => array( 1, 300 ), // seconds
		'print_stock_threshold_sticker'     => array( 0, 100000 ),
		'print_stock_threshold_instruction' => array( 0, 100000 ),
		'warranty_days'                     => array( 1, 365 ),
		'forecast_margin'                   => array( 0, 100 ),
	);

	public static function defaults() {
		return array(
			'dup_enabled'         => 'yes',
			'dup_color_enabled'   => 'yes', // обводка + заливка рядка повторного клієнта
			'dup_badge_enabled'   => 'yes', // бейдж «клієнт · N замовлень» + модалка деталей
			'match_mode'          => 'phone', // phone | names | name_phone
			'scan_limit'          => 1500,
			'dup_window_days'     => 3, // поръчки в рамките на N дни → флаг „дубликат"
			'ship_enabled'        => 'yes', // кольорування в списку замовлень
			'ship_color_edit'     => 'yes', // кольорування блоку адреси на сторінці редагування
			'ship_rules'          => array(), // [ ['keyword'=>..,'color'=>..,'label'=>..], ... ]
			'ship_default_color'  => '',
			'ship_default_label'  => '',
			'total_on_edit'       => 'yes',
			'total_decimal_sep'   => ',', // ',' or '.' for the order total under the address
			'copy_name'           => 'yes', // copy button: customer name (edit page)
			'copy_phone'          => 'yes', // copy button: phone (edit page)
			'copy_total'          => 'yes', // copy button: order total (edit page)
			'normalize_phone'     => 'no', // display-only phone normalization
			'phone_cc'            => '', // default country dial code (digits, e.g. 359)
			'bulk_default_action' => '', // pre-selected entry in the orders-list bulk-actions menu ('' = none)
			'extras_enabled'      => 'no', // convert mapped add-on extras into real product lines at order creation
			'extras_map'          => array(), // [ ['match'=>'<extra label>','product'=>123], ... ]
			'combo_map'           => array(), // [ ['combo'=>5102,'base'=>5103,'product'=>2191,'qty'=>1], ... ]
			'phone_validate_enabled' => 'no', // checkout phone-number validation
			'phone_validate_mode'    => 'warn', // 'warn' (allow + flag) | 'block' (stop order)
			'dup_guard_enabled'      => 'no', // checkout duplicate-order guard
			'dup_guard_mode'         => 'confirm', // 'confirm' (ask in modal) | 'block' (hard stop)
			'dup_guard_window_min'   => 5, // minutes window for "identical recent order"
			'total_color_enabled' => 'no', // ring orders whose total reaches a threshold
			'total_color_rules'   => array(), // [ ['threshold'=>float,'color'=>'#hex','label'=>''], ... ]
			'filters_collapse_enabled' => 'no', // fold the orders-list search and filter row into a toggle
			'seq_open_enabled'    => 'yes', // "open selected one-by-one" button on the orders list
			'seq_open_interval'   => 7, // default seconds between opened tabs
			'list_comments_enabled' => 'no', // show customer note + last admin note in the orders list
			'delivery_notice_enabled'   => 'no',  // highlight the orddd delivery-date field at checkout
			'delivery_notice_title'     => '',     // empty → translatable default
			'delivery_notice_body'      => '',     // empty → translatable default
			'delivery_vacation_enabled' => 'no',  // show the "we are away" banner
			'delivery_vacation_until'   => '',     // YYYY-MM-DD; empty/past → banner hidden
			'delivery_vacation_text'    => '',     // empty → translatable default; supports one %s (date)
			'print_stock_enabled'                => 'no',  // track printed stickers + instruction sheets
			'print_stock_threshold_sticker'      => 20,    // low threshold for stickers
			'print_stock_threshold_instruction'  => 5,     // low threshold for instruction sheets
			'print_stock_banner_enabled'         => 'yes', // admin banner while anything is low
			'print_stock_email_enabled'          => 'yes', // email when an item drops to its threshold
			'warranty_enabled'                   => 'no',  // партії з термінами придатності + сповіщення
			'warranty_days'                      => 30,    // вікно попередження, днів
			'forecast_enabled'                   => 'no',  // сторінка планування закупівлі
			'forecast_margin'                    => 20,    // запас похибки прогнозу, %
		);
	}

	/**
	 * Кешований список групових дій (value=>label), зібраний JS-ом з екрана замовлень.
	 */
	public static function bulk_actions() {
		$a = get_option( self::BULK_ACTIONS, array() );
		return is_array( $a ) ? $a : array();
	}

	/** Правила кольорування доставки: лишає рядки з ключовим словом, хибний колір прибирає. */
	public static function clean_ship_rules( array $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			if ( '' !== $r['keyword'] ) {
				$r['color'] = (string) sanitize_hex_color( $r['color'] );
				$out[]      = $r;
			}
		}
		return $out;
	}

	/**
	 * Нормалізує таблицю відповідності екстра→товар: лишає лише рядки з текстом і product id > 0.
	 */
	public static function clean_extras_map( $rows ) {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$match   = isset( $r['match'] ) ? sanitize_text_field( (string) $r['match'] ) : '';
			$product = isset( $r['product'] ) ? absint( $r['product'] ) : 0;
			if ( '' !== $match && $product > 0 ) {
				$out[] = array(
					'match'   => $match,
					'product' => $product,
				);
			}
		}
		return $out;
	}

	/**
	 * Нормалізує таблицю комбо: лишає рядки, де задані комбо-товар, базовий товар і компонент.
	 * Кількість затискається до 1-99.
	 */
	public static function clean_combo_map( $rows ) {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$combo   = isset( $r['combo'] ) ? absint( $r['combo'] ) : 0;
			$base    = isset( $r['base'] ) ? absint( $r['base'] ) : 0;
			$product = isset( $r['product'] ) ? absint( $r['product'] ) : 0;
			$qty     = isset( $r['qty'] ) ? absint( $r['qty'] ) : 1;
			if ( $combo > 0 && $base > 0 && $product > 0 ) {
				$out[] = array(
					'combo'   => $combo,
					'base'    => $base,
					'product' => $product,
					'qty'     => max( 1, min( 99, $qty ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * Нормалізує правила кольорування за сумою: лишає рядки з порогом > 0 і валідним кольором.
	 */
	public static function clean_total_color_rules( $rows ) {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$threshold = isset( $r['threshold'] ) ? (float) $r['threshold'] : 0;
			$color     = isset( $r['color'] ) ? (string) sanitize_hex_color( $r['color'] ) : '';
			$label     = isset( $r['label'] ) ? sanitize_text_field( (string) $r['label'] ) : '';
			if ( $threshold > 0 && '' !== $color ) {
				$out[] = array(
					'threshold' => $threshold,
					'color'     => $color,
					'label'     => $label,
				);
			}
		}
		return $out;
	}

	/**
	 * Розносить старий спільний перемикач copy_buttons на три окремі ключі,
	 * поки їх ще жодного разу не зберігали окремо. Pure, без WordPress.
	 */
	public static function migrate_copy_buttons( array $saved, array $opts ) : array {
		if ( ! isset( $saved['copy_buttons'] ) ) {
			return $opts;
		}
		$legacy = ( 'yes' === $saved['copy_buttons'] ) ? 'yes' : 'no';
		foreach ( array( 'copy_name', 'copy_phone', 'copy_total' ) as $k ) {
			if ( ! isset( $saved[ $k ] ) ) {
				$opts[ $k ] = $legacy;
			}
		}
		return $opts;
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return self::clean( self::migrate_copy_buttons( $saved, array_merge( self::defaults(), $saved ) ) );
	}

	/** Приводить значення до дозволених: і прочитані з бази, і надіслані формою. */
	public static function clean( array $opts ) {
		foreach ( self::LIMITS as $key => $limits ) {
			$opts[ $key ] = max( $limits[0], min( $limits[1], (int) $opts[ $key ] ) );
		}
		$opts['total_decimal_sep']       = ( '.' === $opts['total_decimal_sep'] ) ? '.' : ',';
		$opts['phone_cc']                = preg_replace( '/\D+/', '', (string) $opts['phone_cc'] );
		$opts['phone_validate_mode']     = ( 'block' === $opts['phone_validate_mode'] ) ? 'block' : 'warn';
		$opts['dup_guard_mode']          = ( 'block' === $opts['dup_guard_mode'] ) ? 'block' : 'confirm';
		$opts['bulk_default_action']     = sanitize_text_field( (string) $opts['bulk_default_action'] );
		$opts['extras_map']              = self::clean_extras_map( $opts['extras_map'] );
		$opts['combo_map']               = self::clean_combo_map( $opts['combo_map'] );
		$opts['total_color_rules']       = self::clean_total_color_rules( $opts['total_color_rules'] );
		$opts['ship_rules']              = is_array( $opts['ship_rules'] ) ? $opts['ship_rules'] : array();
		$opts['delivery_notice_title']   = sanitize_text_field( (string) $opts['delivery_notice_title'] );
		$opts['delivery_notice_body']    = sanitize_textarea_field( (string) $opts['delivery_notice_body'] );
		$opts['delivery_vacation_text']  = sanitize_textarea_field( (string) $opts['delivery_vacation_text'] );
		$opts['delivery_vacation_until'] = ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $opts['delivery_vacation_until'] ) )
			? (string) $opts['delivery_vacation_until']
			: '';
		return $opts;
	}

	/** Код країни там, де без нього номерів не порівняти. */
	public static function country_code() {
		$cc = self::get()['phone_cc'];
		return '' !== $cc ? $cc : '359';
	}

	public static function is_yes( $opts, $key ) {
		return isset( $opts[ $key ] ) && 'yes' === $opts[ $key ];
	}
}
