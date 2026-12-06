/**
 * Doctor AK Portal — the lab-test cart, on every page.
 *
 * The cart lives in a first-party cookie holding IDs only ("t1.2.3_p4_l5":
 * tests, one package, the lab) — see Includes\Lab_Cart. This script reads
 * and writes it, keeps the header's cart button and count in step (pages
 * may be cached, so the count is never printed by the server), fills the
 * header's mini cart from the server's priced summary when it's opened,
 * and makes every [data-dak-cart-add] button an Add-to-cart toggle:
 *
 *   <a data-dak-cart-add="test" data-test="12" data-lab="3" href="…">
 *   <a data-dak-cart-add="package" data-package="5" data-lab="3" href="…">
 *
 * (the href is the no-script fallback). One booking is with one lab: adding
 * something from another lab asks first, then moves the cart to that lab;
 * one package per booking likewise.
 *
 * window.DakLabCart is the API the lab-tests page script uses; every change
 * fires a 'dak-lab-cart-change' event on document.
 */
( function () {
	'use strict';

	var settings = window.dakLabCart || {};
	var labels = settings.labels || {};
	var cookieName = settings.cookie || 'dak_lab_cart';
	var maxTests = settings.maxTests || 30;
	var toastTimer = 0;

	/* ------------------------------------------------------------ storage */

	function blank() {
		return { tests: [], package: 0, lab: 0 };
	}

	function ids( list ) {
		var out = [];

		( list || [] ).forEach( function ( value ) {
			var id = parseInt( value, 10 );

			if ( id > 0 && -1 === out.indexOf( id ) ) {
				out.push( id );
			}
		} );

		return out.slice( 0, maxTests );
	}

	function parse( raw ) {
		var match = /^t([0-9.]*)_p(\d{0,10})_l(\d{0,10})$/.exec( raw || '' );

		if ( ! match ) {
			return blank();
		}

		return {
			tests: ids( match[1].split( '.' ) ),
			package: parseInt( match[2], 10 ) || 0,
			lab: parseInt( match[3], 10 ) || 0,
		};
	}

	function encode( cart ) {
		return 't' + ids( cart.tests ).join( '.' ) + '_p' + ( parseInt( cart.package, 10 ) || 0 ) + '_l' + ( parseInt( cart.lab, 10 ) || 0 );
	}

	function read() {
		var parts = document.cookie ? document.cookie.split( '; ' ) : [];

		for ( var i = 0; i < parts.length; i++ ) {
			if ( 0 === parts[ i ].indexOf( cookieName + '=' ) ) {
				try {
					return parse( decodeURIComponent( parts[ i ].slice( cookieName.length + 1 ) ) );
				} catch ( e ) {
					return blank();
				}
			}
		}

		return blank();
	}

	var current = read();

	function write( cart ) {
		current = {
			tests: ids( cart.tests ),
			package: parseInt( cart.package, 10 ) || 0,
			lab: parseInt( cart.lab, 10 ) || 0,
		};

		if ( ! current.tests.length && ! current.package ) {
			current.lab = 0;
		}

		document.cookie = cookieName + '=' + encode( current ) + '; path=/; max-age=' + ( 30 * 86400 ) + '; samesite=lax' + ( settings.secure || 'https:' === window.location.protocol ? '; secure' : '' );

		changed();

		return current;
	}

	function count( cart ) {
		cart = cart || current;

		return cart.tests.length + ( cart.package ? 1 : 0 );
	}

	function isEmpty( cart ) {
		return ! count( cart );
	}

	function copy() {
		return { tests: current.tests.slice(), package: current.package, lab: current.lab };
	}

	/* ------------------------------------------------------------ actions */

	// A different lab: ask first (only if the cart already has something else).
	function okToUseLab( lab, ignoreTest ) {
		if ( ! lab || ! current.lab || lab === current.lab ) {
			return true;
		}

		var others = current.tests.filter( function ( id ) {
			return id !== ignoreTest;
		} ).length + ( current.package ? 1 : 0 );

		return ! others || window.confirm( labels.switchLab || 'Switch your cart to this lab?' );
	}

	var api = {
		get: copy,
		count: function () {
			return count();
		},
		set: function ( cart ) {
			return write( cart );
		},
		has: function ( testId ) {
			return -1 !== current.tests.indexOf( parseInt( testId, 10 ) );
		},
		addTest: function ( testId, lab ) {
			testId = parseInt( testId, 10 );
			lab = parseInt( lab, 10 ) || 0;

			if ( ! okToUseLab( lab, testId ) ) {
				return false;
			}

			var cart = copy();

			if ( -1 === cart.tests.indexOf( testId ) ) {
				if ( cart.tests.length >= maxTests ) {
					window.alert( labels.full || 'Your cart is full.' );
					return false;
				}

				cart.tests.push( testId );
			}

			if ( lab ) {
				cart.lab = lab;
			}

			write( cart );

			return true;
		},
		removeTest: function ( testId ) {
			var cart = copy();

			cart.tests = cart.tests.filter( function ( id ) {
				return id !== parseInt( testId, 10 );
			} );
			write( cart );
		},
		setPackage: function ( packageId, lab ) {
			packageId = parseInt( packageId, 10 );
			lab = parseInt( lab, 10 ) || 0;

			if ( current.package && current.package !== packageId && ! window.confirm( labels.onePackage || 'Replace the package in your cart?' ) ) {
				return false;
			}

			// The package question already covered a lab change when one was in the cart.
			if ( ! ( current.package && current.package !== packageId ) && current.tests.length && ! okToUseLab( lab, 0 ) ) {
				return false;
			}

			var cart = copy();
			cart.package = packageId;
			cart.lab = lab || cart.lab;
			write( cart );

			return true;
		},
		removePackage: function () {
			var cart = copy();
			cart.package = 0;
			write( cart );
		},
		setLab: function ( lab ) {
			var cart = copy();
			cart.lab = parseInt( lab, 10 ) || 0;
			write( cart );
		},
		clear: function () {
			write( blank() );
		},
	};

	window.DakLabCart = api;

	/* -------------------------------------------------------- UI updates */

	function fill( template, value ) {
		return String( template || '' ).replace( '%d', value ).replace( '%s', value );
	}

	function changed() {
		syncHeader();
		syncButtons();

		var event;

		try {
			event = new CustomEvent( 'dak-lab-cart-change', { detail: copy() } );
		} catch ( e ) {
			event = document.createEvent( 'CustomEvent' );
			event.initCustomEvent( 'dak-lab-cart-change', false, false, copy() );
		}

		document.dispatchEvent( event );

		// An open mini cart shows the new contents.
		var panel = document.getElementById( 'dak-nav-panel-cart' );

		if ( panel && ! panel.hidden ) {
			loadMiniCart();
		}
	}

	function syncHeader() {
		var n = count();

		document.querySelectorAll( '[data-dak-lab-cart]' ).forEach( function ( box ) {
			box.hidden = ! n;
		} );

		document.querySelectorAll( '[data-dak-lab-cart-count]' ).forEach( function ( badge ) {
			badge.textContent = n > 99 ? '99+' : String( n );
		} );

		document.querySelectorAll( '[data-dak-lab-cart-trigger]' ).forEach( function ( trigger ) {
			trigger.setAttribute( 'aria-label', 1 === n ? ( labels.countOne || 'Lab test cart, 1 item' ) : fill( labels.count || 'Lab test cart, %d items', n ) );
		} );
	}

	function inCart( button ) {
		var type = button.getAttribute( 'data-dak-cart-add' );
		var lab = parseInt( button.getAttribute( 'data-lab' ), 10 ) || 0;

		if ( 'package' === type ) {
			return current.package === parseInt( button.getAttribute( 'data-package' ), 10 );
		}

		return api.has( button.getAttribute( 'data-test' ) ) && ( ! lab || ! current.lab || lab === current.lab );
	}

	function syncButtons() {
		document.querySelectorAll( '[data-dak-cart-add]' ).forEach( function ( button ) {
			var on = inCart( button );
			var text = button.querySelector( '[data-dak-cart-label]' ) || button;

			if ( ! button.hasAttribute( 'data-label-add' ) ) {
				button.setAttribute( 'data-label-add', text.textContent.trim() );
			}

			if ( 'A' === button.tagName ) {
				button.setAttribute( 'role', 'button' );
			}

			button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			button.classList.toggle( 'is-in-cart', on );
			text.textContent = on ? ( labels.inCart || 'In cart' ) : button.getAttribute( 'data-label-add' );
		} );
	}

	function toast() {
		var box = document.querySelector( '.dak-lab-toast' );

		if ( ! box ) {
			box = document.createElement( 'div' );
			box.className = 'dak-lab-toast';
			box.setAttribute( 'role', 'status' );
			box.innerHTML = '<span class="dak-lab-toast-text"></span><a class="dak-lab-toast-link"></a><button type="button" class="dak-lab-toast-close">&times;</button>';
			box.querySelector( '.dak-lab-toast-link' ).href = settings.checkoutUrl || '#';
			box.querySelector( '.dak-lab-toast-link' ).textContent = labels.checkout || 'Checkout';
			box.querySelector( '.dak-lab-toast-close' ).setAttribute( 'aria-label', labels.close || 'Close' );
			box.querySelector( '.dak-lab-toast-close' ).addEventListener( 'click', function () {
				box.classList.remove( 'is-shown' );
			} );
			document.body.appendChild( box );
		}

		box.querySelector( '.dak-lab-toast-text' ).textContent = labels.added || 'Added to your cart';
		box.classList.add( 'is-shown' );

		window.clearTimeout( toastTimer );
		toastTimer = window.setTimeout( function () {
			box.classList.remove( 'is-shown' );
		}, 6000 );
	}

	/* ---------------------------------------------------------- mini cart */

	var loading = 0;

	function loadMiniCart() {
		var body = document.querySelector( '[data-dak-lab-minicart-body]' );

		if ( ! body || ! settings.ajaxUrl ) {
			return;
		}

		var ticket = ++loading;

		if ( ! body.children.length ) {
			body.innerHTML = '<p class="dak-lab-minicart-note"></p>';
			body.firstChild.textContent = labels.loading || 'Loading…';
		}

		fetch( settings.ajaxUrl + '?action=doctor_ak_lab_cart', { credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ticket !== loading ) {
					return;
				}

				if ( ! result || ! result.success ) {
					throw new Error( 'cart' );
				}

				renderMiniCart( result.data );
			} )
			.catch( function () {
				if ( ticket === loading ) {
					body.innerHTML = '<p class="dak-lab-minicart-note"></p>';
					body.firstChild.textContent = labels.error || 'Couldn’t load your cart.';
				}
			} );
	}

	function renderMiniCart( data ) {
		var body = document.querySelector( '[data-dak-lab-minicart-body]' );
		var lab = document.querySelector( '[data-dak-lab-minicart-lab]' );
		var total = document.querySelector( '[data-dak-lab-minicart-total]' );
		var foot = document.querySelector( '[data-dak-lab-minicart-foot]' );

		body.innerHTML = '';

		if ( lab ) {
			lab.textContent = data.lab ? fill( labels.atLab || 'At %s', data.lab ) : '';
		}

		if ( ! data.items.length ) {
			var empty = document.createElement( 'p' );
			empty.className = 'dak-lab-minicart-note';
			empty.textContent = labels.empty || 'Your cart is empty.';
			body.appendChild( empty );
		}

		var list = document.createElement( 'ul' );
		list.className = 'dak-lab-minicart-items';

		data.items.forEach( function ( item ) {
			var li = document.createElement( 'li' );
			li.innerHTML = '<span class="dak-lab-minicart-name"><strong></strong><em></em></span><span class="dak-lab-minicart-price"></span><button type="button" class="dak-lab-minicart-remove">&times;</button>';
			li.querySelector( 'strong' ).textContent = item.name;
			li.querySelector( 'em' ).textContent = item.meta || '';
			li.querySelector( '.dak-lab-minicart-price' ).textContent = item.price;

			var remove = li.querySelector( 'button' );
			remove.setAttribute( 'aria-label', fill( labels.remove || 'Remove %s', item.name ) );
			remove.addEventListener( 'click', function ( event ) {
				event.stopPropagation();

				if ( 'package' === item.type ) {
					api.removePackage();
				} else {
					api.removeTest( item.id );
				}
			} );

			list.appendChild( li );
		} );

		if ( data.items.length ) {
			body.appendChild( list );
		}

		if ( data.problem ) {
			var problem = document.createElement( 'p' );
			problem.className = 'dak-lab-minicart-problem';
			problem.textContent = data.problem;
			body.appendChild( problem );
		}

		if ( total ) {
			total.textContent = data.subtotal;

			// Before a lab is chosen it's the lowest price nearby.
			if ( total.previousElementSibling ) {
				total.previousElementSibling.textContent = data.from ? ( labels.from || 'From' ) : ( labels.subtotal || 'Subtotal' );
			}
		}

		if ( foot ) {
			foot.hidden = ! data.items.length;
		}

		// The server may have tidied the cart (an item no longer offered).
		if ( data.cart && encode( data.cart ) !== encode( current ) && ! isEmpty( current ) ) {
			current = { tests: ids( data.cart.tests ), package: data.cart.package || 0, lab: data.cart.lab || 0 };
			syncHeader();
		}
	}

	/* -------------------------------------------------------------- wiring */

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-dak-cart-add]' );

		if ( ! button ) {
			return;
		}

		event.preventDefault();

		var type = button.getAttribute( 'data-dak-cart-add' );
		var lab = button.getAttribute( 'data-lab' );
		var added = false;

		if ( inCart( button ) ) {
			if ( 'package' === type ) {
				api.removePackage();
			} else {
				api.removeTest( button.getAttribute( 'data-test' ) );
			}

			return;
		}

		if ( 'package' === type ) {
			added = api.setPackage( button.getAttribute( 'data-package' ), lab );
		} else {
			added = api.addTest( button.getAttribute( 'data-test' ), lab );
		}

		if ( added ) {
			toast();
		}
	} );

	function init() {
		syncHeader();
		syncButtons();

		var trigger = document.querySelector( '[data-dak-lab-cart-trigger]' );

		if ( trigger ) {
			trigger.addEventListener( 'click', function () {
				// site-header.js opens the panel; fill it once it's showing.
				window.setTimeout( function () {
					var panel = document.getElementById( 'dak-nav-panel-cart' );

					if ( panel && ! panel.hidden ) {
						loadMiniCart();
					}
				}, 0 );
			} );
		}
	}

	// Back/forward cache, or the cart changed in another tab.
	function refresh() {
		var fresh = read();

		if ( encode( fresh ) !== encode( current ) ) {
			current = fresh;
			changed();
		}
	}

	window.addEventListener( 'pageshow', refresh );
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			refresh();
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
