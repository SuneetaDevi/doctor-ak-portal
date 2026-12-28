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
 * Landing: step 1 asks where the patient is; step 2 shows the tests
 * available in that city (prices "from" the city's labs) to add to the
 * cart (doctor-ak-lab-cart.js, window.DakLabCart); step 3 is the cart, with
 * how many labs nearby can do all of it, and on to the comparison. Tests
 * arriving as ?tests=1,2 (a doctor's suggestion) go into the cart too.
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

		// The "Where are you?" form: areas follow the city; the device
		// location picks the nearest area; submit saves (no page load).
		bindForm: function ( form, cities, done ) {
			var citySelect = form.querySelector( '[data-dak-loc-city]' );
			var areaSelect = form.querySelector( '[data-dak-loc-area]' );
			var gps = form.querySelector( '[data-dak-loc-gps]' );
			var status = form.querySelector( '[data-dak-loc-status]' );
			var byKey = {};

			cities.forEach( function ( city ) {
				byKey[ city.key ] = city;
			} );

			function filterAreas() {
				var city = citySelect.value;

				Array.prototype.forEach.call( areaSelect.querySelectorAll( 'option[data-city], optgroup[data-city]' ), function ( el ) {
					var on = el.getAttribute( 'data-city' ) === city;

					el.hidden = ! on;
					el.disabled = ! on;
				} );

				var chosen = areaSelect.options[ areaSelect.selectedIndex ];

				if ( chosen && chosen.disabled ) {
					areaSelect.value = '';
				}
			}

			function say( text ) {
				if ( status ) {
					status.textContent = text || '';
				}
			}

			// The patient picked something themselves: a late automatic
			// location never overrides it.
			var touched = false;

			citySelect.addEventListener( 'change', function () {
				touched = true;
				filterAreas();
			} );
			areaSelect.addEventListener( 'change', function () {
				touched = true;
			} );
			filterAreas();

			/**
			 * The device location → the nearest area we cover. Automatic (on
			 * arrival): saves it straight away and shows the tests and labs
			 * there. From the button: fills the form to confirm.
			 *
			 * @param {boolean} auto Started by the page, not the patient.
			 */
			function locate( auto ) {
				if ( ! navigator.geolocation ) {
					return;
				}

				say( auto ? labels.locatingAuto || labels.locating : labels.locating );
				form.classList.add( 'is-locating' );

				if ( gps ) {
					gps.disabled = true;
				}

				navigator.geolocation.getCurrentPosition(
					function ( position ) {
						var lat = position.coords.latitude;
						var lng = position.coords.longitude;
						var near = Loc.nearestArea( cities, lat, lng );

						form.classList.remove( 'is-locating' );

						if ( gps ) {
							gps.disabled = false;
						}

						Loc.setPos( lat, lng );

						// More than ~60 km from any area we know: probably another city.
						if ( ! near || near.km > 60 ) {
							say( labels.locateFar );
							return;
						}

						if ( auto && touched ) {
							say( '' );
							return;
						}

						citySelect.value = near.city.key;
						filterAreas();
						areaSelect.value = near.area.key;

						if ( auto ) {
							say( '' );
							Loc.set( near.city.key, near.area.key );
							done( Loc.get(), true );
							return;
						}

						say( fill( labels.located, near.area.name + ', ' + near.city.name ) );
					},
					function () {
						form.classList.remove( 'is-locating' );

						if ( gps ) {
							gps.disabled = false;
						}

						say( auto ? labels.locateFailedAuto || labels.locateFailed : labels.locateFailed );
					},
					{ enableHighAccuracy: false, timeout: auto ? 8000 : 10000, maximumAge: 300000 }
				);
			}

			if ( gps && navigator.geolocation ) {
				gps.hidden = false;
				gps.addEventListener( 'click', function () {
					locate( false );
				} );
			}

			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();

				if ( ! citySelect.value || ! byKey[ citySelect.value ] ) {
					say( labels.cityPick );
					citySelect.focus();
					return;
				}

				say( '' );
				Loc.set( citySelect.value, areaSelect.value );
				done( Loc.get() );
			} );

			return {
				show: function ( location ) {
					if ( location && byKey[ location.city ] ) {
						citySelect.value = location.city;
						filterAreas();
						areaSelect.value = location.area || '';
					}
				},
				// On arrival without a saved location: use the device's,
				// unless the patient has already said no to sharing it.
				autoLocate: function () {
					if ( ! navigator.geolocation || ( 'isSecureContext' in window && ! window.isSecureContext ) ) {
						return;
					}

					if ( navigator.permissions && navigator.permissions.query ) {
						navigator.permissions.query( { name: 'geolocation' } ).then(
							function ( status ) {
								if ( 'denied' !== status.state ) {
									locate( true );
								}
							},
							function () {
								locate( true );
							}
						);
					} else {
						locate( true );
					}
				},
			};
		},

		// The cities and areas the form carries (with area points).
		formCities: function ( form ) {
			var el = form.querySelector( '[data-dak-loc-cities]' );

			try {
				return el ? JSON.parse( el.textContent ) : [];
			} catch ( e ) {
				return [];
			}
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

		var locBox = root.querySelector( '[data-dak-loc]' );
		var locAsk = root.querySelector( '[data-dak-loc-ask]' );
		var locSummary = root.querySelector( '[data-dak-loc-summary]' );
		var locLabel = root.querySelector( '[data-dak-loc-label]' );
		// Health packages are first on the page and show before a city is
		// chosen too (priced across all labs) — see applyLocation().
		var afterLoc = root.querySelectorAll( '[data-dak-labs-after-loc], [data-dak-labs-partners]' );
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

		// Tests in the cart outside its package (only ones this page knows).
		function picked() {
			var pack = currentPackage();

			return cartApi.get().tests.filter( function ( id ) {
				return tests[ id ] && ! ( pack && -1 !== pack.tests.indexOf( id ) );
			} );
		}

		/* Location step ------------------------------------------------ */

		var form = locBox ? locBox.querySelector( '[data-dak-loc-form]' ) : null;
		var autoNote = locBox ? locBox.querySelector( '[data-dak-loc-auto]' ) : null;
		var formApi = form ? Loc.bindForm( form, cities, function ( loc, auto ) {
			location = validLocation( loc );
			applyLocation();
			sync();

			if ( autoNote ) {
				autoNote.hidden = ! auto;
			}

			var picker = document.getElementById( 'dak-labs-picker' );

			// Found automatically: only bring the tests into view if the
			// patient hasn't started scrolling the page themselves.
			if ( picker && ( ! auto || window.pageYOffset < 40 ) ) {
				picker.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			}
		} ) : null;

		function setVisible( el, on ) {
			if ( el ) {
				el.hidden = ! on;
			}
		}

		// Filters the page to the chosen city.
		function applyLocation() {
			var asking = ! location || '#dak-labs-location' === window.location.hash && ! locBox.getAttribute( 'data-shown' );

			setVisible( locAsk, asking );
			setVisible( locSummary, ! asking && !! location );
			Array.prototype.forEach.call( afterLoc, function ( el ) {
				setVisible( el, !! location );
			} );

			setVisible( root.querySelector( '[data-dak-labs-packages-hint]' ), ! location );

			if ( ! location ) {
				// No city yet: the first six packages, at their lowest price
				// at any lab (as the server printed them).
				var first = 0;

				Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-pack-labs]' ), function ( card ) {
					card.hidden = first >= 6;
					first++;
				} );

				setVisible( root.querySelector( '[data-dak-labs-packages]' ), first > 0 );

				return;
			}

			locBox.setAttribute( 'data-shown', '1' );

			if ( formApi ) {
				formApi.show( location );
			}

			if ( locLabel ) {
				locLabel.textContent = Loc.label( cities, location );
			}

			cityLabs = Object.keys( labs ).map( Number ).filter( function ( id ) {
				return labs[ id ].city === location.city;
			} );

			if ( pickHeading ) {
				pickHeading.textContent = fill( labels.testsIn, cityName( location.city ) );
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

				setVisible( root.querySelector( spec[2] ), visible > 0 );
			} );

			// "Partner labs in Karachi", "Health packages in Karachi".
			Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-partners-title], [data-dak-labs-packages-title]' ), function ( title ) {
				if ( title.getAttribute( 'data-in' ) ) {
					title.textContent = fill( title.getAttribute( 'data-in' ), cityName( location.city ) );
				}
			} );
		}

		var change = root.querySelector( '[data-dak-loc-change]' );

		if ( change ) {
			change.addEventListener( 'click', function () {
				setVisible( locAsk, true );
				setVisible( locSummary, false );

				var first = locAsk.querySelector( 'select' );

				if ( first ) {
					first.focus();
				}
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

				list.forEach( function ( testId ) {
					var price = tests[ testId ].prices[ id ];

					if ( undefined === price ) {
						covers = false;
					} else {
						subtotal += price;
					}
				} );

				return { lab: labs[ id ], subtotal: subtotal, covers: covers };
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

			if ( ! items || ! location ) {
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
				var key = area + ( quote.lab.city !== location.city && quote.lab.cityName ? ', ' + quote.lab.cityName : '' );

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
			var plan = { total: pack && packAt ? pack.offers[ packAt ] : 0, labs: {}, at: {}, url: next.url, count: 0 };
			var ok = true;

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

				plan.total += price;
				plan.labs[ at ] = true;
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
			var empty = ( ! picked().length && ! currentPackage() ) || ! location;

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

			book.hidden = ! items || ! location;
			cartBar.hidden = ! items || ! location;
			pickedList.innerHTML = '';

			if ( ! items || ! location ) {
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
		}

		root.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-dak-labs-remove-package]' ) ) {
				cartApi.removePackage();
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

		// "Book lab test" with no location saved yet: find the patient
		// automatically and show the tests and labs near them.
		if ( ! location && formApi ) {
			formApi.autoLocate();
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

		// No location yet: the form saves it and the page reloads with labs.
		var form = root.querySelector( '[data-dak-loc-form]' );

		if ( form ) {
			// No location yet: find it automatically (then the page reloads with labs).
			Loc.bindForm( form, Loc.formCities( form ), function () {
				window.location.href = settings.compareUrl || window.location.pathname;
			} ).autoLocate();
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
