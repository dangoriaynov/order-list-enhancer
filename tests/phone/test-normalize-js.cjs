// The phone link on the order screen, tidied by ole-admin.js; the same cases as test-normalize.php.
const cases = require( './normalize-cases.json' );
let fails = 0;

for ( const [ name, [ raw, cc, want ] ] of Object.entries( cases ) ) {
	const attrs = {};
	const link  = { textContent: raw, href: 'tel:' + raw, getAttribute: k => attrs[ k ], setAttribute: ( k, v ) => { attrs[ k ] = v; } };
	global.window   = { ORDELIST_DATA: { context: 'edit', phone: { on: true, cc: cc } } };
	global.document = {
		addEventListener: () => {},
		querySelector: () => null,
		querySelectorAll: sel => ( -1 === sel.indexOf( 'tel:' ) ? [] : [ link ] ),
	};
	delete require.cache[ require.resolve( '../../assets/js/ole-admin.js' ) ];
	require( '../../assets/js/ole-admin.js' );
	const ok = link.textContent === want;
	console.log( ( ok ? 'ok   - ' : 'FAIL - ' ) + name + ": '" + raw + "' -> '" + link.textContent + "'" );
	if ( ! ok ) { fails++; }
}
console.log( fails ? '\n' + fails + ' FAILED' : '\nALL PASS' );
process.exit( fails ? 1 : 0 );
