/**
 * Doctor AK Portal — generic "live filter" wiring shared by every filter
 * form on the Admin/Doctor/Patient dashboards (Appointments, Doctors,
 * Patients, Receptionists). Any `<form data-live-filter="...">` auto-submits
 * over AJAX on every select/date change (no "Filter" click, no page reload)
 * and swaps the HTML inside `data-live-filter-target` for the response. A
 * `type="search"` field in the same form auto-submits too, debounced
 * 300ms after the user stops typing (same convention as the topbar search).
 * `<a data-live-filter-clear>` links (the "Clear"/"Reset filters" links)
 * work the same way, reading their own href's query string as the filters
 * to submit.
 *
 * Required attributes on the form (or clear link):
 * - data-live-filter        AJAX action name.
 * - data-live-filter-target CSS selector of the element whose innerHTML gets replaced.
 * - data-live-filter-nonce  Name of the localized window object holding { ajaxUrl, nonce }.
 */
( function () {
	'use strict';

	var SEARCH_DEBOUNCE_MS = 400;

	// Per results area: the newest request (older answers are ignored) and
	// its AbortController (a new search cancels the one still loading).
	var latest = {};

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( 'form[data-live-filter]' ).forEach( wireForm );
		wireClearLinks();
	} );

	function wireForm( form ) {
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			submitFilter( form );
		} );

		// form.elements (not querySelectorAll) so a control placed elsewhere
		// and attached with `form="…"` — e.g. a Sort select beside the
		// results — auto-submits too.
		var fields = Array.prototype.slice.call( form.elements );

		fields.filter( function ( field ) {
			return 'SELECT' === field.tagName || 'date' === field.type;
		} ).forEach( function ( field ) {
			field.addEventListener( 'change', function () {
				submitFilter( form );
			} );
		} );

		fields.filter( function ( field ) {
			return 'search' === field.type;
		} ).forEach( function ( field ) {
			var debounceTimer = null;

			var composing = false;

			// Typing with an input method (Urdu keyboards etc.): wait until a
			// word is finished, not after each keystroke inside it.
			field.addEventListener( 'compositionstart', function () {
				composing = true;
			} );
			field.addEventListener( 'compositionend', function () {
				composing = false;
				field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			} );

			field.addEventListener( 'input', function () {
				clearTimeout( debounceTimer );

				if ( composing ) {
					return;
				}

				debounceTimer = setTimeout( function () {
					// The list was redrawn meanwhile: this field is gone (its
					// replacement has its own timer).
					if ( form.isConnected ) {
						submitFilter( form );
					}
				}, SEARCH_DEBOUNCE_MS );
			} );

			// Enter searches now, without waiting.
			field.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) {
					clearTimeout( debounceTimer );
				}
			} );
		} );
	}

	function wireClearLinks() {
		document.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '[data-live-filter-clear]' );

			if ( ! link ) {
				return;
			}

			event.preventDefault();

			var url = new URL( link.href, window.location.href );
			var formData = new FormData();

			url.searchParams.forEach( function ( value, key ) {
				formData.append( key, value );
			} );

			runFilter(
				link.getAttribute( 'data-live-filter' ),
				link.getAttribute( 'data-live-filter-nonce' ),
				formData,
				link.getAttribute( 'data-live-filter-target' ),
				link.href
			);
		} );
	}

	function submitFilter( form ) {
		var formData = new FormData( form );
		var url = new URL( window.location.href );

		formData.forEach( function ( value, key ) {
			url.searchParams.set( key, value );
		} );

		runFilter(
			form.getAttribute( 'data-live-filter' ),
			form.getAttribute( 'data-live-filter-nonce' ),
			formData,
			form.getAttribute( 'data-live-filter-target' ),
			url.toString()
		);
	}

	function runFilter( action, nonceSource, formData, targetSelector, newUrl ) {
		var target = targetSelector ? document.querySelector( targetSelector ) : null;
		var nonceData = nonceSource ? window[ nonceSource ] : null;

		if ( ! target || ! nonceData || ! action ) {
			return;
		}

		formData.set( 'action', action );
		formData.set( 'nonce', nonceData.nonce );

		// Only the newest search for this list counts: cancel the one still
		// loading, and ignore any answer that isn't for the newest request
		// (a slow older answer must not overwrite newer results).
		var key = targetSelector;
		var mine = { id: ( latest[ key ] ? latest[ key ].id : 0 ) + 1, controller: null };

		if ( latest[ key ] && latest[ key ].controller ) {
			latest[ key ].controller.abort();
		}

		if ( 'function' === typeof window.AbortController ) {
			mine.controller = new window.AbortController();
		}

		latest[ key ] = mine;

		// What each search box held when this request was sent.
		var sent = {};

		formData.forEach( function ( value, name ) {
			sent[ name ] = value;
		} );

		target.classList.add( 'dak-is-loading' );

		fetch( nonceData.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin', signal: mine.controller ? mine.controller.signal : undefined } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( result ) {
				if ( latest[ key ] !== mine ) {
					return; // A newer search is on its way.
				}

				target.classList.remove( 'dak-is-loading' );

				if ( result.success && result.data && 'string' === typeof result.data.html ) {
					// The search box is redrawn with the list. Keep exactly what
					// the user has in it NOW — they may have typed more while
					// this was loading — with the cursor/selection where it is.
					var active = document.activeElement;
					var live = null;

					if ( active && target.contains( active ) && 'search' === active.type ) {
						live = {
							name: active.name,
							value: active.value,
							start: active.selectionStart,
							end: active.selectionEnd,
							direction: active.selectionDirection,
						};
					}

					target.innerHTML = result.data.html;
					target.querySelectorAll( 'form[data-live-filter]' ).forEach( wireForm );

					if ( live ) {
						var refocused = target.querySelector( 'input[type="search"][name="' + live.name + '"]' );

						if ( refocused ) {
							refocused.value = live.value;
							refocused.focus();

							try {
								refocused.setSelectionRange( live.start, live.end, live.direction || 'none' );
							} catch ( e ) {
								// Not every input type allows a selection.
							}

							// Typed more while loading: search again for the full text.
							if ( live.value !== ( undefined === sent[ live.name ] ? '' : String( sent[ live.name ] ) ) ) {
								refocused.dispatchEvent( new Event( 'input', { bubbles: true } ) );
							}
						}
					}

					// The swapped-in HTML has its own fresh doctor/patient
					// <select> nodes — enhance() only runs once at page load,
					// so these need re-enhancing explicitly.
					if ( window.DAKSearchableSelect ) {
						target.querySelectorAll( 'select.dak-select-searchable' ).forEach( window.DAKSearchableSelect.enhance );
					}

					if ( newUrl ) {
						window.history.replaceState( null, '', newUrl );
					}

					// Lets a feature script act on the fresh list (e.g. the
					// Reschedule dialog highlighting the row it just moved).
					document.dispatchEvent( new CustomEvent( 'dak:live-filter-updated', { detail: { target: target } } ) );
				}
			} )
			.catch( function () {
				// Cancelled for a newer search: that one clears the spinner.
				if ( latest[ key ] === mine ) {
					target.classList.remove( 'dak-is-loading' );
				}
			} );
	}
} )();
