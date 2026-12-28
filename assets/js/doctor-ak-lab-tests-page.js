/**
 * Doctor AK Portal — the lab-test booking pages: the "Book a lab test"
 * landing page (templates/directory/lab-tests-page.php), the lab
 * comparison (lab-compare.php) and checkout (lab-checkout.php).
 *
 * Location (all pages): the patient's city and area live in the
 * `dak_lab_loc` cookie as "city~area" (the server reads it on the compare
 * page). If they share their device location, the coordinates stay in this
 * tab (sessionStorage) and are only used to work out distances here.
 *
 * Landing: the location is detected, never asked (the city the home page
 * found, else the device location → nearest city we cover). Step 1 shows
 * the tests — in that city once known (prices "from" its labs), else at
 * every partner lab — to add to the cart (doctor-ak-lab-cart.js,
 * window.DakLabCart); step 2 is the cart, with how many labs can do all of
 * it, and on to the comparison. Tests arriving as ?tests=1,2 (a doctor's
 * suggestion) go into the cart too.
 *
 * Compare: sorts the labs by price, distance or rating, and replaces the
 * distances with ones from the device location when shared.
 *
 * Checkout: switching between lab visit and home collection shows that
 * method's days and time slots, the address box and the fee. The server
 * checks everything again.
 */
( function () {
	'use strict';

	var settings = window.dakLabsPage || {};
	var labels = settings.labels || {};
	var POS_KEY = 'dakLabPos';

	function fill( template, a, b ) {
		return String( template || '' ).replace( '%1$s', a ).replace( '%2$s', b ).replace( '%d', a ).replace( '%s', a );
	}

	function money( amount ) {
		return 'Rs. ' + Math.round( amount ).toLocaleString( 'en-US' );
	}

	/*
	 * Custom package (Lab_Bundles): the patient's own choice of single tests
	 * at one lab costs less — the best tier reached comes off each test,
	 * rounded to whole rupees per test, exactly as the server prices it.
	 * Only applied once the patient chose "Build your own package" (the
	 * cart's `custom` flag); before that it's only offered.
	 */
	var Bundle = {
		on: !! ( settings.bundles && settings.bundles.on && settings.bundles.tiers && settings.bundles.tiers.length ),
		tiers: ( settings.bundles && settings.bundles.tiers ) || [],

		// The best tier reached with this many tests, or null.
		tier: function ( count ) {
			var found = null;

			if ( this.on ) {
				this.tiers.forEach( function ( tier ) {
					if ( count >= tier.min ) {
						found = tier;
					}
				} );
			}

			return found;
		},

		// The next tier up, with how many more tests it needs, or null.
		next: function ( count ) {
			var found = null;

			if ( this.on ) {
				this.tiers.forEach( function ( tier ) {
					if ( ! found && count < tier.min ) {
						found = { min: tier.min, percent: tier.percent, need: tier.min - count };
					}
				} );
			}

			return found;
		},

		price: function ( price, percent ) {
			if ( ! percent || price <= 0 ) {
				return price;
			}

			return Math.min( price, Math.max( 0, Math.round( price * ( 100 - percent ) / 100 ) ) );
		},

		// A lab's single-test prices → { total, saving, percent }.
		apply: function ( prices ) {
			var tier = this.tier( prices.length );
			var percent = tier ? tier.percent : 0;
			var total = 0;
			var list = 0;

			prices.forEach( function ( price ) {
				list += price;
				total += Bundle.price( price, percent );
			} );

			return { total: total, saving: list - total, percent: percent };
		}
	};

	/* ---------------------------------------------------------------------
	 * Location
	 * ------------------------------------------------------------------- */

	var Loc = {
		cookie: settings.locCookie || 'dak_lab_loc',

		get: function () {
			var match = new RegExp( '(?:^|; )' + this.cookie + '=([^;]*)' ).exec( document.cookie );
			var value = match ? decodeURIComponent( match[1] ) : '';
			var parts = /^([a-z0-9-]+)(?:~([a-z0-9-]*))?$/.exec( value );

			return parts ? { city: parts[1], area: parts[2] || '' } : null;
		},

		set: function ( city, area ) {
			document.cookie = this.cookie + '=' + encodeURIComponent( city + '~' + ( area || '' ) ) + '; path=/; max-age=' + ( 30 * 86400 ) + '; SameSite=Lax' + ( settings.secure ? '; Secure' : '' );
			document.dispatchEvent( new CustomEvent( 'dak-lab-loc-change' ) );
		},

		// The device location, kept in this tab only.
		pos: function () {
			try {
				var raw = window.sessionStorage.getItem( POS_KEY );
				var pos = raw ? JSON.parse( raw ) : null;

				return pos && 'number' === typeof pos.lat && 'number' === typeof pos.lng ? pos : null;
			} catch ( e ) {
				return null;
			}
		},

		setPos: function ( lat, lng ) {
			try {
				window.sessionStorage.setItem( POS_KEY, JSON.stringify( { lat: lat, lng: lng } ) );
			} catch ( e ) {
				// Private mode: distances just won't survive a reload.
			}
		},

		km: function ( lat1, lng1, lat2, lng2 ) {
			var rad = Math.PI / 180;
			var dLat = ( lat2 - lat1 ) * rad;
			var dLng = ( lng2 - lng1 ) * rad;
			var a = Math.pow( Math.sin( dLat / 2 ), 2 ) + Math.cos( lat1 * rad ) * Math.cos( lat2 * rad ) * Math.pow( Math.sin( dLng / 2 ), 2 );

			return 6371 * 2 * Math.atan2( Math.sqrt( a ), Math.sqrt( 1 - a ) );
		},

		// The area (with a known point) nearest to a position.
		nearestArea: function ( cities, lat, lng ) {
			var best = null;

			cities.forEach( function ( city ) {
				city.areas.forEach( function ( area ) {
					if ( null === area.lat || undefined === area.lat ) {
						return;
					}

					var d = Loc.km( lat, lng, area.lat, area.lng );

					if ( ! best || d < best.km ) {
						best = { city: city, area: area, km: d };
					}
				} );
			} );

			return best;
		},

		/**
		 * Finds the patient without asking them anything: the device
		 * location (unless they've blocked it) → the nearest area we cover
		 * (within ~60 km). Calls back with { city, area, km } or null.
		 *
		 * @param {Array}    cities Lab_Geo::script_data().
		 * @param {Function} done   Callback.
		 */
		detect: function ( cities, done ) {
			if ( ! navigator.geolocation || ( 'isSecureContext' in window && ! window.isSecureContext ) ) {
				done( null );
				return;
			}

			function locate() {
				navigator.geolocation.getCurrentPosition(
					function ( position ) {
						var lat = position.coords.latitude;
						var lng = position.coords.longitude;
						var near = Loc.nearestArea( cities, lat, lng );

						Loc.setPos( lat, lng );
						done( near && near.km <= 60 ? near : null );
					},
					function () {
						done( null );
					},
					{ enableHighAccuracy: false, timeout: 10000, maximumAge: 1800000 }
				);
			}

			if ( navigator.permissions && navigator.permissions.query ) {
				navigator.permissions.query( { name: 'geolocation' } ).then(
					function ( status ) {
						if ( 'denied' === status.state ) {
							done( null );
						} else {
							locate();
						}
					},
					locate
				);
			} else {
				locate();
			}
		},

		/**
		 * The city the home page already found for this visitor (its search
		 * bar detects it too), when we have labs there: { city, area: '' }.
		 *
		 * @param {Array} cities Lab_Geo::script_data().
		 * @return {Object|null}
		 */
		homeCity: function ( cities ) {
			var slug = '';

			try {
				slug = String( window.localStorage.getItem( 'dakHomeCity' ) || '' ).toLowerCase();
			} catch ( e ) {
				return null;
			}

			var hit = null;

			cities.forEach( function ( city ) {
				if ( slug && ( city.key === slug || String( city.name || '' ).toLowerCase() === slug ) ) {
					hit = { city: city.key, area: '' };
				}
			} );

			return hit;
		},

		// The patient chose "Show all cities": don't detect again this visit.
		allCities: function ( on ) {
			try {
				if ( undefined === on ) {
					return '1' === window.sessionStorage.getItem( 'dakLabAllCities' );
				}

				window.sessionStorage.setItem( 'dakLabAllCities', on ? '1' : '' );
			} catch ( e ) {
				return false;
			}

			return on;
		},

		clear: function () {
			document.cookie = this.cookie + '=; path=/; max-age=0; SameSite=Lax' + ( settings.secure ? '; Secure' : '' );
		},

		label: function ( cities, location ) {
			var city = null;
			var area = null;

			cities.forEach( function ( c ) {
				if ( c.key === location.city ) {
					city = c;
					c.areas.forEach( function ( a ) {
						if ( a.key === location.area ) {
							area = a;
						}
					} );
				}
			} );

			return city ? ( area ? area.name + ', ' : '' ) + city.name : '';
		},
	};

	window.DakLabLoc = Loc;

	/* ---------------------------------------------------------------------
	 * Lab and category pages: the search box and category chips filter the
	 * test list ([data-dak-filter-scope] holds both and the list).
	 * ------------------------------------------------------------------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '[data-dak-filter-scope]' ).forEach( function ( scope ) {
			var input = scope.querySelector( '[data-dak-filter]' );
			var chips = scope.querySelectorAll( '[data-dak-filter-cat]' );
			var items = scope.querySelectorAll( '[data-dak-filter-list] > [data-search]' );
			var empty = scope.querySelector( '[data-dak-filter-empty]' );
			var cat = '';

			function apply() {
				var q = input ? input.value.trim().toLowerCase() : '';
				var shown = 0;

				items.forEach( function ( item ) {
					var ok = ( ! q || -1 !== item.getAttribute( 'data-search' ).indexOf( q ) ) && ( ! cat || cat === item.getAttribute( 'data-cat' ) );
					item.hidden = ! ok;
					shown += ok ? 1 : 0;
				} );

				if ( empty ) {
					empty.hidden = shown > 0;
				}
			}

			if ( input ) {
				input.addEventListener( 'input', apply );
			}

			chips.forEach( function ( chip ) {
				chip.addEventListener( 'click', function () {
					cat = chip.getAttribute( 'data-dak-filter-cat' );
					chips.forEach( function ( other ) {
						var on = other === chip;
						other.classList.toggle( 'is-on', on );
						other.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
					} );
					apply();
				} );
			} );
		} );
	} );

	/* ---------------------------------------------------------------------
	 * Landing page: location → tests in that city → cart → compare.
	 * ------------------------------------------------------------------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '[data-dak-labs-page]' );
		var dataEl = document.getElementById( 'dak-labs-data' );
		var cartApi = window.DakLabCart;

		if ( ! root || ! dataEl || ! cartApi ) {
			return;
		}

		var data;

		try {
			data = JSON.parse( dataEl.textContent );
		} catch ( e ) {
			return;
		}

		var tests = {};
		var labs = {};
		var packages = {};
		var cities = data.cities || [];

		data.tests.forEach( function ( test ) {
			tests[ test.id ] = test;
		} );

		data.labs.forEach( function ( lab ) {
			labs[ lab.id ] = lab;
		} );

		( data.packages || [] ).forEach( function ( pack ) {
			packages[ pack.id ] = pack;
		} );

		// Arrived with ?tests= (a doctor's suggestion, an older link): into the
		// cart, then out of the address.
		var incoming = ( data.picked || [] ).filter( function ( id ) {
			return tests[ id ];
		} );

		if ( incoming.length ) {
			var start = cartApi.get();

			incoming.forEach( function ( id ) {
				if ( -1 === start.tests.indexOf( id ) ) {
					start.tests.push( id );
				}
			} );

			if ( parseInt( data.lab, 10 ) && ! start.package ) {
				start.lab = parseInt( data.lab, 10 );
			}

			cartApi.set( start );

			if ( window.history && window.history.replaceState && 'file:' !== window.location.protocol ) {
				var query = window.location.search.replace( /^\?/, '' ).split( '&' ).filter( function ( part ) {
					return part && 0 !== part.indexOf( 'tests=' ) && 0 !== part.indexOf( 'lab=' );
				} );

				try {
					window.history.replaceState( null, '', window.location.pathname + ( query.length ? '?' + query.join( '&' ) : '' ) + window.location.hash );
				} catch ( e ) {
					// Not essential.
				}
			}
		}

		// No "where are you?" step: the location is detected (see the end of
		// this handler). Until it's known everything shows, priced across all
		// partner labs; the summary line appears once a city is known.
		var locSummary = root.querySelector( '[data-dak-loc-summary]' );
		var locLabel = root.querySelector( '[data-dak-loc-label]' );
		var autoNote = root.querySelector( '[data-dak-loc-auto]' );
		var pickHeading = root.querySelector( '[data-dak-labs-pick-heading]' );
		var noCity = root.querySelector( '[data-dak-labs-nocity]' );
		var book = root.querySelector( '[data-dak-labs-book]' );
		var choices = root.querySelector( '[data-dak-labs-choices]' );
		var pickedList = root.querySelector( '[data-dak-labs-picked]' );
		var packageNote = root.querySelector( '[data-dak-labs-package-note]' );
		var cartBar = root.querySelector( '[data-dak-labs-cart]' );
		var cartText = root.querySelector( '[data-dak-labs-cart-text]' );
		var total = root.querySelector( '[data-dak-labs-total]' );
		var checkout = root.querySelector( '[data-dak-labs-checkout]' );
		var location = Loc.get();
		var cityLabs = [];

		function validLocation( loc ) {
			return loc && cities.some( function ( city ) {
				return city.key === loc.city;
			} ) ? loc : null;
		}

		location = validLocation( location );

		function cityName( key ) {
			var name = '';

			cities.forEach( function ( city ) {
				if ( city.key === key ) {
					name = city.name;
				}
			} );

			return name;
		}

		// A test's prices at this city's labs, lab_id => price.
		function cityPrices( test ) {
			var out = {};

			Object.keys( test.prices ).forEach( function ( labId ) {
				if ( -1 !== cityLabs.indexOf( parseInt( labId, 10 ) ) ) {
					out[ labId ] = test.prices[ labId ];
				}
			} );

			return out;
		}

		function currentPackage() {
			var cart = cartApi.get();

			return cart.package && packages[ cart.package ] ? packages[ cart.package ] : null;
		}

		// The labs offering a package, as numbers.
		function packLabs( pack ) {
			return Object.keys( pack.offers || {} ).map( Number );
		}

		/*
		 * The lab the cart's package is booked at: the cart's lab when it
		 * offers the package, else the only lab offering it; 0 while the
		 * patient still has to choose (Lab_Cart::quote() decides the same).
		 */
		function packLab() {
			var pack = currentPackage();
			var cart = cartApi.get();
			var all;

			if ( ! pack ) {
				return 0;
			}

			if ( cart.lab && undefined !== pack.offers[ cart.lab ] ) {
				return cart.lab;
			}

			all = packLabs( pack );

			return 1 === all.length ? all[0] : 0;
		}

		// A package card's offers at this city's labs, lab_id => [ price, save% ].
		function cardCityOffers( card ) {
			var offers = {};
			var out = {};

			try {
				offers = JSON.parse( card.getAttribute( 'data-dak-pack-offers' ) || '{}' ) || {};
			} catch ( e ) {
				offers = {};
			}

			Object.keys( offers ).forEach( function ( labId ) {
				if ( -1 !== cityLabs.indexOf( parseInt( labId, 10 ) ) ) {
					out[ labId ] = offers[ labId ];
				}
			} );

			return out;
		}

		function packInCity( card ) {
			return Object.keys( cardCityOffers( card ) ).length > 0;
		}

		// A package card for this city: "from" its labs' lowest price, how
		// many of them, the best saving — and, when only one lab here offers
		// it, "Add to cart" books it there.
		function cityPackCard( card ) {
			var offers = cardCityOffers( card );
			var ids = Object.keys( offers );
			var from = card.querySelector( '[data-dak-pack-from]' );
			var count = card.querySelector( '[data-dak-pack-count]' );
			var save = card.querySelector( '[data-dak-pack-save]' );
			var add = card.querySelector( '[data-dak-cart-add="package"]' );
			var prices = ids.map( function ( id ) {
				return offers[ id ][0];
			} );
			var best = Math.max.apply( null, ids.map( function ( id ) {
				return offers[ id ][1] || 0;
			} ).concat( [ 0 ] ) );

			if ( ! ids.length || ! from ) {
				return; // Not offered here (hidden), or a one-lab card.
			}

			from.textContent = 1 === ids.length ? money( prices[0] ) : fill( labels.packFrom || 'from %s', money( Math.min.apply( null, prices ) ) );

			if ( count ) {
				count.textContent = 1 === ids.length ? ( labels.packOneLab || 'Offered by 1 lab' ) : fill( labels.packNLabs || 'Offered by %d labs', ids.length );
			}

			if ( save ) {
				save.hidden = best <= 0;
				save.textContent = fill( 1 === ids.length ? ( labels.packSaveOne || '' ) : ( labels.packSaveUpTo || '' ), best );
			}

			if ( add ) {
				add.setAttribute( 'data-lab', 1 === ids.length ? ids[0] : '0' );
			}
		}

		// The patient chose "Build your own package" (never set by itself).
		function isCustom() {
			return !! ( Bundle.on && cartApi.isCustom && cartApi.isCustom() );
		}

		var customCard = root.querySelector( '[data-dak-custom-card]' );

		// Tests in the cart outside its package (only ones this page knows).
		function picked() {
			var pack = currentPackage();

			return cartApi.get().tests.filter( function ( id ) {
				return tests[ id ] && ! ( pack && -1 !== pack.tests.indexOf( id ) );
			} );
		}

		/* Location (detected, never asked) -------------------------------- */

		function setVisible( el, on ) {
			if ( el ) {
				el.hidden = ! on;
			}
		}

		/*
		 * Filters the page to the patient's city — or, while it isn't known
		 * (not detected yet, location blocked, or outside the cities we
		 * cover), shows every test and lab, priced across all partner labs.
		 */
		function applyLocation() {
			setVisible( locSummary, !! location );
			setVisible( root.querySelector( '[data-dak-labs-packages-hint]' ), ! location );

			cityLabs = Object.keys( labs ).map( Number ).filter( function ( id ) {
				return ! location || labs[ id ].city === location.city;
			} );

			if ( ! location ) {
				// The first six packages and partner labs, at the lowest
				// price at any lab (as the server printed them).
				[ [ '[data-dak-pack-labs]', '[data-dak-labs-packages]' ], [ '.dak-labs-labcard[data-city]', '[data-dak-labs-partners]' ] ].forEach( function ( spec ) {
					var first = 0;

					Array.prototype.forEach.call( root.querySelectorAll( spec[0] ), function ( item ) {
						item.hidden = first >= 6;
						first++;
					} );

					// The packages section also holds "Build your own package".
					setVisible( root.querySelector( spec[1] ), first > 0 || ( '[data-dak-labs-packages]' === spec[1] && !! customCard ) );
				} );
			}

			if ( locLabel && location ) {
				locLabel.textContent = Loc.label( cities, location );
			}

			if ( pickHeading ) {
				pickHeading.textContent = location ? fill( labels.testsIn, cityName( location.city ) ) : ( labels.chooseTests || pickHeading.textContent );
			}

			var shown = 0;

			// Test rows: hide what this city doesn't offer; "from" its own prices.
			Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-test]' ), function ( row ) {
				var test = tests[ row.getAttribute( 'data-dak-labs-test' ) ];
				var prices = test ? cityPrices( test ) : {};
				var values = Object.keys( prices ).map( function ( k ) {
					return prices[ k ];
				} );
				var off = ! values.length;

				row.setAttribute( 'data-city-off', off ? '1' : '' );
				row.hidden = off || '1' === row.getAttribute( 'data-search-off' );

				if ( ! off ) {
					shown++;

					var price = row.querySelector( '.dak-labs-test-price' );
					var count = row.querySelector( '.dak-labs-test-labs' );

					if ( price ) {
						price.textContent = fill( labels.from, money( Math.min.apply( null, values ) ) );
					}

					if ( count ) {
						count.textContent = 1 === values.length ? ( labels.oneLab || '1 lab' ) : fill( labels.nLabs || '%d labs', values.length );
					}
				}
			} );

			Array.prototype.forEach.call( root.querySelectorAll( '.dak-labs-popular [data-dak-labs-toggle]' ), function ( chip ) {
				var test = tests[ chip.getAttribute( 'data-dak-labs-toggle' ) ];

				chip.hidden = ! test || ! Object.keys( cityPrices( test ) ).length;
			} );

			setVisible( noCity, 0 === shown );

			if ( ! location ) {
				return;
			}

			// Packages: "from" the lowest price at this city's labs.
			Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-pack-offers]' ), cityPackCard );

			// Packages and partner labs: this city's, six at most.
			[ [ '[data-dak-pack-labs]', 'pack', '[data-dak-labs-packages]' ], [ '.dak-labs-labcard[data-city]', null, '[data-dak-labs-partners]' ] ].forEach( function ( spec ) {
				var visible = 0;

				Array.prototype.forEach.call( root.querySelectorAll( spec[0] ), function ( item ) {
					var on = spec[1] ? packInCity( item ) : item.getAttribute( 'data-city' ) === location.city;

					on = on && visible < 6;
					item.hidden = ! on;
					visible += on ? 1 : 0;
				} );

				setVisible( root.querySelector( spec[2] ), visible > 0 || ( 'pack' === spec[1] && !! customCard ) );
			} );

			// "Partner labs in Karachi", "Health packages in Karachi".
			Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-partners-title], [data-dak-labs-packages-title]' ), function ( title ) {
				if ( title.getAttribute( 'data-in' ) ) {
					title.textContent = fill( title.getAttribute( 'data-in' ), cityName( location.city ) );
				}
			} );
		}

		// "Show all cities": forget the detected city for this visit.
		var clearLoc = root.querySelector( '[data-dak-loc-clear]' );

		if ( clearLoc ) {
			clearLoc.addEventListener( 'click', function () {
				Loc.allCities( true );
				Loc.clear();
				window.location.reload();
			} );
		}

		/* Cart step ------------------------------------------------------ */

		// Labs in the city (or the package's lab) that can do the whole cart —
		// or, given a pool, those labs (the "type a city or area" search
		// looks beyond the chosen city).
		function quotes( fromPool ) {
			var pack = currentPackage();
			var list = picked();
			var pool = fromPool || cityLabs;
			var custom = isCustom();

			// A package: only labs offering it (all of them when none here does).
			if ( pack ) {
				pool = pool.filter( function ( id ) {
					return undefined !== pack.offers[ id ];
				} );

				if ( ! pool.length && ! fromPool ) {
					pool = packLabs( pack );
				}
			}

			return pool.filter( function ( id ) {
				return labs[ id ];
			} ).map( function ( id ) {
				var subtotal = pack ? pack.offers[ id ] : 0;
				var covers = true;
				var prices = [];

				list.forEach( function ( testId ) {
					var price = tests[ testId ].prices[ id ];

					if ( undefined === price ) {
						covers = false;
					} else {
						prices.push( price );
					}
				} );

				// The whole cart at this lab: its single tests as a custom
				// package — charged so only when the patient chose one; otherwise
				// what it would save (for the offer).
				var deal = Bundle.apply( covers ? prices : [] );

				subtotal += covers ? ( custom ? deal.total : deal.total + deal.saving ) : 0;

				return { lab: labs[ id ], subtotal: subtotal, covers: covers, bundle: deal, custom: custom };
			} ).filter( function ( quote ) {
				return quote.covers && ( pack || list.length );
			} ).sort( function ( a, b ) {
				return a.subtotal - b.subtotal;
			} );
		}

		function addPickedRow( name, attrs, meta, warn ) {
			var li = document.createElement( 'li' );
			li.innerHTML = '<span></span><button type="button" class="dak-labs-remove">×</button>';
			li.querySelector( 'span' ).textContent = name;

			if ( meta ) {
				var em = document.createElement( 'em' );
				em.textContent = ' · ' + meta;
				em.className = warn ? 'dak-labs-warn' : '';
				li.querySelector( 'span' ).appendChild( em );
			}

			var button = li.querySelector( 'button' );
			button.setAttribute( 'aria-label', fill( labels.remove || 'Remove %s', name ) );

			Object.keys( attrs ).forEach( function ( key ) {
				button.setAttribute( key, attrs[ key ] );
			} );

			pickedList.appendChild( li );
		}

		/* Choose a lab: the labs that can do the whole cart, by area ------- */

		var labPick = root.querySelector( '[data-dak-labs-labpick]' );
		var labSearch = root.querySelector( '[data-dak-labs-labsearch]' );
		var labGroups = root.querySelector( '[data-dak-labs-labgroups]' );
		var labNone = root.querySelector( '[data-dak-labs-labnone]' );

		function searchWords( value ) {
			return String( value || '' ).toLowerCase().trim().split( /\s+/ ).filter( Boolean );
		}

		// The patient's chosen area, by name ('' when only a city is set).
		function myAreaName() {
			var name = '';

			cities.forEach( function ( city ) {
				if ( location && city.key === location.city ) {
					city.areas.forEach( function ( area ) {
						if ( area.key === location.area ) {
							name = area.name;
						}
					} );
				}
			} );

			return name;
		}

		// Which of a lab's branch areas to list it under: the one being
		// searched for, else the patient's own, else its main branch's.
		function groupArea( lab, words ) {
			var areas = lab.areas && lab.areas.length ? lab.areas : ( lab.area ? [ lab.area ] : [] );
			var mine = myAreaName().toLowerCase();
			var hit = '';

			areas.forEach( function ( area ) {
				var lower = area.toLowerCase();

				if ( ! hit && words.length && words.some( function ( word ) {
					return -1 !== lower.indexOf( word );
				} ) ) {
					hit = area;
				}
			} );

			if ( ! hit && mine ) {
				areas.forEach( function ( area ) {
					if ( ! hit && area.toLowerCase() === mine ) {
						hit = area;
					}
				} );
			}

			return hit || lab.area || '';
		}

		function labCard( quote, lowest ) {
			var lab = quote.lab;
			var li = document.createElement( 'li' );
			var link = document.createElement( 'a' );
			var main = document.createElement( 'span' );
			var name = document.createElement( 'strong' );
			var side = document.createElement( 'span' );
			var price = document.createElement( 'strong' );
			var tags = document.createElement( 'span' );
			var base = settings.checkoutUrl || '';

			li.className = 'dak-labs-labchoice';
			link.className = 'dak-labs-labchoice-link';
			link.href = base + ( -1 === base.indexOf( '?' ) ? '?' : '&' ) + 'lab=' + lab.id;
			main.className = 'dak-labs-labchoice-main';
			side.className = 'dak-labs-labchoice-side';
			tags.className = 'dak-labs-labchoice-tags';

			name.textContent = lab.name;
			main.appendChild( name );

			if ( lab.place ) {
				var place = document.createElement( 'em' );
				place.textContent = lab.place;
				main.appendChild( place );
			}

			price.textContent = money( quote.subtotal );
			side.appendChild( price );

			function tag( text, extra ) {
				var span = document.createElement( 'span' );
				span.className = 'dak-labs-tag' + ( extra ? ' ' + extra : '' );
				span.textContent = text;
				tags.appendChild( span );
			}

			if ( lowest ) {
				tag( labels.lowest || 'Lowest price', 'is-best' );
			}

			if ( quote.custom && quote.bundle && quote.bundle.percent ) {
				tag( fill( labels.bundleTag || 'Custom package −%d%', quote.bundle.percent ), 'is-bundle' );
			}

			if ( lab.home ) {
				tag( lab.homeFee > 0 ? fill( labels.homeFee, money( lab.homeFee ) ) : ( labels.homeFree || 'Free home collection' ) );
			} else {
				tag( labels.labOnly || 'Lab visit only', 'is-muted' );
			}

			main.appendChild( tags );
			link.appendChild( main );
			link.appendChild( side );
			link.setAttribute( 'aria-label', lab.name + ' — ' + money( quote.subtotal ) + ( lowest ? ' — ' + ( labels.lowest || '' ) : '' ) );
			li.appendChild( link );

			return li;
		}

		function renderLabPick() {
			if ( ! labPick || ! labGroups ) {
				return;
			}

			var items = picked().length + ( currentPackage() ? 1 : 0 );

			if ( ! items ) {
				labPick.hidden = true;
				return;
			}

			var words = searchWords( labSearch ? labSearch.value : '' );
			var pool = words.length ? Object.keys( labs ).map( Number ) : cityLabs;
			var found = quotes( pool ).filter( function ( quote ) {
				var text = quote.lab.search || quote.lab.name.toLowerCase();

				return words.every( function ( word ) {
					return -1 !== text.indexOf( word );
				} );
			} );
			var groups = {};
			var order = [];
			var mine = myAreaName();

			labPick.hidden = false;
			labGroups.innerHTML = '';
			labNone.hidden = found.length > 0;

			found.forEach( function ( quote ) {
				var area = groupArea( quote.lab, words ) || labels.otherAreas || 'Other areas';
				var key = area + ( ( ! location || quote.lab.city !== location.city ) && quote.lab.cityName ? ', ' + quote.lab.cityName : '' );

				if ( ! groups[ key ] ) {
					groups[ key ] = [];
					order.push( key );
				}

				groups[ key ].push( quote );
			} );

			// The patient's own area first, then by name.
			order.sort( function ( a, b ) {
				var aMine = mine && 0 === a.indexOf( mine );
				var bMine = mine && 0 === b.indexOf( mine );

				return aMine === bMine ? a.localeCompare( b ) : ( aMine ? -1 : 1 );
			} );

			order.forEach( function ( key ) {
				var section = document.createElement( 'section' );
				var heading = document.createElement( 'h4' );
				var list = document.createElement( 'ul' );

				section.className = 'dak-labs-labgroup';
				heading.className = 'dak-labs-labgroup-title';
				heading.textContent = key + ' · ' + ( 1 === groups[ key ].length ? ( labels.oneLab || '1 lab' ) : fill( labels.nLabs || '%d labs', groups[ key ].length ) );
				list.className = 'dak-labs-labchoices';

				// found is cheapest first, so the overall lowest is found[0].
				groups[ key ].forEach( function ( quote ) {
					list.appendChild( labCard( quote, found.length > 1 && quote.subtotal === found[0].subtotal ) );
				} );

				section.appendChild( heading );
				section.appendChild( list );
				labGroups.appendChild( section );
			} );
		}

		if ( labSearch ) {
			labSearch.addEventListener( 'input', renderLabPick );
		}

		var cartGo = root.querySelector( '[data-dak-labs-cart-go]' );
		var totalLabel = root.querySelector( '[data-dak-labs-total-label]' );
		var totalHint = root.querySelector( '[data-dak-labs-total-hint]' );

		function setText( el, text ) {
			if ( el && text ) {
				el.textContent = text;
			}
		}

		/**
		 * The cart's lab(s) once chosen — each test at its pinned lab or the
		 * cart's lab, the package at its own — with the real total; null
		 * when nothing is chosen yet, or a chosen lab doesn't offer a test.
		 */
		function chosenPlan() {
			var next = cartApi.nextStep ? cartApi.nextStep() : null;

			if ( ! next || ! next.chosen ) {
				return null;
			}

			var cart = cartApi.get();
			var pack = currentPackage();
			var packAt = packLab();
			var plan = { total: pack && packAt ? pack.offers[ packAt ] : 0, labs: {}, at: {}, url: next.url, count: 0, bundle: { saving: 0, percent: 0, tests: 0 } };
			var ok = true;
			var byLab = {}; // lab_id => single-test prices there (custom package, per lab).

			// The package's lab isn't settled yet: compare first.
			if ( pack && ! packAt ) {
				return null;
			}

			if ( pack ) {
				plan.labs[ packAt ] = true;
			}

			// Nothing pinned: the whole cart is with the package's lab.
			var usual = pack && ! Object.keys( cart.pins || {} ).length ? packAt : ( cart.lab || packAt );

			picked().forEach( function ( id ) {
				var at = ( cart.pins || {} )[ id ] || usual;
				var price = at ? tests[ id ].prices[ at ] : undefined;

				plan.at[ id ] = at;

				if ( undefined === price ) {
					ok = false;
					return;
				}

				byLab[ at ] = ( byLab[ at ] || [] ).concat( [ price ] );
				plan.labs[ at ] = true;
			} );

			// Each lab's single tests as a custom package of their own — when
			// the patient chose one (else plan.bundle is what it would save).
			var custom = isCustom();

			Object.keys( byLab ).forEach( function ( labId ) {
				var deal = Bundle.apply( byLab[ labId ] );

				plan.total += custom ? deal.total : deal.total + deal.saving;
				plan.bundle.saving += deal.saving;

				// The lab with the most tests is the one the cart's nudge is about.
				if ( byLab[ labId ].length > plan.bundle.tests ) {
					plan.bundle.tests = byLab[ labId ].length;
					plan.bundle.percent = deal.percent;
				}
			} );

			plan.count = Object.keys( plan.labs ).length;

			return ok && plan.count ? plan : null;
		}

		/*
		 * Exactly one lab nearby offers every test in the cart: choose it, so
		 * the patient can go straight to checkout (with a note saying so).
		 * Only a lab chosen this way is changed again later — when the cart
		 * changes and it's no longer the only one (or no longer offers
		 * everything) — never a lab the patient picked themselves.
		 */
		var AUTO_KEY = 'dakLabAutoLab';

		function autoLab() {
			try {
				return parseInt( window.sessionStorage.getItem( AUTO_KEY ), 10 ) || 0;
			} catch ( e ) {
				return 0;
			}
		}

		function rememberAutoLab( id ) {
			try {
				window.sessionStorage.setItem( AUTO_KEY, String( id || 0 ) );
			} catch ( e ) {
				// Not essential.
			}
		}

		/**
		 * @return {boolean} True when it changed the cart's lab (a new sync follows).
		 */
		function autoPickLab() {
			var cart = cartApi.get();
			var auto = autoLab();
			var empty = ! picked().length && ! currentPackage();

			if ( Object.keys( cart.pins || {} ).length ) {
				return false; // Tests at several labs: the patient arranged that.
			}

			var found = empty ? [] : quotes();
			var only = 1 === found.length ? found[0].lab.id : 0;

			if ( only && ( ! cart.lab || ( cart.lab === auto && cart.lab !== only ) ) ) {
				rememberAutoLab( only );
				cartApi.setLab( only );
				return true;
			}

			if ( ! only && cart.lab && cart.lab === auto ) {
				rememberAutoLab( 0 );
				cartApi.setLab( 0 );
				return true;
			}

			return false;
		}

		/*
		 * "Build your own package" — its card under Health packages and the
		 * bar above the tests while it's being built: how many tests so far,
		 * the tier reached, and "Add 1 more test to save 5%".
		 *
		 * @param {number}  count   Single tests at the lab.
		 * @param {boolean} canBook A lab can take them all (else no discount yet).
		 */
		var customBar = root.querySelector( '[data-dak-custom-bar]' );

		function renderCustom( count, canBook ) {
			var on = isCustom();

			if ( customCard ) {
				var status = customCard.querySelector( '[data-dak-custom-status]' );
				var go = customCard.querySelector( '[data-dak-custom-start]' );
				var cancel = customCard.querySelector( '[data-dak-custom-stop]' );

				customCard.classList.toggle( 'is-active', on );

				if ( status ) {
					status.textContent = ! on ? ( labels.customIdle || status.textContent ) : ( 0 === count ? labels.customBuilding0 : ( 1 === count ? labels.customBuilding1 : fill( labels.customBuildingN, count ) ) );
				}

				if ( go ) {
					go.textContent = on ? ( labels.customMore || go.textContent ) : ( labels.customStart || go.textContent );
				}

				if ( cancel ) {
					cancel.hidden = ! on;
				}
			}

			if ( ! customBar ) {
				return;
			}

			customBar.hidden = ! on;

			if ( ! on ) {
				return;
			}

			var tier = canBook ? Bundle.tier( count ) : null;
			var next = Bundle.next( count );
			var last = Bundle.tiers[ Bundle.tiers.length - 1 ];
			var parts = [];
			var bar = customBar.querySelector( '[data-dak-custom-bar-fill]' );
			var review = customBar.querySelector( '[data-dak-custom-bar-go]' );

			if ( ! count ) {
				parts.push( labels.customEmpty || '' );
				parts.push( ( settings.bundles && settings.bundles.summary ) || '' );
			} else {
				parts.push( tier ? fill( labels.customReached, count, tier.percent ) : ( 1 === count ? labels.customAdded1 : fill( labels.customAddedN, count ) ) );

				if ( next ) {
					parts.push( fill( 1 === next.need ? labels.bundleNext1 : labels.bundleNextN, next.need, next.percent ) + '.' );
				}

				if ( ! tier ) {
					parts.push( canBook ? ( labels.customUnder || '' ) : ( labels.bundleSame || '' ) );
				}
			}

			customBar.classList.toggle( 'is-on', !! tier );
			customBar.querySelector( '[data-dak-custom-bar-title]' ).textContent = tier ? fill( labels.bundleOn, tier.percent ) : ( labels.customBar || '' );
			customBar.querySelector( '[data-dak-custom-bar-text]' ).textContent = parts.join( ' ' );

			if ( bar ) {
				bar.style.width = Math.min( 100, Math.round( count / last.min * 100 ) ) + '%';
			}

			if ( review ) {
				review.hidden = count < 1;
			}
		}

		/*
		 * The cart's custom package box. Chosen: the discount the single
		 * tests at one lab have reached (and what it saves), a meter towards
		 * the biggest tier, "Add 2 more tests to save 10%" and "Book as
		 * separate tests instead". Not chosen: only an offer, once enough
		 * tests at one lab would earn a discount — "Book as a custom package".
		 *
		 * @param {number}  count   Single tests at the lab.
		 * @param {number}  saving  What the discount takes off there (or would).
		 * @param {boolean} canBook A lab can take them all (else no discount yet).
		 */
		var bundleBox = root.querySelector( '[data-dak-labs-bundle]' );

		function renderBundle( count, saving, canBook ) {
			renderCustom( count, canBook );

			if ( ! bundleBox ) {
				return;
			}

			var custom = isCustom();
			var tier = canBook ? Bundle.tier( count ) : null;
			var startBtn = bundleBox.querySelector( '[data-dak-custom-start]' );
			var stopBtn = bundleBox.querySelector( '[data-dak-custom-stop]' );
			var steps = bundleBox.querySelector( '[data-dak-bundle-steps]' );
			var bar = bundleBox.querySelector( '[data-dak-bundle-fill]' );

			// Not chosen and nothing to offer yet: nothing to show.
			if ( ! Bundle.on || count < 1 || ( ! custom && ! tier ) ) {
				bundleBox.hidden = true;
				return;
			}

			bundleBox.hidden = false;
			bundleBox.classList.toggle( 'is-offer', ! custom );
			bundleBox.classList.toggle( 'is-on', custom && !! tier );
			bundleBox.classList.toggle( 'is-hint', custom && ! tier );

			if ( startBtn ) {
				startBtn.hidden = custom;
			}

			if ( stopBtn ) {
				stopBtn.hidden = ! custom;
			}

			if ( ! custom ) {
				bundleBox.querySelector( '[data-dak-bundle-title]' ).textContent = labels.customOffer || '';
				bundleBox.querySelector( '[data-dak-bundle-text]' ).textContent = fill( labels.customOfferText, count, money( saving ) + ' (' + fill( labels.percentOff || '%d% off', tier.percent ) + ')' );

				if ( steps ) {
					steps.innerHTML = '';
				}

				return;
			}

			var next = Bundle.next( count );
			var last = Bundle.tiers[ Bundle.tiers.length - 1 ];
			var parts = [];

			bundleBox.querySelector( '[data-dak-bundle-title]' ).textContent = tier ? fill( labels.bundleOn, tier.percent ) : ( labels.bundleTitle || '' );

			if ( tier && saving > 0 ) {
				parts.push( fill( labels.bundleSaved, count, money( saving ) ) + '.' );
			}

			if ( next ) {
				parts.push( fill( 1 === next.need ? labels.bundleNext1 : labels.bundleNextN, next.need, next.percent ) + '.' );
			} else if ( tier ) {
				parts.push( labels.bundleTop || '' );
			}

			if ( ! tier ) {
				parts.push( canBook ? ( labels.customUnder || '' ) : ( labels.bundleSame || '' ) );
			}

			bundleBox.querySelector( '[data-dak-bundle-text]' ).textContent = parts.join( ' ' );

			if ( bar ) {
				bar.style.width = Math.min( 100, Math.round( count / last.min * 100 ) ) + '%';
			}

			if ( steps ) {
				steps.innerHTML = '';

				Bundle.tiers.forEach( function ( step ) {
					var chip = document.createElement( 'span' );
					var reached = canBook && count >= step.min;

					chip.className = 'dak-labs-bundle-step' + ( reached ? ' is-reached' : '' ) + ( tier && tier.min === step.min ? ' is-current' : '' );
					chip.innerHTML = '<b></b><em></em>';
					chip.querySelector( 'b' ).textContent = fill( labels.bundleStep || '%d tests', step.min );
					chip.querySelector( 'em' ).textContent = '−' + step.percent + '%';
					steps.appendChild( chip );
				} );
			}
		}

		// Everything that depends on what's in the cart.
		function sync() {
			if ( autoPickLab() ) {
				return; // The cart changed; its change event syncs again.
			}

			renderLabPick();

			var list = picked();
			var pack = currentPackage();
			var items = list.length + ( pack ? 1 : 0 );

			Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-toggle]' ), function ( button ) {
				var on = -1 !== list.indexOf( parseInt( button.getAttribute( 'data-dak-labs-toggle' ), 10 ) );

				button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				button.classList.toggle( 'is-on', on );

				if ( button.classList.contains( 'dak-labs-add' ) ) {
					button.textContent = on ? ( labels.added || 'Added' ) : ( labels.add || 'Add' );
				}
			} );

			Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-test]' ), function ( row ) {
				row.classList.toggle( 'is-picked', -1 !== list.indexOf( parseInt( row.getAttribute( 'data-dak-labs-test' ), 10 ) ) );
			} );

			book.hidden = ! items;
			cartBar.hidden = ! items;
			pickedList.innerHTML = '';

			if ( ! items ) {
				renderBundle( 0, 0, false );
				return;
			}

			var notHere = [];

			if ( pack ) {
				addPickedRow( pack.name, { 'data-dak-labs-remove-package': '1' }, labels.package );
			}

			list.forEach( function ( id ) {
				var here = !! Object.keys( cityPrices( tests[ id ] ) ).length;

				if ( ! here && ! pack ) {
					notHere.push( tests[ id ].name );
				}

				addPickedRow( tests[ id ].name, { 'data-dak-labs-toggle': id }, here || pack ? '' : ( labels.notAvailable || 'Not available here' ), ! here );
			} );

			if ( packageNote ) {
				var packHere = pack ? labs[ packLab() ] : null;
				var packChoices = pack && ! packHere ? quotes().length : 0;

				packageNote.hidden = ! packHere && ! packChoices;
				packageNote.textContent = packHere ? fill( labels.packageLab, packHere.name ) : ( packChoices ? fill( labels.packageChoose || '%d labs offer your package — compare them to choose one.', packChoices ) : '' );
			}

			// A lab already chosen (a lab's page, the compare page, a package):
			// no comparing again — its real total, and straight to checkout.
			var plan = chosenPlan();

			if ( plan ) {
				Array.prototype.forEach.call( pickedList.querySelectorAll( '[data-dak-labs-toggle]' ), function ( button ) {
					var lab = labs[ plan.at[ button.getAttribute( 'data-dak-labs-toggle' ) ] ];
					var label = button.parentNode.querySelector( 'span' );

					if ( lab && label && plan.count > 1 && ! label.querySelector( 'em' ) ) {
						var em = document.createElement( 'em' );
						em.textContent = ' · ' + fill( labels.atLab || 'at %s', lab.name );
						label.appendChild( em );
					}
				} );

				var only = labs[ Object.keys( plan.labs )[0] ];
				var picked1 = 1 === plan.count && only && parseInt( only.id, 10 ) === autoLab() && ! pack;

				choices.textContent = plan.count > 1 ? fill( labels.multiLabs, plan.count ) : fill( picked1 ? labels.onlyLab : labels.withLab, only ? only.name : '' );
				choices.classList.toggle( 'is-only', !! picked1 );
				choices.classList.remove( 'is-problem' );
				choices.classList.toggle( 'is-multi', plan.count > 1 );
				total.textContent = money( plan.total );
				setText( totalLabel, labels.totalLabel );
				setText( totalHint, plan.count > 1 ? labels.payEach : labels.payAtLab );

				[ checkout, cartGo ].forEach( function ( link ) {
					if ( link ) {
						link.href = plan.url;
						link.classList.remove( 'is-disabled' );
						link.setAttribute( 'aria-disabled', 'false' );
						link.textContent = plan.count > 1 ? fill( labels.checkoutN, plan.count ) : labels.checkoutNow;
					}
				} );

				cartText.textContent = ( 1 === items ? labels.item : fill( labels.items, items ) ) + ' · ' + money( plan.total ) + ( plan.count > 1 ? ' · ' + fill( labels.nLabs || '%d labs', plan.count ) : '' );
				renderBundle( plan.bundle.tests, plan.bundle.saving, true );
				return;
			}

			choices.classList.remove( 'is-multi' );
			setText( totalLabel, labels.fromLabel );
			setText( totalHint, labels.compareHint );

			if ( cartGo ) {
				cartGo.href = settings.compareUrl || cartGo.href;
				cartGo.textContent = labels.compareLabs || cartGo.textContent;
			}

			if ( checkout ) {
				checkout.href = settings.compareUrl || checkout.href;
			}

			var found = quotes();
			var from = found.length ? found[0].subtotal : 0;

			// Nobody does it all: "from" the cheapest of each test here.
			if ( ! found.length ) {
				from = pack ? Math.min.apply( null, packLabs( pack ).map( function ( id ) {
					return pack.offers[ id ];
				} ) ) : 0;

				list.forEach( function ( id ) {
					var prices = cityPrices( tests[ id ] );
					var values = Object.keys( prices ).map( function ( k ) {
						return prices[ k ];
					} );

					from += values.length ? Math.min.apply( null, values ) : 0;
				} );
			}

			choices.textContent = found.length ? ( 1 === found.length ? labels.labCan : fill( labels.labsCan, found.length ) ) : ( notHere.length ? fill( labels.notHere, notHere.join( ', ' ) ) : labels.noLab );
			choices.classList.toggle( 'is-problem', ! found.length );
			total.textContent = money( from );

			if ( checkout ) {
				checkout.classList.toggle( 'is-disabled', ! found.length );
				checkout.setAttribute( 'aria-disabled', found.length ? 'false' : 'true' );
				checkout.textContent = found.length > 1 ? fill( labels.compareN, found.length ) : ( labels.compareOne || checkout.textContent );
			}

			cartText.textContent = ( 1 === items ? labels.item : fill( labels.items, items ) ) + ' · ' + fill( labels.from, money( from ) );

			// The cheapest lab taking it all: its custom package discount.
			renderBundle( list.length, found.length ? found[0].bundle.saving : 0, found.length > 0 );
		}

		root.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-dak-labs-remove-package]' ) ) {
				cartApi.removePackage();
				return;
			}

			// "Build your own package" (its card, or the cart's offer) — the
			// only way the custom package discount is switched on.
			var startCustom = event.target.closest( '[data-dak-custom-start]' );

			if ( startCustom && cartApi.setCustom ) {
				event.preventDefault();

				if ( ! isCustom() ) {
					cartApi.setCustom( true );
				}

				// From the card: on to the tests list to pick them.
				if ( startCustom.hasAttribute( 'data-scroll' ) ) {
					var picker = root.querySelector( '#dak-labs-picker' );

					if ( picker ) {
						picker.scrollIntoView( { block: 'start', behavior: 'smooth' } );
					}
				}

				return;
			}

			if ( event.target.closest( '[data-dak-custom-stop]' ) && cartApi.setCustom ) {
				event.preventDefault();
				cartApi.setCustom( false );
				return;
			}

			var toggle = event.target.closest( '[data-dak-labs-toggle]' );

			if ( toggle ) {
				var id = parseInt( toggle.getAttribute( 'data-dak-labs-toggle' ), 10 );
				// Stay put: whatever the cart, lab list or mobile cart bar does to
				// the layout, the button just clicked stays where it was on screen.
				var before = toggle.getBoundingClientRect().top;

				event.preventDefault();

				if ( cartApi.has( id ) ) {
					cartApi.removeTest( id );
				} else {
					cartApi.addTest( id, 0 );
				}

				window.requestAnimationFrame( function () {
					if ( toggle.isConnected ) {
						var shift = toggle.getBoundingClientRect().top - before;

						if ( Math.abs( shift ) > 1 ) {
							window.scrollBy( 0, shift );
						}
					}
				} );

				return;
			}

			var go = event.target.closest( '[data-dak-labs-checkout]' );

			if ( go && 'true' === go.getAttribute( 'aria-disabled' ) ) {
				event.preventDefault();
			}
		} );

		document.addEventListener( 'dak-lab-cart-change', sync );

		// Search (within the city's tests — and its health packages, by name,
		// description or the tests inside, e.g. "fever" → Fever Panel).
		var search = root.querySelector( '[data-dak-labs-search]' );
		var noMatch = root.querySelector( '[data-dak-labs-nomatch]' );
		var packMatch = root.querySelector( '[data-dak-labs-packmatch]' );
		var packMatchText = root.querySelector( '[data-dak-labs-packmatch-text]' );
		var packSection = root.querySelector( '[data-dak-labs-packages]' );

		if ( search ) {
			search.addEventListener( 'input', function () {
				var words = searchWords( search.value );
				var shown = 0;
				var packShown = 0;

				Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-test]' ), function ( row ) {
					var text = row.getAttribute( 'data-search' ) || '';
					var match = words.every( function ( word ) {
						return -1 !== text.indexOf( word );
					} );

					row.setAttribute( 'data-search-off', match ? '' : '1' );
					row.hidden = ! match || '1' === row.getAttribute( 'data-city-off' );
					shown += row.hidden ? 0 : 1;
				} );

				if ( packSection ) {
					if ( words.length ) {
						Array.prototype.forEach.call( packSection.querySelectorAll( '[data-dak-pack-labs]' ), function ( card ) {
							var text = card.getAttribute( 'data-search' ) || '';
							var inCity = packInCity( card );
							var on = inCity && words.every( function ( word ) {
								return -1 !== text.indexOf( word );
							} );

							card.hidden = ! on;
							packShown += on ? 1 : 0;
						} );

						packSection.hidden = 0 === packShown;
					} else {
						applyLocation(); // Back to the city's usual six packages.
					}
				}

				noMatch.hidden = shown > 0 || packShown > 0;

				if ( packMatch && packMatchText ) {
					packMatch.hidden = ! words.length || ! packShown;
					packMatchText.textContent = 1 === packShown ? ( labels.packOne || '' ) : fill( labels.packN || '', packShown );
				}
			} );
		}

		applyLocation();
		sync();

		// No location saved yet: the city the home page found, else the
		// device location — never a form. Not found: everything stays shown.
		if ( ! location && ! Loc.allCities() ) {
			var fromHome = validLocation( Loc.homeCity( cities ) );

			if ( fromHome ) {
				Loc.set( fromHome.city, '' );
				location = Loc.get();
				setVisible( autoNote, true );
				applyLocation();
				sync();
			}

			Loc.detect( cities, function ( near ) {
				// A more exact area in the same city — or the city itself.
				if ( ! near || ( location && location.city !== near.city.key ) ) {
					return;
				}

				Loc.set( near.city.key, near.area.key );
				location = validLocation( Loc.get() );
				setVisible( autoNote, true );
				applyLocation();
				sync();
			} );
		}

		// Arrived from "Edit my cart" (the compare page): the cart step only
		// shows now, so scroll to it. "Book" links land on the tests list
		// instead (#dak-labs-picker), so more tests can be added first.
		if ( ! book.hidden && '#dak-labs-book' === window.location.hash ) {
			window.requestAnimationFrame( function () {
				book.scrollIntoView( { block: 'start' } );
			} );
		}
	} );

	/* ---------------------------------------------------------------------
	 * Compare page: sort; distances from the device location.
	 * ------------------------------------------------------------------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '[data-dak-compare]' );

		if ( ! root ) {
			return;
		}

		// No location yet: every lab shows; find the patient automatically
		// and reload with the labs in their city (and distances).
		var citiesEl = root.querySelector( '[data-dak-loc-cities]' );

		if ( citiesEl && ! Loc.get() && ! Loc.allCities() ) {
			var cmpCities = [];

			try {
				cmpCities = JSON.parse( citiesEl.textContent ) || [];
			} catch ( e ) {
				cmpCities = [];
			}

			Loc.detect( cmpCities, function ( near ) {
				if ( near ) {
					Loc.set( near.city.key, near.area.key );
					window.location.href = settings.compareUrl || window.location.pathname;
				}
			} );
		}

		var dataEl = document.getElementById( 'dak-compare-data' );
		// One list per area (lab-compare.php groups the labs by area).
		var list = root.querySelector( '[data-dak-cmp-list]' );

		if ( ! dataEl || ! list ) {
			return;
		}

		var data;

		try {
			data = JSON.parse( dataEl.textContent );
		} catch ( e ) {
			return;
		}

		var cards = Array.prototype.slice.call( root.querySelectorAll( '[data-dak-cmp-list] [data-dak-cmp-lab]' ) );
		var sortBox = root.querySelector( '[data-dak-cmp-sort]' );
		var gps = root.querySelector( '[data-dak-cmp-gps]' );
		var status = root.querySelector( '[data-dak-cmp-status]' );
		var points = {};

		data.labs.forEach( function ( lab ) {
			points[ lab.id ] = lab.points;
		} );

		function num( card, attr, missing ) {
			var value = card.getAttribute( attr );

			return '' === value || null === value ? missing : parseFloat( value );
		}

		function sortBy( key ) {
			cards.sort( function ( a, b ) {
				if ( 'distance' === key ) {
					return num( a, 'data-distance', Infinity ) - num( b, 'data-distance', Infinity ) || num( a, 'data-price', 0 ) - num( b, 'data-price', 0 );
				}

				if ( 'rating' === key ) {
					return num( b, 'data-rating', -1 ) - num( a, 'data-rating', -1 ) || num( b, 'data-reviews', 0 ) - num( a, 'data-reviews', 0 ) || num( a, 'data-price', 0 ) - num( b, 'data-price', 0 );
				}

				return num( a, 'data-price', 0 ) - num( b, 'data-price', 0 );
			} );

			// Re-appended in order, each within its own area's list.
			cards.forEach( function ( card ) {
				card.parentNode.appendChild( card );
			} );
		}

		// "Type a city or area": hides labs (and whole areas) that don't match.
		var filter = root.querySelector( '[data-dak-cmp-filter]' );
		var filterNone = root.querySelector( '[data-dak-cmp-filter-none]' );

		if ( filter ) {
			filter.addEventListener( 'input', function () {
				var words = String( filter.value || '' ).toLowerCase().trim().split( /\s+/ ).filter( Boolean );
				var shown = 0;

				cards.forEach( function ( card ) {
					var text = card.getAttribute( 'data-search' ) || '';
					var on = words.every( function ( word ) {
						return -1 !== text.indexOf( word );
					} );

					card.hidden = ! on;
					shown += on ? 1 : 0;
				} );

				Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-cmp-group]' ), function ( group ) {
					group.hidden = ! group.querySelector( '[data-dak-cmp-lab]:not([hidden])' );
				} );

				if ( filterNone ) {
					filterNone.hidden = shown > 0;
				}
			} );
		}

		// The "Nearest" badge follows the distances.
		function badgeNearest() {
			var best = null;

			cards.forEach( function ( card ) {
				var badge = card.querySelector( '[data-dak-cmp-badge="nearest"]' );

				if ( badge ) {
					badge.parentNode.removeChild( badge );
				}

				if ( num( card, 'data-distance', Infinity ) < ( best ? num( best, 'data-distance', Infinity ) : Infinity ) ) {
					best = card;
				}
			} );

			if ( best && cards.length > 1 ) {
				var tag = document.createElement( 'span' );
				tag.className = 'dak-labs-tag is-best';
				tag.setAttribute( 'data-dak-cmp-badge', 'nearest' );
				tag.textContent = sortBox ? sortBox.querySelector( 'input[value="distance"] + span' ).textContent : 'Nearest';
				best.querySelector( '.dak-labs-cmp-badges' ).appendChild( tag );
			}
		}

		function applyPosition( pos ) {
			cards.forEach( function ( card ) {
				var mine = points[ card.getAttribute( 'data-dak-cmp-lab' ) ] || [];
				var best = null;

				mine.forEach( function ( p ) {
					var d = Loc.km( pos.lat, pos.lng, p[0], p[1] );
					best = null === best || d < best ? d : best;
				} );

				if ( null === best ) {
					return;
				}

				card.setAttribute( 'data-distance', best.toFixed( 1 ) );

				var cell = card.querySelector( '[data-dak-cmp-distance]' );
				var extra = cell.querySelector( 'span' );

				cell.textContent = fill( labels.kmAway, best.toFixed( 1 ) );

				if ( extra ) {
					cell.appendChild( extra );
				}
			} );

			badgeNearest();
		}

		if ( sortBox && cards.length > 1 ) {
			sortBox.hidden = false;
			sortBox.addEventListener( 'change', function ( event ) {
				sortBy( event.target.value );
			} );
		}

		var hasPoints = data.labs.some( function ( lab ) {
			return lab.points.length;
		} );
		var saved = Loc.pos();

		if ( saved && hasPoints ) {
			applyPosition( saved );
		} else if ( gps && navigator.geolocation && hasPoints ) {
			gps.hidden = false;
			gps.addEventListener( 'click', function () {
				status.textContent = labels.locating || '';
				gps.disabled = true;

				navigator.geolocation.getCurrentPosition(
					function ( position ) {
						Loc.setPos( position.coords.latitude, position.coords.longitude );
						applyPosition( { lat: position.coords.latitude, lng: position.coords.longitude } );
						gps.hidden = true;
						status.textContent = labels.distancesOn || '';

						var distanceSort = sortBox ? sortBox.querySelector( 'input[value="distance"]' ) : null;

						if ( distanceSort && distanceSort.checked ) {
							sortBy( 'distance' );
						}
					},
					function () {
						gps.disabled = false;
						status.textContent = labels.locateFailed || '';
					},
					{ enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
				);
			} );
		}
	} );

	/* ---------------------------------------------------------------------
	 * Checkout: method → its days → that day's slots; totals.
	 * ------------------------------------------------------------------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '[data-dak-checkout]' );
		var cartApi = window.DakLabCart;

		if ( ! root ) {
			return;
		}

		// Remove buttons in the summary: the server prices the cart again.
		root.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest( '[data-dak-co-remove]' );

			if ( ! remove || ! cartApi ) {
				return;
			}

			remove.disabled = true;

			if ( 'package' === remove.getAttribute( 'data-dak-co-remove' ) ) {
				cartApi.removePackage();
			} else {
				cartApi.removeTest( remove.getAttribute( 'data-test' ) );
			}

			window.location.reload();
		} );

		var form = root.querySelector( '[data-dak-checkout-form]' );
		var dataEl = document.getElementById( 'dak-checkout-data' );

		// Clinic staff booking for a patient: the patient's phone, not theirs.
		var patientPick = form ? form.querySelector( '[data-dak-co-patient]' ) : null;
		var phoneField = form ? form.querySelector( '#dak-co-phone' ) : null;

		if ( patientPick && phoneField ) {
			patientPick.addEventListener( 'change', function () {
				var option = patientPick.options[ patientPick.selectedIndex ];

				phoneField.value = option ? option.getAttribute( 'data-phone' ) || '' : '';
			} );
		}

		// "Pay now": the button says it'll go on to payment.
		var paySubmit = root.querySelector( '[data-dak-co-submit]' );

		if ( form && paySubmit && paySubmit.getAttribute( 'data-label-pay' ) ) {
			var plainLabel = paySubmit.textContent;
			var payLabel = function () {
				var choice = form.querySelector( 'input[name="payment"]:checked' );

				paySubmit.textContent = choice && 'now' === choice.value ? paySubmit.getAttribute( 'data-label-pay' ) : plainLabel;
			};

			form.addEventListener( 'change', function ( event ) {
				if ( 'payment' === event.target.name ) {
					payLabel();
				}
			} );

			payLabel();
		}

		if ( ! form || ! dataEl ) {
			return;
		}

		var data;

		try {
			data = JSON.parse( dataEl.textContent );
		} catch ( e ) {
			return;
		}

		// Several labs: a way of giving the sample, a day and a time per lab.
		if ( data.multi ) {
			wireMultiCheckout( root, form, data );
			return;
		}

		var daysBox = form.querySelector( '[data-dak-co-days]' );
		var slotsBox = form.querySelector( '[data-dak-co-slots]' );
		var noDays = form.querySelector( '[data-dak-co-nodays]' );
		var address = form.querySelector( '[data-dak-co-address]' );
		var feeRow = root.querySelector( '[data-dak-co-fee-row]' );
		var totalEl = root.querySelector( '[data-dak-co-total]' );
		var submit = root.querySelector( '[data-dak-co-submit]' );

		function method() {
			var chosen = form.querySelector( 'input[name="collection"]:checked' );

			return chosen && 'home' === chosen.value && data.methods.home && data.methods.home.available ? 'home' : 'lab';
		}

		function pill( name, value, text, checked ) {
			var label = document.createElement( 'label' );
			label.className = 'dak-labs-pill';
			label.innerHTML = '<input type="radio"><span></span>';

			var input = label.querySelector( 'input' );
			input.name = name;
			input.value = value;
			input.checked = checked;
			label.querySelector( 'span' ).textContent = text;

			return label;
		}

		function days() {
			return ( data.methods[ method() ] || {} ).days || [];
		}

		function renderDays() {
			var current = form.querySelector( 'input[name="date"]:checked' );
			var keep = current ? current.value : '';
			var list = days();
			var has = list.some( function ( day ) {
				return day.value === keep;
			} );

			daysBox.innerHTML = '';

			list.forEach( function ( day, index ) {
				daysBox.appendChild( pill( 'date', day.value, day.label, has ? day.value === keep : 0 === index ) );
			} );

			noDays.hidden = list.length > 0;
		}

		function renderSlots() {
			var current = form.querySelector( 'input[name="slot"]:checked' );
			var keep = current ? current.value : '';
			var date = form.querySelector( 'input[name="date"]:checked' );
			var slots = [];

			days().forEach( function ( day ) {
				if ( date && day.value === date.value ) {
					slots = day.slots;
				}
			} );

			var has = slots.some( function ( slot ) {
				return slot.value === keep;
			} );

			slotsBox.innerHTML = '';

			slots.forEach( function ( slot, index ) {
				slotsBox.appendChild( pill( 'slot', slot.value, slot.label, has ? slot.value === keep : 0 === index ) );
			} );

			if ( submit ) {
				submit.disabled = ! slots.length;
			}
		}

		function renderTotals() {
			var atHome = 'home' === method();

			address.hidden = ! atHome;
			feeRow.hidden = ! atHome;
			totalEl.textContent = money( data.subtotal + ( atHome ? data.homeFee : 0 ) );
		}

		form.addEventListener( 'change', function ( event ) {
			if ( 'collection' === event.target.name ) {
				renderDays();
				renderSlots();
			} else if ( 'date' === event.target.name ) {
				renderSlots();
			}

			renderTotals();
		} );

		// One submission at a time.
		form.addEventListener( 'submit', function () {
			if ( submit ) {
				window.setTimeout( function () {
					submit.disabled = true;
				}, 0 );
			}
		} );

		renderTotals();
	} );

	/**
	 * Checkout with several labs (lab-checkout.php, data-dak-co-multi): each
	 * lab's fieldset has its own lab visit / home collection, days and time
	 * slots (schedule[lab][collection|date|slot]); the home fees add up, and
	 * the address box shows when any lab collects at home.
	 *
	 * @param {HTMLElement} root The checkout page.
	 * @param {HTMLFormElement} form The form.
	 * @param {Object} data { multi, labs: { id: { methods, subtotal } }, subtotal }.
	 */
	function wireMultiCheckout( root, form, data ) {
		var totalEl = root.querySelector( '[data-dak-co-total]' );
		var feeRow = root.querySelector( '[data-dak-co-fee-row]' );
		var feeEl = root.querySelector( '[data-dak-co-fee]' );
		var address = form.querySelector( '[data-dak-co-address]' );
		var submit = root.querySelector( '[data-dak-co-submit]' );
		var fieldsets = Array.prototype.slice.call( form.querySelectorAll( '[data-dak-co-lab]' ) );

		function pill( name, value, text, checked ) {
			var label = document.createElement( 'label' );
			label.className = 'dak-labs-pill';
			label.innerHTML = '<input type="radio"><span></span>';

			var input = label.querySelector( 'input' );
			input.name = name;
			input.value = value;
			input.checked = checked;
			label.querySelector( 'span' ).textContent = text;

			return label;
		}

		function state( fieldset ) {
			var id = fieldset.getAttribute( 'data-dak-co-lab' );
			var lab = data.labs[ id ] || { methods: {} };
			var chosen = fieldset.querySelector( 'input[name="schedule[' + id + '][collection]"]:checked' );
			var method = chosen && 'home' === chosen.value && lab.methods.home && lab.methods.home.available ? 'home' : 'lab';

			return { id: id, lab: lab, method: method, days: ( lab.methods[ method ] || {} ).days || [] };
		}

		// Days (keeping the chosen one if it's still there), then its slots.
		function render( fieldset, redrawDays ) {
			var s = state( fieldset );
			var daysBox = fieldset.querySelector( '[data-dak-co-days]' );
			var slotsBox = fieldset.querySelector( '[data-dak-co-slots]' );
			var noDays = fieldset.querySelector( '[data-dak-co-nodays]' );
			var dateName = 'schedule[' + s.id + '][date]';
			var slotName = 'schedule[' + s.id + '][slot]';

			if ( redrawDays ) {
				var keepDay = fieldset.querySelector( 'input[name="' + dateName + '"]:checked' );
				var hasDay = keepDay && s.days.some( function ( day ) {
					return day.value === keepDay.value;
				} );
				var dayValue = keepDay ? keepDay.value : '';

				daysBox.innerHTML = '';
				s.days.forEach( function ( day, index ) {
					daysBox.appendChild( pill( dateName, day.value, day.label, hasDay ? day.value === dayValue : 0 === index ) );
				} );

				noDays.hidden = s.days.length > 0;
			}

			var date = fieldset.querySelector( 'input[name="' + dateName + '"]:checked' );
			var keepSlot = fieldset.querySelector( 'input[name="' + slotName + '"]:checked' );
			var slotValue = keepSlot ? keepSlot.value : '';
			var slots = [];

			s.days.forEach( function ( day ) {
				if ( date && day.value === date.value ) {
					slots = day.slots;
				}
			} );

			var hasSlot = slots.some( function ( slot ) {
				return slot.value === slotValue;
			} );

			slotsBox.innerHTML = '';
			slots.forEach( function ( slot, index ) {
				slotsBox.appendChild( pill( slotName, slot.value, slot.label, hasSlot ? slot.value === slotValue : 0 === index ) );
			} );
		}

		function totals() {
			var fees = 0;
			var anyHome = false;
			var ready = true;

			fieldsets.forEach( function ( fieldset ) {
				var s = state( fieldset );

				if ( 'home' === s.method ) {
					anyHome = true;
					fees += parseFloat( s.lab.methods.home.fee ) || 0;
				}

				ready = ready && !! fieldset.querySelector( 'input[name="schedule[' + s.id + '][slot]"]:checked' );
			} );

			if ( address ) {
				address.hidden = ! anyHome;
			}

			if ( feeRow ) {
				feeRow.hidden = ! anyHome;
			}

			if ( feeEl ) {
				feeEl.textContent = fees > 0 ? money( fees ) : ( labels.free || 'Free' );
			}

			if ( totalEl ) {
				totalEl.textContent = money( data.subtotal + fees );
			}

			if ( submit ) {
				submit.disabled = ! ready;
			}
		}

		form.addEventListener( 'change', function ( event ) {
			var match = /^schedule\[(\d+)\]\[(collection|date|slot)\]$/.exec( event.target.name || '' );
			var fieldset = match ? form.querySelector( '[data-dak-co-lab="' + match[1] + '"]' ) : null;

			if ( fieldset && 'slot' !== match[2] ) {
				render( fieldset, 'collection' === match[2] );
			}

			totals();
		} );

		form.addEventListener( 'submit', function () {
			if ( submit ) {
				window.setTimeout( function () {
					submit.disabled = true;
				}, 0 );
			}
		} );

		fieldsets.forEach( function ( fieldset ) {
			render( fieldset, true );
		} );

		totals();
	}
} )();
