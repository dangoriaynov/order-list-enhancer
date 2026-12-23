// Standalone unit tests for the purchase-forecast math (no browser, no WordPress).
// Run: node tests/forecast/test-calc.js
'use strict';
var C = require( '../../assets/js/ole-forecast-calc.js' );

var fails = 0;
function check( cond, msg ) {
	console.log( ( cond ? 'ok   - ' : 'FAIL - ' ) + msg );
	if ( ! cond ) { fails++; }
}

// ---- mmddList ----
var days = C.mmddList();
check( days.length === 365, 'mmddList has 365 days' );
check( days[ 0 ] === '01-01' && days[ 364 ] === '12-31', 'mmddList spans 01-01..12-31' );
check( days.indexOf( '02-28' ) !== -1 && days.indexOf( '02-29' ) === -1, 'no Feb 29 in mmddList' );

// ---- foldFeb29 ----
var folded = C.foldFeb29( { '02-28': 2, '02-29': 3, '03-01': 1 } );
check( folded[ '02-28' ] === 5 && folded[ '03-01' ] === 1 && ! ( '02-29' in folded ), 'Feb 29 folds into Feb 28' );

// ---- rangeSum ----
var ys = { '01-05': 2, '03-15': 4, '12-25': 6 };
check( C.rangeSum( ys, '01-01', '03-31' ) === 6, 'rangeSum sums inside range' );
check( C.rangeSum( ys, '03-15', '03-15' ) === 4, 'rangeSum boundaries inclusive' );
check( C.rangeSum( ys, '12-20', '01-10' ) === 8, 'wrapped range sums both same-year segments' );
check( C.rangeSum( null, '01-01', '12-31' ) === 0, 'missing year -> 0' );
check( C.rangeSum( { '01-05': 5, '01-08': -2 }, '01-01', '01-31' ) === 3, 'negative refund days net out' );

// ---- unitSeries ----
var variations = [
	{ id: 10, weight_kg: 0.5,  series: { '2025': { '01-02': 4 } } },          // 4 шт = 2 кг
	{ id: 11, weight_kg: null, series: { '2025': { '01-02': 7 } } },          // без ваги
	{ id: 12, weight_kg: 1,    series: { '2025': { '02-29': 2, '01-02': 1 } } } // з 29 лютого
];
var kg = C.unitSeries( variations, { type: 'product' }, 'kg' );
check( kg[ '2025' ][ '01-02' ] === 3, 'product kg sums weighted variations, skips null weight (2+1)' );
check( kg[ '2025' ][ '02-28' ] === 2, 'unitSeries folds Feb 29' );
var pcs = C.unitSeries( variations, { type: 'product' }, 'pcs' );
check( pcs[ '2025' ][ '01-02' ] === 12, 'product pcs counts all variations (4+7+1)' );
var one = C.unitSeries( variations, { type: 'variation', id: 11 }, 'pcs' );
check( one[ '2025' ][ '01-02' ] === 7, 'variation mode filters to one id' );

// ---- cumulative ----
var cum = C.cumulative( { '01-01': 1, '12-31': 2 } );
check( cum[ 0 ] === 1 && cum[ 363 ] === 1 && cum[ 364 ] === 3, 'cumulative accumulates across the year' );

// ---- autoCoefficient ----
var series = { '2025': { '01-10': 10 }, '2026': { '01-10': 5 } };
var co = C.autoCoefficient( series, '2026', '2025', '06-01' );
check( Math.abs( co.value - 0.5 ) < 1e-9 && co.refZero === false, 'auto coefficient = current YTD / ref YTD' );
var co0 = C.autoCoefficient( series, '2026', '2020', '06-01' );
check( co0.value === 1 && co0.refZero === true, 'zero reference slice -> coefficient 1 + flag' );
var coNeg = C.autoCoefficient( { '2025': { '01-10': 10 }, '2026': { '01-05': 2, '01-08': -5 } }, '2026', '2025', '06-01' );
check( coNeg.value === 0 && coNeg.refZero === false, 'negative current-year net clamps coefficient to 0' );

// ---- forecast ----
check( Math.abs( C.forecast( 100, 0.5, 20 ) - 60 ) < 1e-9, 'forecast = slice * coef * (1+margin%)' );

// ---- purchase: скільки докупити до кінця року ----
// Опорний рік: 10 шт у серпні, 20 у жовтні, 30 у грудні; сьогодні 01.07.2026.
function plan( batches, over ) {
	over = over || {};
	var variations = [
		{ id: 10, weight_kg: 0.5, wc_stock: 8 },
		{ id: 11, weight_kg: null, wc_stock: 4 },
		{ id: 12, weight_kg: 1, wc_stock: null }
	];
	return C.purchase( { variations: over.variations || variations, batches: batches }, over.target || { type: 'product' }, over.unit || 'pcs',
		{ '03-01': 99, '08-15': 10, '10-15': 20, '12-15': 30 }, '2026-07-01', over.coef || 1, over.margin || 0 );
}
var good = { variation_id: 10, expiry: '2099-12-31', qty: 25 };
var r = plan( [ good ] );
check( r.need === 60 && r.stock === 25 && r.buy === 35, 'buys what the stock does not cover, only for the rest of the year' );
check( plan( [ good ], { coef: 0.5, margin: 20 } ).need === 36, 'coefficient and margin apply to the need' );
check( plan( [ { variation_id: 10, expiry: '2099-12-31', qty: 500 } ] ).buy === 0, 'more stock than needed - nothing to buy' );
r = plan( [ good, { variation_id: 10, expiry: '2026-06-01', qty: 7, expired: true } ] );
check( r.stock === 25 && r.expired === 7 && r.buy === 35, 'expired stock is shown but does not count' );
r = plan( [ { variation_id: 10, expiry: '2026-09-01', qty: 25 } ] );
check( r.stock === 25 && r.usable === 10 && r.buy === 50, 'a batch serves only the demand before its date' );
r = plan( [ { variation_id: 12, expiry: '2099-12-31', qty: 40 }, { variation_id: 10, expiry: '2026-09-01', qty: 10 } ] );
check( r.usable === 50, 'the batch that expires first is sold first, whatever the order in the list' );
r = plan( [ good, { variation_id: 11, expiry: '2099-12-31', qty: 3 }, { variation_id: 12, expiry: '2099-12-31', qty: 2 } ], { unit: 'kg' } );
check( r.stock === 14.5, 'kilograms leave out a variation without weight' );
check( C.tracked( [ good ], { type: 'product' } ) && C.tracked( [ good ], { type: 'variation', id: 10 } ), 'a product with batches is tracked' );
check( ! C.tracked( [ good ], { type: 'variation', id: 11 } ), 'batches of another variation do not count for this one' );
r = plan( [ good, { variation_id: 12, expiry: '2099-12-31', qty: 2 } ], { target: { type: 'variation', id: 12 } } );
check( r.stock === 2 && r.tracked, 'one variation counts only its own batches' );
r = plan( [] );
check( r.fromShop && ! r.tracked && r.stock === 12 && r.buy === 48, 'without batches the shop stock is used' );
check( plan( [], { unit: 'kg' } ).stock === 4, 'the shop stock in kilograms leaves out what has no weight' );
r = plan( [], { target: { type: 'variation', id: 12 } } );
check( ! r.fromShop && r.stock === 0 && r.buy === 60, 'no batches and no shop stock - everything is to be bought' );

// ---- variationSplit ----
var vs = [
	{ id: 10, weight_kg: 0.5,  series: { '2025': { '02-01': 8 } } },  // 4 кг ref
	{ id: 11, weight_kg: null, series: { '2025': { '02-01': 9 } } },  // без ваги -> 0
	{ id: 12, weight_kg: 1,    series: { '2025': { '02-01': 4 } } }   // 4 кг ref
];
var split = C.variationSplit( 10, vs, '2025', '01-01', '12-31' );
check( split[ 0 ].id === 10 && split[ 0 ].pcs === 10, 'split: 50% share of 10kg at 0.5kg -> 10 pcs' );
check( split[ 1 ].pcs === 0, 'split: null-weight variation gets 0' );
check( split[ 2 ].pcs === 5, 'split: 50% share of 10kg at 1kg -> 5 pcs' );
check( split[ 0 ].pcs === Math.ceil( split[ 0 ].pcs ), 'split rounds up' );
var none = C.variationSplit( 10, vs, '2019', '01-01', '12-31' );
check( none[ 0 ].pcs === 0 && none[ 2 ].pcs === 0, 'zero reference total -> all zeros' );
var vsNeg = [
	{ id: 20, weight_kg: 1, series: { '2025': { '02-01': 10 } } },  // +10 кг в опорному відрізку
	{ id: 21, weight_kg: 1, series: { '2025': { '02-01': -5 } } }   // чистий мінус — частка 0
];
var splitNeg = C.variationSplit( 10, vsNeg, '2025', '01-01', '12-31' );
check( splitNeg[ 0 ].pcs === 10 && splitNeg[ 1 ].pcs === 0, 'negative ref share clamped to zero, others not inflated' );

// ---- projection ----
var pjCur = { '01-01': 10, '01-02': 5 };                       // факт: 10,15,15,…
var pjRef = { '01-01': 100, '01-03': 20, '01-04': 30 };        // опорний: 100,100,120,150,…
var pj = C.projection( pjCur, pjRef, '01-02', 0.5 );
check( pj[ 0 ] === null, 'projection is null before today' );
check( pj[ 1 ] === 15, 'projection starts at actual cumulative today' );
check( pj[ 2 ] === 25, 'projection adds ref growth × coefficient (15 + 20×0.5)' );
check( pj[ 3 ] === 40, 'projection accumulates ref growth (15 + 50×0.5)' );
check( pj[ 364 ] === 40, 'projection flat when reference has no later sales' );
var pjNoRef = C.projection( pjCur, null, '01-02', 0.5 );
check( pjNoRef[ 200 ] === 15, 'empty reference year -> flat projection' );
var pjEnd = C.projection( pjCur, pjRef, '12-31', 2 );
check( pjEnd[ 363 ] === null && pjEnd[ 364 ] === 15, 'today at year end -> single point' );
var pjZero = C.projection( pjCur, pjRef, '01-02', 0 );
check( pjZero[ 300 ] === 15, 'coefficient 0 -> flat projection' );

// ---- usableStock: партія покриває лише попит, що настане до її строку ----
var demandCurve = { '2026-09-01': 30, '2026-12-31': 100 }; // кумулятивний попит до дати
var dTo = function ( ymd ) { return demandCurve[ ymd > '2026-12-31' ? '2026-12-31' : ymd ] || 0; };
check( C.usableStock( [], dTo ) === 0, 'usable: no batches -> 0' );
check( C.usableStock( [ { qty: 50, expiry: '2099-12-31' } ], dTo ) === 50, 'usable: unexpiring batch below demand -> full qty' );
check( C.usableStock( [ { qty: 200, expiry: '2099-12-31' } ], dTo ) === 100, 'usable: capped by total demand' );
check( C.usableStock( [ { qty: 100, expiry: '2026-09-01' } ], dTo ) === 30, 'usable: early expiry serves only demand before it' );
check( C.usableStock( [ { qty: 100, expiry: '2026-09-01' }, { qty: 100, expiry: '2099-12-31' } ], dTo ) === 100, 'usable: later batch covers the remaining demand' );
check( C.usableStock( [ { qty: 10, expiry: '2026-09-01' }, { qty: 15, expiry: '2026-09-01' } ], dTo ) === 25, 'usable: same-expiry batches share the early demand' );

// ---- marginFor: резерв після зміни товару чи року ----
check( C.marginFor( { coef: 1, margin: 50 }, '20', false, 20 ) === 50, 'margin: the one saved for the target wins' );
check( C.marginFor( { coef: 1, margin: 0 }, '20', false, 20 ) === 0, 'margin: a saved zero counts' );
check( C.marginFor( undefined, '50', true, 20 ) === 20, 'margin: the one saved for another product does not carry over' );
check( C.marginFor( undefined, '35', false, 20 ) === '35', 'margin: a hand-typed one stays' );

console.log( fails ? '\n' + fails + ' FAILED' : '\nALL PASS' );
process.exit( fails ? 1 : 0 );
