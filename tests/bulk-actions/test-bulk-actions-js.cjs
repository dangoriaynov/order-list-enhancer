// setupBulkActions() в ole-admin.js: менюто се праща за запис само когато се е променило,
// а сървърът го пази без емоджи (ajax_save_bulk_actions).

const { makeEl, el, find } = require( '../lib/fake-dom.cjs' );

let fails = 0;
function ck( c, m ) { console.log( ( c ? 'ok   - ' : 'FAIL - ' ) + m ); if ( ! c ) fails++; }

const ADMIN_JS = require.resolve( '../../assets/js/ole-admin.js' );

// Отваря списъка с дадените етикети и връща изпратеното за запис.
function open( labels, cache ) {
	const root = el( 'div' );
	const menu = el( 'select' );
	menu.options = [ [ '-1', 'Bulk actions' ] ].concat( Object.entries( labels ) ).map( function ( o ) {
		return el( 'option', '', { value: o[ 0 ], textContent: o[ 1 ] } );
	} );
	const sent = [];
	global.fetch = function ( url, request ) {
		sent.push( JSON.parse( request.body.get( 'actions' ) ) );
		return Promise.resolve();
	};
	global.window = {
		ORDELIST_DATA: {
			context: 'list', flags: { copy: {} }, palette: [ '#d63638' ], i18n: {}, bulkNonce: 'n', bulkCache: cache,
			ajax: { url: '/ajax', nonce: 'n' }, totalColor: { on: false, rules: [] },
		},
		location: { search: '?page=wc-orders' },
		MutationObserver: null,
	};
	global.document = {
		body: root,
		documentElement: { lang: 'bg' },
		querySelector: function ( sel ) { return find( root, sel )[ 0 ] || null; },
		querySelectorAll: function ( sel ) { return find( root, sel ); },
		getElementById: function ( id ) { return 'bulk-action-selector-top' === id ? menu : null; },
		createElement: makeEl,
		addEventListener: function () {},
	};
	delete require.cache[ ADMIN_JS ];
	require( ADMIN_JS );
	return sent;
}

const labels = { print: '🖨️ Печат  на пратки', mark_completed: 'Change status to completed' };
const sent = open( labels, {} );
ck( 1 === sent.length && ! ( '-1' in sent[ 0 ] ), 'a new menu is sent once, without the placeholder' );
ck( ! /[\u{10000}-\u{10FFFF}]|^\s|\s\s|\s$/u.test( sent[ 0 ].print ), 'a label is sent the way the server stores it' );
ck( 0 === open( labels, sent[ 0 ] ).length, 'the same menu is not sent again' );
ck( 1 === open( Object.assign( {}, labels, { mark_completed: 'Готова' } ), sent[ 0 ] ).length, 'a renamed action is sent' );

console.log( fails ? '\n' + fails + ' FAILED' : '\nALL PASS' );
process.exit( fails ? 1 : 0 );
