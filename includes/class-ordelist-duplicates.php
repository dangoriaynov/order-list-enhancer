<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Виявлення замовлень одного клієнта + деталі груп для модалки.
 */
class ORDELIST_Duplicates {

	const CACHE = 'ordelist_duplicates';

	/** Any change to an order drops the kept scan. */
	public static function init() {
		foreach ( array( 'new', 'update', 'trash', 'untrash', 'delete' ) as $change ) {
			add_action( "woocommerce_{$change}_order", array( __CLASS__, 'forget' ) );
		}
	}

	public static function forget() {
		delete_transient( self::CACHE );
	}

	public static function build( $opts ) {
		// Прозорец за „дубликат" (поръчки близо във времето), в дни - от настройките.
		$win_days = isset( $opts['dup_window_days'] ) ? (int) $opts['dup_window_days'] : 3;
		$win_days = (int) apply_filters( 'ordelist_duplicate_window_days', $win_days );

		// The language is in the key because the result carries translated labels.
		$key  = md5( (string) wp_json_encode( array( $opts['match_mode'] ?? '', (int) $opts['scan_limit'], $win_days, self::hpos(), ORDELIST_Settings::country_code(), determine_locale(), wp_timezone_string(), ORDELIST_VERSION ) ) );
		$kept = get_transient( self::CACHE );
		if ( is_array( $kept ) && $key === ( $kept['key'] ?? '' ) ) {
			return $kept['built'];
		}
		$built = self::scan( $opts, max( 1, $win_days ) * DAY_IN_SECONDS );
		// Short: an order written past WooCommerce fires no hook.
		set_transient( self::CACHE, array( 'key' => $key, 'built' => $built ), 5 * MINUTE_IN_SECONDS );
		return $built;
	}

	private static function scan( $opts, $win ) {
		$orders = self::fetch( $opts );
		$labels = array(
			'p' => __( 'phone', 'ordelist' ),
			'n' => __( 'name', 'ordelist' ),
			'c' => __( 'phone + name', 'ordelist' ),
		);
		$map    = array();
		$groups = array();
		foreach ( self::group( $orders ) as $i => $members ) {
			$g            = $i + 1;
			$reason       = $labels[ reset( $members )['key'][0] ];
			$dups         = self::duplicates( $members, $win );
			$groups[ $g ] = self::summary( $members, $reason, (bool) $dups );
			foreach ( array_keys( $members ) as $id ) {
				$map[ $id ] = array(
					'g' => $g,
					'n' => count( $members ),
					'r' => $reason,
				);
				if ( isset( $dups[ $id ] ) ) {
					$map[ $id ]['dup'] = 1;
				}
			}
		}
		return array(
			'map'    => $map,
			'groups' => $groups,
		);
	}

	/**
	 * Флаг „дубликат" - за всяка поръчка поотделно: има ли ДРУГА поръчка на същия клиент
	 * в рамките на прозореца (или 2+ в обработка).
	 *
	 * @return array [ id => true ]
	 */
	private static function duplicates( array $members, $win ) {
		$in_work = array_keys( array_column( $members, 'status' ), 'processing', true );
		$dups    = array();
		foreach ( $members as $id => $o ) {
			if ( 'processing' === $o['status'] && count( $in_work ) >= 2 ) {
				$dups[ $id ] = true;
				continue;
			}
			foreach ( $members as $other_id => $other ) {
				if ( $other_id !== $id && $o['ts'] && $other['ts'] && abs( $o['ts'] - $other['ts'] ) <= $win ) {
					$dups[ $id ] = true;
					break;
				}
			}
		}
		return $dups;
	}

	/** Данни за клиента: последно име, първа поръчка, колко често купува. */
	private static function summary( array $members, $reason, $any_dup ) {
		$count  = count( $members );
		$name   = '';
		$newest = -1;
		foreach ( $members as $o ) {
			if ( $o['ts'] >= $newest ) {
				$newest = $o['ts'];
				$name   = $o['name'];
			}
		}
		$dates = array_filter( array_column( $members, 'ts' ) );
		$first = $dates ? min( $dates ) : 0;
		$last  = $dates ? max( $dates ) : 0;

		$freq = '';
		if ( $last > $first ) {
			$interval = max( 1, (int) round( ( $last - $first ) / DAY_IN_SECONDS / ( $count - 1 ) ) );
			/* translators: %d: average number of days between orders. */
			$freq = sprintf( __( 'once every %d days', 'ordelist' ), $interval );
		} elseif ( $first ) {
			$freq = __( 'same day', 'ordelist' );
		}

		return array(
			'name'   => '' !== $name ? $name : __( 'Customer', 'ordelist' ),
			'n'      => $count,
			'reason' => $reason,
			'first'  => $first ? wp_date( 'd.m.Y', $first ) : '',
			'freq'   => $freq,
			'dup'    => $any_dup,
			'ids'    => array_keys( $members ),
		);
	}

	private static function norm( $s ) {
		$s = (string) $s;
		$s = mb_strtolower( $s, 'UTF-8' );
		$s = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $s );
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	private static function name_of( $r ) {
		$name = trim( ( $r['b_first'] ?? '' ) . ' ' . ( $r['b_last'] ?? '' ) );
		return '' !== $name ? $name : trim( ( $r['s_first'] ?? '' ) . ' ' . ( $r['s_last'] ?? '' ) );
	}

	/** По какво поръчката се свързва с други: видът (p, n, c) и стойността; '' = няма по какво. */
	private static function key( $r, $mode, $cc ) {
		$raw    = ! empty( $r['b_phone'] ) ? $r['b_phone'] : ( $r['s_phone'] ?? '' );
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		// С кода на държавата: стационарният номер е 8 цифри и последните 9 зависят от това как е въведен.
		$phone  = strlen( $digits ) >= 9 ? substr( preg_replace( '/\D+/', '', ORDELIST_Phone::normalize( $raw, $cc ) ), -9 ) : '';
		$name   = self::norm( self::name_of( $r ) );
		if ( mb_strlen( $name ) < 4 ) {
			$name = '';
		}
		if ( 'phone' === $mode ) {
			return '' !== $phone ? 'p:' . $phone : '';
		}
		if ( 'names' === $mode ) {
			return '' !== $name ? 'n:' . $name : '';
		}
		return ( '' !== $phone && '' !== $name ) ? 'c:' . $phone . '|' . $name : ''; // name_phone - изисква И телефон, И име
	}

	private static function hpos() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	private static function fetch( $opts ) {
		global $wpdb;
		$limit = (int) $opts['scan_limit'];

		// Дублі шукаємо по ВСІХ статусах (окрім кошика/чернеток), а не лише в
		// поточному фільтрі - щоб ловити клієнтів, що повертаються, навіть коли
		// попереднє замовлення ще не завершене або не позначене як некоректне.
		$rows = array();
		if ( self::hpos() ) {
			$ot = $wpdb->prefix . 'wc_orders';
			$at = $wpdb->prefix . 'wc_order_addresses';
			// Table names come from $wpdb->prefix; the only user value (LIMIT) is bound via prepare().
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$sql  = $wpdb->prepare(
				"SELECT o.id, o.date_created_gmt, o.status,
				        ba.first_name b_first, ba.last_name b_last, ba.phone b_phone,
				        sa.first_name s_first, sa.last_name s_last, sa.phone s_phone
				   FROM {$ot} o
				   LEFT JOIN {$at} ba ON ba.order_id = o.id AND ba.address_type = 'billing'
				   LEFT JOIN {$at} sa ON sa.order_id = o.id AND sa.address_type = 'shipping'
				  WHERE o.type = 'shop_order'
				    AND o.status NOT IN ('trash','auto-draft','wc-checkout-draft')
				  ORDER BY o.date_created_gmt DESC
				  LIMIT %d",
				$limit
			);
			$rows = $wpdb->get_results( $sql, ARRAY_A );
			// phpcs:enable
		} else {
			$q    = array(
				'limit'   => $limit,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
				'type'    => 'shop_order',
				'status'  => array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) ),
			);
			$objs = function_exists( 'wc_get_orders' ) ? wc_get_orders( $q ) : array();
			foreach ( $objs as $o ) {
				$rows[] = array(
					'id'              => $o->get_id(),
					'date_created_gmt' => ( $o->get_date_created() ? gmdate( 'Y-m-d H:i:s', $o->get_date_created()->getTimestamp() ) : '' ),
					'status'          => $o->get_status(),
					'b_first'         => $o->get_billing_first_name(),
					'b_last'          => $o->get_billing_last_name(),
					'b_phone'         => $o->get_billing_phone(),
					's_first'         => $o->get_shipping_first_name(),
					's_last'          => $o->get_shipping_last_name(),
					's_phone'         => $o->get_shipping_phone(),
				);
			}
		}

		$orders = array();
		$cc     = ORDELIST_Settings::country_code();
		foreach ( (array) $rows as $r ) {
			$id = (int) $r['id'];
			if ( ! $id ) {
				continue;
			}
			$key = self::key( $r, $opts['match_mode'] ?? 'phone', $cc );
			if ( '' === $key ) {
				continue;
			}
			$orders[ $id ] = array(
				'key'    => $key,
				'name'   => self::name_of( $r ),
				'ts'     => ! empty( $r['date_created_gmt'] ) ? (int) strtotime( $r['date_created_gmt'] . ' UTC' ) : 0,
				'status' => preg_replace( '/^wc-/', '', (string) ( $r['status'] ?? '' ) ),
			);
		}
		return $orders;
	}

	/** Поръчките по клиенти, само с две и повече; клиентът с най-новата поръчка е пръв. */
	private static function group( $orders ) {
		$groups = array();
		foreach ( $orders as $id => $o ) {
			$groups[ $o['key'] ][ $id ] = $o;
		}
		$groups = array_filter(
			$groups,
			function ( $members ) {
				return count( $members ) >= 2;
			}
		);
		usort(
			$groups,
			function ( $a, $b ) {
				return max( array_keys( $b ) ) <=> max( array_keys( $a ) );
			}
		);
		return $groups;
	}

	private static function order_edit_url( $id, $hpos ) {
		if ( $hpos ) {
			return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . (int) $id );
		}
		$url = get_edit_post_link( $id, 'raw' );
		return $url ? $url : admin_url( 'post.php?post=' . (int) $id . '&action=edit' );
	}

	/**
	 * Детайли за конкретни поръчки (за AJAX дозареждане на модала).
	 * Зарежда само подадените ID-та, подредени по дата (най-новата отгоре).
	 * Артикулите се връщат като списък { name, qty } за таблица.
	 */
	public static function details_for_ids( $ids ) {
		if ( empty( $ids ) || ! function_exists( 'wc_get_order' ) ) {
			return array();
		}
		$hpos   = self::hpos();
		$orders = array();
		foreach ( $ids as $oid ) {
			$oid = (int) $oid;
			if ( ! $oid ) {
				continue;
			}
			$o = wc_get_order( $oid );
			if ( ! $o ) {
				continue;
			}
			$items = array();
			foreach ( $o->get_items() as $item ) {
				$items[] = array(
					'name' => $item->get_name(),
					'qty'  => $item->get_quantity(),
				);
			}
			$date     = $o->get_date_created();
			$orders[] = array(
				'num'    => (string) $o->get_order_number(),
				'url'    => self::order_edit_url( $oid, $hpos ),
				'date'   => $date ? $date->date_i18n( 'd.m.Y' ) : '',
				'ts'     => $date ? $date->getTimestamp() : 0,
				'items'  => $items,
				'total'  => html_entity_decode( wp_strip_all_tags( $o->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
				'status' => wc_get_order_status_name( $o->get_status() ),
			);
		}
		usort(
			$orders,
			function ( $a, $b ) {
				return $b['ts'] <=> $a['ts'];
			}
		);
		foreach ( $orders as &$ord ) {
			unset( $ord['ts'] );
		}
		unset( $ord );
		return $orders;
	}
}
