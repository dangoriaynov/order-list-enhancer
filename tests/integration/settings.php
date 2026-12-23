<?php
// The settings form and the pages of the plugin.

/** Saves the form as the page posts it; returns what is stored. */
function save_form( array $fields ) {
	as_shop_manager();
	$answer = ajax( 'ordelist_save_settings', 'ordelist_save_settings', $fields );
	same( true, $answer['success'] ?? null, 'saved' );
	return get_option( ORDELIST_Settings::OPTION );
}

it( 'a switch that is not in the form is off, a posted one is on', function () {
	$saved = save_form( array( 'dup_enabled' => 'on', 'copy_name' => '0' ) );
	same( array( 'yes', 'no', 'no' ), array( $saved['dup_enabled'], $saved['copy_name'], $saved['warranty_enabled'] ), 'posted, posted as 0, absent' );
} );

foreach ( ORDELIST_Settings::LIMITS as $key => $limits ) {
	it( "$key stays within its limits", function () use ( $key, $limits ) {
		$stored = array();
		foreach ( array( '-5', '9999999', '' ) as $typed ) {
			$stored[] = save_form( array( $key => $typed ) )[ $key ];
		}
		same( array( $limits[0], $limits[1], ORDELIST_Settings::defaults()[ $key ] ), $stored, 'too small, too big, empty' );
	} );
}

it( 'a value the form does not offer falls back to the default', function () {
	$saved = save_form( array( 'match_mode' => 'x', 'phone_validate_mode' => 'x', 'dup_guard_mode' => 'x', 'total_decimal_sep' => 'x', 'delivery_vacation_until' => 'soon', 'ship_default_color' => 'red' ) );
	same( array( 'phone', 'warn', 'confirm', ',', '', '' ), array( $saved['match_mode'], $saved['phone_validate_mode'], $saved['dup_guard_mode'], $saved['total_decimal_sep'], $saved['delivery_vacation_until'], $saved['ship_default_color'] ), 'stored' );
} );

it( 'tables keep only complete rows, each with its own values', function () {
	$saved = save_form(
		array(
			'rule_keyword'    => array( 'Speedy', '', 'Econt' ),
			'rule_color'      => array( '#ffffff', '#000000', 'red' ),
			'rule_label'      => array( 'S', 'lost', 'E' ),
			'extra_match'     => array( 'one', '', 'three' ),
			'extra_product'   => array( '5', '6', '' ),
			'combo_combo'     => array( '1', '2' ),
			'combo_base'      => array( '3', '' ),
			'combo_product'   => array( '4', '5' ),
			'combo_qty'       => array( '500', '1' ),
			'total_threshold' => array( '99.5', '-1', '5' ),
			'total_color'     => array( '#abcdef', '#abcdef', '' ),
		)
	);
	same( array( array( 'keyword' => 'Speedy', 'color' => '#ffffff', 'label' => 'S' ), array( 'keyword' => 'Econt', 'color' => '', 'label' => 'E' ) ), $saved['ship_rules'], 'shipping colors' );
	same( array( array( 'match' => 'one', 'product' => 5 ) ), $saved['extras_map'], 'extras' );
	same( array( array( 'combo' => 1, 'base' => 3, 'product' => 4, 'qty' => 99 ) ), $saved['combo_map'], 'combos' );
	same( array( array( 'threshold' => 99.5, 'color' => '#abcdef', 'label' => '' ) ), $saved['total_color_rules'], 'total colors' );
} );

it( 'line breaks and quotes of the checkout notice survive', function () {
	$saved = save_form( array( 'delivery_notice_body' => wp_slash( "It's\n\"ours\"" ) ) );
	same( "It's\n\"ours\"", $saved['delivery_notice_body'], 'stored' );
} );

it( 'a customer cannot save', function () {
	wp_set_current_user( wp_insert_user( array( 'user_login' => 'c' . wp_rand(), 'user_pass' => 'x', 'role' => 'customer' ) ) );
	$before = get_option( ORDELIST_Settings::OPTION );
	same( false, ajax( 'ordelist_save_settings', 'ordelist_save_settings' )['success'], 'answer' );
	same( $before, get_option( ORDELIST_Settings::OPTION ), 'settings' );
} );

foreach ( array( 'ORDELIST_Settings_Page', 'ORDELIST_Print_Stock_Admin', 'ORDELIST_Warranty_Admin', 'ORDELIST_Forecast_Admin' ) as $page ) {
	it( "$page is in the menu and opens", function () use ( $page ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		as_shop_manager();
		$page::menu();
		$hook = get_plugin_page_hookname( $page::SLUG, 'woocommerce' );
		ob_start();
		do_action( $hook );
		contains( '<div class="wrap', ob_get_clean(), 'page' );
	} );
}
