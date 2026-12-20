/**
 * Doctor AK Portal — Settings → WhatsApp: "Connect WhatsApp Business number".
 *
 * Loads Meta's JavaScript SDK and opens Embedded Signup (v4) for a number
 * that stays in the WhatsApp Business app (coexistence). The popup posts
 * the new number's IDs to this window ('WA_EMBEDDED_SIGNUP' messages) and
 * FB.login() returns a one-time code; both go to the server
 * (Whatsapp_Settings::handle_connect), which swaps the code for the
 * business token. Nothing secret is handled here.
 */
( function () {
	'use strict';

	var cfg = window.dakWhatsappAdmin;
	var button = document.getElementById( 'dak-wa-connect' );
	var result = document.getElementById( 'dak-wa-connect-result' );

	if ( ! cfg || ! button || ! cfg.appId || ! cfg.configId ) {
		return;
	}

	var session = { phone_number_id: '', waba_id: '' };
	var busy = false;

	function show( message, isError ) {
		if ( ! result ) {
			return;
		}

		result.textContent = message;
		result.style.color = isError ? '#b32d2e' : '';
	}

	function fromFacebook( origin ) {
		try {
			var host = new URL( origin ).hostname;
			return host === 'facebook.com' || /\.facebook\.com$/.test( host );
		} catch ( e ) {
			return false;
		}
	}

	// Session info from the popup: the number's IDs, or why it stopped.
	window.addEventListener( 'message', function ( event ) {
		if ( typeof event.origin !== 'string' || ! fromFacebook( event.origin ) ) {
			return;
		}

		var data;

		try {
			data = typeof event.data === 'string' ? JSON.parse( event.data ) : event.data;
		} catch ( e ) {
			return;
		}

		if ( ! data || data.type !== 'WA_EMBEDDED_SIGNUP' ) {
			return;
		}

		var info = data.data || {};

		if ( data.event === 'FINISH' || data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING' || data.event === 'FINISH_ONLY_WABA' ) {
			session.phone_number_id = info.phone_number_id || '';
			session.waba_id = info.waba_id || ( info.messaging_account_ids && info.messaging_account_ids[ 0 ] ) || '';
		} else if ( data.event === 'CANCEL' ) {
			show( cfg.i18n.cancelled + ( info.current_step ? ' ' + cfg.i18n.atStep + ' ' + info.current_step : '' ), true );
		} else if ( data.event === 'ERROR' ) {
			show( info.error_message || cfg.i18n.failed, true );
		}
	} );

	function finish( code ) {
		var body = new FormData();
		body.append( 'action', cfg.action );
		body.append( 'nonce', cfg.nonce );
		body.append( 'code', code );
		body.append( 'phone_number_id', session.phone_number_id );
		body.append( 'waba_id', session.waba_id );

		fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( reply ) {
				var message = reply && reply.data && reply.data.message ? reply.data.message : cfg.i18n.failed;

				show( message, ! ( reply && reply.success ) );

				if ( reply && reply.success ) {
					window.setTimeout( function () { window.location.reload(); }, 2500 );
					return;
				}

				busy = false;
				button.disabled = false;
			} )
			.catch( function () {
				busy = false;
				button.disabled = false;
				show( cfg.i18n.failed, true );
			} );
	}

	window.fbAsyncInit = function () {
		window.FB.init( {
			appId: cfg.appId,
			autoLogAppEvents: true,
			xfbml: false,
			version: cfg.graphVersion
		} );

		button.disabled = false;
	};

	var sdk = document.createElement( 'script' );
	sdk.src = 'https://connect.facebook.net/en_US/sdk.js';
	sdk.async = true;
	sdk.defer = true;
	sdk.crossOrigin = 'anonymous';
	sdk.onerror = function () {
		show( cfg.i18n.sdkFailed, true );
	};
	document.body.appendChild( sdk );

	button.addEventListener( 'click', function () {
		if ( busy || ! window.FB ) {
			return;
		}

		busy = true;
		button.disabled = true;
		session = { phone_number_id: '', waba_id: '' };
		show( cfg.i18n.connecting, false );

		// The callback must be a plain function (not async) for the SDK.
		window.FB.login( function ( response ) {
			var code = response && response.authResponse ? response.authResponse.code : '';

			if ( ! code ) {
				busy = false;
				button.disabled = false;

				if ( ! result || ! result.textContent || result.textContent === cfg.i18n.connecting ) {
					show( cfg.i18n.cancelled, true );
				}

				return;
			}

			// The popup's session message can land just after this callback.
			window.setTimeout( function () { finish( code ); }, 800 );
		}, {
			config_id: cfg.configId,
			response_type: 'code',
			override_default_response_type: true,
			extras: {
				setup: {},
				featureType: 'whatsapp_business_app_onboarding',
				sessionInfoVersion: '3'
			}
		} );
	} );
} )();
