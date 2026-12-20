/**
 * Doctor AK Portal — patient Settings → "WhatsApp number" card.
 *
 * "Send code" asks the server to send a 6-digit code on WhatsApp to the
 * account's phone number; typing it back marks the number verified
 * (Whatsapp_Handler). The send button waits out the resend delay.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var cfg = window.dakWhatsappVerify;
		var sendBtn = document.getElementById( 'dak-wa-verify-send' );
		var step = document.getElementById( 'dak-wa-verify-step' );
		var input = document.getElementById( 'dak-wa-verify-code' );
		var checkBtn = document.getElementById( 'dak-wa-verify-check' );
		var state = document.getElementById( 'dak-wa-verify-state' );

		if ( ! cfg || ! sendBtn || ! step || ! input || ! checkBtn ) {
			return;
		}

		var sendLabel = sendBtn.querySelector( '.dak-button-label' );
		var idleLabel = sendLabel.textContent;
		var timer = null;

		function alertBox( id, message ) {
			var box = document.getElementById( id );

			if ( ! box ) {
				return;
			}

			box.textContent = message || '';
			box.classList.toggle( 'dak-hidden', ! message );
		}

		function clearAlerts() {
			alertBox( 'dak-wa-verify-error', '' );
			alertBox( 'dak-wa-verify-success', '' );
		}

		function countdown( seconds ) {
			window.clearInterval( timer );
			sendBtn.disabled = true;

			var left = seconds;
			var tick = function () {
				if ( left <= 0 ) {
					window.clearInterval( timer );
					sendBtn.disabled = false;
					sendLabel.textContent = cfg.resend || idleLabel;
					return;
				}

				sendLabel.textContent = ( cfg.resendIn || '%d' ).replace( '%d', left );
				left--;
			};

			tick();
			timer = window.setInterval( tick, 1000 );
		}

		function post( action, extra ) {
			var body = new FormData();
			body.append( 'action', action );
			body.append( 'nonce', cfg.nonce );

			Object.keys( extra || {} ).forEach( function ( key ) {
				body.append( key, extra[ key ] );
			} );

			return fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( response ) { return response.json(); } );
		}

		sendBtn.addEventListener( 'click', function () {
			clearAlerts();
			sendBtn.disabled = true;

			post( 'doctor_ak_whatsapp_verify_send' )
				.then( function ( reply ) {
					var message = reply && reply.data && reply.data.message ? reply.data.message : cfg.genericError;

					if ( reply && reply.success ) {
						alertBox( 'dak-wa-verify-success', message );

						if ( reply.data.verified ) {
							window.location.reload();
							return;
						}

						step.classList.remove( 'dak-hidden' );
						input.focus();
						countdown( cfg.wait || 60 );
						return;
					}

					alertBox( 'dak-wa-verify-error', message );
					sendBtn.disabled = false;
				} )
				.catch( function () {
					alertBox( 'dak-wa-verify-error', cfg.genericError );
					sendBtn.disabled = false;
				} );
		} );

		function check() {
			var code = input.value.replace( /\D/g, '' );

			clearAlerts();

			if ( code.length !== 6 ) {
				alertBox( 'dak-wa-verify-error', cfg.enterCode );
				input.focus();
				return;
			}

			checkBtn.disabled = true;

			post( 'doctor_ak_whatsapp_verify_check', { code: code } )
				.then( function ( reply ) {
					var message = reply && reply.data && reply.data.message ? reply.data.message : cfg.genericError;

					checkBtn.disabled = false;

					if ( reply && reply.success ) {
						window.clearInterval( timer );
						alertBox( 'dak-wa-verify-success', message );
						step.classList.add( 'dak-hidden' );
						sendBtn.classList.add( 'dak-hidden' );

						if ( state ) {
							state.textContent = message;
						}

						return;
					}

					alertBox( 'dak-wa-verify-error', message );
					input.select();
				} )
				.catch( function () {
					checkBtn.disabled = false;
					alertBox( 'dak-wa-verify-error', cfg.genericError );
				} );
		}

		checkBtn.addEventListener( 'click', check );

		input.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				check();
			}
		} );

		// Submit as soon as six digits are typed or pasted.
		input.addEventListener( 'input', function () {
			input.value = input.value.replace( /\D/g, '' ).slice( 0, 6 );

			if ( input.value.length === 6 && ! checkBtn.disabled ) {
				check();
			}
		} );
	} );
} )();
