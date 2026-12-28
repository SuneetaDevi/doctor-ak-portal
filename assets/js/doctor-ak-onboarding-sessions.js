/**
 * Doctor AK Portal — Add/Edit Doctor form's "Weekly Hours" onboarding step.
 *
 * Builds one hours card per clinic picked in the Clinics multi-select
 * (#dak-admin-user-clinic-locations), plus one "Video consultation" card.
 * Each card is a compact week table: one row per day, one cell per session
 * (Morning / Afternoon / Evening). An empty cell is a single "+ Add" button;
 * a filled one shows its start – end time, slot length and a remove (×)
 * button. Helpers keep the common cases to one or two clicks:
 * - Quick fill: one session's hours applied to Mon–Fri or every day.
 * - "Copy to all days" on a day row.
 * - "Copy hours from…" another clinic's card.
 * - "Clear all".
 * Cards collapse to a one-line summary ("Mon–Fri · 7 sessions").
 *
 * Saving is unchanged: every cell still holds the same real inputs with
 * the same names the form always posted —
 * `clinic_sessions[<clinic_location_id>][day][period][enabled|start|end|slot_duration_minutes]`
 * (or `video_sessions[day][period][…]`), a hidden `[enabled]` ('') before
 * the `[enabled]` checkbox ('1'), and the time/slot inputs disabled while
 * the session is off, so they aren't posted. Each card also carries its
 * hidden `clinic_row_id[<clinic_location_id>]` / `video_clinic_row_id`
 * ('0' for a not-yet-created row). The form's own `new FormData(form)`
 * submit (see doctor-ak-admin-dashboard.js) picks them up as before, and
 * Admin_User_Handler::handle_save_user() reads them as before.
 *
 * The clinic multi-select is itself progressively enhanced by
 * initMultiSelect() (see doctor-ak-registration.js), which dispatches a
 * plain 'change' event on the underlying <select> whenever a chip is
 * added/removed — that's what adds/removes cards below. When editing, each
 * card is pre-filled from #dak-admin-user-sessions-groups's `data-existing`
 * JSON (clinic_location_id => { id, sessions }) and the video card from
 * #dak-admin-user-video-sessions-group's.
 */
( function () {
	'use strict';

	var DEFAULT_TIMES = {
		morning: [ '09:00', '13:00' ],
		afternoon: [ '14:00', '17:00' ],
		evening: [ '18:00', '21:00' ],
	};
	var DEFAULT_SLOT = '20';
	var WEEKDAYS = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday' ];
	var uid = 0;

	document.addEventListener( 'DOMContentLoaded', function () {
		var select = document.getElementById( 'dak-admin-user-clinic-locations' );
		var groupsContainer = document.getElementById( 'dak-admin-user-sessions-groups' );
		var emptyHint = document.getElementById( 'dak-admin-user-sessions-empty' );
		var videoGroupContainer = document.getElementById( 'dak-admin-user-video-sessions-group' );

		if ( ! select || ! groupsContainer || ! window.dakAdminUsers ) {
			return;
		}

		var sessionDays = window.dakAdminUsers.sessionDays || {};
		var sessionPeriods = window.dakAdminUsers.sessionPeriods || {};
		var dayKeys = Object.keys( sessionDays );
		var periodKeys = Object.keys( sessionPeriods );

		if ( ! dayKeys.length || ! periodKeys.length ) {
			return;
		}

		var existingByClinicId = parseJson( groupsContainer.getAttribute( 'data-existing' ), {} ) || {};

		/* ------------------------------------------------------------------
		 * Cards
		 * ---------------------------------------------------------------- */

		function refresh() {
			var selectedOptions = Array.prototype.filter.call( select.options, function ( option ) {
				return option.selected;
			} );
			var selectedIds = selectedOptions.map( function ( option ) {
				return option.value;
			} );

			// Drop cards for clinics no longer selected.
			Array.prototype.slice.call( groupsContainer.children ).forEach( function ( card ) {
				if ( -1 === selectedIds.indexOf( card.getAttribute( 'data-clinic-location-id' ) ) ) {
					card.remove();
				}
			} );

			// Add a card for any newly selected clinic — existing cards
			// (and whatever hours are already filled in) are left untouched.
			selectedOptions.forEach( function ( option ) {
				if ( ! groupsContainer.querySelector( '[data-clinic-location-id="' + cssEscape( option.value ) + '"]' ) ) {
					var existing = existingByClinicId[ option.value ] || null;
					var card = buildCard( {
						title: option.textContent,
						namePrefix: 'clinic_sessions[' + option.value + ']',
						rowIdName: 'clinic_row_id[' + option.value + ']',
						rowId: existing ? existing.id : 0,
						sessions: existing ? existing.sessions : null,
					} );

					card.setAttribute( 'data-clinic-location-id', option.value );
					groupsContainer.appendChild( card );
				}
			} );

			if ( emptyHint ) {
				emptyHint.classList.toggle( 'dak-hidden', selectedOptions.length > 0 );
			}

			syncCopySources();
		}

		function allCards() {
			return Array.prototype.slice.call( document.querySelectorAll( '[data-hours-card]' ) );
		}

		/**
		 * One card: header (toggle + summary), tools, and the week table.
		 *
		 * @param {Object} opts { title, namePrefix, rowIdName, rowId, sessions }
		 * @return {HTMLElement}
		 */
		function buildCard( opts ) {
			var bodyId = 'dak-hours-card-' + ( ++uid );
			var card = el( 'div', 'dak-onboarding-clinic-sessions dak-hours-card' );
			card.setAttribute( 'data-hours-card', '' );
			card.setAttribute( 'data-title', opts.title );

			var rowIdInput = document.createElement( 'input' );
			rowIdInput.type = 'hidden';
			rowIdInput.name = opts.rowIdName;
			rowIdInput.value = opts.rowId || 0;
			card.appendChild( rowIdInput );

			var toggle = el( 'button', 'dak-hours-card-toggle' );
			toggle.type = 'button';
			toggle.setAttribute( 'aria-expanded', 'true' );
			toggle.setAttribute( 'aria-controls', bodyId );
			toggle.appendChild( el( 'span', 'dak-hours-card-title', opts.title ) );

			var summary = el( 'span', 'dak-hours-card-summary' );
			summary.setAttribute( 'data-hours-summary', '' );
			toggle.appendChild( summary );
			toggle.appendChild( chevron() );
			card.appendChild( toggle );

			var body = el( 'div', 'dak-hours-card-body' );
			body.id = bodyId;
			body.appendChild( buildTools( card ) );
			body.appendChild( buildGrid( opts.namePrefix, opts.sessions ) );
			card.appendChild( body );

			toggle.addEventListener( 'click', function () {
				setCardOpen( card, 'true' !== toggle.getAttribute( 'aria-expanded' ) );
			} );

			card.addEventListener( 'change', function () {
				updateSummary( card );
			} );
			card.addEventListener( 'input', function () {
				updateSummary( card );
			} );

			updateSummary( card );

			// A clinic that already has hours starts folded when there are
			// several cards, so the step opens as a short list of summaries.
			if ( opts.sessions && countSessions( card ) > 0 && existingCount() > 2 ) {
				setCardOpen( card, false );
			}

			return card;
		}

		function existingCount() {
			var n = Object.keys( existingByClinicId ).length;

			return videoGroupContainer ? n + 1 : n;
		}

		function setCardOpen( card, open ) {
			var toggle = card.querySelector( '.dak-hours-card-toggle' );
			var body = card.querySelector( '.dak-hours-card-body' );

			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			body.hidden = ! open;
			card.classList.toggle( 'is-collapsed', ! open );
		}

		/* ------------------------------------------------------------------
		 * Tools: quick fill, copy from, clear
		 * ---------------------------------------------------------------- */

		function buildTools( card ) {
			var tools = el( 'div', 'dak-hours-tools' );

			var fill = el( 'div', 'dak-hours-fill' );
			fill.appendChild( el( 'span', 'dak-hours-tools-label', 'Quick fill' ) );

			var periodSelect = document.createElement( 'select' );
			periodSelect.setAttribute( 'aria-label', 'Session to fill' );
			periodKeys.forEach( function ( p ) {
				var option = document.createElement( 'option' );
				option.value = p;
				option.textContent = sessionPeriods[ p ];
				periodSelect.appendChild( option );
			} );

			var start = timeInput( 'Quick fill start time' );
			var end = timeInput( 'Quick fill end time' );
			var slot = document.createElement( 'input' );
			slot.type = 'number';
			slot.min = '5';
			slot.max = '240';
			slot.value = DEFAULT_SLOT;
			slot.className = 'dak-hours-slot-input';
			slot.setAttribute( 'aria-label', 'Quick fill slot length in minutes' );

			var setDefaults = function () {
				var times = DEFAULT_TIMES[ periodSelect.value ] || [ '', '' ];
				start.value = times[ 0 ];
				end.value = times[ 1 ];
			};

			setDefaults();
			periodSelect.addEventListener( 'change', setDefaults );

			fill.appendChild( periodSelect );
			fill.appendChild( start );
			fill.appendChild( el( 'span', 'dak-hours-sep', 'to' ) );
			fill.appendChild( end );

			var slotWrap = el( 'span', 'dak-hours-slot' );
			slotWrap.appendChild( slot );
			slotWrap.appendChild( el( 'span', 'dak-hours-slot-unit', 'min slots' ) );
			fill.appendChild( slotWrap );

			var weekdays = WEEKDAYS.filter( function ( d ) {
				return -1 !== dayKeys.indexOf( d );
			} );

			var apply = function ( days ) {
				if ( ! start.value || ! end.value || ! slot.value ) {
					window.alert( 'Fill in the start time, end time and slot length first.' );
					return;
				}

				if ( end.value <= start.value ) {
					window.alert( 'The end time needs to be after the start time.' );
					return;
				}

				days.forEach( function ( day ) {
					setCell( cellOf( card, day, periodSelect.value ), true, start.value, end.value, slot.value );
				} );

				updateSummary( card );
				flash( card, days.length === dayKeys.length ? 'Applied to every day.' : 'Applied to Mon–Fri.' );
			};

			var fillButtons = el( 'span', 'dak-hours-fill-actions' );

			if ( weekdays.length ) {
				fillButtons.appendChild( smallButton( 'Mon–Fri', function () {
					apply( weekdays );
				} ) );
			}

			fillButtons.appendChild( smallButton( 'Every day', function () {
				apply( dayKeys );
			} ) );

			fill.appendChild( fillButtons );
			tools.appendChild( fill );

			var more = el( 'div', 'dak-hours-more' );

			var copySelect = document.createElement( 'select' );
			copySelect.className = 'dak-hours-copy-from';
			copySelect.setAttribute( 'data-hours-copy-from', '' );
			copySelect.setAttribute( 'aria-label', 'Copy hours from another clinic' );
			copySelect.addEventListener( 'change', function () {
				var source = allCards()[ parseInt( copySelect.value, 10 ) ];
				copySelect.value = '';

				if ( ! source || source === card ) {
					return;
				}

				if ( countSessions( card ) && ! window.confirm( 'Replace the hours on this card with the ones from “' + source.getAttribute( 'data-title' ) + '”?' ) ) {
					return;
				}

				dayKeys.forEach( function ( day ) {
					periodKeys.forEach( function ( period ) {
						copyCell( cellOf( source, day, period ), cellOf( card, day, period ) );
					} );
				} );

				updateSummary( card );
				flash( card, 'Hours copied.' );
			} );
			more.appendChild( copySelect );

			more.appendChild( smallButton( 'Clear all', function () {
				if ( ! countSessions( card ) || ! window.confirm( 'Remove every session on this card?' ) ) {
					return;
				}

				card.querySelectorAll( '.dak-hours-cell' ).forEach( function ( cell ) {
					setCell( cell, false );
				} );
				updateSummary( card );
			}, 'dak-hours-clear' ) );

			var status = el( 'span', 'dak-hours-status' );
			status.setAttribute( 'role', 'status' );
			status.setAttribute( 'aria-live', 'polite' );
			more.appendChild( status );

			tools.appendChild( more );

			return tools;
		}

		/** Refills every card's "Copy hours from…" list with the other cards. */
		function syncCopySources() {
			var cards = allCards();

			cards.forEach( function ( card ) {
				var copySelect = card.querySelector( '[data-hours-copy-from]' );

				if ( ! copySelect ) {
					return;
				}

				copySelect.innerHTML = '';

				var first = document.createElement( 'option' );
				first.value = '';
				first.textContent = 'Copy hours from…';
				copySelect.appendChild( first );

				cards.forEach( function ( other, index ) {
					if ( other === card ) {
						return;
					}

					var option = document.createElement( 'option' );
					option.value = String( index );
					option.textContent = other.getAttribute( 'data-title' );
					copySelect.appendChild( option );
				} );

				copySelect.hidden = cards.length < 2;
			} );
		}

		/* ------------------------------------------------------------------
		 * The week table
		 * ---------------------------------------------------------------- */

		function buildGrid( namePrefix, existingSessions ) {
			var grid = el( 'div', 'dak-hours-grid' );
			grid.setAttribute( 'role', 'table' );

			var head = el( 'div', 'dak-hours-row dak-hours-head' );
			head.setAttribute( 'role', 'row' );
			head.appendChild( headCell( 'Day' ) );
			periodKeys.forEach( function ( p ) {
				head.appendChild( headCell( sessionPeriods[ p ] ) );
			} );
			head.appendChild( headCell( '' ) );
			grid.appendChild( head );

			dayKeys.forEach( function ( day ) {
				var row = el( 'div', 'dak-hours-row dak-hours-day' );
				row.setAttribute( 'role', 'row' );
				row.setAttribute( 'data-day', day );

				var name = el( 'span', 'dak-hours-day-name', sessionDays[ day ] );
				name.setAttribute( 'role', 'rowheader' );
				row.appendChild( name );

				var existingDay = existingSessions && existingSessions[ day ] ? existingSessions[ day ] : null;

				periodKeys.forEach( function ( period ) {
					row.appendChild( buildCell( namePrefix, day, period, existingDay && existingDay[ period ] ? existingDay[ period ] : null ) );
				} );

				var actions = el( 'span', 'dak-hours-day-actions' );
				actions.setAttribute( 'role', 'cell' );

				var copyButton = el( 'button', 'dak-hours-copy-day' );
				copyButton.type = 'button';
				copyButton.innerHTML = '<svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="7" width="10" height="10" rx="2"/><path d="M13 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/></svg>';
				copyButton.appendChild( el( 'span', '', 'Copy to all days' ) );
				copyButton.setAttribute( 'aria-label', 'Copy ' + sessionDays[ day ] + '’s hours to every day' );
				copyButton.title = 'Copy ' + sessionDays[ day ] + '’s hours to every day';
				copyButton.addEventListener( 'click', function () {
					var card = row.closest( '[data-hours-card]' );

					dayKeys.forEach( function ( other ) {
						if ( other === day ) {
							return;
						}

						periodKeys.forEach( function ( period ) {
							copyCell( cellOf( card, day, period ), cellOf( card, other, period ) );
						} );
					} );

					updateSummary( card );
					flash( card, sessionDays[ day ] + '’s hours copied to every day.' );
				} );

				actions.appendChild( copyButton );
				row.appendChild( actions );

				grid.appendChild( row );
			} );

			return grid;
		}

		function headCell( text ) {
			var cell = el( 'span', 'dak-hours-head-cell', text );
			cell.setAttribute( 'role', 'columnheader' );

			return cell;
		}

		/**
		 * One day × session cell. Same inputs, names and order as before.
		 */
		function buildCell( fieldNamePrefix, day, period, existingPeriod ) {
			var namePrefix = fieldNamePrefix + '[' + day + '][' + period + ']';
			var what = sessionDays[ day ] + ' ' + sessionPeriods[ period ];

			var cell = el( 'div', 'dak-availability-row dak-hours-cell' );
			cell.setAttribute( 'data-period', period );
			cell.setAttribute( 'role', 'cell' );

			// Shares the checkbox's name and comes first: an unchecked
			// checkbox posts nothing, so [enabled] is always present
			// ('' when off; the checkbox's '1' wins when on).
			var enabledHidden = document.createElement( 'input' );
			enabledHidden.type = 'hidden';
			enabledHidden.name = namePrefix + '[enabled]';
			enabledHidden.value = '';

			var add = el( 'label', 'dak-hours-add' );

			var toggle = document.createElement( 'input' );
			toggle.type = 'checkbox';
			toggle.className = 'dak-availability-toggle';
			toggle.name = namePrefix + '[enabled]';
			toggle.value = '1';

			add.appendChild( toggle );
			add.appendChild( el( 'span', 'dak-hours-add-text', '+ Add' ) );
			add.appendChild( el( 'span', 'dak-visually-hidden', what + ' session' ) );

			var times = el( 'div', 'dak-hours-times' );

			var start = timeInput( what + ' start time' );
			start.className = 'dak-availability-start';
			start.name = namePrefix + '[start]';
			start.disabled = true;

			var end = timeInput( what + ' end time' );
			end.className = 'dak-availability-end';
			end.name = namePrefix + '[end]';
			end.disabled = true;

			var duration = document.createElement( 'input' );
			duration.type = 'number';
			duration.className = 'dak-clinic-slot-duration';
			duration.name = namePrefix + '[slot_duration_minutes]';
			duration.min = '5';
			duration.max = '240';
			duration.placeholder = '20';
			duration.setAttribute( 'aria-label', what + ' slot length in minutes' );
			duration.disabled = true;

			var range = el( 'span', 'dak-hours-range' );
			range.appendChild( start );
			range.appendChild( el( 'span', 'dak-availability-sep', '–' ) );
			range.appendChild( end );

			var slotWrap = el( 'span', 'dak-hours-slot' );
			slotWrap.appendChild( duration );
			slotWrap.appendChild( el( 'span', 'dak-hours-slot-unit', 'min' ) );

			var remove = el( 'button', 'dak-hours-remove', '×' );
			remove.type = 'button';
			remove.setAttribute( 'aria-label', 'Remove ' + what + ' session' );
			remove.title = 'Remove this session';

			times.appendChild( range );
			times.appendChild( slotWrap );
			times.appendChild( remove );

			cell.appendChild( enabledHidden );
			cell.appendChild( el( 'span', 'dak-hours-cell-label', sessionPeriods[ period ] ) );
			cell.appendChild( add );
			cell.appendChild( times );

			toggle.addEventListener( 'change', function () {
				if ( toggle.checked && ! start.value && ! end.value ) {
					var guess = guessTimes( cell.closest( '[data-hours-card]' ), period );
					start.value = guess[ 0 ];
					end.value = guess[ 1 ];
					duration.value = duration.value || guess[ 2 ];
				}

				paint( cell );

				if ( toggle.checked ) {
					start.focus();
				}
			} );

			remove.addEventListener( 'click', function () {
				var card = cell.closest( '[data-hours-card]' );
				setCell( cell, false );
				updateSummary( card );
				add.focus();
			} );

			if ( existingPeriod && existingPeriod.enabled ) {
				toggle.checked = true;
				start.value = existingPeriod.start || '';
				end.value = existingPeriod.end || '';
				duration.value = existingPeriod.slot_duration_minutes || '';
			}

			paint( cell );

			return cell;
		}

		/** Shows the "+ Add" or the time inputs, and (dis)ables them to match. */
		function paint( cell ) {
			var on = cell.querySelector( '.dak-availability-toggle' ).checked;

			cell.classList.toggle( 'is-on', on );
			cell.querySelectorAll( '.dak-availability-start, .dak-availability-end, .dak-clinic-slot-duration' ).forEach( function ( input ) {
				input.disabled = ! on;
			} );
		}

		function setCell( cell, on, start, end, slot ) {
			if ( ! cell ) {
				return;
			}

			cell.querySelector( '.dak-availability-toggle' ).checked = !! on;

			if ( on ) {
				cell.querySelector( '.dak-availability-start' ).value = start || '';
				cell.querySelector( '.dak-availability-end' ).value = end || '';
				cell.querySelector( '.dak-clinic-slot-duration' ).value = slot || '';
			}

			paint( cell );
		}

		function copyCell( from, to ) {
			if ( ! from || ! to ) {
				return;
			}

			var on = from.querySelector( '.dak-availability-toggle' ).checked;

			setCell(
				to,
				on,
				from.querySelector( '.dak-availability-start' ).value,
				from.querySelector( '.dak-availability-end' ).value,
				from.querySelector( '.dak-clinic-slot-duration' ).value
			);
		}

		function cellOf( card, day, period ) {
			return card ? card.querySelector( '[data-day="' + day + '"] [data-period="' + period + '"]' ) : null;
		}

		/** Hours for a new session: the same session on another day of this card, else a sensible default. */
		function guessTimes( card, period ) {
			var found = null;

			if ( card ) {
				card.querySelectorAll( '.dak-hours-cell.is-on[data-period="' + period + '"]' ).forEach( function ( cell ) {
					if ( ! found ) {
						var s = cell.querySelector( '.dak-availability-start' ).value;
						var e = cell.querySelector( '.dak-availability-end' ).value;

						if ( s && e ) {
							found = [ s, e, cell.querySelector( '.dak-clinic-slot-duration' ).value || DEFAULT_SLOT ];
						}
					}
				} );
			}

			if ( found ) {
				return found;
			}

			var times = DEFAULT_TIMES[ period ] || [ '', '' ];

			return [ times[ 0 ], times[ 1 ], DEFAULT_SLOT ];
		}

		/* ------------------------------------------------------------------
		 * Summary
		 * ---------------------------------------------------------------- */

		function countSessions( card ) {
			return card.querySelectorAll( '.dak-hours-cell .dak-availability-toggle:checked' ).length;
		}

		function updateSummary( card ) {
			var summary = card.querySelector( '[data-hours-summary]' );
			var openDays = dayKeys.filter( function ( day ) {
				return card.querySelector( '[data-day="' + day + '"] .dak-availability-toggle:checked' );
			} );
			var n = countSessions( card );

			card.querySelectorAll( '.dak-hours-day' ).forEach( function ( row ) {
				row.classList.toggle( 'is-open', !! row.querySelector( '.dak-availability-toggle:checked' ) );
			} );

			if ( summary ) {
				summary.textContent = n ? dayRanges( openDays ) + ' · ' + n + ( 1 === n ? ' session' : ' sessions' ) + ' a week' : 'No hours yet';
				summary.classList.toggle( 'is-empty', ! n );
			}

			card.dispatchEvent( new CustomEvent( 'dak-hours-changed', { bubbles: true } ) );
		}

		/** ['monday','tuesday','wednesday','friday'] → "Mon–Wed, Fri". */
		function dayRanges( days ) {
			var parts = [];
			var runStart = null;
			var prevIndex = -2;

			var short = function ( day ) {
				return ( sessionDays[ day ] || day ).slice( 0, 3 );
			};

			var close = function ( lastIndex ) {
				if ( null === runStart ) {
					return;
				}

				var first = dayKeys[ runStart ];
				var last = dayKeys[ lastIndex ];

				if ( runStart === lastIndex ) {
					parts.push( short( first ) );
				} else if ( lastIndex === runStart + 1 ) {
					parts.push( short( first ) + ', ' + short( last ) );
				} else {
					parts.push( short( first ) + '–' + short( last ) );
				}
			};

			days.forEach( function ( day ) {
				var index = dayKeys.indexOf( day );

				if ( index !== prevIndex + 1 ) {
					close( prevIndex );
					runStart = index;
				}

				prevIndex = index;
			} );

			close( prevIndex );

			return days.length === dayKeys.length ? 'Every day' : parts.join( ', ' );
		}

		function flash( card, message ) {
			var status = card.querySelector( '.dak-hours-status' );

			if ( ! status ) {
				return;
			}

			status.textContent = message;
			clearTimeout( status._t );
			status._t = setTimeout( function () {
				status.textContent = '';
			}, 2500 );
		}

		/* ------------------------------------------------------------------
		 * Small helpers
		 * ---------------------------------------------------------------- */

		function el( tag, className, text ) {
			var node = document.createElement( tag );

			if ( className ) {
				node.className = className;
			}

			if ( undefined !== text ) {
				node.textContent = text;
			}

			return node;
		}

		function timeInput( label ) {
			var input = document.createElement( 'input' );
			input.type = 'time';
			input.setAttribute( 'aria-label', label );

			return input;
		}

		function smallButton( label, onClick, extraClass ) {
			var button = el( 'button', 'dak-button dak-button-secondary dak-button-sm' + ( extraClass ? ' ' + extraClass : '' ), label );
			button.type = 'button';
			button.addEventListener( 'click', onClick );

			return button;
		}

		function chevron() {
			var span = el( 'span', 'dak-hours-card-chevron' );
			span.setAttribute( 'aria-hidden', 'true' );
			span.innerHTML = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7.5l5 5 5-5"/></svg>';

			return span;
		}

		function cssEscape( value ) {
			return window.CSS && window.CSS.escape ? window.CSS.escape( value ) : value;
		}

		function parseJson( text, fallback ) {
			try {
				return JSON.parse( text || '' );
			} catch ( e ) {
				return fallback;
			}
		}

		/* ------------------------------------------------------------------
		 * Start
		 * ---------------------------------------------------------------- */

		select.addEventListener( 'change', refresh );
		refresh();

		if ( videoGroupContainer ) {
			var existingVideoClinic = parseJson( videoGroupContainer.getAttribute( 'data-existing' ), null );

			videoGroupContainer.appendChild( buildCard( {
				title: 'Video consultation (online)',
				namePrefix: 'video_sessions',
				rowIdName: 'video_clinic_row_id',
				rowId: existingVideoClinic ? existingVideoClinic.id : 0,
				sessions: existingVideoClinic ? existingVideoClinic.sessions : null,
			} ) );

			syncCopySources();
		}
	} );
} )();
