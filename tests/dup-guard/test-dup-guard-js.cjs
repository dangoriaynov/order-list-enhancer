const { stripMarker } = require( '../../assets/js/ole-dup-guard.js' );
let fails = 0;
function ck( c, m ) { console.log( ( c ? 'ok   - ' : 'FAIL - ' ) + m ); if ( ! c ) fails++; }

ck( stripMarker( 'OLEDUP|Вече направихте поръчка преди 3 мин.' ) === 'Вече направихте поръчка преди 3 мин.', 'strips OLEDUP| prefix' );
ck( stripMarker( 'Some other checkout error' ) === null, 'non-dup notice -> null' );
ck( stripMarker( '' ) === null, 'empty -> null' );
ck( stripMarker( '  OLEDUP|x' ) === 'x', 'tolerates leading whitespace' );

// The question must replace the server's marked notice, whichever markup the theme gives checkout errors.
function questionAfter( notices ) {
	let onError = null, card = null;
	const element = () => ( { set innerHTML( v ) {}, parts: {}, addEventListener() {}, querySelector( q ) { return this.parts[ q ] || ( this.parts[ q ] = element() ); } } );
	const wrap = ( n ) => ( { text: () => n.text, hide: () => { n.hidden = true; } } );
	const $ = ( x ) => {
		if ( 'string' !== typeof x ) { return x.text ? wrap( x ) : { on: ( e, f ) => { onError = f; } }; }
		const wanted = x.split( ',' ).map( ( q ) => q.trim() );
		return { each: ( f ) => notices.filter( ( n ) => wanted.includes( n.is ) ).forEach( ( n ) => f.call( n ) ) };
	};
	global.window = { ORDELIST_DUP: { i18n: { cancel: 'Не', confirm: 'Да' } }, jQuery: $ };
	global.document = { body: { appendChild: ( el ) => { card = el; } }, addEventListener() {}, getElementById: () => null, createElement: element };
	const mod = require.resolve( '../../assets/js/ole-dup-guard.js' );
	delete require.cache[ mod ];
	require( mod );
	onError();
	return { asked: card && card.parts[ '.ole-dup-text' ].textContent, left: notices.filter( ( n ) => ! n.hidden ).map( ( n ) => n.text.trim() ) };
}
const cases = {
	'classic theme': [ [ { is: '.woocommerce-error li', text: 'OLEDUP|Сигурни ли сте?' } ], [] ],
	'block theme, the only error': [ [ { is: '.is-error', text: '\n\tOLEDUP|Сигурни ли сте?' } ], [] ],
	'block theme, one of two errors': [ [ { is: '.is-error', text: 'Проблеми: Телефон OLEDUP|Сигурни ли сте?' }, { is: '.is-error li', text: 'Телефон' }, { is: '.is-error li', text: 'OLEDUP|Сигурни ли сте?' } ], [ 'Проблеми: Телефон OLEDUP|Сигурни ли сте?', 'Телефон' ] ],
};
for ( const [ name, [ notices, left ] ] of Object.entries( cases ) ) {
	const got = questionAfter( notices );
	ck( got.asked === 'Сигурни ли сте?' && JSON.stringify( got.left ) === JSON.stringify( left ), name + ': the question is asked, other errors stay' );
}
ck( questionAfter( [ { is: '.is-error', text: 'Телефон' } ] ).asked === null, 'another error asks nothing' );

// The button is locked only while an order is on its way: WooCommerce marks the form "processing" when it sends one.
function lockedAfterSubmit( sent ) {
	let submit = null, later = null, locked = false;
	const button = { setAttribute() { locked = true; }, removeAttribute() { locked = false; }, classList: { add() {}, remove() {} } };
	const form = { classList: { contains: ( c ) => 'checkout' === c || ( sent && 'processing' === c ) } };
	global.window = { ORDELIST_DUP: { i18n: {} }, jQuery: () => ( { on() {} } ) };
	global.document = { body: {}, addEventListener: ( e, f ) => { submit = f; }, getElementById: () => button };
	const wait = global.setTimeout;
	global.setTimeout = ( f ) => { later = f; };
	const mod = require.resolve( '../../assets/js/ole-dup-guard.js' );
	delete require.cache[ mod ];
	require( mod );
	submit( { target: form } );
	const atOnce = locked;
	if ( later ) { later(); }
	global.setTimeout = wait;
	return [ atOnce, locked ].join();
}
ck( lockedAfterSubmit( true ) === 'true,true', 'an order on its way keeps the button locked' );
ck( lockedAfterSubmit( false ) === 'true,false', 'a submit stopped by the payment gateway gives the button back' );

console.log( fails ? '\n' + fails + ' FAILED' : '\nALL PASS' );
process.exit( fails ? 1 : 0 );
