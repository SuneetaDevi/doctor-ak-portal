/**
 * Doctor AK Portal — Admin "Clinic" table (master Clinic_Locations list).
 *
 * Lets an administrator add, edit, or delete a clinic location, via
 * Clinic_Location_Handler's admin AJAX endpoints
 * (doctor_ak_admin_clinic_location_save/_delete).
 */
( function () {
	'use strict';

	/**
	 * Clicking a clinic (its name, its doctor count or anywhere on its row)
	 * opens the shared "Clinic" dialog (templates/modal/admin-clinic-doctors-modal.php)
	 * filled from the row's <template data-clinic-doctors-template>: the
	 * clinic's details and its doctors, each linking to their details.
	 * Escape, focus trap and focus return come from doctor-ak-dashboard-ui.js.
	 */
	document.addEventListener( 'DOMContentLoaded', function () {
		var modal = document.getElementById( 'dak-admin-clinic-doctors-modal' );

		if ( ! modal ) {
			return;
		}

		var body = document.getElementById( 'dak-admin-clinic-doctors-body' );
		var title = document.getElementById( 'dak-admin-clinic-doctors-title' );

		function open( id ) {
			var template = document.querySelector( 'template[data-clinic-doctors-template="' + id + '"]' );

			if ( ! template ) {
				return;
			}

			title.textContent = template.getAttribute( 'data-title' ) || 'Clinic';
			body.innerHTML = '';
			body.appendChild( template.content.cloneNode( true ) );
			modal.classList.add( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'false' );
			document.body.classList.add( 'dak-modal-open' );
		}

		function close() {
			modal.classList.remove( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'true' );
			document.body.classList.remove( 'dak-modal-open' );
		}

		document.addEventListener( 'click', function ( event ) {
			var trigger = event.target.closest( '[data-clinic-doctors-open]' );

			if ( trigger ) {
				open( trigger.getAttribute( 'data-clinic-doctors-open' ) );
				return;
			}

			if ( event.target.closest( '[data-clinic-doctors-close]' ) ) {
				close();
				return;
			}

			// Anywhere else on a clinic row — except its own links, buttons
			// and the More menu — opens it too.
			var row = event.target.closest( '[data-clinic-open-row]' );

			if ( row && ! event.target.closest( 'a, button, summary, details, input, select, textarea, label' ) ) {
				// The name button is the keyboard route; move focus there so
				// closing the dialog returns to the row.
				var nameButton = row.querySelector( '.dak-clinic-open' );

				if ( nameButton ) {
					nameButton.focus();
				}

				open( row.getAttribute( 'data-clinic-open-row' ) );
			}
		} );
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		var modal = document.getElementById( 'dak-admin-clinic-location-modal' );

		if ( ! modal || ! window.dakAdminClinicLocations ) {
			return;
		}

		var countrySelect = document.getElementById( 'dak-admin-clinic-location-country' );
		var citySelect = document.getElementById( 'dak-admin-clinic-location-city' );
		var areaSelect = document.getElementById( 'dak-admin-clinic-location-area' );

		// A newly chosen logo file, sent with the next save.
		var selectedLogoFile = null;
		var logoInput = document.getElementById( 'dak-admin-clinic-location-logo' );
		var logoIdInput = document.getElementById( 'dak-admin-clinic-location-logo-id' );
		var logoRemove = document.getElementById( 'dak-admin-clinic-location-logo-remove' );

		wireModalClose( modal );
		wireLogoPicker();
		wireAdd( modal );
		wireEdit( modal );
		wireSave( modal );
		wireDelete();
		wireMerge();

		function wireMerge() {
			document.addEventListener( 'click', function ( event ) {
				var trigger = event.target.closest( '[data-admin-clinic-location-merge]' );

				if ( ! trigger || trigger.disabled ) {
					return;
				}

				var mergeIds = ( trigger.getAttribute( 'data-merge-ids' ) || '' ).split( ',' ).filter( Boolean );

				if ( ! mergeIds.length ) {
					return;
				}

				var message = 'Keep "' + ( trigger.getAttribute( 'data-name' ) || 'this clinic' ) + '" and merge the other ' +
					mergeIds.length + ' cop' + ( 1 === mergeIds.length ? 'y' : 'ies' ) + ' into it?\n\n' +
					'Doctors, prices, patients and receptionists linked to the other copies will be moved to this one, ' +
					'and the other copies will be deleted. This cannot be undone.';

				if ( ! window.confirm( message ) ) {
					return;
				}

				document.querySelectorAll( '[data-admin-clinic-location-merge]' ).forEach( function ( button ) {
					button.disabled = true;
				} );

				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_clinic_location_merge' );
				formData.append( 'nonce', window.dakAdminClinicLocations.nonce );
				formData.append( 'keep_id', trigger.getAttribute( 'data-keep-id' ) );
				mergeIds.forEach( function ( id ) {
					formData.append( 'merge_ids[]', id );
				} );

				fetch( window.dakAdminClinicLocations.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( result ) {
						window.alert( ( result.data && result.data.message ) || ( result.success ? 'Clinics merged.' : 'Something went wrong. Please try again.' ) );
						window.location.reload();
					} )
					.catch( function () {
						window.alert( 'Something went wrong. Please try again.' );
						window.location.reload();
					} );
			} );
		}

		function wireLocationSelects( selectedCountry, selectedCity, selectedArea ) {
			if ( ! window.dakCityArea || ! countrySelect || ! citySelect || ! areaSelect ) {
				return;
			}

			// This one modal is reused for every Add/Edit click (its <select>
			// elements are never recreated), but window.dakCityArea.wire()
			// attaches fresh 'change' listeners every time it's called — so
			// re-wiring on each open stacked up duplicate listeners, and
			// picking a Country after opening the modal a few times would
			// re-render its City/Area options multiple times over instead of
			// once, occasionally leaving stale options in place. Cloning each
			// select strips any previously-attached listeners before wiring
			// fresh ones, so exactly one set is ever active.
			var freshCountry = countrySelect.cloneNode( true );
			countrySelect.parentNode.replaceChild( freshCountry, countrySelect );
			countrySelect = freshCountry;

			var freshCity = citySelect.cloneNode( true );
			citySelect.parentNode.replaceChild( freshCity, citySelect );
			citySelect = freshCity;

			var freshArea = areaSelect.cloneNode( true );
			areaSelect.parentNode.replaceChild( freshArea, areaSelect );
			areaSelect = freshArea;

			window.dakCityArea.wire(
				countrySelect,
				citySelect,
				areaSelect,
				window.dakAdminClinicLocations.locations,
				selectedCountry || '',
				selectedCity || '',
				selectedArea || ''
			);
		}

		function setLogoPreview( url ) {
			var preview = document.getElementById( 'dak-admin-clinic-location-logo-preview' );

			if ( ! preview ) {
				return;
			}

			if ( url ) {
				preview.src = url;
				preview.classList.remove( 'dak-hidden' );
			} else {
				preview.removeAttribute( 'src' );
				preview.classList.add( 'dak-hidden' );
			}

			if ( logoRemove ) {
				logoRemove.classList.toggle( 'dak-hidden', ! url );
			}
		}

		function setLogo( id, url ) {
			selectedLogoFile = null;

			if ( logoInput ) {
				logoInput.value = '';
			}

			if ( logoIdInput ) {
				logoIdInput.value = id || '';
			}

			setLogoPreview( url );
		}

		function wireLogoPicker() {
			if ( logoInput ) {
				logoInput.addEventListener( 'change', function () {
					selectedLogoFile = logoInput.files && logoInput.files[ 0 ] ? logoInput.files[ 0 ] : null;

					if ( selectedLogoFile ) {
						setLogoPreview( URL.createObjectURL( selectedLogoFile ) );
					}
				} );
			}

			if ( logoRemove ) {
				logoRemove.addEventListener( 'click', function () {
					setLogo( '', '' );
				} );
			}
		}

		function resetModalFields() {
			document.getElementById( 'dak-admin-clinic-location-id' ).value = '0';
			document.getElementById( 'dak-admin-clinic-location-name' ).value = '';
			document.getElementById( 'dak-admin-clinic-location-address' ).value = '';
			// Phone and email stay as rendered: the website's, for every clinic.
			document.getElementById( 'dak-admin-clinic-location-keywords' ).value = '';
			document.getElementById( 'dak-admin-clinic-location-coordinates' ).value = '';
			setLogo( '', '' );
			wireLocationSelects();
		}

		function wireAdd() {
			var addButton = document.getElementById( 'dak-admin-clinic-location-add' );

			if ( ! addButton ) {
				return;
			}

			addButton.addEventListener( 'click', function () {
				clearErrors();
				resetModalFields();
				setModalTitle( 'Add Clinic' );
				openModal( modal );
			} );
		}

		function setModalTitle( text ) {
			var title = document.getElementById( 'dak-admin-clinic-location-modal-title' );

			if ( title ) {
				title.textContent = text;
			}
		}

		function wireModalClose() {
			document.addEventListener( 'click', function ( event ) {
				if ( event.target.closest( '[data-dak-admin-clinic-location-modal-close]' ) ) {
					closeModal( modal );
				}
			} );

			document.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' === event.key && modal.classList.contains( 'is-open' ) ) {
					closeModal( modal );
				}
			} );
		}

		function openModal() {
			modal.classList.add( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'false' );
			document.body.classList.add( 'dak-modal-open' );
		}

		function closeModal() {
			modal.classList.remove( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'true' );
			document.body.classList.remove( 'dak-modal-open' );
		}

		function wireEdit() {
			document.addEventListener( 'click', function ( event ) {
				var trigger = event.target.closest( '[data-admin-clinic-location-edit]' );

				if ( ! trigger ) {
					return;
				}

				clearErrors();
				setModalTitle( 'Edit Clinic' );

				document.getElementById( 'dak-admin-clinic-location-id' ).value = trigger.getAttribute( 'data-id' ) || '0';
				document.getElementById( 'dak-admin-clinic-location-name' ).value = trigger.getAttribute( 'data-name' ) || '';
				document.getElementById( 'dak-admin-clinic-location-address' ).value = trigger.getAttribute( 'data-address' ) || '';
				document.getElementById( 'dak-admin-clinic-location-keywords' ).value = trigger.getAttribute( 'data-keywords' ) || '';
				document.getElementById( 'dak-admin-clinic-location-coordinates' ).value = trigger.getAttribute( 'data-coordinates' ) || '';
				setLogo( trigger.getAttribute( 'data-logo-id' ), trigger.getAttribute( 'data-logo-url' ) );

				wireLocationSelects(
					trigger.getAttribute( 'data-country' ),
					trigger.getAttribute( 'data-city' ),
					trigger.getAttribute( 'data-area' )
				);

				openModal();
			} );
		}

		function wireSave() {
			var saveButton = document.getElementById( 'dak-admin-clinic-location-save' );

			if ( ! saveButton ) {
				return;
			}

			saveButton.addEventListener( 'click', function () {
				clearErrors();
				saveButton.disabled = true;

				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_clinic_location_save' );
				formData.append( 'nonce', window.dakAdminClinicLocations.nonce );
				formData.append( 'id', document.getElementById( 'dak-admin-clinic-location-id' ).value );
				formData.append( 'name', document.getElementById( 'dak-admin-clinic-location-name' ).value );
				formData.append( 'country', countrySelect ? countrySelect.value : '' );
				formData.append( 'city', citySelect ? citySelect.value : '' );
				formData.append( 'area', areaSelect ? areaSelect.value : '' );
				formData.append( 'address', document.getElementById( 'dak-admin-clinic-location-address' ).value );
				// No phone/email: the server always uses the website's.
				formData.append( 'keywords', document.getElementById( 'dak-admin-clinic-location-keywords' ).value );
				formData.append( 'coordinates', document.getElementById( 'dak-admin-clinic-location-coordinates' ).value );
				// The current logo (empty once removed); a new file replaces it.
				formData.append( 'logo_id', logoIdInput ? logoIdInput.value : '' );

				if ( selectedLogoFile ) {
					formData.append( 'logo', selectedLogoFile );
				}

				fetch( window.dakAdminClinicLocations.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( result ) {
						saveButton.disabled = false;

						if ( result.success ) {
							if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
							window.location.reload();
							return;
						}

						if ( result.data && result.data.errors ) {
							Object.keys( result.data.errors ).forEach( function ( field ) {
								showFieldError( field, result.data.errors[ field ] );
							} );
						} else {
							showGeneralError( ( result.data && result.data.message ) || 'Something went wrong. Please try again.' );
						}
					} )
					.catch( function () {
						saveButton.disabled = false;
						showGeneralError( 'Something went wrong. Please try again.' );
					} );
			} );
		}

		function wireDelete() {
			document.addEventListener( 'click', function ( event ) {
				var trigger = event.target.closest( '[data-admin-clinic-location-delete]' );

				if ( ! trigger ) {
					return;
				}

				if ( ! window.dakConfirmGate( trigger, 'Delete this clinic? This cannot be undone.' ) ) {
					return;
				}

				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_clinic_location_delete' );
				formData.append( 'nonce', window.dakAdminClinicLocations.nonce );
				formData.append( 'id', trigger.getAttribute( 'data-id' ) );

				fetch( window.dakAdminClinicLocations.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
					.then( function ( response ) { return response.json(); } )
					.then( function ( result ) {
						if ( result.success ) {
							if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
							window.location.reload();
							return;
						}

						window.alert( ( result.data && result.data.message ) || 'Something went wrong. Please try again.' );
					} )
					.catch( function () {
						window.alert( 'Something went wrong. Please try again.' );
					} );
			} );
		}

		function clearErrors() {
			document.querySelectorAll( '#dak-admin-clinic-location-modal .dak-field-error' ).forEach( function ( el ) {
				el.textContent = '';
			} );

			var generalError = document.getElementById( 'dak-admin-clinic-location-general-error' );

			if ( generalError ) {
				generalError.textContent = '';
				generalError.classList.add( 'dak-hidden' );
			}
		}

		function showFieldError( field, message ) {
			var el = document.querySelector( '#dak-admin-clinic-location-modal .dak-field-error[data-field="' + field + '"]' );

			if ( el ) {
				el.textContent = message;
				return;
			}

			showGeneralError( message );
		}

		function showGeneralError( message ) {
			var el = document.getElementById( 'dak-admin-clinic-location-general-error' );

			if ( el ) {
				el.textContent = message;
				el.classList.remove( 'dak-hidden' );
			}
		}
	} );
} )();
