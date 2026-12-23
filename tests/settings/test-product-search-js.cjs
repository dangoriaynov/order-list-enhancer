// Пошук товару: варіанти за алфавітом, а обраний товар починається з розміру.
let fails = 0;
function same( got, want, m ) {
	const ok = JSON.stringify( got ) === JSON.stringify( want );
	console.log( ( ok ? 'ok   - ' : 'FAIL - ' ) + m + ( ok ? '' : ': ' + JSON.stringify( got ) ) );
	if ( ! ok ) { fails++; }
}

// Скільки jQuery треба модулю: знайти поля, прочитати data-атрибути, викликати selectWoo.
function searchArgs( data ) {
	let args = null;
	const field = { data: ( k ) => data[ k ], selectWoo: ( a ) => { args = a; } };
	const $ = ( x ) => ( 'function' === typeof x ? x() : x === field ? field : { find: () => ( { each: ( f ) => f.call( field ) } ) } );
	$.fn = { selectWoo: true };
	$.each = ( o, f ) => Object.keys( o ).forEach( ( k ) => f( k, o[ k ] ) );
	global.jQuery = $;
	global.window = { ajaxurl: '/ajax' };
	global.document = { body: {}, documentElement: { lang: 'bg' } };
	const mod = require.resolve( '../../assets/js/ole-product-search.js' );
	delete require.cache[ mod ];
	require( mod );
	return args;
}

const args = searchArgs( { 'size-first': 1 } );
const found = args.ajax.processResults( { 10: 'Янтарна - 500 г (#10)', 11: 'Янтарна - 100 г (#11)', 13: 'Агро (#13)' } ).results;
same( found.map( ( r ) => r.id ), [ '13', '11', '10' ], 'results are in alphabetical order, not by id' );
same( args.templateSelection( found[ 2 ] ), '500 г (#10) - Янтарна', 'a picked variation leads with its size' );
same( args.templateSelection( found[ 0 ] ), 'Агро (#13)', 'a product without a size keeps its name' );
same( args.templateSelection( { id: '10', text: '500 г - Янтарна' } ), '500 г - Янтарна', 'a saved label already leads with the size' );
same( args.templateSelection( { id: '', text: '' } ), '', 'an empty field stays empty' );
same( 'templateSelection' in searchArgs( {} ), false, 'other screens keep the plain name' );

console.log( fails ? '\n' + fails + ' FAILED' : '\nALL PASS' );
process.exit( fails ? 1 : 0 );
