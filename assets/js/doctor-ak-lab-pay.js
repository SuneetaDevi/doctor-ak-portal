/**
 * Doctor AK Portal — "Pay now" for a booked lab order (the booking
 * confirmation page and the patient portal's Lab Tests tab).
 *
 * A button `[data-dak-lab-pay="<order id>"]` with data-nonce and data-ajax
 * asks Lab_Payments::ajax_start() for the payment gateway's page (the amount
 * is worked out on the server) and goes there. Optional data-scope="order"
 * pays only that order rather than every unpaid lab of its booking; the
 * nearest `[data-dak-lab-pay-error]` shows a problem.
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-dak-lab-pay]' );

		if ( ! button || button.disabled ) {
			return;
		}

		event.preventDefault();

		var box = button.closest( '[data-dak-lab-pay-box]' ) || button.parentNode;
		var error = box ? box.querySelector( '[data-dak-lab-pay-error]' ) : null;
		var label = button.textContent;
		var data = new FormData();

		data.append( 'action', 'doctor_ak_lab_pay' );
		data.append( 'nonce', button.getAttribute( 'data-nonce' ) || '' );
		data.append( 'order_id', button.getAttribute( 'data-dak-lab-pay' ) );

		if ( button.getAttribute( 'data-scope' ) ) {
			data.append( 'scope', button.getAttribute( 'data-scope' ) );
		}

		button.disabled = true;
		button.setAttribute( 'aria-busy', 'true' );
		button.textContent = button.getAttribute( 'data-busy' ) || 'Opening secure payment…';

		if ( error ) {
			error.hidden = true;
		}

		function fail( message ) {
			button.disabled = false;
			button.removeAttribute( 'aria-busy' );
			button.textContent = label;

			if ( error ) {
				error.textContent = message || 'We couldn’t start the payment. Please try again.';
				error.hidden = false;
			} else {
				window.alert( message || 'We couldn’t start the payment. Please try again.' );
			}
		}

		fetch( button.getAttribute( 'data-ajax' ), { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( result && result.success && result.data && result.data.url ) {
					window.location.href = result.data.url;
					return;
				}

				fail( result && result.data && result.data.message );
			} )
			.catch( function () {
				fail( '' );
			} );
	} );
} )();
