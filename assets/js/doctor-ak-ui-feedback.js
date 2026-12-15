/**
 * Shared UI feedback for the dashboards:
 *
 * - window.dakConfirm.ask( options ) — an accessible confirmation modal that
 *   names what is about to change. Resolves to null (cancelled) or
 *   { value: '<optional text>' } (confirmed).
 * - window.dakConfirmGate( trigger, fallbackMessage ) — drop-in replacement
 *   for `window.confirm()` inside a click handler. The first click opens the
 *   modal and returns false; confirming re-clicks the trigger, and that
 *   second pass returns true so the original handler carries on unchanged.
 *   The message comes from the trigger's data-dak-confirm attribute (built
 *   server-side with the record's name), falling back to fallbackMessage.
 * - window.dakToast( message, type ) — a small success/error notice.
 *   dakToast.flash( message ) stores it so it shows after a reload.
 */
( function () {
	'use strict';

	var FLASH_KEY = 'dakFlashNotice';
	var modal     = null;
	var resolver  = null;
	var lastFocus = null;

	function el( tag, className, text ) {
		var node = document.createElement( tag );

		if ( className ) {
			node.className = className;
		}

		if ( text ) {
			node.textContent = text;
		}

		return node;
	}

	function buildModal() {
		if ( modal ) {
			return modal;
		}

		var overlay = el( 'div', 'dak-confirm-overlay' );
		overlay.setAttribute( 'hidden', '' );

		var box = el( 'div', 'dak-confirm-box' );
		box.setAttribute( 'role', 'alertdialog' );
		box.setAttribute( 'aria-modal', 'true' );
		box.setAttribute( 'aria-labelledby', 'dak-confirm-title' );
		box.setAttribute( 'aria-describedby', 'dak-confirm-message' );

		var title = el( 'h2', 'dak-confirm-title' );
		title.id = 'dak-confirm-title';

		var message = el( 'p', 'dak-confirm-message' );
		message.id = 'dak-confirm-message';

		var field = el( 'label', 'dak-confirm-field' );
		var fieldLabel = el( 'span', 'dak-confirm-field-label' );
		var input = el( 'textarea', 'dak-confirm-input' );
		input.rows = 3;
		input.maxLength = 500;
		field.appendChild( fieldLabel );
		field.appendChild( input );

		var actions = el( 'div', 'dak-confirm-actions' );
		var cancel  = el( 'button', 'dak-button dak-button-secondary dak-confirm-cancel', 'Cancel' );
		var ok      = el( 'button', 'dak-button dak-confirm-ok', 'Delete' );
		cancel.type = 'button';
		ok.type     = 'button';
		actions.appendChild( cancel );
		actions.appendChild( ok );

		box.appendChild( title );
		box.appendChild( message );
		box.appendChild( field );
		box.appendChild( actions );
		overlay.appendChild( box );
		document.body.appendChild( overlay );

		cancel.addEventListener( 'click', function () { close( null ); } );
		ok.addEventListener( 'click', function () { close( { value: input.value.trim() } ); } );
		overlay.addEventListener( 'click', function ( event ) {
			if ( event.target === overlay ) {
				close( null );
			}
		} );
		overlay.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				close( null );
			} else if ( 'Tab' === event.key ) {
				// Keep focus inside the dialog.
				var focusable = Array.prototype.filter.call( box.querySelectorAll( 'button, textarea' ), function ( node ) {
					return node.offsetParent !== null;
				} );
				var first = focusable[ 0 ];
				var last  = focusable[ focusable.length - 1 ];

				if ( event.shiftKey && document.activeElement === first ) {
					event.preventDefault();
					last.focus();
				} else if ( ! event.shiftKey && document.activeElement === last ) {
					event.preventDefault();
					first.focus();
				}
			}
		} );

		modal = { overlay: overlay, title: title, message: message, field: field, fieldLabel: fieldLabel, input: input, ok: ok, cancel: cancel };

		return modal;
	}

	function close( result ) {
		if ( ! modal ) {
			return;
		}

		modal.overlay.setAttribute( 'hidden', '' );
		document.body.classList.remove( 'dak-confirm-open' );

		var done = resolver;
		resolver = null;

		if ( lastFocus && lastFocus.focus && document.body.contains( lastFocus ) ) {
			lastFocus.focus();
		}

		if ( done ) {
			done( result );
		}
	}

	/**
	 * @param {Object} options { title, message, confirmLabel, cancelLabel, danger (default true), inputLabel, inputPlaceholder }
	 * @return {Promise<null|{value:string}>}
	 */
	function ask( options ) {
		options = options || {};

		var m = buildModal();

		if ( resolver ) {
			close( null );
		}

		lastFocus = document.activeElement;

		m.title.textContent   = options.title || 'Please confirm';
		m.message.textContent = options.message || 'Are you sure?';
		m.ok.textContent      = options.confirmLabel || 'Delete';
		m.cancel.textContent  = options.cancelLabel || 'Cancel';
		m.ok.className        = 'dak-button dak-confirm-ok ' + ( false === options.danger ? 'dak-button-primary' : 'dak-button-danger' );

		if ( options.inputLabel ) {
			m.field.hidden            = false;
			m.fieldLabel.textContent  = options.inputLabel;
			m.input.value             = '';
			m.input.placeholder       = options.inputPlaceholder || '';
		} else {
			m.field.hidden = true;
		}

		m.overlay.removeAttribute( 'hidden' );
		document.body.classList.add( 'dak-confirm-open' );
		( options.inputLabel ? m.input : m.cancel ).focus();

		return new Promise( function ( resolve ) {
			resolver = resolve;
		} );
	}

	function gate( trigger, fallbackMessage ) {
		if ( ! trigger || ! trigger.getAttribute ) {
			return window.confirm( fallbackMessage ); // eslint-disable-line no-alert
		}

		if ( '1' === trigger.getAttribute( 'data-dak-confirmed' ) ) {
			trigger.removeAttribute( 'data-dak-confirmed' );
			return true;
		}

		ask( {
			title: trigger.getAttribute( 'data-dak-confirm-title' ) || 'Please confirm',
			message: trigger.getAttribute( 'data-dak-confirm' ) || fallbackMessage,
			confirmLabel: trigger.getAttribute( 'data-dak-confirm-label' ) || 'Delete'
		} ).then( function ( result ) {
			if ( result ) {
				trigger.setAttribute( 'data-dak-confirmed', '1' );
				trigger.click();
			}
		} );

		return false;
	}

	// ---- Toast ---------------------------------------------------------

	var toastRegion = null;

	function toast( message, type ) {
		if ( ! message ) {
			return;
		}

		if ( ! toastRegion ) {
			toastRegion = el( 'div', 'dak-toast-region' );
			toastRegion.setAttribute( 'role', 'status' );
			toastRegion.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( toastRegion );
		}

		var item = el( 'div', 'dak-toast ' + ( 'error' === type ? 'is-error' : 'is-success' ), message );
		toastRegion.appendChild( item );

		window.setTimeout( function () {
			item.classList.add( 'is-leaving' );
			window.setTimeout( function () {
				if ( item.parentNode ) {
					item.parentNode.removeChild( item );
				}
			}, 300 );
		}, 'error' === type ? 6000 : 3500 );
	}

	toast.flash = function ( message, type ) {
		try {
			window.sessionStorage.setItem( FLASH_KEY, JSON.stringify( { message: message, type: type || 'success' } ) );
		} catch ( e ) {
			// Storage unavailable — the notice just won't survive the reload.
		}
	};

	function showFlash() {
		var raw = null;

		try {
			raw = window.sessionStorage.getItem( FLASH_KEY );
			window.sessionStorage.removeItem( FLASH_KEY );
		} catch ( e ) {
			raw = null;
		}

		if ( raw ) {
			try {
				var data = JSON.parse( raw );
				toast( data.message, data.type );
			} catch ( e ) {
				// Ignore a malformed value.
			}
		}

		// Server-side redirects can ask for a notice too: ?dak_notice=saved.
		var params = new URLSearchParams( window.location.search );
		var notice = params.get( 'dak_notice' );
		var labels = { saved: 'Saved', deleted: 'Deleted', archived: 'Moved to archive', restored: 'Restored', cancelled: 'Appointment cancelled' };

		if ( notice && labels[ notice ] ) {
			toast( labels[ notice ] );
			params.delete( 'dak_notice' );

			if ( window.history && window.history.replaceState ) {
				var query = params.toString();
				window.history.replaceState( null, '', window.location.pathname + ( query ? '?' + query : '' ) + window.location.hash );
			}
		}
	}

	// Any successful AJAX save that reloads the page can just call
	// dakToast.flash() first; a plain form post can redirect with ?dak_notice.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', showFlash );
	} else {
		showFlash();
	}

	window.dakConfirm     = { ask: ask };
	window.dakConfirmGate = gate;
	window.dakToast       = toast;
}() );
