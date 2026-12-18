/**
 * Doctor AK Portal — "Choose a lab" dialog (templates/modal/lab-picker-modal.php),
 * shared by the encounter's Lab tests card and staff's "Book lab test".
 *
 * window.DakLabPicker.open( {
 *     title:    'Choose a lab for CBC',
 *     labs:     [ { id, name, place, area, city, city_key, areas, search, prices: { testId: price }, home, home_fee } ],
 *     testIds:  [ 12 ],          // only labs offering all of these are listed
 *     selected: 3,               // the lab chosen now (highlighted), or 0
 *     city:     'karachi',       // preselected city filter ('' = all)
 *     skip:     'No lab — …',    // label of the "no lab" button ('' hides it)
 *     onPick:   function ( lab ) // the chosen lab option, or null for "no lab"
 *     onClose:  function ()      // optional: closed without choosing (✕, Escape)
 * } );
 *
 * Labs are grouped by area, cheapest first, with the lowest price marked;
 * the city list and "type an area or lab" box narrow them down.
 */
( function () {
	'use strict';

	var settings = window.dakLabPicker || {};
	var labels = settings.labels || {};
	var current = null;
	var lastFocus = null;

	// The dashboards' own way of writing amounts.
	function money( amount ) {
		return 'PKR ' + Math.round( amount ).toLocaleString( 'en-US' );
	}

	function fill( template, value ) {
		return String( template || '' ).replace( '%s', value ).replace( '%d', value );
	}

	function modal() {
		return document.querySelector( '[data-lab-picker]' );
	}

	function priceFor( lab, testIds ) {
		var total = 0;
		var ok = true;

		testIds.forEach( function ( id ) {
			var price = lab.prices ? lab.prices[ id ] : undefined;

			if ( undefined === price || null === price ) {
				ok = false;
			} else {
				total += parseFloat( price );
			}
		} );

		return ok ? total : null;
	}

	/**
	 * Closes the dialog. Closed without a choice (✕ / Escape): the opener's
	 * onClose runs, if it gave one.
	 *
	 * @param {boolean} picked A lab (or "no lab") was chosen.
	 */
	function close( picked ) {
		var el = modal();
		var onClose = current && ! picked ? current.onClose : null;

		if ( ! el ) {
			return;
		}

		el.classList.remove( 'is-open' );
		el.setAttribute( 'aria-hidden', 'true' );

		if ( ! document.querySelector( '.dak-modal.is-open' ) ) {
			document.body.classList.remove( 'dak-modal-open' );
		}

		current = null;

		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}

		if ( 'function' === typeof onClose ) {
			onClose();
		}
	}

	function render() {
		var el = modal();

		if ( ! el || ! current ) {
			return;
		}

		var list = el.querySelector( '[data-lab-picker-list]' );
		var empty = el.querySelector( '[data-lab-picker-empty]' );
		var city = el.querySelector( '[data-lab-picker-city]' ).value;
		var words = String( el.querySelector( '[data-lab-picker-search]' ).value || '' ).toLowerCase().trim().split( /\s+/ ).filter( Boolean );
		var rows = [];

		current.labs.forEach( function ( lab ) {
			var total = priceFor( lab, current.testIds );
			var text = lab.search || lab.name.toLowerCase();

			if ( null === total || ( city && lab.city_key !== city ) ) {
				return;
			}

			if ( ! words.every( function ( word ) {
				return -1 !== text.indexOf( word );
			} ) ) {
				return;
			}

			// Listed under the area being searched for, else its main branch's.
			var area = '';

			( lab.areas || [] ).forEach( function ( name ) {
				if ( ! area && words.some( function ( word ) {
					return -1 !== name.toLowerCase().indexOf( word );
				} ) ) {
					area = name;
				}
			} );

			rows.push( { lab: lab, total: total, area: area || lab.area || labels.otherAreas || 'Other areas' } );
		} );

		rows.sort( function ( a, b ) {
			return a.total - b.total || a.lab.name.localeCompare( b.lab.name );
		} );

		list.innerHTML = '';
		empty.hidden = rows.length > 0;

		var lowest = rows.length > 1 ? rows[0].total : null;
		var groups = {};
		var order = [];

		rows.forEach( function ( row ) {
			var key = row.area + ( city ? '' : ( row.lab.city ? ', ' + row.lab.city : '' ) );

			if ( ! groups[ key ] ) {
				groups[ key ] = [];
				order.push( key );
			}

			groups[ key ].push( row );
		} );

		order.sort( function ( a, b ) {
			return a.localeCompare( b );
		} );

		order.forEach( function ( key ) {
			var section = document.createElement( 'section' );
			var heading = document.createElement( 'h3' );
			var ul = document.createElement( 'ul' );

			section.className = 'dak-lab-picker-group';
			heading.className = 'dak-lab-picker-group-title';
			heading.textContent = key;
			ul.className = 'dak-lab-picker-options';

			groups[ key ].forEach( function ( row ) {
				var li = document.createElement( 'li' );
				var button = document.createElement( 'button' );
				var main = document.createElement( 'span' );
				var name = document.createElement( 'strong' );
				var place = document.createElement( 'span' );
				var tags = document.createElement( 'span' );
				var price = document.createElement( 'span' );

				button.type = 'button';
				button.className = 'dak-lab-picker-option' + ( current.selected === row.lab.id ? ' is-selected' : '' );
				button.setAttribute( 'data-lab-id', row.lab.id );
				button.setAttribute( 'aria-pressed', current.selected === row.lab.id ? 'true' : 'false' );
				main.className = 'dak-lab-picker-option-main';
				place.className = 'dak-lab-picker-option-place';
				tags.className = 'dak-lab-picker-option-tags';
				price.className = 'dak-lab-picker-option-price';

				name.textContent = row.lab.name;
				place.textContent = row.lab.place || row.lab.area || '';
				price.textContent = money( row.total );

				function tag( text, extra ) {
					var span = document.createElement( 'span' );
					span.className = 'dak-lab-picker-tag' + ( extra ? ' ' + extra : '' );
					span.textContent = text;
					tags.appendChild( span );
				}

				if ( null !== lowest && row.total === lowest ) {
					tag( labels.lowest || 'Lowest price', 'is-best' );
				}

				if ( current.selected === row.lab.id ) {
					tag( labels.chosen || 'Chosen', 'is-chosen' );
				}

				tag( row.lab.home ? ( row.lab.home_fee > 0 ? fill( labels.homeFee, money( row.lab.home_fee ) ) : ( labels.homeFree || 'Free home collection' ) ) : ( labels.labOnly || 'Lab visit only' ), row.lab.home ? '' : 'is-muted' );

				main.appendChild( name );

				if ( place.textContent ) {
					main.appendChild( place );
				}

				main.appendChild( tags );
				button.appendChild( main );
				button.appendChild( price );
				li.appendChild( button );
				ul.appendChild( li );
			} );

			section.appendChild( heading );
			section.appendChild( ul );
			list.appendChild( section );
		} );
	}

	function open( options ) {
		var el = modal();

		if ( ! el ) {
			return;
		}

		current = {
			labs: options.labs || [],
			testIds: ( options.testIds || [] ).map( Number ),
			selected: parseInt( options.selected, 10 ) || 0,
			onPick: options.onPick || function () {},
			onClose: options.onClose || null,
		};

		lastFocus = document.activeElement;

		el.querySelector( '[data-lab-picker-title]' ).textContent = options.title || labels.title || '';
		el.querySelector( '[data-lab-picker-search]' ).value = '';

		// The cities of the labs that offer these tests.
		var citySelect = el.querySelector( '[data-lab-picker-city]' );
		var cities = {};

		current.labs.forEach( function ( lab ) {
			if ( null !== priceFor( lab, current.testIds ) && lab.city_key ) {
				cities[ lab.city_key ] = lab.city;
			}
		} );

		citySelect.innerHTML = '';

		var all = document.createElement( 'option' );
		all.value = '';
		all.textContent = labels.allCities || 'All cities';
		citySelect.appendChild( all );

		Object.keys( cities ).sort().forEach( function ( key ) {
			var option = document.createElement( 'option' );
			option.value = key;
			option.textContent = cities[ key ];
			citySelect.appendChild( option );
		} );

		citySelect.value = options.city && cities[ options.city ] ? options.city : '';
		citySelect.closest( '.dak-field' ).hidden = Object.keys( cities ).length < 2;

		var skip = el.querySelector( '[data-lab-picker-skip]' );
		skip.hidden = ! options.skip;
		skip.textContent = options.skip || '';

		render();

		el.classList.add( 'is-open' );
		el.setAttribute( 'aria-hidden', 'false' );
		document.body.classList.add( 'dak-modal-open' );

		window.setTimeout( function () {
			el.querySelector( '[data-lab-picker-search]' ).focus();
		}, 30 );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var el = modal();

		if ( ! el ) {
			return;
		}

		el.querySelector( '[data-lab-picker-search]' ).addEventListener( 'input', render );
		el.querySelector( '[data-lab-picker-city]' ).addEventListener( 'change', render );

		el.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-lab-picker-close]' ) ) {
				close();
				return;
			}

			var pick = event.target.closest( '[data-lab-id]' );
			var skip = event.target.closest( '[data-lab-picker-skip]' );

			if ( ! current || ( ! pick && ! skip ) ) {
				return;
			}

			var chosen = null;

			if ( pick ) {
				var id = parseInt( pick.getAttribute( 'data-lab-id' ), 10 );

				current.labs.forEach( function ( lab ) {
					if ( lab.id === id ) {
						chosen = lab;
					}
				} );
			}

			var callback = current.onPick;
			var testIds = current.testIds;

			close( true );
			callback( chosen, chosen ? priceFor( chosen, testIds ) : null );
		} );

		// Escape: doctor-ak-dashboard-ui.js clicks the dialog's close button.
	} );

	window.DakLabPicker = { open: open, close: close, priceFor: priceFor };
}() );
