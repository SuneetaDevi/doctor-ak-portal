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

		// "Recalculate video payments" (administrators only): preview first,
		// save only on Confirm. The server never changes a settled payment.
		var recalcOpen = document.getElementById( 'dak-video-recalc-open' );
		var recalcModal = document.getElementById( 'dak-video-recalc-modal' );

		if ( recalcOpen && recalcModal ) {
			var recalcBody = document.getElementById( 'dak-video-recalc-body' );
			var recalcConfirm = document.getElementById( 'dak-video-recalc-confirm' );
			var recalcIds = [];

			var recalcData = function ( action ) {
				var formData = new FormData();
				formData.append( 'action', action );
				formData.append( 'nonce', window.dakAdminBilling.nonce );
				formData.append( 'doctor_id', recalcOpen.getAttribute( 'data-doctor-id' ) || '' );
				formData.append( 'date_from', recalcOpen.getAttribute( 'data-date-from' ) || '' );
				formData.append( 'date_to', recalcOpen.getAttribute( 'data-date-to' ) || '' );
				return formData;
			};

			var closeRecalc = function () {
				recalcModal.classList.remove( 'is-open' );
				recalcModal.setAttribute( 'aria-hidden', 'true' );
				document.body.classList.remove( 'dak-modal-open' );
			};

			recalcOpen.addEventListener( 'click', function () {
				recalcIds = [];
				recalcConfirm.disabled = true;
				hide( 'dak-video-recalc-error' );
				recalcBody.innerHTML = '<p class="dak-empty-state">Checkingâ€¦</p>';
				recalcModal.classList.add( 'is-open' );
				recalcModal.setAttribute( 'aria-hidden', 'false' );
				document.body.classList.add( 'dak-modal-open' );

				post( recalcData( 'doctor_ak_admin_video_recalc_preview' ) ).then( function ( result ) {
					if ( ! result.success ) {
						recalcBody.innerHTML = '';
						show( 'dak-video-recalc-error', errorMessage( result ) );
						return;
					}

					recalcIds = result.data.ids || [];
					recalcBody.innerHTML = renderRecalc( result.data );
					recalcConfirm.disabled = 0 === recalcIds.length;
				} );
			} );

			recalcModal.querySelectorAll( '[data-video-recalc-close]' ).forEach( function ( el ) {
				el.addEventListener( 'click', closeRecalc );
			} );

			document.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' === event.key && recalcModal.classList.contains( 'is-open' ) ) {
					closeRecalc();
				}
			} );

			recalcConfirm.addEventListener( 'click', function () {
				if ( 0 === recalcIds.length ) {
					return;
				}

				hide( 'dak-video-recalc-error' );
				recalcConfirm.disabled = true;

				var formData = recalcData( 'doctor_ak_admin_video_recalc_apply' );
				formData.append( 'ids', recalcIds.join( ',' ) );

				post( formData ).then( function ( result ) {
					if ( result.success ) {
						if ( window.dakToast ) { window.dakToast.flash( ( result.data && result.data.message ) || 'Saved' ); }
						window.location.reload();
						return;
					}
					recalcConfirm.disabled = false;
					show( 'dak-video-recalc-error', errorMessage( result ) );
				} );
			} );
		}

		function renderRecalc( data ) {
			var counts = data.counts || {};
			var rows = data.rows || [];
			var ids = data.ids || [];
			var before = ( data.totals && data.totals.before ) || {};
			var after = ( data.totals && data.totals.after ) || {};
			var html = '';

			if ( 0 === ids.length ) {
				html += '<p class="dak-video-recalc-lead">Nothing to change â€” every unsettled video payment here already uses the doctor\'s current video share.</p>';
				html += '<p class="dak-video-recalc-note">' + plural( counts.checked || 0, 'payment', 'payments' ) + ' checked.' + missingNote( counts ) + '</p>';
				return html;
			}

			html += '<p class="dak-video-recalc-lead"><strong>' + plural( ids.length, 'video payment', 'video payments' ) + '</strong> will change. Nothing is saved until you click <strong>Confirm and save</strong>.</p>';

			html += '<table class="dak-video-recalc-totals"><thead><tr><th scope="col"></th><th scope="col">Now</th><th scope="col">After</th><th scope="col">Change</th></tr></thead><tbody>';
			[
				[ 'Doctors\' share', 'doctor' ],
				[ 'Clinic share', 'clinic' ],
				[ 'Platform fee', 'fee' ]
			].forEach( function ( line ) {
				var b = Number( before[ line[ 1 ] ] ) || 0;
				var a = Number( after[ line[ 1 ] ] ) || 0;
				html += '<tr><th scope="row">' + line[ 0 ] + '</th><td>' + money( b ) + '</td><td>' + money( a ) + '</td><td>' + signedMoney( a - b ) + '</td></tr>';
			} );
			html += '</tbody></table>';

			html += '<div class="dak-data-table-wrap"><table class="dak-video-recalc-rows"><thead><tr>' +
				'<th scope="col">Visit</th><th scope="col">Charge</th><th scope="col">Doctor</th><th scope="col">Clinic</th><th scope="col">Fee</th>' +
				'</tr></thead><tbody>';

			rows.forEach( function ( row ) {
				html += '<tr>' +
					'<td><strong>' + escapeHtml( row.ref || ( '#' + row.id ) ) + '</strong><span>' + escapeHtml( row.doctor + ' Â· ' + row.date ) + '</span></td>' +
					'<td>' + money( row.gross ) + '</td>' +
					'<td>' + change( row.before.doctor, row.after.doctor, row.before.share, row.after.share ) + '</td>' +
					'<td>' + change( row.before.clinic, row.after.clinic ) + '</td>' +
					'<td>' + change( row.before.fee, row.after.fee ) + '</td>' +
					'</tr>';
			} );

			html += '</tbody></table></div>';

			if ( ids.length > rows.length ) {
				html += '<p class="dak-video-recalc-note">Showing the first ' + rows.length + ' of ' + ids.length + '. The totals above include all of them.</p>';
			}

			html += '<p class="dak-video-recalc-note">Settled payments are never changed. A backup of the current amounts is saved before anything changes.' + missingNote( counts ) + '</p>';

			return html;
		}

		function change( from, to, fromPct, toPct ) {
			var same = Math.abs( ( Number( from ) || 0 ) - ( Number( to ) || 0 ) ) < 0.005;
			var pct = ( undefined !== fromPct && Math.abs( fromPct - toPct ) >= 0.005 ) ? ' <span>' + Number( fromPct ) + '% â†’ ' + Number( toPct ) + '%</span>' : '';

			if ( same ) {
				return money( to ) + pct;
			}

			return '<s>' + money( from ) + '</s> <strong>' + money( to ) + '</strong>' + pct;
		}

		function missingNote( counts ) {
			var missing = Number( counts.missing ) || 0;
			return missing > 0 ? ' ' + plural( missing, 'payment was', 'payments were' ) + ' skipped because the appointment no longer exists.' : '';
		}

		function plural( n, one, many ) {
			return n + ' ' + ( 1 === n ? one : many );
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
