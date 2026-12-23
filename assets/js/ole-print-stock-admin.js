/* global ORDELIST_PS, jQuery */
( function ( $ ) {
	'use strict';
	if ( 'undefined' === typeof ORDELIST_PS ) { return; }

	var TH = ORDELIST_PS.thresholds || { sticker: 0, instruction: 0 };

	// Pristine markup of the blank "new sheet" row, captured before WooCommerce enhances its select.
	var NEW_ROW_HTML = ( function () {
		var el = document.querySelector( '.ole-ps-sheet-new' );
		return el ? el.outerHTML : '';
	} )();

	function post( action, data ) {
		return $.post( ORDELIST_PS.ajaxUrl, $.extend( { action: action, nonce: ORDELIST_PS.nonce }, data ) );
	}

	// Спільний модуль ініціалізує лише ще не розгорнуті селекти - можна кликати повторно.
	function enhanceSelects() {
		if ( window.ordelistSearch ) { window.ordelistSearch.init(); }
	}

	// Recompute the low / negative highlight class for a row after its stock changes.
	function applyStatus( $row, stock, threshold ) {
		stock = parseInt( stock, 10 ) || 0;
		$row.removeClass( 'ole-ps-low ole-ps-neg' );
		if ( stock < 0 ) { $row.addClass( 'ole-ps-neg' ); }
		else if ( stock <= threshold ) { $row.addClass( 'ole-ps-low' ); }
	}

	// Brief green confirmation that survives on top of the low/neg highlight (class, not inline bg).
	function flash( $row ) {
		$row.addClass( 'ole-ps-flash' );
		setTimeout( function () { $row.removeClass( 'ole-ps-flash' ); }, 700 );
	}

	// Disable a sheet's Save/Add button while its name is empty.
	function syncSaveBtn( $row ) {
		var hasName = $.trim( $row.find( '.ole-ps-sheet-name' ).val() || '' ) !== '';
		$row.find( '.ole-ps-sheet-save' ).prop( 'disabled', ! hasName );
	}
	$( function () { $( '.ole-ps-sheet' ).each( function () { syncSaveBtn( $( this ) ); } ); } );
	$( document ).on( 'input', '.ole-ps-sheet-name', function () { syncSaveBtn( $( this ).closest( 'tr' ) ); } );

	// Disable the "add sticker" button until a product / variation is picked.
	function syncStickerAddBtn( $row ) {
		$row.find( '.ole-ps-sticker-add' ).prop( 'disabled', ! $row.find( '.ole-ps-sticker-product' ).val() );
	}
	$( function () { $( '.ole-ps-sticker-new' ).each( function () { syncStickerAddBtn( $( this ) ); } ); } );
	$( document ).on( 'change', '.ole-ps-sticker-product', function () { syncStickerAddBtn( $( this ).closest( 'tr' ) ); } );

	// defaultValue is the number the person was shown; the server applies only the difference from it.
	function showStock( $input, stock ) {
		$input.val( stock ).prop( 'defaultValue', stock );
	}

	// Correct the stock (stickers table).
	$( document ).on( 'click', '.ole-ps-save', function () {
		var $btn   = $( this );
		var row    = $btn.closest( 'tr' );
		var $input = row.find( '.ole-ps-stock' );
		$btn.prop( 'disabled', true ); // a second click would apply the difference twice
		post( 'ordelist_ps_set_stock', { id: row.data( 'id' ), stock: $input.val(), was: $input.prop( 'defaultValue' ) } )
			.done( function ( r ) {
				showStock( $input, r.data.stock );
				applyStatus( row, r.data.stock, TH.sticker );
				flash( row );
			} )
			.fail( function () { window.alert( ORDELIST_PS.i18n.error ); } )
			.always( function () { $btn.prop( 'disabled', false ); } );
	} );

	// Add printed copies (stickers table).
	$( document ).on( 'click', '.ole-ps-add', function () {
		var row = $( this ).closest( 'tr' );
		var n = window.prompt( ORDELIST_PS.i18n.addQ, '100' );
		if ( null === n || '' === n ) { return; }
		post( 'ordelist_ps_add_stock', { id: row.data( 'id' ), amount: parseInt( n, 10 ) || 0 } )
			.done( function ( r ) {
				showStock( row.find( '.ole-ps-stock' ), r.data.stock );
				applyStatus( row, r.data.stock, TH.sticker );
				flash( row );
			} )
			.fail( function () { window.alert( ORDELIST_PS.i18n.error ); } );
	} );

	// Add / update a sticker for a product or variation.
	$( document ).on( 'click', '.ole-ps-sticker-add', function () {
		var $btn = $( this );
		var row  = $btn.closest( 'tr' );
		var pid  = row.find( '.ole-ps-sticker-product' ).val();
		if ( ! pid ) { return; } // pick a product first
		$btn.prop( 'disabled', true );
		post( 'ordelist_ps_add_sticker', { product: pid, stock: row.find( '.ole-ps-sticker-stock' ).val() } )
			.done( function ( r ) {
				upsertStickerRow( ( r && r.data ) || {} );
				row.find( '.ole-ps-sticker-product' ).val( null ).trigger( 'change' );
				row.find( '.ole-ps-sticker-stock' ).val( 0 );
			} )
			.fail( function () { window.alert( ORDELIST_PS.i18n.error ); } )
			.always( function () { $btn.prop( 'disabled', false ); } );
	} );

	// Save / add an instruction sheet - update in place instead of reloading the whole (slow) wp-admin page.
	$( document ).on( 'click', '.ole-ps-sheet-save', function () {
		var $btn  = $( this );
		var row   = $btn.closest( 'tr' );
		var name  = $.trim( row.find( '.ole-ps-sheet-name' ).val() || '' );
		if ( '' === name ) { row.find( '.ole-ps-sheet-name' ).focus(); return; } // a sheet needs a name - skip the doomed round-trip
		var isNew = row.hasClass( 'ole-ps-sheet-new' );
		var $stock = row.find( '.ole-ps-sheet-stock' );
		$btn.prop( 'disabled', true );
		post( 'ordelist_ps_save_sheet', {
			id: row.data( 'id' ),
			name: name,
			stock: $stock.val(),
			was: $stock.prop( 'defaultValue' ),
			products: row.find( '.ole-ps-sheet-products' ).val() || []
		} ).done( function ( r ) {
			var d = ( r && r.data ) || {};
			showStock( $stock, d.stock );
			if ( isNew ) { promoteNewRow( row, d ); }
			else { applyStatus( row, d.stock, TH.instruction ); flash( row ); }
		} ).fail( function () {
			window.alert( ORDELIST_PS.i18n.error );
		} ).always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	// Delete a sheet.
	$( document ).on( 'click', '.ole-ps-sheet-delete', function () {
		if ( ! window.confirm( ORDELIST_PS.i18n.confirm ) ) { return; }
		var row = $( this ).closest( 'tr' );
		post( 'ordelist_ps_delete_sheet', { id: row.data( 'id' ) } )
			.done( function () { row.remove(); } )
			.fail( function () { window.alert( ORDELIST_PS.i18n.error ); } );
	} );

	// Delete a sticker.
	$( document ).on( 'click', '.ole-ps-sticker-delete', function () {
		if ( ! window.confirm( ORDELIST_PS.i18n.confirmSticker ) ) { return; }
		var row = $( this ).closest( 'tr' );
		post( 'ordelist_ps_delete_sticker', { id: row.data( 'id' ) } )
			.done( function () { row.remove(); } )
			.fail( function () { window.alert( ORDELIST_PS.i18n.error ); } );
	} );

	// Turn the just-saved blank sheet row into a saved row + add a fresh blank row.
	function promoteNewRow( row, d ) {
		row.removeClass( 'ole-ps-sheet-new' ).data( 'id', d.id ).attr( 'data-id', d.id );
		row.find( '.ole-ps-sheet-save' )
			.removeClass( 'button-primary' )
			.text( ORDELIST_PS.i18n.save )
			.after( ' <button type="button" class="button ole-ps-sheet-delete">×</button>' );
		applyStatus( row, d.stock, TH.instruction );
		row.find( '.ole-ps-files' ).html( emptyFilesCellHtml() );
		flash( row );
		if ( NEW_ROW_HTML ) {
			var $fresh = $( NEW_ROW_HTML );
			row.after( $fresh );
			enhanceSelects();
			syncSaveBtn( $fresh );
		}
	}

	// Add or update a sticker's row in the Stickers table (name via .text() = XSS-safe).
	function upsertStickerRow( d ) {
		if ( ! d || ! d.id ) { return; }
		var $tbody = $( '.ole-ps-stickers tbody' );
		if ( ! $tbody.length ) { return; }
		var $tr = $tbody.find( 'tr[data-id="' + d.id + '"]' );
		if ( ! $tr.length ) {
			$tr = $(
				'<tr data-id="' + d.id + '">' +
				'<td></td>' +
				'<td><input type="number" step="1" class="ole-ps-stock" style="width:90px"/></td>' +
				'<td class="ole-ps-files">' + emptyFilesCellHtml() + '</td>' +
				'<td><button type="button" class="button ole-ps-save">' + ORDELIST_PS.i18n.set + '</button> ' +
				'<button type="button" class="button ole-ps-add">' + ORDELIST_PS.i18n.addPrinted + '</button> ' +
				'<button type="button" class="button ole-ps-sticker-delete">×</button></td>' +
				'</tr>'
			);
			$tbody.find( '.ole-ps-sticker-new' ).before( $tr );
		}
		if ( typeof d.name !== 'undefined' ) { $tr.children( 'td' ).eq( 0 ).text( d.name ); }
		if ( typeof d.stock !== 'undefined' ) { showStock( $tr.find( '.ole-ps-stock' ), parseInt( d.stock, 10 ) ); }
		applyStatus( $tr, d.stock, TH.sticker );
		flash( $tr );
	}

	// ----- Printable files (chips + media modal) -----

	function fileIds( $cell ) {
		return $cell.find( '.ole-ps-file' ).map( function () {
			return String( $( this ).data( 'att' ) );
		} ).get();
	}

	function saveFiles( $row, $cell, ids ) {
		post( 'ordelist_ps_set_files', { id: $row.data( 'id' ), attachments: ids.join( ',' ) } )
			.done( function ( r ) {
				$cell.html( r.data.html );
				flash( $row );
			} )
			.fail( function () { window.alert( ORDELIST_PS.i18n.error ); } );
	}

	// Open the media modal and merge the selection into the row's file list.
	$( document ).on( 'click', '.ole-ps-file-add', function () {
		var $cell = $( this ).closest( '.ole-ps-files' );
		var $row  = $cell.closest( 'tr' );
		if ( ! $row.data( 'id' ) ) { return; } // unsaved row - create it first
		var frame = wp.media( {
			title: ORDELIST_PS.i18n.filesTitle,
			button: { text: ORDELIST_PS.i18n.filesButton },
			multiple: true,
			library: { type: [ 'application/pdf', 'image/jpeg', 'image/png' ] }
		} );
		frame.on( 'select', function () {
			var ids = fileIds( $cell );
			frame.state().get( 'selection' ).each( function ( att ) {
				var id = String( att.id );
				if ( ids.indexOf( id ) === -1 ) { ids.push( id ); }
			} );
			saveFiles( $row, $cell, ids );
		} );
		frame.open();
	} );

	// Unlink one file (does not delete it from the Media Library).
	$( document ).on( 'click', '.ole-ps-file-remove', function () {
		var $chip = $( this ).closest( '.ole-ps-file' );
		var $cell = $chip.closest( '.ole-ps-files' );
		var $row  = $cell.closest( 'tr' );
		var drop  = String( $chip.data( 'att' ) );
		saveFiles( $row, $cell, fileIds( $cell ).filter( function ( id ) { return id !== drop; } ) );
	} );

	function emptyFilesCellHtml() {
		return '<button type="button" class="button ole-ps-file-add">' + ORDELIST_PS.i18n.addFile + '</button>';
	}
} )( jQuery );
