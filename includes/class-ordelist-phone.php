<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Нормализация на телефонен номер - САМО за показване (не пипа БД).
 * Правила: водещо „00" → „+"; „+0"/„0" в началото на локален номер се махат
 * и се добавя кодът на държавата. Без зададен код или при нещо нередно връща оригинала.
 */
class ORDELIST_Phone {

	public static function normalize( $raw, $cc ) {
		$raw = (string) $raw;
		$s   = trim( $raw );
		if ( '' === $s ) {
			return $raw;
		}
		$cc = preg_replace( '/\D+/', '', (string) $cc );

		// Водещо 00 → +
		if ( 0 === strpos( $s, '00' ) ) {
			$s = '+' . substr( $s, 2 );
		}
		// Водещо +0 → махаме го (локален номер, грешно сложен 0 след +)
		if ( 0 === strpos( $s, '+0' ) ) {
			$s = substr( $s, 2 );
		}

		if ( 0 === strpos( $s, '+' ) ) {
			// Вече има код на държавата.
			$result = '+' . preg_replace( '/\D+/', '', substr( $s, 1 ) );
		} else {
			if ( '' === $cc ) {
				return $raw;
			}
			$typed = preg_replace( '/\D+/', '', $s );
			$d     = ltrim( $typed, '0' );
			// След водеща 0 същите цифри може да са селищен код: 0359 е Велинград.
			$has_cc = 0 === strpos( $d, $cc ) && ( $d === $typed || strlen( $d ) >= strlen( $cc ) + 8 );
			$result = '+' . ( $has_cc ? '' : $cc ) . $d;
		}

		// Предпазно: трябва да изглежда като телефон (8-15 цифри), иначе оригинала.
		$dc = preg_replace( '/\D+/', '', $result );
		if ( strlen( $dc ) < 8 || strlen( $dc ) > 15 ) {
			return $raw;
		}
		return $result;
	}
}
