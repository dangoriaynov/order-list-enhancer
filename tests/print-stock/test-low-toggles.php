<?php
// The low-stock banner and email switches (WordPress and the store are stubbed).
define( 'ABSPATH', true );

$saved = array();
$mails = array();
$flags = array();

function get_option( $k, $d = false ) {
	global $saved;
	if ( ORDELIST_Settings::OPTION === $k ) {
		return $saved;
	}
	return 'admin_email' === $k ? 'a@example.com' : $d;
}
function wp_mail( $to, $subject, $body ) { global $mails; $mails[] = $body; return true; }
function current_user_can() { return true; }
function admin_url( $p ) { return $p; }
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function esc_html( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function esc_url( $s ) { return $s; }
function sanitize_text_field( $s ) { return $s; }
function sanitize_textarea_field( $s ) { return $s; }
function sanitize_hex_color( $s ) { return $s; }

class ORDELIST_Print_Stock_Admin {
	const SLUG = 'ordelist-print-stock';
	public static function is_screen() { return false; }
}
class ORDELIST_Print_Stock_Store {
	public static function get_consumable( $id ) { return array( 'id' => $id, 'name' => 'Label', 'type' => 'sticker', 'stock' => 5 ); }
	public static function set_low_notified( $id, $v ) { global $flags; $flags[ $id ] = $v; }
	public static function get_attachments( $id ) { return array(); }
	public static function low_count( $s, $i ) { return 51; }
}
require __DIR__ . '/../../includes/class-ordelist-settings.php';
require __DIR__ . '/../../includes/class-ordelist-print-stock-calc.php';
require __DIR__ . '/../../includes/class-ordelist-print-stock.php';

$fails = 0;
function ck( $cond, $msg ) { global $fails; echo ( $cond ? 'ok   - ' : 'FAIL - ' ) . "$msg\n"; if ( ! $cond ) { $fails++; } }

/** [ banner shown, emails sent, low_notified flag ] for the given saved settings. */
function outcome( array $options ) {
	global $saved, $mails, $flags;
	$saved = $options;
	$mails = array();
	$flags = array();
	ob_start();
	ORDELIST_Print_Stock::low_banner();
	$banner = ob_get_clean();
	ORDELIST_Print_Stock::maybe_notify_low( 7, 25, 5 );
	return array( false !== strpos( $banner, '51 print consumables' ), count( $mails ), $flags[7] ?? 0 );
}

ck( array( true, 1, 1 ) === outcome( array() ), 'settings saved before the switches existed: banner and email stay on' );
ck( array( false, 1, 1 ) === outcome( array( 'print_stock_banner_enabled' => 'no' ) ), 'banner off: email still sent' );
ck( array( true, 0, 1 ) === outcome( array( 'print_stock_email_enabled' => 'no' ) ), 'email off: banner stays, the crossing is still recorded' );
ck( array( false, 0, 1 ) === outcome( array( 'print_stock_banner_enabled' => 'no', 'print_stock_email_enabled' => 'no' ) ), 'both off: silent' );

echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit( $fails ? 1 : 0 );
