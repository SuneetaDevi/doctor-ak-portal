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

		Array.prototype.forEach.call( root.querySelectorAll( '[data-lab-book-split]' ), function ( form ) {
			wireSplitForm( form );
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

	/*
	 * Custom package (Lab_Bundles): the best tier reached by the tests at one
	 * lab comes off each of them, rounded to whole rupees per test — exactly
	 * as the server charges a doctor's suggestion. Returns { total, percent }.
	 */
	function bundle( prices ) {
		var tiers = settings.bundles && settings.bundles.on ? settings.bundles.tiers || [] : [];
		var percent = 0;
		var total = 0;

		tiers.forEach( function ( tier ) {
			if ( prices.length >= tier.min ) {
				percent = tier.percent;
			}
		} );

		prices.forEach( function ( price ) {
			total += percent && price > 0 ? Math.min( price, Math.max( 0, Math.round( price * ( 100 - percent ) / 100 ) ) ) : price;
		} );

		return { total: total, percent: percent };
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

	/**
	 * Tests at several labs: a lab for each test (the cheapest combination
	 * already chosen; each one changeable to any lab offering it), then for
	 * every lab in use its own lab visit / home collection, day and time.
	 * Posts labs[test_id] = lab_id and schedule[lab_id][collection|date|slot].
	 */
	function wireSplitForm( form ) {
		var dataEl = form.querySelector( '[data-lab-split]' );
		var testsBox = form.querySelector( '[data-lab-split-tests]' );
		var labsBox = form.querySelector( '[data-lab-split-labs]' );
		var address = form.querySelector( '[data-lab-address]' );
		var total = form.querySelector( '[data-lab-total]' );
		var summary = form.querySelector( '[data-lab-split-summary]' );
		var submitButton = form.querySelector( '[data-lab-submit]' );
		var data;

		try {
			data = JSON.parse( dataEl.textContent );
		} catch ( e ) {
			return;
		}

		var labs = {};
		var plan = {};
		var when = {}; // lab_id => { collection, date, slot }.
		var labels = settings.split || {};

		data.labs.forEach( function ( lab ) {
			labs[ lab.id ] = lab;
		} );

		data.tests.forEach( function ( test ) {
			plan[ test.id ] = parseInt( data.plan[ test.id ], 10 ) || 0;
		} );

		function priceAt( labId, testId ) {
			var lab = labs[ labId ];
			var price = lab && lab.prices ? lab.prices[ testId ] : undefined;

			return undefined === price || null === price ? null : parseFloat( price );
		}

		function renderTests() {
			testsBox.innerHTML = '';

			data.tests.forEach( function ( test ) {
				var li = document.createElement( 'li' );
				var name = document.createElement( 'span' );
				var select = document.createElement( 'select' );
				var id = 'dak-lab-order-' + form.querySelector( 'input[name="order_id"]' ).value + '-split-test-' + test.id;
				var label = document.createElement( 'label' );

				li.className = 'dak-lab-split-test';
				label.className = 'dak-lab-split-test-name';
				label.setAttribute( 'for', id );
				label.textContent = test.name;
				name.appendChild( label );

				select.id = id;
				select.setAttribute( 'data-split-test', test.id );

				var offers = data.labs.filter( function ( lab ) {
					return null !== priceAt( lab.id, test.id );
				} ).sort( function ( a, b ) {
					return priceAt( a.id, test.id ) - priceAt( b.id, test.id );
				} );

				if ( ! offers.length ) {
					var none = document.createElement( 'option' );
					none.value = '0';
					none.textContent = labels.noLab || 'Not available online';
					select.appendChild( none );
					select.disabled = true;
				}

				offers.forEach( function ( lab ) {
					var option = document.createElement( 'option' );
					option.value = lab.id;
					option.textContent = lab.name + ( lab.area ? ' (' + lab.area + ')' : '' ) + ' — ' + money( priceAt( lab.id, test.id ) );
					option.selected = plan[ test.id ] === lab.id;
					select.appendChild( option );
				} );

				li.appendChild( name );
				li.appendChild( select );
				testsBox.appendChild( li );
			} );
		}

		// The labs in use, each with its tests, way of giving the sample, day and time.
		function renderLabs() {
			var used = [];

			data.tests.forEach( function ( test ) {
				if ( plan[ test.id ] && -1 === used.indexOf( plan[ test.id ] ) ) {
					used.push( plan[ test.id ] );
				}
			} );

			labsBox.innerHTML = '';

			var sum = 0;
			var anyHome = false;
			var ready = used.length > 0;

			used.forEach( function ( labId ) {
				var lab = labs[ labId ];
				var state = when[ labId ] || ( when[ labId ] = { collection: 'lab', date: '', slot: '' } );
				var section = document.createElement( 'section' );
				var head = document.createElement( 'div' );
				var prices = [];
				var names = [];

				data.tests.forEach( function ( test ) {
					if ( plan[ test.id ] === labId ) {
						prices.push( priceAt( labId, test.id ) || 0 );
						names.push( test.name );
					}
				} );

				// This lab's tests as a custom package of their own.
				var deal = bundle( prices );
				var subtotal = deal.total;

				if ( ! lab.home && 'home' === state.collection ) {
					state.collection = 'lab';
				}

				var methods = lab.methods || {};
				var days = methods[ state.collection ] || [];
				var fee = 'home' === state.collection ? parseFloat( lab.home_fee ) || 0 : 0;

				if ( ! days.some( function ( day ) {
					return day.value === state.date;
				} ) ) {
					state.date = days.length ? days[0].value : '';
				}

				var slots = [];

				days.forEach( function ( day ) {
					if ( day.value === state.date ) {
						slots = day.slots;
					}
				} );

				if ( ! slots.some( function ( slot ) {
					return slot.value === state.slot;
				} ) ) {
					state.slot = slots.length ? slots[0].value : '';
				}

				sum += subtotal + fee;
				anyHome = anyHome || 'home' === state.collection;
				ready = ready && !! state.slot;

				section.className = 'dak-lab-split-lab';
				head.className = 'dak-lab-split-lab-head';
				head.innerHTML = '<strong></strong><span></span><em></em>';
				head.querySelector( 'strong' ).textContent = lab.name;
				head.querySelector( 'span' ).textContent = ( lab.place || lab.area || '' ) + ( names.length ? ' · ' + names.join( ', ' ) : '' );
				head.querySelector( 'em' ).textContent = money( subtotal + fee );

				if ( deal.percent ) {
					var tag = document.createElement( 'b' );
					tag.className = 'dak-lab-tag is-bundle';
					tag.textContent = ( labels.bundle || 'Custom package −%d%' ).replace( '%d', deal.percent );
					head.querySelector( 'span' ).appendChild( document.createTextNode( ' ' ) );
					head.querySelector( 'span' ).appendChild( tag );
				}

				section.appendChild( head );

				var methodsBox = document.createElement( 'div' );
				methodsBox.className = 'dak-lab-pills';
				methodsBox.appendChild( pill( 'dak-lab-pill', 'schedule[' + labId + '][collection]', 'lab', labels.visit || 'Visit the lab', 'lab' === state.collection ) );

				var homePill = pill( 'dak-lab-pill', 'schedule[' + labId + '][collection]', 'home', lab.home ? ( lab.home_fee > 0 ? ( labels.home || 'Home collection' ) + ' +' + money( lab.home_fee ) : ( labels.homeFree || 'Free home collection' ) ) : ( labels.noHome || 'No home collection' ), 'home' === state.collection );
				homePill.querySelector( 'input' ).disabled = ! lab.home;
				methodsBox.appendChild( homePill );
				section.appendChild( methodsBox );

				var daysBox = document.createElement( 'div' );
				daysBox.className = 'dak-lab-days';
				daysBox.setAttribute( 'data-dak-cal-days', '' ); // Shown as a calendar (doctor-ak-date-picker.js).
				daysBox.setAttribute( 'role', 'radiogroup' );
				daysBox.setAttribute( 'aria-label', ( labels.day || 'Day' ) + ' — ' + lab.name );

				days.forEach( function ( day ) {
					daysBox.appendChild( pill( 'dak-lab-day', 'schedule[' + labId + '][date]', day.value, day.label, day.value === state.date ) );
				} );

				section.appendChild( daysBox );

				if ( ! days.length ) {
					var none = document.createElement( 'p' );
					none.className = 'dak-lab-hint';
					none.textContent = labels.noDays || 'No free times in the coming days for this option.';
					section.appendChild( none );
				}

				var slotsBox = document.createElement( 'div' );
				slotsBox.className = 'dak-lab-pills dak-lab-windows';
				slotsBox.setAttribute( 'role', 'radiogroup' );
				slotsBox.setAttribute( 'aria-label', ( labels.time || 'Time' ) + ' — ' + lab.name );

				slots.forEach( function ( slot ) {
					slotsBox.appendChild( pill( 'dak-lab-pill', 'schedule[' + labId + '][slot]', slot.value, slot.label, slot.value === state.slot ) );
				} );

				section.appendChild( slotsBox );
				labsBox.appendChild( section );
			} );

			if ( address ) {
				address.classList.toggle( 'dak-hidden', ! anyHome );
			}

			total.textContent = money( sum );

			if ( summary ) {
				summary.textContent = 1 === used.length ? ( labels.payOne || 'Pay at collection' ) : ( labels.payEach || 'Pay each lab at collection' ) + ' · ' + used.length + ' ' + ( labels.labs || 'labs' );
			}

			if ( submitButton ) {
				submitButton.disabled = ! ready;
			}
		}

		form.addEventListener( 'change', function ( event ) {
			var target = event.target;
			var match = /^schedule\[(\d+)\]\[(collection|date|slot)\]$/.exec( target.name || '' );

			if ( target.hasAttribute( 'data-split-test' ) ) {
				plan[ target.getAttribute( 'data-split-test' ) ] = parseInt( target.value, 10 ) || 0;
				renderLabs();
			} else if ( match ) {
				when[ match[1] ][ match[2] ] = target.value;

				if ( 'slot' !== match[2] ) {
					renderLabs();
				}
			}
		} );

		renderTests();
		renderLabs();

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var fields = { order_id: form.querySelector( 'input[name="order_id"]' ).value };
			var used = {};

			data.tests.forEach( function ( test ) {
				fields[ 'labs[' + test.id + ']' ] = plan[ test.id ];
				used[ plan[ test.id ] ] = true;
			} );

			Object.keys( used ).forEach( function ( labId ) {
				var state = when[ labId ] || {};

				fields[ 'schedule[' + labId + '][collection]' ] = state.collection || 'lab';
				fields[ 'schedule[' + labId + '][date]' ] = state.date || '';
				fields[ 'schedule[' + labId + '][slot]' ] = state.slot || '';
			} );

			var addressField = form.querySelector( 'textarea[name="address"]' );

			if ( addressField ) {
				fields.address = addressField.value;
			}

			if ( submitButton ) {
				submitButton.disabled = true;
				submitButton.setAttribute( 'data-label', submitButton.textContent );
				submitButton.textContent = settings.booking || 'Booking…';
			}

			send( 'doctor_ak_patient_lab_book', fields, form, function () {
				if ( submitButton ) {
					submitButton.disabled = false;
					submitButton.textContent = submitButton.getAttribute( 'data-label' );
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
