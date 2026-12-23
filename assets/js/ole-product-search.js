/* global jQuery */
/* Пошук товарів із сортуванням за алфавітом. Сервер віддає JSON-об'єкт із
   числовими ключами (ID), а браузер перебирає такі ключі за зростанням - тому
   серверний порядок губиться і сортувати треба на клієнті. Ініціалізує кожен
   select.ole-psearch; action, exclude_type і size-first беруться з data-атрибутів.
   Клас wc-product-search не ставити: такі поля WooCommerce ініціалізує сам, без сортування. */
( function ( $ ) {
	'use strict';

	// "Name - 500 g" -> "500 g - Name": a narrow box cuts the end, and only the size tells variations apart.
	function sizeFirst( item ) {
		var text = item.text || '';
		var i = item.found ? text.lastIndexOf( ' - ' ) : -1; // a label from the server already leads with the size
		return i > -1 ? text.slice( i + 3 ) + ' - ' + text.slice( 0, i ) : text;
	}

	window.ordelistSearch = {
		init: function ( root ) {
			if ( ! $.fn.selectWoo ) { return; }
			$( root || document.body ).find( 'select.ole-psearch' ).each( function () {
				var $s = $( this );
				if ( $s.data( 'select2' ) ) { return; }
				var args = {
					ajax: {
						url: ( window.wc_enhanced_select_params && window.wc_enhanced_select_params.ajax_url ) || window.ajaxurl,
						dataType: 'json',
						delay: 250,
						data: function ( params ) {
							return {
								term: params.term,
								action: $s.data( 'action' ) || 'woocommerce_json_search_products_and_variations',
								security: ( window.wc_enhanced_select_params || {} ).search_products_nonce,
								exclude_type: $s.data( 'exclude_type' ) || ''
							};
						},
						processResults: function ( data ) {
							var out = [];
							$.each( data, function ( id, text ) { out.push( { id: id, text: text, found: true } ); } );
							out.sort( function ( a, b ) { return a.text.localeCompare( b.text, document.documentElement.lang || undefined ); } );
							return { results: out };
						}
					},
					minimumInputLength: 2,
					placeholder: $s.data( 'placeholder' ) || '',
					dropdownAutoWidth: true
				};
				if ( $s.data( 'size-first' ) ) { args.templateSelection = sizeFirst; }
				$s.selectWoo( args );
			} );
		}
	};

	$( function () { window.ordelistSearch.init(); } );
} )( jQuery );
