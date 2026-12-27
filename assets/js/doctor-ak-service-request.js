/**
 * Doctor AK Portal — [service_profile_view]'s "Request This Service" form,
 * shown instead of the doctor-picker/booking flow when a service has
 * requires_doctor = 0 (see Service_Profile_View, service-profile-view.php).
 * Submits to Service_Request_Handler::handle_submit()
 * (doctor_ak_service_request_submit) — no date/time slot is ever picked,
 * since there's no doctor schedule to pick one from; this just captures who
 * to contact and about what.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.getElementById( 'dak-service-request-form' );

		if ( ! form || ! window.dakServiceProfile ) {
			return;
		}

		var submitButton = document.getElementById( 'dak-service-request-submit' );
		var syncVisit = wireVisitChoice();

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			clearErrors();

			if ( submitButton ) {
				submitButton.disabled = true;
			}

			var formData = new FormData( form );
			formData.append( 'action', 'doctor_ak_service_request_submit' );
			formData.append( 'nonce', window.dakServiceProfile.nonce );

			fetch( window.dakServiceProfile.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
				.then( function ( response ) { return response.json(); } )
				.then( function ( result ) {
					if ( submitButton ) {
						submitButton.disabled = false;
					}

					if ( result.success ) {
						form.reset();
						syncVisit();
						form.hidden = true;
						showSuccess( ( result.data && result.data.message ) || 'Your request has been received.' );
						return;
					}

					if ( result.data && result.data.errors ) {
						Object.keys( result.data.errors ).forEach( function ( field ) {
							showFieldError( field, result.data.errors[ field ] );
						} );
						return;
					}

					showGeneralError( ( result.data && result.data.message ) || 'Something went wrong. Please try again.' );
				} )
				.catch( function () {
					if ( submitButton ) {
						submitButton.disabled = false;
					}

					showGeneralError( 'Something went wrong. Please try again.' );
				} );
		} );

		/**
		 * "At the clinic / At my home" (Nursing services a nurse can do at
		 * home): marks the chosen row and shows the address fields for home.
		 *
		 * @return {Function} Re-syncs after the form changes (e.g. reset).
		 */
		function wireVisitChoice() {
			var group = form.querySelector( '[data-visit-choice]' );
			var address = form.querySelector( '[data-home-address]' );

			function sync() {
				if ( ! group ) {
					return;
				}

				var isHome = false;

				group.querySelectorAll( 'input[name="visit_type"]' ).forEach( function ( input ) {
					var row = input.closest( '.dak-profile-radio-row' );

					if ( row ) {
						row.classList.toggle( 'is-selected', input.checked );
					}

					if ( input.checked && 'home' === input.value ) {
						isHome = true;
					}
				} );

				if ( address ) {
					address.classList.toggle( 'dak-hidden', ! isHome );
				}
			}

			if ( group ) {
				group.addEventListener( 'change', sync );
				sync();
			}

			return sync;
		}

		function clearErrors() {
			form.querySelectorAll( '.dak-field-error' ).forEach( function ( el ) {
				el.textContent = '';
			} );

			hide( 'dak-service-request-general-error' );
		}

		function showFieldError( field, message ) {
			var el = form.querySelector( '.dak-field-error[data-field="' + field + '"]' );

			if ( el ) {
				el.textContent = message;
				return;
			}

			showGeneralError( message );
		}

		function showGeneralError( message ) {
			show( 'dak-service-request-general-error', message );
		}

		function showSuccess( message ) {
			show( 'dak-service-request-success', message );
		}

		function show( id, message ) {
			var el = document.getElementById( id );

			if ( el ) {
				el.textContent = message;
				el.classList.remove( 'dak-hidden' );
			}
		}

		function hide( id ) {
			var el = document.getElementById( id );

			if ( el ) {
				el.classList.add( 'dak-hidden' );
			}
		}
	} );
} )();
