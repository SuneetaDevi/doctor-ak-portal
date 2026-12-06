/**
 * Doctor AK Portal — the patient's "Lab tests" tab
 * (templates/dashboard/partials/patient-lab-tests.php).
 *
 * Booking form: the total follows the chosen lab and collection type; home
 * collection is only offered by labs that do it (with their fee); the
 * address box shows only for home collection; the days and time slots are
 * the chosen lab's for that way of giving the sample. "Book tests",
 * "Cancel booking" and "Send review" post to Patient_Lab_Handler and
 * reload the tab to show the new state.
 */
( function () {
	'use strict';

	var settings = window.dakPatientLabs || {};

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '.dak-labs' );

		if ( ! root ) {
			return;
		}

		Array.prototype.forEach.call( root.querySelectorAll( '[data-lab-book]' ), function ( form ) {
			wireBookingForm( form );
		} );

		Array.prototype.forEach.call( root.querySelectorAll( '[data-lab-review]' ), function ( form ) {
			wireReviewForm( form );
		} );

		root.addEventListener( 'click', function ( event ) {
			var cancel = event.target.closest( '[data-lab-cancel]' );

			if ( ! cancel || ! window.confirm( settings.confirmCancel || 'Cancel this booking?' ) ) {
				return;
			}

			cancel.disabled = true;

			send( 'doctor_ak_patient_lab_cancel', { order_id: cancel.getAttribute( 'data-lab-cancel' ) }, cancel.closest( '[data-lab-order]' ), function () {
				cancel.disabled = false;
			} );
		} );
	} );

	function money( amount ) {
		return 'PKR ' + Math.round( amount ).toLocaleString( 'en-US' );
	}

	function checked( form, name ) {
		return form.querySelector( 'input[name="' + name + '"]:checked' );
	}

	function pill( className, name, value, text, on ) {
		var label = document.createElement( 'label' );
		label.className = className;
		label.innerHTML = '<input type="radio"><span></span>';

		var input = label.querySelector( 'input' );
		input.name = name;
		input.value = value;
		input.checked = on;
		label.querySelector( 'span' ).textContent = text;

		return label;
	}

	function wireBookingForm( form ) {
		var homeInput = form.querySelector( 'input[name="collection"][value="home"]' );
		var labInput = form.querySelector( 'input[name="collection"][value="lab"]' );
		var address = form.querySelector( '[data-lab-address]' );
		var total = form.querySelector( '[data-lab-total]' );
		var daysBox = form.querySelector( '[data-lab-days]' );
		var slotsBox = form.querySelector( '[data-lab-slots-box]' );
		var noDays = form.querySelector( '[data-lab-nodays]' );
		var submitButton = form.querySelector( '[data-lab-submit]' );
		var slotsEl = form.querySelector( '[data-lab-slots]' );
		var slots = {};

		try {
			slots = slotsEl ? JSON.parse( slotsEl.textContent ) : {};
		} catch ( e ) {
			slots = {};
		}

		// The chosen lab's days for the chosen method.
		function days() {
			var lab = checked( form, 'lab_id' );
			var method = homeInput && homeInput.checked ? 'home' : 'lab';
			var forLab = lab && slots[ lab.value ] ? slots[ lab.value ] : {};

			return forLab[ method ] || [];
		}

		function renderDays() {
			var current = checked( form, 'date' );
			var keep = current ? current.value : '';
			var list = days();
			var has = list.some( function ( day ) {
				return day.value === keep;
			} );

			daysBox.innerHTML = '';

			list.forEach( function ( day, index ) {
				daysBox.appendChild( pill( 'dak-lab-day', 'date', day.value, day.label, has ? day.value === keep : 0 === index ) );
			} );

			if ( noDays ) {
				noDays.hidden = list.length > 0;
			}
		}

		function renderSlots() {
			var current = checked( form, 'slot' );
			var keep = current ? current.value : '';
			var date = checked( form, 'date' );
			var list = [];

			days().forEach( function ( day ) {
				if ( date && day.value === date.value ) {
					list = day.slots;
				}
			} );

			var has = list.some( function ( slot ) {
				return slot.value === keep;
			} );

			slotsBox.innerHTML = '';

			list.forEach( function ( slot, index ) {
				slotsBox.appendChild( pill( 'dak-lab-pill', 'slot', slot.value, slot.label, has ? slot.value === keep : 0 === index ) );
			} );

			if ( submitButton ) {
				submitButton.disabled = ! list.length;
			}
		}

		function update() {
			var lab = checked( form, 'lab_id' );
			var offersHome = lab && '1' === lab.getAttribute( 'data-home' );

			// Home collection only where the chosen lab does it.
			if ( homeInput ) {
				homeInput.disabled = ! offersHome;

				if ( ! offersHome && homeInput.checked && labInput ) {
					labInput.checked = true;
				}
			}

			var isHome = homeInput && homeInput.checked;

			if ( address ) {
				address.classList.toggle( 'dak-hidden', ! isHome );
			}

			if ( total && lab ) {
				var amount = parseFloat( lab.getAttribute( 'data-subtotal' ) ) || 0;

				if ( isHome ) {
					amount += parseFloat( lab.getAttribute( 'data-home-fee' ) ) || 0;
				}

				total.textContent = money( amount );
			}

		}

		form.addEventListener( 'change', function ( event ) {
			update();

			if ( 'lab_id' === event.target.name || 'collection' === event.target.name ) {
				renderDays();
				renderSlots();
			} else if ( 'date' === event.target.name ) {
				renderSlots();
			}
		} );

		update();
		renderDays();
		renderSlots();

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var submit = form.querySelector( '[data-lab-submit]' );
			var data = {};

			Array.prototype.forEach.call( form.elements, function ( field ) {
				if ( ! field.name || field.disabled ) {
					return;
				}

				if ( ( 'radio' === field.type || 'checkbox' === field.type ) && ! field.checked ) {
					return;
				}

				data[ field.name ] = field.value;
			} );

			if ( submit ) {
				submit.disabled = true;
				submit.setAttribute( 'data-label', submit.textContent );
				submit.textContent = settings.booking || 'Booking…';
			}

			send( 'doctor_ak_patient_lab_book', data, form, function () {
				if ( submit ) {
					submit.disabled = false;
					submit.textContent = submit.getAttribute( 'data-label' );
				}
			} );
		} );
	}

	function wireReviewForm( form ) {
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var rating = checked( form, 'rating' );
			var error = form.querySelector( '[data-lab-error]' );
			var submit = form.querySelector( '[data-lab-review-submit]' );

			if ( ! rating ) {
				error.textContent = settings.pickRating || 'Please choose 1 to 5 stars.';
				error.classList.remove( 'dak-hidden' );
				return;
			}

			if ( submit ) {
				submit.disabled = true;
				submit.setAttribute( 'data-label', submit.textContent );
				submit.textContent = settings.sending || 'Sending…';
			}

			send(
				'doctor_ak_patient_lab_review',
				{
					order_id: form.querySelector( 'input[name="order_id"]' ).value,
					rating: rating.value,
					comment: form.querySelector( 'textarea[name="comment"]' ).value,
				},
				form,
				function () {
					if ( submit ) {
						submit.disabled = false;
						submit.textContent = submit.getAttribute( 'data-label' );
					}
				}
			);
		} );
	}

	/**
	 * Posts an action; reloads the tab on success, shows the error in the
	 * order's card (or form) otherwise.
	 */
	function send( action, fields, card, onFail ) {
		var body = new FormData();

		body.append( 'action', action );
		body.append( 'nonce', settings.nonce || '' );

		Object.keys( fields ).forEach( function ( key ) {
			body.append( key, fields[ key ] );
		} );

		var error = card ? card.querySelector( '[data-lab-error]' ) : null;

		if ( error ) {
			error.classList.add( 'dak-hidden' );
		}

		fetch( settings.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( result && result.success ) {
					window.location.reload();
					return;
				}

				fail( ( result && result.data && result.data.message ) || settings.genericError );
			} )
			.catch( function () {
				fail( settings.genericError );
			} );

		function fail( message ) {
			if ( error ) {
				error.textContent = message || 'Something went wrong. Please try again.';
				error.classList.remove( 'dak-hidden' );
			}

			if ( onFail ) {
				onFail();
			}
		}
	}
} )();
