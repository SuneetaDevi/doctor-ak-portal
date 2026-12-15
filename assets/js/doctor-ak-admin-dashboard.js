/**
 * Doctor AK Portal — Administrator dashboard (Users: Doctors/Patients).
 *
 * Handles the full-screen Add/Edit Doctor/Patient form (a normal page state
 * reached via `?section=doctors&view=form[&user_id=X]`, rendered entirely
 * server-side by admin-user-form-screen.php — no modal, no client-side
 * populate/reset dance) plus the accounts table's Deactivate/Activate and
 * Delete row actions. On success, each action simply reloads/redirects
 * rather than patching anything client-side — the table and form are both
 * otherwise fully server-rendered. No-ops entirely on sections that don't
 * render this form or a table (Dashboard overview, and the placeholder
 * sections).
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		initUserForm();
		initRowActions();
		initDoctorDetails();
	} );

	/**
	 * Receptionist "Assigned Clinics": Select all / Clear, and Copy / Paste
	 * so the same clinics can be given to another account. Copy keeps the
	 * clinic IDs in this browser (localStorage) and also puts them on the
	 * clipboard as "dak-clinics:1,2,3", so Paste works on any account's form
	 * opened later — even after a reload.
	 */
	var CLINICS_KEY = 'dakCopiedClinics';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-dak-clinic-tool]' );

		if ( ! button ) {
			return;
		}

		var tools = button.closest( '[data-dak-clinic-tools]' );
		var select = tools ? document.getElementById( tools.getAttribute( 'data-dak-clinic-tools' ) ) : null;
		var status = tools ? tools.querySelector( '[data-dak-clinic-tools-status]' ) : null;

		if ( ! select ) {
			return;
		}

		var options = Array.prototype.slice.call( select.options );

		function say( text ) {
			if ( status ) {
				status.textContent = text;
			}
		}

		function changed() {
			select.dispatchEvent( new Event( 'dak-multiselect-refresh' ) );
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		function applyIds( ids ) {
			var added = 0;

			options.forEach( function ( option ) {
				if ( -1 !== ids.indexOf( option.value ) && ! option.selected ) {
					option.selected = true;
					added++;
				}
			} );

			changed();
			var known = options.filter( function ( option ) {
				return -1 !== ids.indexOf( option.value );
			} ).length;

			say( known ? ( added + ' clinic' + ( 1 === added ? '' : 's' ) + ' added' + ( known > added ? ' (' + ( known - added ) + ' already selected)' : '' ) + '.' ) : 'None of the copied clinics exist here.' );
		}

		function parse( text ) {
			var match = /dak-clinics:([0-9,]+)/.exec( String( text || '' ) );

			return match ? match[1].split( ',' ).filter( Boolean ) : null;
		}

		switch ( button.getAttribute( 'data-dak-clinic-tool' ) ) {
			case 'all':
				options.forEach( function ( option ) {
					option.selected = true;
				} );
				changed();
				say( options.length + ' clinics selected.' );
				break;

			case 'none':
				options.forEach( function ( option ) {
					option.selected = false;
				} );
				changed();
				say( 'Cleared.' );
				break;

			case 'copy': {
				var ids = options.filter( function ( option ) {
					return option.selected;
				} ).map( function ( option ) {
					return option.value;
				} );

				if ( ! ids.length ) {
					say( 'Select some clinics first.' );
					break;
				}

				var token = 'dak-clinics:' + ids.join( ',' );

				try {
					window.localStorage.setItem( CLINICS_KEY, token );
				} catch ( e ) {
					// Private mode: the clipboard copy below still works.
				}

				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( token ).catch( function () {} );
				}

				say( ids.length + ' clinic' + ( 1 === ids.length ? '' : 's' ) + ' copied — open another account and click “Paste clinics”.' );
				break;
			}

			case 'paste': {
				var saved = null;

				try {
					saved = parse( window.localStorage.getItem( CLINICS_KEY ) );
				} catch ( e ) {
					saved = null;
				}

				if ( saved ) {
					applyIds( saved );
				} else if ( navigator.clipboard && navigator.clipboard.readText ) {
					navigator.clipboard.readText().then( function ( text ) {
						var fromClipboard = parse( text );

						if ( fromClipboard ) {
							applyIds( fromClipboard );
						} else {
							say( 'Nothing copied yet — use “Copy clinics” on an account first.' );
						}
					} ).catch( function () {
						say( 'Nothing copied yet — use “Copy clinics” on an account first.' );
					} );
				} else {
					say( 'Nothing copied yet — use “Copy clinics” on an account first.' );
				}
				break;
			}
		}
	} );

	// The "+N" specialization chip (data-specialty-toggle) used to be bound
	// here AND in doctor-ak-dashboard.js — both scripts load on this page, so
	// every click toggled twice and nothing visibly changed. It now lives
	// once, delegated, in doctor-ak-dashboard.js.

	/**
	 * Doctors directory → "View details": fills the shared dialog
	 * (templates/modal/admin-doctor-view-modal.php) from the clicked row's
	 * own <template data-admin-doctor-template>. Delegated, so it keeps
	 * working after the live filter replaces the table. Escape, focus trap
	 * and returning focus to this button come from doctor-ak-dashboard-ui.js,
	 * which manages every .dak-modal.
	 */
	function initDoctorDetails() {
		var modal = document.getElementById( 'dak-admin-doctor-view-modal' );

		if ( ! modal ) {
			return;
		}

		var body = document.getElementById( 'dak-admin-doctor-view-body' );

		function close() {
			modal.classList.remove( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'true' );
			document.body.classList.remove( 'dak-modal-open' );
		}

		document.addEventListener( 'click', function ( event ) {
			var trigger = event.target.closest( '[data-admin-doctor-view]' );

			if ( trigger ) {
				var id = trigger.getAttribute( 'data-admin-doctor-view' );
				var template = document.querySelector( 'template[data-admin-doctor-template="' + id + '"]' );

				if ( ! template || ! body ) {
					return;
				}

				body.innerHTML = '';
				body.appendChild( template.content.cloneNode( true ) );
				modal.classList.add( 'is-open' );
				modal.setAttribute( 'aria-hidden', 'false' );
				document.body.classList.add( 'dak-modal-open' );
				return;
			}

			if ( event.target.closest( '[data-dak-admin-doctor-view-close]' ) ) {
				close();
			}
		} );

		// Arriving from a clinic's doctor list (?view_doctor=ID): open that
		// doctor's details straight away, then drop the parameter so a
		// reload doesn't reopen it.
		var params = new URLSearchParams( window.location.search );
		var viewId = params.get( 'view_doctor' );

		if ( viewId ) {
			var button = document.querySelector( '[data-admin-doctor-view="' + viewId.replace( /\D/g, '' ) + '"]' );

			if ( button ) {
				button.focus();
				button.click();
			}

			params.delete( 'view_doctor' );

			if ( window.history && window.history.replaceState ) {
				var query = params.toString();
				window.history.replaceState( null, '', window.location.pathname + ( query ? '?' + query : '' ) + window.location.hash );
			}
		}
	}

	/**
	 * Wires up the Add/Edit form: photo upload and AJAX submit.
	 */
	function initUserForm() {
		var form = document.getElementById( 'dak-admin-user-form' );

		if ( ! form ) {
			return;
		}

		var shared = window.DoctorAKPortal || {};

		if ( typeof shared.initMultiSelect === 'function' ) {
			shared.initMultiSelect( document.getElementById( 'dak-admin-user-specializations' ), { allowCustom: true, copyCut: true } );
			shared.initMultiSelect( document.getElementById( 'dak-admin-user-keywords' ), {
				allowCustom: true,
				copyCut: true,
				placeholder: 'Search or type a keyword…',
			} );
			shared.initMultiSelect( document.getElementById( 'dak-admin-user-clinic-locations' ), { placeholder: 'Select clinics…' } );
		}

		var countrySelect = document.getElementById( 'dak-admin-user-country' );
		var citySelect = document.getElementById( 'dak-admin-user-city' );
		var areaSelect = document.getElementById( 'dak-admin-user-area' );

		if ( window.dakCityArea && countrySelect && citySelect && areaSelect ) {
			window.dakCityArea.wire(
				countrySelect,
				citySelect,
				areaSelect,
				window.dakAdminUsers.locations,
				countrySelect.getAttribute( 'data-current' ) || '',
				citySelect.getAttribute( 'data-current' ) || '',
				areaSelect.getAttribute( 'data-current' ) || ''
			);
		}

		var generalError = document.getElementById( 'dak-admin-user-modal-general-error' );
		var idInput = document.getElementById( 'dak-admin-user-id' );
		var submitButton = document.getElementById( 'dak-admin-user-submit' );
		var pictureInput = document.getElementById( 'dak-admin-user-picture-input' );
		var pictureIdInput = document.getElementById( 'dak-admin-user-picture-id' );
		var picturePreview = document.getElementById( 'dak-admin-user-picture-preview' );
		var pictureStatus = document.getElementById( 'dak-admin-user-picture-status' );
		var listUrl = form.getAttribute( 'data-list-url' ) || '';

		wirePictureUpload();

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			submitForm();
		} );

		function wirePictureUpload() {
			if ( ! pictureInput ) {
				return;
			}

			pictureInput.addEventListener( 'change', function () {
				var file = pictureInput.files[ 0 ];

				if ( ! file ) {
					return;
				}

				if ( pictureStatus ) {
					pictureStatus.textContent = 'Uploading…';
				}

				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_upload_profile_picture' );
				formData.append( 'nonce', dakAdminUsers.nonce );
				formData.append( 'user_id', idInput.value );
				formData.append( 'profile_picture', file );

				fetch( dakAdminUsers.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( result ) {
						if ( result.success ) {
							pictureIdInput.value = result.data.attachment_id;

							if ( picturePreview ) {
								picturePreview.innerHTML = '<img src="' + result.data.url + '" alt="">';
							}

							if ( pictureStatus ) {
								pictureStatus.textContent = '';
							}

							return;
						}

						if ( pictureStatus ) {
							pictureStatus.textContent = ( result.data && result.data.message ) || dakAdminUsers.genericError;
						}
					} )
					.catch( function () {
						if ( pictureStatus ) {
							pictureStatus.textContent = dakAdminUsers.genericError;
						}
					} );
			} );
		}

		function clearFieldErrors() {
			form.querySelectorAll( '.dak-field-error' ).forEach( function ( el ) {
				el.textContent = '';
				el.classList.remove( 'is-visible' );
			} );
		}

		function showFieldError( field, message ) {
			var el = form.querySelector( '.dak-field-error[data-field="' + field + '"]' );

			if ( el ) {
				el.textContent = message;
				el.classList.add( 'is-visible' );
			}
		}

		function hideGeneralError() {
			if ( generalError ) {
				generalError.textContent = '';
				generalError.classList.add( 'dak-hidden' );
			}
		}

		function showGeneralError( message ) {
			if ( generalError ) {
				generalError.textContent = message;
				generalError.classList.remove( 'dak-hidden' );
			}
		}

		function submitForm() {
			clearFieldErrors();
			hideGeneralError();

			submitButton.disabled = true;

			var formData = new FormData( form );
			formData.append( 'action', 'doctor_ak_admin_save_user' );
			formData.append( 'nonce', dakAdminUsers.nonce );

			fetch( dakAdminUsers.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
				.then( function ( response ) { return response.json(); } )
				.then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.href = listUrl || window.location.href;
						return;
					}

					if ( result.data && result.data.errors ) {
						Object.keys( result.data.errors ).forEach( function ( field ) {
							showFieldError( field, result.data.errors[ field ] );
						} );
					} else {
						showGeneralError( ( result.data && result.data.message ) || dakAdminUsers.genericError );
					}

					submitButton.disabled = false;
				} )
				.catch( function () {
					showGeneralError( dakAdminUsers.genericError );
					submitButton.disabled = false;
				} );
		}
	}

	/**
	 * Wires up each row's Deactivate/Activate and Delete buttons.
	 */
	function initRowActions() {
		document.addEventListener( 'click', function ( event ) {
			var toggleTrigger = event.target.closest( '[data-admin-toggle-status]' );
			var dischargeTrigger = event.target.closest( '[data-admin-toggle-discharge]' );
			var deleteTrigger = event.target.closest( '[data-admin-delete-user]' );
			var restoreTrigger = event.target.closest( '[data-admin-restore-user]' );

			if ( restoreTrigger ) {
				handleRestore( restoreTrigger );
			} else if ( toggleTrigger ) {
				handleToggleStatus( toggleTrigger );
			} else if ( dischargeTrigger ) {
				handleToggleDischarge( dischargeTrigger );
			} else if ( deleteTrigger ) {
				handleDelete( deleteTrigger );
			}
		} );
	}

	/**
	 * Toggles a patient between discharged/readmitted — a simple one-step
	 * confirm-then-toggle, unlike handleToggleStatus()'s doctor-appointment-
	 * cancellation dance (discharge has no such side effects to weigh).
	 *
	 * @param {HTMLElement} trigger The row's Discharge/Readmit button.
	 */
	function handleToggleDischarge( trigger ) {
		var isDischarged = '1' === trigger.getAttribute( 'data-is-discharged' );
		var confirmMessage = isDischarged
			? 'Readmit this patient? They will no longer be marked as discharged.'
			: 'Discharge this patient? This just marks their course of treatment as finished — it does not affect their account access.';

		if ( ! window.confirm( confirmMessage ) ) {
			return;
		}

		var formData = new FormData();
		formData.append( 'action', 'doctor_ak_admin_toggle_discharge' );
		formData.append( 'nonce', dakAdminUsers.nonce );
		formData.append( 'user_id', trigger.getAttribute( 'data-user-id' ) );

		fetch( dakAdminUsers.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( result ) {
				if ( result.success ) {
					if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
					window.location.reload();
					return;
				}

				window.alert( ( result.data && result.data.message ) || dakAdminUsers.genericError );
			} )
			.catch( function () {
				window.alert( dakAdminUsers.genericError );
			} );
	}

	function handleToggleStatus( trigger ) {
		var isDisabled = '1' === trigger.getAttribute( 'data-is-disabled' );
		var confirmMessage = isDisabled ? dakAdminUsers.confirmEnable : dakAdminUsers.confirmDisable;

		if ( ! window.confirm( confirmMessage ) ) {
			return;
		}

		submitToggleStatus( trigger, {} );
	}

	/**
	 * POSTs the toggle-status request, with an optional `cancel_appointments`
	 * ('1'/'0') field for the second-step confirmation below. If the doctor
	 * being deactivated has upcoming appointments and that field wasn't sent
	 * yet, the server holds off on actually toggling anything and instead
	 * replies with `needs_confirmation` + a count — we ask the admin whether
	 * to cancel those appointments (emailing patient + doctor and refunding
	 * paid ones) and resubmit with their answer.
	 *
	 * @param {HTMLElement} trigger     The row's Deactivate/Activate button.
	 * @param {Object}      extraFields Additional form fields to send.
	 * @return {void}
	 */
	function submitToggleStatus( trigger, extraFields ) {
		var formData = new FormData();
		formData.append( 'action', 'doctor_ak_admin_toggle_status' );
		formData.append( 'nonce', dakAdminUsers.nonce );
		formData.append( 'user_id', trigger.getAttribute( 'data-user-id' ) );

		Object.keys( extraFields ).forEach( function ( key ) {
			formData.append( key, extraFields[ key ] );
		} );

		fetch( dakAdminUsers.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( result ) {
				if ( ! result.success ) {
					window.alert( ( result.data && result.data.message ) || dakAdminUsers.genericError );
					return;
				}

				if ( result.data && result.data.needs_confirmation ) {
					var count = result.data.appointment_count;
					var cancelPrompt = 1 === count
						? 'This doctor has 1 upcoming appointment. Do you want to cancel it? The patient and doctor will be emailed, and any paid appointment will be refunded.'
						: 'This doctor has ' + count + ' upcoming appointments. Do you want to cancel them? The patients and doctor will be emailed, and any paid appointments will be refunded.';

					submitToggleStatus( trigger, { cancel_appointments: window.confirm( cancelPrompt ) ? '1' : '0' } );
					return;
				}

				if ( '1' === extraFields.cancel_appointments && result.data && result.data.message ) {
					window.alert( result.data.message );
				}

				window.location.reload();
			} )
			.catch( function () {
				window.alert( dakAdminUsers.genericError );
			} );
	}

	function handleRestore( trigger ) {
		var formData = new FormData();
		formData.append( 'action', 'doctor_ak_admin_restore_user' );
		formData.append( 'nonce', dakAdminUsers.nonce );
		formData.append( 'user_id', trigger.getAttribute( 'data-user-id' ) );
		trigger.disabled = true;

		fetch( dakAdminUsers.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( result ) {
				if ( result.success ) {
					if ( window.dakToast ) {
						window.dakToast.flash( ( result.data && result.data.message ) || 'Restored' );
					}
					window.location.reload();
				} else {
					trigger.disabled = false;
					window.alert( ( result.data && result.data.message ) || dakAdminUsers.genericError );
				}
			} )
			.catch( function () {
				trigger.disabled = false;
				window.alert( dakAdminUsers.genericError );
			} );
	}

	function handleDelete( trigger ) {
		if ( ! window.dakConfirmGate( trigger, dakAdminUsers.confirmDelete ) ) {
			return;
		}

		var formData = new FormData();
		formData.append( 'action', 'doctor_ak_admin_delete_user' );
		formData.append( 'nonce', dakAdminUsers.nonce );
		formData.append( 'user_id', trigger.getAttribute( 'data-user-id' ) );

		fetch( dakAdminUsers.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
			.then( function ( response ) { return response.json(); } )
			.then( function ( result ) {
				if ( result.success ) {
					if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
					window.location.reload();
				} else {
					window.alert( ( result.data && result.data.message ) || dakAdminUsers.genericError );
				}
			} )
			.catch( function () {
				window.alert( dakAdminUsers.genericError );
			} );
	}
} )();

/* Overview "Recent activities": live search + status filter. */
( function () {
	'use strict';

	var search = document.querySelector( '[data-activity-search]' );
	var filter = document.querySelector( '[data-activity-filter]' );

	if ( ! search || ! filter ) {
		return;
	}

	var rows = document.querySelectorAll( '[data-activity-row]' );
	var empty = document.querySelector( '[data-activity-empty]' );

	function apply() {
		var term = search.value.trim().toLowerCase();
		var status = filter.value;
		var shown = 0;

		rows.forEach( function ( row ) {
			var ok = ( ! term || row.getAttribute( 'data-text' ).indexOf( term ) !== -1 ) &&
				( ! status || row.getAttribute( 'data-status' ) === status );

			row.hidden = ! ok;
			shown += ok ? 1 : 0;
		} );

		if ( empty ) {
			empty.classList.toggle( 'dak-hidden', shown > 0 );
		}
	}

	search.addEventListener( 'input', apply );
	filter.addEventListener( 'change', apply );
}() );
