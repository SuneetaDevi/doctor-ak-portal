/**
 * Doctor AK Portal — "Log in with a WhatsApp code" on the login page.
 *
 * Swaps the password form for the code form: first the WhatsApp number
 * (a code is sent if it's a patient's verified number — the reply is the
 * same either way), then the 6-digit code, which signs the patient in
 * (Login_Handler::handle_whatsapp_send() / handle_whatsapp_login()).
 * Uses the login page's own alerts and nonce (window.dakLogin).
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var cfg = window.dakWhatsappLogin;
		var login = window.dakLogin;
		var openBtn = document.getElementById( 'dak-wa-login-open' );
		var form = document.getElementById( 'dak-wa-login-form' );
		var passwordForm = document.getElementById( 'dak-login-form' );

		if ( ! cfg || ! login || ! openBtn || ! form || ! passwordForm ) {
			return;
		}

		var submitBtn = document.getElementById( 'dak-wa-login-submit' );
		var submitLabel = submitBtn.querySelector( '.dak-button-label' );
		var resendBtn = document.getElementById( 'dak-wa-login-resend' );
		var backBtn = document.getElementById( 'dak-wa-login-back' );
		var codeInput = document.getElementById( 'dak-wa-login-code' );
		var phoneInput = form.querySelector( '[name="phone_number"]' );
		var codeSteps = form.querySelectorAll( '[data-wa-step="code"]' );
		var successAlert = document.getElementById( 'dak-login-success' );
		var errorAlert = document.getElementById( 'dak-login-error' );
		var onCodeStep = false;
		var busy = false;
		var timer = null;

		function alerts( success, error ) {
			successAlert.textContent = success || '';
			successAlert.classList.toggle( 'dak-hidden', ! success );
			errorAlert.textContent = error || '';
			errorAlert.classList.toggle( 'dak-hidden', ! error );

			if ( error ) {
				errorAlert.focus();
			}
		}

		function fieldError( name, message ) {
			var slot = form.querySelector( '.dak-field-error[data-field="' + name + '"]' );
			var input = form.querySelector( '[name="' + name + '"]' );

			if ( slot ) {
				slot.textContent = message;
				slot.classList.toggle( 'is-visible', '' !== message );
			}

			if ( input ) {
				input.setAttribute( 'aria-invalid', '' !== message ? 'true' : 'false' );
			}
		}

		function showCodeStep( show ) {
			onCodeStep = show;

			Array.prototype.forEach.call( codeSteps, function ( el ) {
				el.classList.toggle( 'dak-hidden', ! show );
			} );

			submitLabel.textContent = show ? cfg.loginLabel : cfg.sendLabel;
		}

		function countdown() {
			var left = cfg.wait || 60;

			window.clearInterval( timer );
			resendBtn.disabled = true;

			var tick = function () {
				if ( left <= 0 ) {
					window.clearInterval( timer );
					resendBtn.disabled = false;
					resendBtn.textContent = cfg.resend;
					return;
				}

				resendBtn.textContent = cfg.resendIn.replace( '%d', left );
				left--;
			};

			tick();
			timer = window.setInterval( tick, 1000 );
		}

		var wrapper = form.closest( '.dak-wa-login' );

		function toggle( useCode ) {
			passwordForm.classList.toggle( 'dak-hidden', useCode );
			form.classList.toggle( 'dak-hidden', ! useCode );
			openBtn.classList.toggle( 'dak-hidden', useCode );

			if ( wrapper ) {
				wrapper.classList.toggle( 'is-open', useCode );
			}

			openBtn.setAttribute( 'aria-expanded', useCode ? 'true' : 'false' );
			alerts( '', '' );

			( useCode ? phoneInput : passwordForm.querySelector( '[name="login"]' ) ).focus();
		}

		function post( action, done ) {
			var body = new FormData( form );
			body.append( 'action', action );
			body.append( 'nonce', login.nonce );

			busy = true;
			submitBtn.disabled = true;

			fetch( login.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( response ) { return response.json(); } )
				.then( function ( reply ) {
					busy = false;
					submitBtn.disabled = false;
					done( reply || {} );
				} )
				.catch( function () {
					busy = false;
					submitBtn.disabled = false;
					alerts( '', cfg.genericError );
				} );
		}

		function sendCode() {
			if ( '' === phoneInput.value.trim() ) {
				fieldError( 'phone_number', cfg.enterPhone );
				phoneInput.focus();
				return;
			}

			fieldError( 'phone_number', '' );

			post( 'doctor_ak_whatsapp_login_send', function ( reply ) {
				var message = reply.data && reply.data.message ? reply.data.message : cfg.genericError;

				if ( ! reply.success ) {
					if ( reply.data && reply.data.field ) {
						fieldError( reply.data.field, message );
					}

					alerts( '', message );
					return;
				}

				alerts( message, '' );
				showCodeStep( true );
				codeInput.value = '';
				codeInput.focus();
				countdown();
			} );
		}

		function checkCode() {
			var code = codeInput.value.replace( /\D/g, '' );

			if ( code.length !== 6 ) {
				fieldError( 'code', cfg.enterCode );
				codeInput.focus();
				return;
			}

			fieldError( 'code', '' );

			post( 'doctor_ak_whatsapp_login_check', function ( reply ) {
				var message = reply.data && reply.data.message ? reply.data.message : cfg.genericError;

				if ( reply.success ) {
					alerts( message, '' );

					if ( reply.data.redirect ) {
						busy = true;
						submitBtn.disabled = true;
						window.location.href = reply.data.redirect;
					}

					return;
				}

				fieldError( 'code', message );
				alerts( '', message );
				codeInput.select();
			} );
		}

		openBtn.addEventListener( 'click', function () { toggle( true ); } );
		backBtn.addEventListener( 'click', function () { toggle( false ); } );

		resendBtn.addEventListener( 'click', function () {
			if ( ! busy ) {
				sendCode();
			}
		} );

		// A changed number starts over.
		function numberChanged() {
			fieldError( 'phone_number', '' );

			if ( onCodeStep ) {
				showCodeStep( false );
				window.clearInterval( timer );
			}
		}

		phoneInput.addEventListener( 'input', numberChanged );

		var dialSelect = form.querySelector( '[name="phone_country_code"]' );

		if ( dialSelect ) {
			dialSelect.addEventListener( 'change', numberChanged );
		}

		codeInput.addEventListener( 'input', function () {
			codeInput.value = codeInput.value.replace( /\D/g, '' ).slice( 0, 6 );
			fieldError( 'code', '' );

			if ( codeInput.value.length === 6 && ! busy ) {
				checkCode();
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			if ( busy ) {
				return;
			}

			alerts( '', '' );

			if ( onCodeStep ) {
				checkCode();
			} else {
				sendCode();
			}
		} );
	} );
} )();
