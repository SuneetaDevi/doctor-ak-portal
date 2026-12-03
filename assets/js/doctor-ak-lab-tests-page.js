/**
 * Doctor AK Portal — the public "Book a lab test" page
 * (templates/directory/lab-tests-page.php).
 *
 * Picking: one tap on Add (or a Popular chip) puts a test in the lab-test
 * cart (doctor-ak-lab-cart.js, window.DakLabCart); the search box filters
 * the list by name, other names and sample. Tests arriving as ?tests=1,2
 * (a doctor's suggestion) go into the cart too.
 *
 * Cart: the labs offering everything in it are compared by price (the
 * cheapest chosen, or the one picked; a package's lab is the only choice),
 * labs missing some are shown greyed with what's missing. Checkout
 * (/lab-tests/checkout/) takes it from there — day, time, lab visit or home
 * collection — and prices it again on the server.
 */
( function () {
	'use strict';

	var settings = window.dakLabsPage || {};
	var labels = settings.labels || {};

	// Lab and category pages: the search box and category chips filter the
	// test list ([data-dak-filter-scope] holds both and the list).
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

	// The landing page: picking tests fills the cart; step 2 compares the
	// labs for the whole cart and goes on to checkout.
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
		var labs = data.labs;
		var packages = {};

		data.tests.forEach( function ( test ) {
			tests[ test.id ] = test;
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

		var book = root.querySelector( '[data-dak-labs-book]' );
		var form = root.querySelector( '[data-dak-labs-form]' );
		var choices = root.querySelector( '[data-dak-labs-choices]' );
		var pickedList = root.querySelector( '[data-dak-labs-picked]' );
		var packageNote = root.querySelector( '[data-dak-labs-package-note]' );
		var cartBar = root.querySelector( '[data-dak-labs-cart]' );
		var cartText = root.querySelector( '[data-dak-labs-cart-text]' );
		var total = root.querySelector( '[data-dak-labs-total]' );
		var checkout = root.querySelector( '[data-dak-labs-checkout]' );

		function money( amount ) {
			return 'Rs. ' + Math.round( amount ).toLocaleString( 'en-US' );
		}

		function fill( template, value ) {
			return String( template || '' ).replace( '%d', value ).replace( '%s', value );
		}

		function currentPackage() {
			var cart = cartApi.get();

			return cart.package && packages[ cart.package ] ? packages[ cart.package ] : null;
		}

		// Tests in the cart outside its package (only ones this page knows).
		function picked() {
			var pack = currentPackage();

			return cartApi.get().tests.filter( function ( id ) {
				return tests[ id ] && ! ( pack && -1 !== pack.tests.indexOf( id ) );
			} );
		}

		function labById( id ) {
			for ( var i = 0; i < labs.length; i++ ) {
				if ( labs[ i ].id === id ) {
					return labs[ i ];
				}
			}

			return null;
		}

		// The labs for the cart: full coverage first, cheapest first. A
		// package's lab is the only choice.
		function quotes() {
			var pack = currentPackage();
			var list = picked();

			return labs.filter( function ( lab ) {
				return ! pack || lab.id === pack.lab;
			} ).map( function ( lab ) {
				var subtotal = pack ? pack.price : 0;
				var missing = [];

				list.forEach( function ( id ) {
					var price = tests[ id ].prices[ lab.id ];

					if ( undefined === price ) {
						missing.push( tests[ id ].name );
					} else {
						subtotal += price;
					}
				} );

				return { lab: lab, subtotal: subtotal, missing: missing, offers: list.length - missing.length };
			} ).filter( function ( quote ) {
				return pack || quote.offers > 0;
			} ).sort( function ( a, b ) {
				if ( ! a.missing.length !== ! b.missing.length ) {
					return a.missing.length ? 1 : -1;
				}

				return a.subtotal - b.subtotal;
			} );
		}

		function addTag( container, text, extra ) {
			var tag = document.createElement( 'span' );
			tag.className = 'dak-labs-tag' + ( extra ? ' ' + extra : '' );
			tag.textContent = text;
			container.appendChild( tag );
		}

		// Lab choices and the subtotal. Returns the chosen quote, null when
		// no lab covers the cart, or false when it moved the cart to another
		// lab (the change event renders again).
		function renderChoices() {
			var list = quotes();
			var pack = currentPackage();
			var cart = cartApi.get();
			var covering = list.filter( function ( quote ) {
				return ! quote.missing.length;
			} );
			var chosen = null;

			covering.forEach( function ( quote ) {
				if ( quote.lab.id === cart.lab ) {
					chosen = quote;
				}
			} );

			if ( ! chosen && covering.length ) {
				chosen = covering[0];
			}

			// Keep the cart's lab in step with what's shown (quietly — no prompt).
			if ( chosen && chosen.lab.id !== cart.lab ) {
				cartApi.setLab( chosen.lab.id );
				return false;
			}

			choices.innerHTML = '';

			if ( packageNote ) {
				var packLab = pack ? labById( pack.lab ) : null;

				packageNote.hidden = ! packLab;
				packageNote.textContent = packLab ? fill( labels.packageLab, packLab.name ) : '';
			}

			if ( ! covering.length ) {
				var none = document.createElement( 'p' );
				none.className = 'dak-labs-nolab';
				none.textContent = labels.noLab;
				choices.appendChild( none );
			}

			list.forEach( function ( quote, index ) {
				var lab = quote.lab;
				var full = ! quote.missing.length;
				var item = document.createElement( full ? 'label' : 'div' );
				item.className = 'dak-labs-choice' + ( full ? '' : ' is-unavailable' );

				var body = '<span class="dak-labs-choice-body"><span class="dak-labs-choice-top"><strong></strong>' + ( full ? '<span class="dak-labs-choice-price"></span>' : '' ) + '</span><span class="dak-labs-choice-place"></span><span class="dak-labs-choice-tags"></span></span>';

				if ( full ) {
					item.innerHTML = '<input type="radio" name="lab_id">' + body;

					var radio = item.querySelector( 'input' );
					radio.value = lab.id;
					radio.checked = chosen && lab.id === chosen.lab.id;
					item.querySelector( '.dak-labs-choice-price' ).textContent = money( quote.subtotal );
				} else {
					item.innerHTML = body;
				}

				item.querySelector( 'strong' ).textContent = lab.name;
				item.querySelector( '.dak-labs-choice-place' ).textContent = full ? lab.place : fill( labels.missing, quote.missing.join( ', ' ) );

				var tags = item.querySelector( '.dak-labs-choice-tags' );

				if ( full ) {
					if ( 0 === index && covering.length > 1 ) {
						addTag( tags, labels.lowest, 'is-best' );
					}

					var home = lab.home && ( ! pack || pack.home );
					addTag( tags, home ? ( lab.homeFee > 0 ? fill( labels.homeFee, money( lab.homeFee ) ) : labels.homeFree ) : labels.labOnly, home ? '' : 'is-muted' );
				}

				choices.appendChild( item );
			} );

			total.textContent = money( chosen ? chosen.subtotal : 0 );

			if ( checkout ) {
				checkout.classList.toggle( 'is-disabled', ! chosen );
				checkout.setAttribute( 'aria-disabled', chosen ? 'false' : 'true' );
			}

			return chosen;
		}

		function addPickedRow( name, attrs, meta ) {
			var li = document.createElement( 'li' );
			li.innerHTML = '<span></span><button type="button" class="dak-labs-remove">×</button>';
			li.querySelector( 'span' ).textContent = name;

			if ( meta ) {
				var em = document.createElement( 'em' );
				em.textContent = ' · ' + meta;
				li.querySelector( 'span' ).appendChild( em );
			}

			var button = li.querySelector( 'button' );
			button.setAttribute( 'aria-label', fill( labels.remove || 'Remove %s', name ) );

			Object.keys( attrs ).forEach( function ( key ) {
				button.setAttribute( key, attrs[ key ] );
			} );

			pickedList.appendChild( li );
		}

		// Everything that depends on what's in the cart.
		function sync() {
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

			if ( pack ) {
				addPickedRow( pack.name, { 'data-dak-labs-remove-package': '1' }, labels.package );
			}

			list.forEach( function ( id ) {
				addPickedRow( tests[ id ].name, { 'data-dak-labs-toggle': id } );
			} );

			if ( ! items ) {
				return;
			}

			var chosen = renderChoices();

			if ( false === chosen ) {
				return;
			}

			var from = pack ? pack.price : 0;

			list.forEach( function ( id ) {
				from += tests[ id ].from;
			} );

			cartText.textContent = ( 1 === items ? labels.item : fill( labels.items, items ) ) + ' · ' + ( chosen ? money( chosen.subtotal ) : fill( labels.from, money( from ) ) );
		}

		root.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-dak-labs-remove-package]' ) ) {
				cartApi.removePackage();
				return;
			}

			var toggle = event.target.closest( '[data-dak-labs-toggle]' );

			if ( toggle ) {
				var id = parseInt( toggle.getAttribute( 'data-dak-labs-toggle' ), 10 );

				if ( cartApi.has( id ) ) {
					cartApi.removeTest( id );
				} else {
					cartApi.addTest( id, 0 );
				}

				return;
			}

			var go = event.target.closest( '[data-dak-labs-checkout]' );

			if ( go && 'true' === go.getAttribute( 'aria-disabled' ) ) {
				event.preventDefault();
			}
		} );

		form.addEventListener( 'change', function ( event ) {
			if ( 'lab_id' === event.target.name ) {
				cartApi.setLab( event.target.value );
			}
		} );

		document.addEventListener( 'dak-lab-cart-change', sync );

		// Search.
		var search = root.querySelector( '[data-dak-labs-search]' );
		var noMatch = root.querySelector( '[data-dak-labs-nomatch]' );

		if ( search ) {
			search.addEventListener( 'input', function () {
				var words = search.value.toLowerCase().trim().split( /\s+/ ).filter( Boolean );
				var shown = 0;

				Array.prototype.forEach.call( root.querySelectorAll( '[data-dak-labs-test]' ), function ( row ) {
					var text = row.getAttribute( 'data-search' ) || '';
					var match = words.every( function ( word ) {
						return -1 !== text.indexOf( word );
					} );

					row.hidden = ! match;
					shown += match ? 1 : 0;
				} );

				noMatch.hidden = shown > 0;
			} );
		}

		sync();

		// Arrived from a Book link: the cart step only shows now, so scroll to it.
		if ( ! book.hidden && '#dak-labs-book' === window.location.hash ) {
			window.requestAnimationFrame( function () {
				book.scrollIntoView( { block: 'start' } );
			} );
		}
	} );

	// Checkout (/lab-tests/checkout/): switching labs, days and collection
	// updates what's offered and the total in place; removing an item
	// updates the cart and reloads (the server prices it again). The server
	// checks everything again on submit.
	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '[data-dak-checkout]' );
		var cartApi = window.DakLabCart;

		if ( ! root ) {
			return;
		}

		// Remove buttons in the summary.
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

		if ( ! form || ! dataEl ) {
			return;
		}

		var data;

		try {
			data = JSON.parse( dataEl.textContent );
		} catch ( e ) {
			return;
		}

		var daysBox = form.querySelector( '[data-dak-co-days]' );
		var windowsBox = form.querySelector( '[data-dak-co-windows]' );
		var home = form.querySelector( '[data-dak-co-home]' );
		var homeFee = form.querySelector( '[data-dak-co-home-fee]' );
		var noHome = form.querySelector( '[data-dak-co-no-home]' );
		var address = form.querySelector( '[data-dak-co-address]' );
		var expected = form.querySelector( '[data-dak-co-expected]' );
		var subtotalEl = root.querySelector( '[data-dak-co-subtotal]' );
		var feeRow = root.querySelector( '[data-dak-co-fee-row]' );
		var feeEl = root.querySelector( '[data-dak-co-fee]' );
		var totalEl = root.querySelector( '[data-dak-co-total]' );
		var labName = root.querySelector( '[data-dak-co-lab-name] span' );
		var submit = root.querySelector( '[data-dak-co-submit]' );

		function money( amount ) {
			return 'Rs. ' + Math.round( amount ).toLocaleString( 'en-US' );
		}

		function chosenLab() {
			var radio = form.querySelector( 'input[name="lab_id"]:checked' ) || form.querySelector( 'input[name="lab_id"][type="hidden"]' );

			return radio && data.labs[ radio.value ] ? data.labs[ radio.value ] : null;
		}

		// A different lab: its days, its home collection, its prices.
		function renderLab( lab ) {
			var current = form.querySelector( 'input[name="date"]:checked' );
			var keep = current ? current.value : '';

			daysBox.innerHTML = '';

			lab.days.forEach( function ( day, index ) {
				var label = document.createElement( 'label' );
				label.className = 'dak-labs-pill';
				label.innerHTML = '<input type="radio" name="date"><span></span>';

				var input = label.querySelector( 'input' );
				input.value = day.value;
				input.setAttribute( 'data-windows', day.windows.join( ',' ) );
				input.checked = keep ? day.value === keep : 0 === index;
				label.querySelector( 'span' ).textContent = day.label;
				daysBox.appendChild( label );
			} );

			if ( ! daysBox.querySelector( 'input:checked' ) && daysBox.querySelector( 'input' ) ) {
				daysBox.querySelector( 'input' ).checked = true;
			}

			if ( submit ) {
				submit.disabled = ! lab.days.length;
			}

			home.disabled = ! lab.home;

			if ( home.disabled && home.checked ) {
				form.querySelector( 'input[name="collection"][value="lab"]' ).checked = true;
			}

			noHome.hidden = lab.home;
			homeFee.textContent = lab.homeFee > 0 ? '+' + money( lab.homeFee ) : ( homeFee.getAttribute( 'data-free' ) || homeFee.textContent );
			expected.value = Number( lab.subtotal ).toFixed( 2 );

			if ( labName ) {
				labName.textContent = lab.name;
			}
		}

		// Today's (or a part-open day's) windows.
		function renderWindows() {
			var day = form.querySelector( 'input[name="date"]:checked' );
			var open = day ? ( day.getAttribute( 'data-windows' ) || '' ).split( ',' ) : [];
			var first = null;

			Array.prototype.forEach.call( windowsBox.querySelectorAll( 'input' ), function ( input ) {
				input.disabled = -1 === open.indexOf( input.value );

				if ( ! input.disabled && ! first ) {
					first = input;
				}
			} );

			var chosen = windowsBox.querySelector( 'input:checked' );

			if ( ( ! chosen || chosen.disabled ) && first ) {
				first.checked = true;
			}
		}

		function renderTotals() {
			var lab = chosenLab();

			if ( ! lab ) {
				return;
			}

			var atHome = home.checked && ! home.disabled;

			address.hidden = ! atHome;
			feeRow.hidden = ! atHome;
			subtotalEl.textContent = money( lab.subtotal );
			feeEl.textContent = lab.homeFee > 0 ? money( lab.homeFee ) : feeEl.textContent;
			totalEl.textContent = money( lab.subtotal + ( atHome ? lab.homeFee : 0 ) );
		}

		if ( homeFee && ! homeFee.hasAttribute( 'data-free' ) && ! /\d/.test( homeFee.textContent ) ) {
			homeFee.setAttribute( 'data-free', homeFee.textContent );
		}

		form.addEventListener( 'change', function ( event ) {
			if ( 'lab_id' === event.target.name ) {
				var lab = chosenLab();

				if ( lab ) {
					if ( cartApi ) {
						cartApi.setLab( lab.id );
					}

					renderLab( lab );
				}
			}

			if ( 'lab_id' === event.target.name || 'date' === event.target.name ) {
				renderWindows();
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

		renderWindows();
		renderTotals();
	} );
} )();
