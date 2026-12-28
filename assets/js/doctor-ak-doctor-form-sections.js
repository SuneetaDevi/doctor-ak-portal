/**
 * Doctor AK Portal — collapsible sections on the admin Add/Edit Doctor form.
 *
 * admin-user-form-screen.php renders each doctor step ("Account & Photo",
 * "Doctor Details", "Clinics & Weekly Hours", "Services") as
 * `.dak-onboarding-step[data-dak-step]` with a heading button
 * `[data-dak-step-toggle]` and a body. This script:
 * - opens/closes a step from its button (aria-expanded + hidden body);
 * - fills each heading's `[data-dak-step-summary]` with a short live summary
 *   ("2 clinics · 12 sessions a week"), so a closed step still says what's in it;
 * - wires "Expand all" / "Collapse all" (`[data-dak-sections-all]`);
 * - remembers which steps are open in this browser (editing only — a new
 *   doctor starts with every step open);
 * - opens a closed step, marks its heading, and scrolls to the first message
 *   when the save request comes back with field errors inside it.
 *
 * Closing a step only hides it: its inputs stay in the form and are saved.
 * Without JS every step stays open.
 */
( function () {
	'use strict';

	var STORE_KEY = 'dakDoctorFormSections';

	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.getElementById( 'dak-admin-user-form' );
		var steps = form ? Array.prototype.slice.call( form.querySelectorAll( '[data-dak-step]' ) ) : [];

		if ( ! steps.length ) {
			return;
		}

		var idInput = document.getElementById( 'dak-admin-user-id' );
		var editing = idInput && parseInt( idInput.value, 10 ) > 0;
		var bar = form.querySelector( '[data-dak-sections-bar]' );
		var stored = editing ? readStore() : null;

		form.classList.add( 'dak-has-sections' );

		if ( bar ) {
			bar.hidden = false;
		}

		steps.forEach( function ( step, index ) {
			var key = step.getAttribute( 'data-dak-step' );
			var open = true;

			if ( editing ) {
				open = stored && Object.prototype.hasOwnProperty.call( stored, key ) ? !! stored[ key ] : 0 === index;
			}

			setOpen( step, open, false );

			step.querySelector( '[data-dak-step-toggle]' ).addEventListener( 'click', function () {
				setOpen( step, ! isOpen( step ), true );
			} );
		} );

		if ( bar ) {
			bar.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-dak-sections-all]' );

				if ( ! button ) {
					return;
				}

				var open = 'open' === button.getAttribute( 'data-dak-sections-all' );

				steps.forEach( function ( step ) {
					setOpen( step, open, true );
				} );
			} );
		}

		function isOpen( step ) {
			return ! step.classList.contains( 'is-collapsed' );
		}

		function setOpen( step, open, remember ) {
			var toggle = step.querySelector( '[data-dak-step-toggle]' );
			var body = step.querySelector( '.dak-onboarding-step-body' );

			step.classList.toggle( 'is-collapsed', ! open );
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );

			if ( body ) {
				body.hidden = ! open;
			}

			if ( remember && editing ) {
				var state = readStore() || {};
				state[ step.getAttribute( 'data-dak-step' ) ] = open;
				writeStore( state );
			}
		}

		/* ------------------------------------------------------------------
		 * Summaries
		 * ---------------------------------------------------------------- */

		function value( name ) {
			var field = form.querySelector( '[name="' + name + '"]' );

			return field ? String( field.value || '' ).trim() : '';
		}

		function selectedLabels( id ) {
			var select = document.getElementById( id );

			if ( ! select ) {
				return [];
			}

			return Array.prototype.filter.call( select.options, function ( option ) {
				return option.selected && '' !== option.value;
			} ).map( function ( option ) {
				return option.textContent.trim();
			} );
		}

		function plural( n, one, many ) {
			return n + ' ' + ( 1 === n ? one : many );
		}

		var summaries = {
			account: function () {
				var name = [ value( 'first_name' ), value( 'last_name' ) ].join( ' ' ).trim();
				var parts = [ name, value( 'email' ) ].filter( Boolean );

				if ( value( 'password' ) ) {
					parts.push( 'new password' );
				}

				return parts.join( ' · ' );
			},
			details: function () {
				var specs = selectedLabels( 'dak-admin-user-specializations' );
				var city = selectedLabels( 'dak-admin-user-city' );
				var parts = [ value( 'qualification' ) ];

				if ( specs.length ) {
					parts.push( specs[ 0 ] + ( specs.length > 1 ? ' +' + ( specs.length - 1 ) : '' ) );
				}

				if ( city.length ) {
					parts.push( city[ 0 ] );
				}

				return parts.filter( Boolean ).join( ' · ' );
			},
			hours: function () {
				var clinics = selectedLabels( 'dak-admin-user-clinic-locations' ).length;
				var groups = document.getElementById( 'dak-admin-user-sessions-groups' );
				var video = document.getElementById( 'dak-admin-user-video-sessions-group' );
				var sessions = groups ? groups.querySelectorAll( '.dak-availability-toggle:checked' ).length : 0;
				var videoSessions = video ? video.querySelectorAll( '.dak-availability-toggle:checked' ).length : 0;
				var parts = [ clinics ? plural( clinics, 'clinic', 'clinics' ) : 'No clinics yet' ];

				if ( clinics ) {
					parts.push( plural( sessions, 'session', 'sessions' ) + ' a week' );
				}

				if ( videoSessions ) {
					parts.push( 'video: ' + plural( videoSessions, 'session', 'sessions' ) );
				}

				return parts.join( ' · ' );
			},
			services: function () {
				var rows = form.querySelectorAll( '[data-services-rows] [data-services-row]' );
				var videoRow = form.querySelector( '[data-services-video-row]' );
				var noCharge = 0;

				rows.forEach( function ( row ) {
					var charge = row.querySelector( 'input[name="service_charge[]"]' );

					if ( charge && '' === charge.value.trim() ) {
						noCharge += 1;
					}
				} );

				var parts = [ plural( rows.length, 'service', 'services' ) ];

				if ( videoRow && ! videoRow.classList.contains( 'dak-hidden' ) ) {
					parts.push( 'video consultation' );
				}

				if ( noCharge ) {
					parts.push( plural( noCharge, 'without a charge', 'without a charge' ) );
				}

				return parts.join( ' · ' );
			},
		};

		var pending = false;

		function updateSummaries() {
			pending = false;

			steps.forEach( function ( step ) {
				var fn = summaries[ step.getAttribute( 'data-dak-step' ) ];
				var target = step.querySelector( '[data-dak-step-summary]' );

				if ( fn && target ) {
					target.textContent = fn();
				}
			} );
		}

		function scheduleSummaries() {
			if ( ! pending ) {
				pending = true;
				window.requestAnimationFrame( updateSummaries );
			}
		}

		form.addEventListener( 'input', scheduleSummaries );
		form.addEventListener( 'change', scheduleSummaries );
		form.addEventListener( 'click', scheduleSummaries );
		form.addEventListener( 'dak-hours-changed', scheduleSummaries );

		/* ------------------------------------------------------------------
		 * Errors from the save request
		 * ---------------------------------------------------------------- */

		var scrollTimer = null;

		function onErrorsChanged() {
			var first = null;

			steps.forEach( function ( step ) {
				var visible = Array.prototype.filter.call( step.querySelectorAll( '.dak-field-error' ), function ( el ) {
					return el.classList.contains( 'is-visible' ) && '' !== el.textContent.trim();
				} );

				step.classList.toggle( 'has-error', visible.length > 0 );

				if ( visible.length ) {
					if ( ! isOpen( step ) ) {
						setOpen( step, true, false );
					}

					// A folded hours card or clinic list holding the message.
					visible.forEach( function ( el ) {
						var card = el.closest( '.dak-hours-card.is-collapsed' );

						if ( card ) {
							card.querySelector( '.dak-hours-card-toggle' ).click();
						}
					} );

					first = first || visible[ 0 ];
				}
			} );

			if ( first ) {
				clearTimeout( scrollTimer );
				scrollTimer = setTimeout( function () {
					first.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				}, 50 );
			}
		}

		new MutationObserver( function ( mutations ) {
			var relevant = mutations.some( function ( m ) {
				return m.target.classList && m.target.classList.contains( 'dak-field-error' );
			} );

			if ( relevant ) {
				onErrorsChanged();
			}
		} ).observe( form, { attributes: true, attributeFilter: [ 'class' ], subtree: true } );

		// The rows/cards are built by other scripts on this same event; give
		// them a moment before the first summary.
		setTimeout( updateSummaries, 0 );
	} );

	function readStore() {
		try {
			return JSON.parse( window.localStorage.getItem( STORE_KEY ) || 'null' );
		} catch ( e ) {
			return null;
		}
	}

	function writeStore( state ) {
		try {
			window.localStorage.setItem( STORE_KEY, JSON.stringify( state ) );
		} catch ( e ) {}
	}
} )();
