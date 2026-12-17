/**
 * Doctor AK Portal — Dashboard → Lab Tests → Packages → Add/Edit package.
 *
 * "Labs offering this package": "+ Add lab" adds a row, × removes one.
 * For each row's lab it shows what the package's tests cost there booked
 * separately, a suggested package price (with a button to use it), the
 * saving at the price entered, and any test the lab doesn't list (the
 * offering can still be saved — it's a warning). Everything updates as
 * tests are ticked or unticked. Nothing is saved until the form is.
 */
( function () {
	'use strict';

	var settings = window.dakLabPackages || {};
	var labels = settings.labels || {};
	var DISCOUNT = typeof settings.discount === 'number' ? settings.discount : 15;

	function fill( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;

		return String( template || '' ).replace( /%(\d\$)?[sd]/g, function ( match, pos ) {
			var index = pos ? parseInt( pos, 10 ) - 1 : i++;

			return undefined === args[ index ] ? '' : args[ index ];
		} ).replace( /%%/g, '%' );
	}

	function money( amount ) {
		return 'Rs. ' + Math.round( amount ).toLocaleString( 'en-US' );
	}

	function init( form ) {
		var dataEl = document.querySelector( '[data-lab-pack-data]' );
		var data = { prices: {}, tests: {} };

		try {
			data = JSON.parse( dataEl ? dataEl.textContent : '{}' ) || data;
		} catch ( e ) {
			// Without the prices the rows still work; only the hints are missing.
		}

		var rows = form.querySelector( '[data-offer-rows]' );
		var template = form.querySelector( '[data-offer-template]' );
		var addButton = form.querySelector( '[data-offer-add]' );
		var countEl = form.querySelector( '[data-lab-pack-count]' );
		var next = rows ? rows.querySelectorAll( '[data-offer-row]' ).length : 0;

		function selectedTests() {
			return Array.prototype.map.call( form.querySelectorAll( '[data-lab-pack-test]:checked' ), function ( box ) {
				return box.value;
			} );
		}

		function suggest( total ) {
			return Math.max( 10, Math.round( total * ( 100 - DISCOUNT ) / 100 / 10 ) * 10 );
		}

		function updateRow( row, tests, seen ) {
			var select = row.querySelector( '[data-offer-lab]' );
			var info = row.querySelector( '[data-offer-info]' );
			var priceInput = row.querySelector( '[data-offer-price]' );
			var server = row.querySelector( '[data-offer-missing-server]' );
			var lab = select ? select.value : '';
			var prices = lab && data.prices ? data.prices[ lab ] || {} : {};
			var total = 0;
			var missing = [];

			if ( server ) {
				server.parentNode.removeChild( server ); // Replaced by the live hint below.
			}

			if ( ! info ) {
				return;
			}

			info.innerHTML = '';
			info.classList.remove( 'is-warn' );

			if ( ! lab ) {
				return;
			}

			function line( text, className ) {
				var p = document.createElement( 'span' );
				p.textContent = text;
				p.className = className || '';
				info.appendChild( p );
				return p;
			}

			if ( seen[ lab ] ) {
				line( labels.twice || 'This lab is listed twice — remove one row.', 'dak-lab-pack-missing' );
				return;
			}

			seen[ lab ] = true;

			tests.forEach( function ( id ) {
				if ( undefined === prices[ id ] ) {
					missing.push( data.tests[ id ] || ( '#' + id ) );
				} else {
					total += parseFloat( prices[ id ] );
				}
			} );

			if ( ! tests.length ) {
				line( labels.pickTests || 'Tick the tests above to see this lab’s prices.' );
				return;
			}

			if ( total > 0 ) {
				line( fill( missing.length ? labels.separatePart : labels.separate, money( total ), tests.length - missing.length ) );

				var price = parseFloat( priceInput && priceInput.value ) || 0;

				if ( price > 0 && ! missing.length ) {
					line( price < total ? fill( labels.saves, Math.floor( ( total - price ) / total * 100 ) ) : ( labels.noSaving || 'Not cheaper than booking the tests separately.' ), price < total ? 'is-good' : 'dak-lab-pack-missing' );
				}

				if ( ! missing.length ) {
					var use = document.createElement( 'button' );
					var wasInput = row.querySelector( 'input[name$="[original_price]"]' );

					use.type = 'button';
					use.className = 'dak-link-button';
					use.textContent = fill( labels.use, money( suggest( total ) ), DISCOUNT, money( total ) );
					use.addEventListener( 'click', function () {
						if ( priceInput ) {
							priceInput.value = suggest( total );
						}

						if ( wasInput ) {
							wasInput.value = Math.round( total );
						}

						updateAll();
					} );
					info.appendChild( use );
				}
			}

			if ( missing.length ) {
				info.classList.add( 'is-warn' );
				line( fill( labels.missing, missing.join( ', ' ) ), 'dak-lab-pack-missing' );
			}
		}

		function updateAll() {
			var tests = selectedTests();
			var seen = {};

			if ( countEl ) {
				countEl.textContent = fill( 1 === tests.length ? labels.oneSelected : labels.nSelected, tests.length );
			}

			Array.prototype.forEach.call( rows.querySelectorAll( '[data-offer-row]' ), function ( row ) {
				updateRow( row, tests, seen );
			} );
		}

		if ( addButton && template ) {
			addButton.addEventListener( 'click', function () {
				var html = template.innerHTML.replace( /__i__/g, String( next++ ) );
				var holder = document.createElement( 'tbody' );

				holder.innerHTML = html;

				var row = holder.querySelector( '[data-offer-row]' );

				if ( row ) {
					rows.appendChild( row );
					updateAll();

					var select = row.querySelector( '[data-offer-lab]' );

					if ( select ) {
						select.focus();
					}
				}
			} );
		}

		rows.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest( '[data-offer-remove]' );

			if ( remove ) {
				var row = remove.closest( '[data-offer-row]' );

				if ( row ) {
					row.parentNode.removeChild( row );
					updateAll();
				}
			}
		} );

		rows.addEventListener( 'change', updateAll );
		rows.addEventListener( 'input', function ( event ) {
			if ( event.target.matches( '[data-offer-price]' ) ) {
				updateAll();
			}
		} );

		form.addEventListener( 'change', function ( event ) {
			if ( event.target.matches( '[data-lab-pack-test]' ) ) {
				updateAll();
			}
		} );

		updateAll();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.querySelector( '[data-lab-pack-form]' );

		if ( form ) {
			init( form );
		}
	} );
}() );
