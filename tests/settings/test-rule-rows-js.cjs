// "Add rule" must give an empty row, not a copy of the first rule (no browser):
// an input here keeps its value and its value attribute apart, as a real one does.
let fails = 0;
function ck( c, m ) { console.log( ( c ? 'ok   - ' : 'FAIL - ' ) + m ); if ( ! c ) fails++; }

// Anything the script calls and the test does not care about returns the same object.
function chain( own ) {
	const p = new Proxy( own, { get: ( o, k ) => ( k in o ? o[ k ] : () => p ) } );
	return p;
}

function row( attr ) {
	const input = { attr: attr, value: attr };
	return chain( {
		length: 1,
		clone: () => row( input.attr ),
		find: () => chain( {
			val: v => { input.value = v; },
			attr: ( name, v ) => { input.attr = v; input.value = v; },
		} ),
		prop: () => '<tr><td><input value="' + input.attr + '"/></td></tr>',
	} );
}

const added = [];
const store = {};
const body  = chain( { first: () => body, append: r => added.push( r ) } );
const table = chain( {
	first: () => table,
	find: sel => ( 'tbody tr' === sel ? chain( { first: () => row( 'Speedy' ) } ) : body ),
	each: fn => fn.call( table ),
	data: ( k, v ) => ( undefined === v ? store[ k ] : ( store[ k ] = v ) ),
} );
const clicks = {};
const form   = chain( {
	length: 1,
	find: sel => ( 'table.ole-rules' === sel ? table : chain( {} ) ),
	on: ( events, sel, fn ) => { if ( 'click' === events && ! clicks[ sel ] ) { clicks[ sel ] = fn; } },
} );
const button = chain( { closest: () => chain( { find: () => table } ) } );

function $( arg ) {
	if ( 'function' === typeof arg ) { if ( ! $.started ) { $.started = true; arg( $ ); } return; }
	if ( '#ole-settings-form' === arg ) { return form; }
	if ( table === arg ) { return table; }
	return arg;
}
$.fn = {};

global.jQuery = $;
global.window = { addEventListener: () => {} };
require( '../../assets/js/ole-settings.js' );

clicks[ '.ole-rule-add' ].call( button );
ck( 1 === added.length, 'one row is added' );
ck( '<tr><td><input value=""/></td></tr>' === added[ 0 ], 'the new row is empty' );

console.log( fails ? '\n' + fails + ' FAILED' : '\nALL PASS' );
process.exit( fails ? 1 : 0 );
