/**
 * Doctor AK Portal — booking calendar for lab tests (checkout and the
 * patient portal's Lab Tests tab).
 *
 * The pages already render each lab's bookable days as a radio group (and
 * redraw it when the lab or the way of giving the sample changes); this
 * shows that group as a month calendar instead. The radios stay in the
 * form, visually hidden: clicking a day checks its radio and fires
 * "change", so the time slots, totals and the server's checks work exactly
 * as before. Without this script the day chips still work.
 *
 * Days outside the booking window (today … window end) can't be picked;
 * inside it, a day without a radio is closed — a clinic holiday (named, from
 * window.dakLabCalendar.holidays), the lab's closed day, or no free times.
 *
 * Day groups: [data-dak-co-days], [data-lab-days], [data-dak-cal-days] —
 * including ones added later (a MutationObserver watches the page).
 *
 * window.dakLabCalendar = { start: 'Y-m-d', end: 'Y-m-d', holidays: { 'Y-m-d': name }, labels: {…} }.
 */
( function () {
	'use strict';

	var SELECTOR = '[data-dak-co-days], [data-lab-days], [data-dak-cal-days]';
	var settings = window.dakLabCalendar || {};
	var labels = settings.labels || {};
	var holidays = settings.holidays || {};
	var MONTHS = labels.months || [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
	var WEEKDAYS = labels.weekdays || [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];
	var WEEKDAYS_LONG = labels.weekdaysLong || [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];

	function iso( d ) {
		return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
	}

	function fromIso( value ) {
		var p = String( value || '' ).split( '-' );

		return 3 === p.length ? new Date( +p[0], +p[1] - 1, +p[2] ) : null;
	}

	function todayIso() {
		return settings.start || iso( new Date() );
	}

	// Monday = 0 … Sunday = 6.
	function weekday( d ) {
		return ( d.getDay() + 6 ) % 7;
	}

	function longLabel( d ) {
		return WEEKDAYS_LONG[ weekday( d ) ] + ' ' + d.getDate() + ' ' + MONTHS[ d.getMonth() ];
	}

	function attach( box ) {
		if ( box.dakCalendar ) {
			return;
		}

		var cal = document.createElement( 'div' );
		var head = document.createElement( 'div' );
		var prev = document.createElement( 'button' );
		var next = document.createElement( 'button' );
		var title = document.createElement( 'strong' );
		var grid = document.createElement( 'div' );
		var note = document.createElement( 'p' );
		var shown = null; // First day of the month on screen.

		box.dakCalendar = cal;
		cal.className = 'dak-cal';
		head.className = 'dak-cal-head';
		grid.className = 'dak-cal-grid';
		grid.setAttribute( 'role', 'group' );
		grid.setAttribute( 'aria-label', box.getAttribute( 'aria-label' ) || labels.day || 'Day' );
		note.className = 'dak-cal-note';
		title.setAttribute( 'aria-live', 'polite' );

		prev.type = 'button';
		next.type = 'button';
		prev.className = 'dak-cal-nav';
		next.className = 'dak-cal-nav';
		prev.setAttribute( 'aria-label', labels.prev || 'Previous month' );
		next.setAttribute( 'aria-label', labels.next || 'Next month' );
		prev.innerHTML = '&#8249;';
		next.innerHTML = '&#8250;';

		head.appendChild( prev );
		head.appendChild( title );
		head.appendChild( next );
		cal.appendChild( head );
		cal.appendChild( grid );
		cal.appendChild( note );

		box.parentNode.insertBefore( cal, box );
		box.classList.add( 'dak-cal-source' );

		function radios() {
			return Array.prototype.slice.call( box.querySelectorAll( 'input[type="radio"]' ) );
		}

		function radioFor( value ) {
			var found = null;

			radios().forEach( function ( radio ) {
				if ( radio.value === value ) {
					found = radio;
				}
			} );

			return found;
		}

		function selected() {
			var radio = box.querySelector( 'input[type="radio"]:checked' );

			return radio ? radio.value : '';
		}

		function render() {
			var start = fromIso( todayIso() );
			var end = fromIso( settings.end ) || new Date( start.getFullYear(), start.getMonth(), start.getDate() + 7 );
			var pick = selected();
			var bookable = {};

			radios().forEach( function ( radio ) {
				bookable[ radio.value ] = ! radio.disabled;
			} );

			if ( ! shown ) {
				var base = fromIso( pick ) || start;
				shown = new Date( base.getFullYear(), base.getMonth(), 1 );
			}

			var firstMonth = new Date( start.getFullYear(), start.getMonth(), 1 );
			var lastMonth = new Date( end.getFullYear(), end.getMonth(), 1 );

			shown = shown < firstMonth ? firstMonth : ( shown > lastMonth ? lastMonth : shown );
			prev.disabled = shown <= firstMonth;
			next.disabled = shown >= lastMonth;
			prev.hidden = next.hidden = firstMonth.getTime() === lastMonth.getTime();
			title.textContent = MONTHS[ shown.getMonth() ] + ' ' + shown.getFullYear();

			grid.innerHTML = '';

			WEEKDAYS.forEach( function ( name ) {
				var cell = document.createElement( 'span' );
				cell.className = 'dak-cal-wd';
				cell.setAttribute( 'aria-hidden', 'true' );
				cell.textContent = name;
				grid.appendChild( cell );
			} );

			for ( var i = 0; i < weekday( shown ); i++ ) {
				var pad = document.createElement( 'span' );
				pad.className = 'dak-cal-pad';
				grid.appendChild( pad );
			}

			var closedInWindow = [];
			var day = new Date( shown );

			while ( day.getMonth() === shown.getMonth() ) {
				var value = iso( day );
				var inWindow = value >= iso( start ) && value <= iso( end );
				var open = inWindow && bookable[ value ];
				var holiday = holidays[ value ];
				var button = document.createElement( 'button' );
				var state;

				button.type = 'button';
				button.className = 'dak-cal-day';
				button.textContent = String( day.getDate() );
				button.setAttribute( 'data-date', value );

				if ( value === iso( start ) ) {
					button.classList.add( 'is-today' );
				}

				if ( open ) {
					state = value === pick ? ( labels.selected || 'selected' ) : ( labels.available || 'available' );
					button.classList.toggle( 'is-selected', value === pick );
					button.setAttribute( 'aria-pressed', value === pick ? 'true' : 'false' );
				} else {
					button.disabled = true;

					if ( ! inWindow ) {
						button.classList.add( 'is-outside' );
						state = value < iso( start ) ? ( labels.past || 'in the past' ) : ( labels.tooFar || 'too far ahead to book' );
					} else if ( holiday ) {
						button.classList.add( 'is-holiday' );
						state = ( labels.holiday || 'holiday' ) + ': ' + holiday;
						button.title = holiday;
						closedInWindow.push( longLabel( day ) + ' (' + holiday + ')' );
					} else {
						button.classList.add( 'is-closed' );
						state = labels.closed || 'closed or fully booked';
						button.title = labels.closedShort || 'Not available';
					}
				}

				button.setAttribute( 'aria-label', longLabel( day ) + ' — ' + state );
				grid.appendChild( button );
				day.setDate( day.getDate() + 1 );
			}

			note.textContent = closedInWindow.length ? ( labels.holidaysNote || 'Closed for holidays:' ) + ' ' + closedInWindow.join( ', ' ) : '';
			note.hidden = ! closedInWindow.length;
		}

		grid.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.dak-cal-day' );
			var radio = button && ! button.disabled ? radioFor( button.getAttribute( 'data-date' ) ) : null;

			if ( ! radio || radio.checked ) {
				return;
			}

			radio.checked = true;
			radio.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			render();

			var again = grid.querySelector( '[data-date="' + radio.value + '"]' );

			if ( again ) {
				again.focus();
			}
		} );

		// Arrow keys move between open days.
		grid.addEventListener( 'keydown', function ( event ) {
			var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[ event.key ];
			var from = event.target.closest( '.dak-cal-day' );

			if ( ! step || ! from ) {
				return;
			}

			var open = Array.prototype.slice.call( grid.querySelectorAll( '.dak-cal-day:not([disabled])' ) );
			var all = Array.prototype.slice.call( grid.querySelectorAll( '.dak-cal-day' ) );
			var index = all.indexOf( from ) + step;

			while ( index >= 0 && index < all.length && all[ index ].disabled ) {
				index += step > 0 ? 1 : -1;
			}

			if ( all[ index ] && -1 !== open.indexOf( all[ index ] ) ) {
				event.preventDefault();
				all[ index ].focus();
			}
		} );

		prev.addEventListener( 'click', function () {
			shown = new Date( shown.getFullYear(), shown.getMonth() - 1, 1 );
			render();
		} );

		next.addEventListener( 'click', function () {
			shown = new Date( shown.getFullYear(), shown.getMonth() + 1, 1 );
			render();
		} );

		// The page redraws the radios (another lab / method): follow it,
		// showing the month of the newly chosen day.
		new MutationObserver( function () {
			shown = null;
			render();
		} ).observe( box, { childList: true } );

		box.addEventListener( 'change', render );

		render();
	}

	function scan( root ) {
		if ( root.matches && root.matches( SELECTOR ) ) {
			attach( root );
		}

		if ( root.querySelectorAll ) {
			Array.prototype.forEach.call( root.querySelectorAll( SELECTOR ), attach );
		}
	}

	function init() {
		scan( document );

		new MutationObserver( function ( records ) {
			records.forEach( function ( record ) {
				Array.prototype.forEach.call( record.addedNodes, function ( node ) {
					if ( 1 === node.nodeType ) {
						scan( node );
					}
				} );
			} );
		} ).observe( document.body, { childList: true, subtree: true } );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
