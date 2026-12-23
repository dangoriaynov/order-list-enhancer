/* Чиста математика прогнозу закупівлі (без DOM/jQuery).
   Тестується локально: node tests/forecast/test-calc.js */
( function ( root ) {
	'use strict';

	var C = {};

	function pad( n ) { return ( n < 10 ? '0' : '' ) + n; }
	function has( o, k ) { return Object.prototype.hasOwnProperty.call( o, k ); }

	// 365 ключів 'MM-DD' (без 29 лютого - воно складається у 28-ме).
	C.mmddList = function () {
		var days = [ 31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 ];
		var out = [];
		for ( var m = 0; m < 12; m++ ) {
			for ( var d = 1; d <= days[ m ]; d++ ) { out.push( pad( m + 1 ) + '-' + pad( d ) ); }
		}
		return out;
	};

	// 'YYYY-MM-DD' -> 'MM-DD'.
	C.mmddOf = function ( ymd ) {
		var k = ( ymd || '' ).slice( 5 );
		return ( '02-29' === k ) ? '02-28' : k;
	};

	// Скласти 29 лютого у 28-ме, щоб роки накладались 1-в-1.
	C.foldFeb29 = function ( yearSeries ) {
		var out = {};
		for ( var k in yearSeries ) {
			if ( ! has( yearSeries, k ) ) { continue; }
			var key = ( '02-29' === k ) ? '02-28' : k;
			out[ key ] = ( out[ key ] || 0 ) + yearSeries[ k ];
		}
		return out;
	};

	// Сума за календарний відрізок [start..end] включно; відрізок через Новий рік
	// (end < start) береться з ТОГО САМОГО року двома шматками (свідоме спрощення).
	C.rangeSum = function ( yearSeries, startMMDD, endMMDD ) {
		if ( ! yearSeries ) { return 0; }
		if ( endMMDD < startMMDD ) {
			return C.rangeSum( yearSeries, startMMDD, '12-31' ) + C.rangeSum( yearSeries, '01-01', endMMDD );
		}
		var sum = 0;
		for ( var k in yearSeries ) {
			if ( has( yearSeries, k ) && k >= startMMDD && k <= endMMDD ) { sum += yearSeries[ k ]; }
		}
		return sum;
	};

	// Об'єднаний ряд цілі у вибраних одиницях: {year: {mmdd: value}}.
	// target: {type:'product'} | {type:'variation', id}; unit: 'kg' | 'pcs'.
	// У 'kg' варіації без ваги пропускаються (вони рахуються лише в штуках).
	C.unitSeries = function ( variations, target, unit ) {
		var out = {};
		for ( var i = 0; i < variations.length; i++ ) {
			var v = variations[ i ];
			if ( 'variation' === target.type && v.id !== target.id ) { continue; }
			var factor = 1;
			if ( 'kg' === unit ) {
				if ( null === v.weight_kg || undefined === v.weight_kg ) { continue; }
				factor = v.weight_kg;
			}
			for ( var year in v.series ) {
				if ( ! has( v.series, year ) ) { continue; }
				var folded = C.foldFeb29( v.series[ year ] );
				out[ year ] = out[ year ] || {};
				for ( var k in folded ) {
					if ( has( folded, k ) ) { out[ year ][ k ] = ( out[ year ][ k ] || 0 ) + folded[ k ] * factor; }
				}
			}
		}
		return out;
	};

	// Кумулятивна крива року по 365 точках (для графіка).
	C.cumulative = function ( yearSeries, mmdd ) {
		mmdd = mmdd || C.mmddList();
		var out = [];
		var acc = 0;
		for ( var i = 0; i < mmdd.length; i++ ) {
			acc += ( yearSeries && yearSeries[ mmdd[ i ] ] ) ? yearSeries[ mmdd[ i ] ] : 0;
			out.push( acc );
		}
		return out;
	};

	// Прогнозна крива поточного року: до сьогодні - null (там малює фактична лінія),
	// від сьогодні - факт + приріст опорного року за той самий відрізок × коефіцієнт.
	C.projection = function ( curSeries, refSeries, todayMMDD, coefficient, mmdd ) {
		mmdd = mmdd || C.mmddList();
		var cumCur = C.cumulative( curSeries, mmdd );
		var cumRef = C.cumulative( refSeries, mmdd );
		var ti = mmdd.indexOf( todayMMDD );
		if ( -1 === ti ) { ti = mmdd.length - 1; }
		var out = [];
		for ( var i = 0; i < mmdd.length; i++ ) {
			out.push( i < ti ? null : cumCur[ ti ] + ( cumRef[ i ] - cumRef[ ti ] ) * coefficient );
		}
		return out;
	};

	// Авто-коефіцієнт: цей рік [01-01..сьогодні] ÷ опорний рік за той самий відрізок.
	C.autoCoefficient = function ( series, currentYear, refYear, todayMMDD ) {
		var cur = C.rangeSum( series[ currentYear ], '01-01', todayMMDD );
		var ref = C.rangeSum( series[ refYear ], '01-01', todayMMDD );
		if ( ref <= 0 ) { return { value: 1, refZero: true }; }
		var value = cur / ref;
		if ( value < 0 ) { value = 0; } // чистий мінус цього року - коефіцієнт 0, прогноз нульовий
		return { value: value, refZero: false };
	};

	C.forecast = function ( refSliceSum, coefficient, marginPct ) {
		return refSliceSum * coefficient * ( 1 + marginPct / 100 );
	};

	// Резерв після зміни цілі чи року: збережений для неї; інакше набраний вручну лишається,
	// а чужий збережений (shownIsSaved) поступається типовому.
	C.marginFor = function ( saved, shown, shownIsSaved, fallback ) {
		if ( saved ) { return saved.margin; }
		return shownIsSaved ? fallback : shown;
	};

	// Кількість у вибраних одиницях; null - без ваги в кілограмах не порахувати.
	C.inUnit = function ( qty, unit, weight ) {
		if ( 'kg' !== unit ) { return qty; }
		return ( null === weight || undefined === weight ) ? null : qty * weight;
	};

	C.ofTarget = function ( target, variationId ) {
		return 'variation' !== target.type || variationId === target.id;
	};

	// Чи ведуться партії цілі; без них залишок береться зі складу WooCommerce.
	C.tracked = function ( batches, target ) {
		return batches.some( function ( b ) { return C.ofTarget( target, b.variation_id ); } );
	};

	// Партії цілі у вибраних одиницях; без ваги - пропускаються. weights: {variation_id: kg|null}.
	C.unitBatches = function ( batches, target, unit, weights ) {
		var out = [];
		for ( var i = 0; i < batches.length; i++ ) {
			var b = batches[ i ];
			var qty = C.ofTarget( target, b.variation_id ) ? C.inUnit( b.qty, unit, weights[ b.variation_id ] ) : null;
			if ( null !== qty ) { out.push( { qty: qty, expiry: b.expiry, expired: b.expired } ); }
		}
		return out;
	};

	// Залишок на складі WooCommerce; null - запас не ведеться або його не перевести в кілограми.
	C.shopStock = function ( variations, target, unit ) {
		var sum = null;
		for ( var i = 0; i < variations.length; i++ ) {
			var v = variations[ i ];
			if ( ! C.ofTarget( target, v.id ) || null === v.wc_stock || undefined === v.wc_stock ) { continue; }
			var qty = C.inUnit( v.wc_stock, unit, v.weight_kg );
			if ( null !== qty ) { sum = ( sum || 0 ) + qty; }
		}
		return sum;
	};

	// FIFO проти строків: партія покриває лише попит, що настане ДО її строку.
	// batches: [{qty, expiry}] в одиницях виміру, ВІДСОРТОВАНІ за строком ASC;
	// demandTo(expiryYMD) - кумулятивний попит від сьогодні до min(строку, горизонту).
	C.usableStock = function ( batches, demandTo ) {
		var covered = 0;
		for ( var i = 0; i < batches.length; i++ ) {
			var limit = demandTo( batches[ i ].expiry );
			var use   = Math.min( batches[ i ].qty, Math.max( 0, limit - covered ) );
			covered  += use;
		}
		return covered;
	};

	// Скільки докупити ДО КІНЦЯ РОКУ. Прострочене не продається; партія покриває лише попит
	// до свого строку; без партій залишок береться зі складу WooCommerce (строків там немає).
	// data: {variations, batches}; refSeries - ряд опорного року у вибраних одиницях.
	C.purchase = function ( data, target, unit, refSeries, todayYMD, coefficient, marginPct ) {
		var yearEnd = todayYMD.slice( 0, 4 ) + '-12-31';
		var demandTo = function ( expiryYMD ) {
			var end = ( expiryYMD > yearEnd ) ? yearEnd : expiryYMD;
			if ( end <= todayYMD ) { return 0; }
			return C.forecast( C.rangeSum( refSeries, C.mmddOf( todayYMD ), C.mmddOf( end ) ), coefficient, marginPct );
		};
		var weights = {};
		data.variations.forEach( function ( v ) { weights[ v.id ] = v.weight_kg; } );
		var batches = C.unitBatches( data.batches, target, unit, weights );
		var good    = batches.filter( function ( b ) { return ! b.expired; } );
		var total   = function ( list ) { return list.reduce( function ( sum, b ) { return sum + Math.max( 0, b.qty ); }, 0 ); };
		var tracked = C.tracked( data.batches, target );
		var shop    = tracked ? null : C.shopStock( data.variations, target, unit );
		var need    = C.forecast( C.rangeSum( refSeries, C.mmddOf( todayYMD ), '12-31' ), coefficient, marginPct );
		good.sort( function ( a, b ) { return a.expiry < b.expiry ? -1 : ( a.expiry > b.expiry ? 1 : 0 ); } );
		var usable  = ( null !== shop ) ? Math.min( shop, need ) : C.usableStock( good, demandTo );
		return {
			need: need,
			tracked: tracked,
			fromShop: null !== shop,
			stock: ( null !== shop ) ? shop : total( good ),
			expired: total( batches.filter( function ( b ) { return b.expired; } ) ),
			usable: usable,
			buy: Math.max( 0, need - usable )
		};
	};

	// Розбивка прогнозу (кг) по варіаціях у штуках за кг-частками опорного року.
	C.variationSplit = function ( forecastKg, variations, refYear, startMMDD, endMMDD ) {
		var shares = [];
		var total = 0;
		var i;
		for ( i = 0; i < variations.length; i++ ) {
			var v = variations[ i ];
			var kg = 0;
			if ( null !== v.weight_kg && undefined !== v.weight_kg ) {
				kg = C.rangeSum( C.foldFeb29( v.series[ refYear ] || {} ), startMMDD, endMMDD ) * v.weight_kg;
			}
			if ( kg < 0 ) { kg = 0; } // повернень більше ніж продажів - частка нульова, не спотворює інших
			shares.push( kg );
			total += kg;
		}
		var out = [];
		for ( i = 0; i < variations.length; i++ ) {
			var pcs = 0;
			if ( total > 0 && shares[ i ] > 0 && variations[ i ].weight_kg > 0 ) {
				pcs = Math.ceil( ( forecastKg * shares[ i ] / total ) / variations[ i ].weight_kg );
			}
			out.push( { id: variations[ i ].id, pcs: pcs } );
		}
		return out;
	};

	if ( 'undefined' !== typeof module && module.exports ) { module.exports = C; }
	else { root.OrdelistForecastCalc = C; }
} )( 'undefined' !== typeof self ? self : this );
