/**
 * Doctor AK Portal — Admin dashboard "Billing" page: create a settlement for
 * the currently-filtered doctor's outstanding balance, and mark an existing
 * settlement Paid/Received. Billing → Labs: the same for a lab, its
 * bookings, and adding bookings paid before labs were connected to Billing.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( ! window.dakAdminBilling ) {
			return;
		}

		var panel = document.getElementById( 'dak-billing-settlement-panel' );
		var createForm = document.getElementById( 'dak-billing-create-settlement-form' );

		if ( createForm && panel ) {
			createForm.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				hide( 'dak-billing-settlement-error' );
				hide( 'dak-billing-settlement-success' );

				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_create_settlement' );
				formData.append( 'nonce', window.dakAdminBilling.nonce );
				formData.append( 'doctor_id', panel.getAttribute( 'data-doctor-id' ) );
				formData.append( 'period_start', valueOf( 'dak-settlement-period-start' ) );
				formData.append( 'period_end', valueOf( 'dak-settlement-period-end' ) );
				formData.append( 'notes', valueOf( 'dak-settlement-notes' ) );

				post( formData ).then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.reload();
						return;
					}
					show( 'dak-billing-settlement-error', errorMessage( result ) );
				} );
			} );
		}

		// Billing → Labs: a settlement for the selected lab.
		var labPanel = document.getElementById( 'dak-lab-settlement-panel' );
		var labForm = document.getElementById( 'dak-lab-create-settlement-form' );

		if ( labForm && labPanel ) {
			labForm.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				hide( 'dak-billing-settlement-error' );

				var submit = labForm.querySelector( 'button[type="submit"]' );
				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_lab_settlement_create' );
				formData.append( 'nonce', window.dakAdminBilling.nonce );
				formData.append( 'lab_id', labPanel.getAttribute( 'data-lab-id' ) );
				formData.append( 'period_start', valueOf( 'dak-lab-settlement-period-start' ) );
				formData.append( 'period_end', valueOf( 'dak-lab-settlement-period-end' ) );
				formData.append( 'notes', valueOf( 'dak-lab-settlement-notes' ) );

				if ( submit ) { submit.disabled = true; }

				post( formData ).then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.reload();
						return;
					}
					if ( submit ) { submit.disabled = false; }
					showError( errorMessage( result ) );
				} );
			} );
		}

		document.querySelectorAll( '.dak-lab-mark-paid, .dak-lab-mark-received' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				hide( 'dak-billing-settlement-error' );

				var formData = new FormData();
				formData.append( 'action', button.classList.contains( 'dak-lab-mark-paid' ) ? 'doctor_ak_admin_lab_settlement_mark_paid' : 'doctor_ak_admin_lab_settlement_mark_received' );
				formData.append( 'nonce', window.dakAdminBilling.nonce );
				formData.append( 'settlement_id', button.getAttribute( 'data-settlement-id' ) );

				button.disabled = true;

				post( formData ).then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.reload();
						return;
					}
					button.disabled = false;
					showError( errorMessage( result ) );
				} );
			} );
		} );

		// Bookings paid before labs were connected to Billing.
		var backfillButton = document.getElementById( 'dak-lab-billing-backfill' );

		if ( backfillButton ) {
			backfillButton.addEventListener( 'click', function () {
				hide( 'dak-billing-settlement-error' );

				var formData = new FormData();
				formData.append( 'action', 'doctor_ak_admin_lab_ledger_backfill' );
				formData.append( 'nonce', window.dakAdminBilling.nonce );

				backfillButton.disabled = true;

				post( formData ).then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.reload();
						return;
					}
					backfillButton.disabled = false;
					showError( errorMessage( result ) );
				} );
			} );
		}

		var detailsModal = document.getElementById( 'dak-billing-details-modal' );
		var detailsClose = document.getElementById( 'dak-billing-details-close' );
		var detailsBody = document.getElementById( 'dak-billing-details-body' );
		var detailsTitle = document.getElementById( 'dak-billing-details-title' );

		if ( detailsModal ) {
			document.querySelectorAll( '.dak-billing-view-details' ).forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					openDetailsModal(
						button.getAttribute( 'data-doctor-id' ),
						button.getAttribute( 'data-clinic-id' ),
						button.getAttribute( 'data-doctor-name' ),
						button.getAttribute( 'data-clinic-name' )
					);
				} );
			} );

			document.querySelectorAll( '.dak-lab-billing-view' ).forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					openLabDetails( button.getAttribute( 'data-lab-id' ), button.getAttribute( 'data-lab-name' ) );
				} );
			} );

			if ( detailsClose ) {
				detailsClose.addEventListener( 'click', closeDetailsModal );
			}

			var detailsOverlay = document.getElementById( 'dak-billing-details-overlay' );

			if ( detailsOverlay ) {
				detailsOverlay.addEventListener( 'click', closeDetailsModal );
			}

			document.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' === event.key && detailsModal.classList.contains( 'is-open' ) ) {
					closeDetailsModal();
				}
			} );
		}

		function openDetailsModal( doctorId, clinicId, doctorName, clinicName ) {
			detailsTitle.textContent = doctorName + ' — ' + clinicName;
			detailsBody.innerHTML = '<p class="dak-empty-state">Loading…</p>';
			detailsModal.classList.add( 'is-open' );
			detailsModal.setAttribute( 'aria-hidden', 'false' );
			document.body.classList.add( 'dak-modal-open' );

			var formData = new FormData();
			formData.append( 'action', 'doctor_ak_admin_get_doctor_clinic_details' );
			formData.append( 'nonce', window.dakAdminBilling.nonce );
			formData.append( 'doctor_id', doctorId );
			formData.append( 'clinic_id', clinicId );
			formData.append( 'date_from', valueOf( 'dak-billing-date-from' ) );
			formData.append( 'date_to', valueOf( 'dak-billing-date-to' ) );

			post( formData ).then( function ( result ) {
				if ( ! result.success ) {
					detailsBody.innerHTML = '<p class="dak-empty-state">' + escapeHtml( errorMessage( result ) ) + '</p>';
					return;
				}

				var items = result.data.items || [];

				if ( 0 === items.length ) {
					detailsBody.innerHTML = '<p class="dak-empty-state">No appointments in this period.</p>';
					return;
				}

				// Its own simple list — not the appointments table's
				// .dak-admin-record-row markup, whose 7-column grid squeezed
				// the service name into a near-zero-width column here.
				var total = 0;
				var count = 0;
				var rows = items.map( function ( item ) {
					total += Number( item.total_amount ) || 0;
					count += Number( item.quantity ) || 0;

					return '<li class="dak-billing-details-item">' +
						'<span class="dak-billing-details-label"><strong>' + escapeHtml( item.label ) + '</strong>' +
						'<span class="dak-billing-details-meta">' + escapeHtml( String( item.quantity ) ) + ' &times; PKR ' + formatNumber( item.avg_price ) + '</span></span>' +
						'<span class="dak-billing-details-amount">PKR ' + formatNumber( item.total_amount ) + '</span>' +
						'</li>';
				} );

				detailsBody.innerHTML = '<ul class="dak-billing-details-list">' + rows.join( '' ) + '</ul>' +
					'<div class="dak-billing-details-total">' +
					'<span>Total <span class="dak-billing-details-meta">(' + count + ( 1 === count ? ' appointment' : ' appointments' ) + ')</span></span>' +
					'<strong>PKR ' + formatNumber( total ) + '</strong>' +
					'</div>';
			} );
		}

		// One lab's outstanding bookings: each with who was paid and what it
		// adds to (or takes off) the lab's balance.
		function openLabDetails( labId, labName ) {
			detailsTitle.textContent = labName + ' — outstanding bookings';
			detailsBody.innerHTML = '<p class="dak-empty-state">Loading…</p>';
			detailsModal.classList.add( 'is-open' );
			detailsModal.setAttribute( 'aria-hidden', 'false' );
			document.body.classList.add( 'dak-modal-open' );

			var formData = new FormData();
			formData.append( 'action', 'doctor_ak_admin_lab_billing_details' );
			formData.append( 'nonce', window.dakAdminBilling.nonce );
			formData.append( 'lab_id', labId );
			formData.append( 'date_from', valueOf( 'dak-billing-date-from' ) );
			formData.append( 'date_to', valueOf( 'dak-billing-date-to' ) );

			post( formData ).then( function ( result ) {
				if ( ! result.success ) {
					detailsBody.innerHTML = '<p class="dak-empty-state">' + escapeHtml( errorMessage( result ) ) + '</p>';
					return;
				}

				var items = result.data.items || [];

				if ( 0 === items.length ) {
					detailsBody.innerHTML = '<p class="dak-empty-state">No outstanding bookings in this period.</p>';
					return;
				}

				var balance = 0;
				var rows = items.map( function ( item ) {
					balance += Number( item.balance ) || 0;

					return '<li class="dak-billing-details-item' + ( item.refund ? ' is-refund' : '' ) + '">' +
						'<span class="dak-billing-details-label"><strong>' + escapeHtml( item.ref ) + ( item.refund ? ' (refund)' : '' ) + '</strong>' +
						'<span class="dak-billing-details-meta">' + escapeHtml( item.patient + ' · ' + item.date + ' · ' + item.via ) + '</span>' +
						'<span class="dak-billing-details-meta">Total ' + money( item.gross ) + ' · Platform ' + money( item.platform ) + ' · Lab ' + money( item.lab ) + '</span>' +
						( item.note ? '<span class="dak-billing-details-meta">' + escapeHtml( item.note ) + '</span>' : '' ) + '</span>' +
						'<span class="dak-billing-details-amount">' + signedMoney( item.balance ) + '</span>' +
						'</li>';
				} );

				detailsBody.innerHTML = '<ul class="dak-billing-details-list">' + rows.join( '' ) + '</ul>' +
					'<div class="dak-billing-details-total">' +
					'<span>' + ( balance >= 0 ? 'Payable to lab' : 'Receivable from lab' ) + ' <span class="dak-billing-details-meta">(+ we owe the lab · – the lab owes us)</span></span>' +
					'<strong>' + money( Math.abs( balance ) ) + '</strong>' +
					'</div>';
			} );
		}

		function money( n ) {
			var value = Number( n ) || 0;
			return ( value < 0 ? '– ' : '' ) + 'PKR ' + formatNumber( Math.abs( value ) );
		}

		function signedMoney( n ) {
			var value = Number( n ) || 0;
			return ( value < 0 ? '– ' : '+ ' ) + 'PKR ' + formatNumber( Math.abs( value ) );
		}

		function showError( message ) {
			show( 'dak-billing-settlement-error', message );

			var el = document.getElementById( 'dak-billing-settlement-error' );

			if ( el && el.scrollIntoView ) {
				el.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			}
		}

		function closeDetailsModal() {
			detailsModal.classList.remove( 'is-open' );
			detailsModal.setAttribute( 'aria-hidden', 'true' );
			document.body.classList.remove( 'dak-modal-open' );
		}

		function escapeHtml( text ) {
			var div = document.createElement( 'div' );
			div.textContent = text;
			return div.innerHTML;
		}

		function formatNumber( n ) {
			return Math.round( n ).toLocaleString();
		}

		document.querySelectorAll( '.dak-billing-mark-paid, .dak-billing-mark-received' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				hide( 'dak-billing-settlement-error' );
				hide( 'dak-billing-settlement-success' );

				var formData = new FormData();
				formData.append( 'action', button.classList.contains( 'dak-billing-mark-paid' ) ? 'doctor_ak_admin_settlement_mark_paid' : 'doctor_ak_admin_settlement_mark_received' );
				formData.append( 'nonce', window.dakAdminBilling.nonce );
				formData.append( 'settlement_id', button.getAttribute( 'data-settlement-id' ) );

				button.disabled = true;

				post( formData ).then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.reload();
						return;
					}
					button.disabled = false;
					show( 'dak-billing-settlement-error', errorMessage( result ) );
				} );
			} );
		} );

		function post( formData ) {
			return fetch( window.dakAdminBilling.ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' } )
				.then( function ( response ) { return response.json(); } )
				.catch( function () {
					return { success: false };
				} );
		}

		function errorMessage( result ) {
			return ( result.data && result.data.message ) || 'Something went wrong. Please try again.';
		}

		function valueOf( id ) {
			var el = document.getElementById( id );
			return el ? el.value : '';
		}

		function hide( id ) {
			var el = document.getElementById( id );
			if ( el ) {
				el.classList.add( 'dak-hidden' );
			}
		}

		function show( id, message ) {
			var el = document.getElementById( id );
			if ( el ) {
				el.textContent = message;
				el.classList.remove( 'dak-hidden' );
			}
		}
	} );
} )();
