/**
 * Doctor AK Portal — staff's "Book lab tests" dialog
 * (templates/modal/admin-lab-booking-modal.php, Dashboard → Lab Tests).
 *
 * Patient → tests and packages (search the catalog) → a lab for each test
 * (the shared "Choose a lab" dialog, doctor-ak-lab-picker.js; or "cheapest
 * labs for me") → either a time per lab (lab visit or home collection, day
 * and slot from that lab's hours) or "Suggest only" for the patient to
 * book. Posts to Admin_Labs::handle_book_ajax(), then goes to the new
 * order in the Orders list. Opens by itself with ?book_patient=ID (the
 * Patients list's "Book lab").
 */
( function () {
	'use strict';

	var settings = window.dakAdminLabBooking || {};
	var labels = settings.labels || {};

	function money( amount ) {
		return 'PKR ' + Math.round( amount ).toLocaleString( 'en-US' );
	}

	function fill( template, value ) {
		return String( template || '' ).replace( '%s', value ).replace( '%d', value );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var modal = document.querySelector( '[data-lab-book-modal]' );

		if ( ! modal ) {
			return;
		}

		var form = modal.querySelector( '[data-lab-book-form]' );
		var data;

		try {
			data = JSON.parse( modal.querySelector( '[data-lab-book-data]' ).textContent );
		} catch ( e ) {
			return;
		}

		var tests = {};
		var packages = {};
		var labs = {};

		data.tests.forEach( function ( test ) {
			tests[ test.id ] = test;
		} );

		// One entry per lab offering a package ("12-3": package 12 at lab 3).
		data.packages.forEach( function ( pack ) {
			packages[ pack.key ] = pack;
		} );

		data.labs.forEach( function ( lab ) {
			labs[ lab.id ] = lab;
		} );

		var patientSelect = form.querySelector( '[name="patient_id"]' );
		var phone = form.querySelector( '[name="phone"]' );
		var search = form.querySelector( '[data-lab-book-search]' );
		var results = form.querySelector( '[data-lab-book-results]' );
		var itemsBox = form.querySelector( '[data-lab-book-items]' );
		var empty = form.querySelector( '[data-lab-book-empty]' );
		var auto = form.querySelector( '[data-lab-book-auto]' );
		var whenBox = form.querySelector( '[data-lab-book-when]' );
		var labsBox = form.querySelector( '[data-lab-book-labs]' );
		var addressBox = form.querySelector( '[data-lab-book-address]' );
		var suggestHint = form.querySelector( '[data-lab-book-suggest-hint]' );
		var total = form.querySelector( '[data-lab-book-total]' );
		var totalNote = form.querySelector( '[data-lab-book-total-note]' );
		var error = form.querySelector( '[data-lab-book-error]' );
		var submit = form.querySelector( '[data-lab-book-submit]' );

		var lines = []; // [ { testId, labId } ] — tests outside the package.
		var pack = null; // The package in the booking, or null.
		var when = {}; // lab_id => { collection, date, slot }.
		var lastFocus = null;

		function mode() {
			var checked = form.querySelector( 'input[name="mode"]:checked' );

			return checked ? checked.value : 'book';
		}

		function priceAt( labId, testId ) {
			var lab = labs[ labId ];
			var price = lab && lab.prices ? lab.prices[ testId ] : undefined;

			return undefined === price || null === price ? null : parseFloat( price );
		}

		function showError( message ) {
			error.textContent = message || '';
			error.classList.toggle( 'dak-hidden', ! message );
		}

		/* Opening ----------------------------------------------------------- */

		function open( patientId ) {
			lastFocus = document.activeElement;

			if ( patientId && patientSelect.querySelector( 'option[value="' + String( patientId ).replace( /\D/g, '' ) + '"]' ) ) {
				patientSelect.value = String( patientId );
				fillPhone();

				if ( window.DAKSearchableSelect && window.DAKSearchableSelect.refresh ) {
					window.DAKSearchableSelect.refresh( patientSelect );
				}
			}

			showError( '' );
			modal.classList.add( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'false' );
			document.body.classList.add( 'dak-modal-open' );

			window.setTimeout( function () {
				( patientSelect.value ? search : modal.querySelector( '.dak-searchable-select-input' ) || patientSelect ).focus();
			}, 30 );
		}

		function close() {
			modal.classList.remove( 'is-open' );
			modal.setAttribute( 'aria-hidden', 'true' );

			if ( ! document.querySelector( '.dak-modal.is-open' ) ) {
				document.body.classList.remove( 'dak-modal-open' );
			}

			if ( lastFocus && lastFocus.focus ) {
				lastFocus.focus();
			}
		}

		document.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-lab-book-open]' ) ) {
				open( 0 );
			}
		} );

		modal.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-lab-book-close]' ) ) {
				close();
			}
		} );

		// Escape: doctor-ak-dashboard-ui.js clicks the top dialog's close button
		// (the lab picker's when it's open over this one).

		function fillPhone() {
			var option = patientSelect.options[ patientSelect.selectedIndex ];

			if ( phone && option ) {
				phone.value = option.getAttribute( 'data-patient-phone' ) || '';
			}
		}

		patientSelect.addEventListener( 'change', fillPhone );

		/* Tests and packages ----------------------------------------------- */

		function hasTest( testId ) {
			return lines.some( function ( line ) {
				return line.testId === testId;
			} ) || ( pack && -1 !== pack.testIds.indexOf( testId ) );
		}

		function renderResults() {
			var words = String( search.value || '' ).toLowerCase().trim().split( /\s+/ ).filter( Boolean );

			results.innerHTML = '';

			if ( ! words.length ) {
				results.hidden = true;
				return;
			}

			function matches( text ) {
				return words.every( function ( word ) {
					return -1 !== text.indexOf( word );
				} );
			}

			var found = [];

			data.packages.forEach( function ( item ) {
				if ( matches( item.search ) ) {
					found.push( { type: 'package', item: item } );
				}
			} );

			data.tests.forEach( function ( item ) {
				if ( matches( item.search ) ) {
					found.push( { type: 'test', item: item } );
				}
			} );

			found.slice( 0, 12 ).forEach( function ( hit ) {
				var li = document.createElement( 'li' );
				var button = document.createElement( 'button' );
				var name = document.createElement( 'strong' );
				var meta = document.createElement( 'span' );

				button.type = 'button';
				button.className = 'dak-lab-book-result';
				button.setAttribute( 'data-add-' + hit.type, 'package' === hit.type ? hit.item.key : hit.item.id );
				name.textContent = hit.item.name;

				if ( 'package' === hit.type ) {
					var lab = labs[ hit.item.lab_id ];
					meta.textContent = ( labels.package || 'Package' ) + ' · ' + ( lab ? lab.name + ' · ' : '' ) + money( hit.item.price );
				} else {
					meta.textContent = null !== hit.item.from && undefined !== hit.item.from ? 'from ' + money( hit.item.from ) : ( labels.notOnline || '' );
					button.disabled = hasTest( hit.item.id );
				}

				button.appendChild( name );
				button.appendChild( meta );
				li.appendChild( button );
				results.appendChild( li );
			} );

			if ( ! found.length ) {
				var none = document.createElement( 'li' );
				none.className = 'dak-lab-book-noresult';
				none.textContent = labels.noMatch || '';
				results.appendChild( none );
			}

			results.hidden = false;
		}

		search.addEventListener( 'input', renderResults );

		function chooseLab( testId, done ) {
			var test = tests[ testId ];
			var current = 0;

			lines.forEach( function ( line ) {
				if ( line.testId === testId ) {
					current = line.labId;
				}
			} );

			if ( ! window.DakLabPicker || null === test.from || undefined === test.from ) {
				done( current );
				return;
			}

			window.DakLabPicker.open( {
				title: fill( labels.chooseFor, test.name ),
				labs: data.labs,
				testIds: [ testId ],
				selected: current,
				skip: 'suggest' === mode() ? labels.skip : '',
				onPick: function ( lab ) {
					done( lab ? lab.id : 0 );
				},
			} );
		}

		results.addEventListener( 'click', function ( event ) {
			var addTest = event.target.closest( '[data-add-test]' );
			var addPack = event.target.closest( '[data-add-package]' );

			if ( addPack ) {
				var chosen = packages[ addPack.getAttribute( 'data-add-package' ) ];

				if ( pack && pack.key !== chosen.key ) {
					showError( labels.onePackage );
					return;
				}

				pack = chosen;

				// The package's own tests aren't charged twice.
				lines = lines.filter( function ( line ) {
					return -1 === pack.testIds.indexOf( line.testId );
				} );

				search.value = '';
				renderResults();
				render();
				return;
			}

			if ( addTest ) {
				var testId = parseInt( addTest.getAttribute( 'data-add-test' ), 10 );

				if ( hasTest( testId ) ) {
					return;
				}

				lines.push( { testId: testId, labId: 0 } );
				search.value = '';
				renderResults();
				render();

				// Then straight to its lab.
				chooseLab( testId, function ( labId ) {
					setLab( testId, labId );
				} );
			}
		} );

		function setLab( testId, labId ) {
			lines.forEach( function ( line ) {
				if ( line.testId === testId ) {
					line.labId = labId;
				}
			} );

			render();
		}

		itemsBox.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest( '[data-remove-test]' );
			var removePack = event.target.closest( '[data-remove-package]' );
			var change = event.target.closest( '[data-choose-lab]' );

			if ( remove ) {
				var id = parseInt( remove.getAttribute( 'data-remove-test' ), 10 );

				lines = lines.filter( function ( line ) {
					return line.testId !== id;
				} );
				render();
			} else if ( removePack ) {
				pack = null;
				render();
			} else if ( change ) {
				var testId = parseInt( change.getAttribute( 'data-choose-lab' ), 10 );

				chooseLab( testId, function ( labId ) {
					setLab( testId, labId );
				} );
			}
		} );

		// The fewest labs that cover the tests, cheapest first (the package's
		// lab counts as already in use).
		auto.addEventListener( 'click', function () {
			var remaining = lines.filter( function ( line ) {
				return null !== tests[ line.testId ].from && undefined !== tests[ line.testId ].from;
			} ).map( function ( line ) {
				return line.testId;
			} );
			var used = pack ? [ pack.lab_id ] : [];
			var plan = {};

			while ( remaining.length ) {
				var best = null;
				var bestKey = null;

				data.labs.forEach( function ( lab ) {
					var covered = remaining.filter( function ( testId ) {
						return null !== priceAt( lab.id, testId );
					} );

					if ( ! covered.length ) {
						return;
					}

					var cost = covered.reduce( function ( sum, testId ) {
						return sum + priceAt( lab.id, testId );
					}, 0 );
					var key = [ covered.length, -1 !== used.indexOf( lab.id ) ? 1 : 0, -cost ];

					if ( ! bestKey || key[0] > bestKey[0] || ( key[0] === bestKey[0] && ( key[1] > bestKey[1] || ( key[1] === bestKey[1] && key[2] > bestKey[2] ) ) ) ) {
						best = lab;
						bestKey = key;
					}
				} );

				if ( ! best ) {
					break;
				}

				used.push( best.id );

				remaining = remaining.filter( function ( testId ) {
					if ( null !== priceAt( best.id, testId ) ) {
						plan[ testId ] = best.id;
						return false;
					}

					return true;
				} );
			}

			lines.forEach( function ( line ) {
				if ( plan[ line.testId ] ) {
					line.labId = plan[ line.testId ];
				}
			} );

			render();
		} );

		/* Rendering ----------------------------------------------------------- */

		function itemRow( name, detail, price, buttons ) {
			var li = document.createElement( 'li' );
			var main = document.createElement( 'span' );
			var strong = document.createElement( 'strong' );
			var small = document.createElement( 'span' );
			var amount = document.createElement( 'span' );

			li.className = 'dak-lab-book-item';
			main.className = 'dak-lab-book-item-main';
			small.className = 'dak-lab-book-item-lab';
			amount.className = 'dak-lab-book-item-price';
			strong.textContent = name;
			small.textContent = detail;
			amount.textContent = null === price ? '' : money( price );
			main.appendChild( strong );
			main.appendChild( small );
			li.appendChild( main );
			li.appendChild( amount );

			buttons.forEach( function ( button ) {
				li.appendChild( button );
			} );

			return li;
		}

		function button( text, attr, value, className, aria ) {
			var el = document.createElement( 'button' );

			el.type = 'button';
			el.className = className;
			el.setAttribute( attr, value );
			el.textContent = text;

			if ( aria ) {
				el.setAttribute( 'aria-label', aria );
			}

			return el;
		}

		// Labs in use, each with its tests (and the package).
		function usedLabs() {
			var used = [];

			if ( pack ) {
				used.push( pack.lab_id );
			}

			lines.forEach( function ( line ) {
				if ( line.labId && -1 === used.indexOf( line.labId ) ) {
					used.push( line.labId );
				}
			} );

			return used;
		}

		function renderSchedule() {
			var used = usedLabs();
			var anyHome = false;

			labsBox.innerHTML = '';

			used.forEach( function ( labId ) {
				var lab = labs[ labId ];

				if ( ! lab ) {
					return;
				}

				var state = when[ labId ] || ( when[ labId ] = { collection: 'lab', date: '', slot: '' } );
				var canHome = lab.home && ( ! pack || pack.lab_id !== labId || pack.home );

				if ( ! canHome && 'home' === state.collection ) {
					state.collection = 'lab';
				}

				var days = ( lab.methods || {} )[ state.collection ] || [];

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

				anyHome = anyHome || 'home' === state.collection;

				var section = document.createElement( 'section' );
				var head = document.createElement( 'div' );
				var names = [];

				if ( pack && pack.lab_id === labId ) {
					names.push( pack.name );
				}

				lines.forEach( function ( line ) {
					if ( line.labId === labId ) {
						names.push( tests[ line.testId ].name );
					}
				} );

				section.className = 'dak-lab-split-lab';
				head.className = 'dak-lab-split-lab-head';
				head.innerHTML = '<strong></strong><span></span>';
				head.querySelector( 'strong' ).textContent = lab.name;
				head.querySelector( 'span' ).textContent = ( lab.place || lab.area || '' ) + ' · ' + names.join( ', ' );
				section.appendChild( head );

				var methods = document.createElement( 'div' );
				methods.className = 'dak-lab-pills';
				methods.appendChild( radio( 'schedule[' + labId + '][collection]', 'lab', labels.visit, 'lab' === state.collection, false ) );
				methods.appendChild( radio( 'schedule[' + labId + '][collection]', 'home', canHome ? ( lab.home_fee > 0 ? labels.home + ' +' + money( lab.home_fee ) : labels.homeFree ) : labels.noHome, 'home' === state.collection, ! canHome ) );
				section.appendChild( methods );

				var dayBox = document.createElement( 'div' );
				dayBox.className = 'dak-lab-days';

				days.forEach( function ( day ) {
					dayBox.appendChild( radio( 'schedule[' + labId + '][date]', day.value, day.label, day.value === state.date, false, 'dak-lab-day' ) );
				} );

				section.appendChild( dayBox );

				if ( ! days.length ) {
					var none = document.createElement( 'p' );
					none.className = 'dak-field-hint';
					none.textContent = labels.noDays;
					section.appendChild( none );
				}

				var slotBox = document.createElement( 'div' );
				slotBox.className = 'dak-lab-pills dak-lab-windows';

				slots.forEach( function ( slot ) {
					slotBox.appendChild( radio( 'schedule[' + labId + '][slot]', slot.value, slot.label, slot.value === state.slot, false ) );
				} );

				section.appendChild( slotBox );
				labsBox.appendChild( section );
			} );

			addressBox.classList.toggle( 'dak-hidden', ! anyHome );
		}

		function radio( name, value, text, on, disabled, className ) {
			var label = document.createElement( 'label' );
			var input = document.createElement( 'input' );
			var span = document.createElement( 'span' );

			label.className = className || 'dak-lab-pill';
			input.type = 'radio';
			input.name = name;
			input.value = value;
			input.checked = on;
			input.disabled = !! disabled;
			span.textContent = text;
			label.appendChild( input );
			label.appendChild( span );

			return label;
		}

		function render() {
			var booking = 'book' === mode();
			var sum = 0;

			itemsBox.innerHTML = '';

			if ( pack ) {
				var packLab = labs[ pack.lab_id ];

				sum += parseFloat( pack.price );
				itemsBox.appendChild( itemRow( ( labels.package || 'Package' ) + ': ' + pack.name, packLab ? packLab.name + ( packLab.area ? ' (' + packLab.area + ')' : '' ) : '', parseFloat( pack.price ), [
					button( '×', 'data-remove-package', pack.id, 'dak-icon-button dak-icon-button-danger', labels.remove + ' ' + pack.name ),
				] ) );
			}

			lines.forEach( function ( line ) {
				var test = tests[ line.testId ];
				var lab = line.labId ? labs[ line.labId ] : null;
				var price = lab ? priceAt( lab.id, test.id ) : null;
				var offered = null !== test.from && undefined !== test.from;
				var buttons = [];

				sum += null === price ? 0 : price;

				if ( offered ) {
					buttons.push( button( lab ? labels.changeLab : labels.chooseLab, 'data-choose-lab', test.id, 'dak-button dak-button-secondary dak-button-sm', ( lab ? labels.changeLab : labels.chooseLab ) + ' — ' + test.name ) );
				}

				buttons.push( button( '×', 'data-remove-test', test.id, 'dak-icon-button dak-icon-button-danger', labels.remove + ' ' + test.name ) );

				itemsBox.appendChild( itemRow(
					test.name,
					lab ? lab.name + ( lab.area ? ' (' + lab.area + ')' : '' ) : ( offered ? ( booking ? labels.noLab : labels.patientPicks ) + ' · from ' + money( test.from ) : labels.notOnline ),
					price,
					buttons
				) );
			} );

			empty.hidden = !! ( pack || lines.length );
			auto.hidden = lines.length < 1;
			whenBox.hidden = ! booking;
			suggestHint.hidden = booking;

			if ( booking ) {
				renderSchedule();

				usedLabs().forEach( function ( labId ) {
					if ( when[ labId ] && 'home' === when[ labId ].collection && labs[ labId ] ) {
						sum += parseFloat( labs[ labId ].home_fee ) || 0;
					}
				} );
			}

			var count = usedLabs().length;

			total.textContent = money( sum );
			totalNote.textContent = count > 1 ? fill( labels.nLabs, count ) : ( 1 === count ? labels.oneLab : '' );
			submit.textContent = booking ? submit.getAttribute( 'data-book' ) || submit.textContent : submit.getAttribute( 'data-suggest' ) || submit.textContent;
		}

		submit.setAttribute( 'data-book', submit.textContent );
		submit.setAttribute( 'data-suggest', settings.suggestLabel || 'Send to the patient' );

		form.addEventListener( 'change', function ( event ) {
			var target = event.target;
			var match = /^schedule\[(\d+)\]\[(collection|date|slot)\]$/.exec( target.name || '' );

			if ( 'mode' === target.name ) {
				render();
			} else if ( match ) {
				when[ match[1] ][ match[2] ] = target.value;

				if ( 'slot' !== match[2] ) {
					render();
				}
			}
		} );

		/* Saving ---------------------------------------------------------- */

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			showError( '' );

			var booking = 'book' === mode();

			if ( ! patientSelect.value ) {
				showError( labels.pickPatient );
				return;
			}

			if ( ! pack && ! lines.length ) {
				showError( labels.pickTests );
				return;
			}

			if ( booking && lines.some( function ( line ) {
				return ! line.labId;
			} ) ) {
				showError( labels.pickLabs );
				return;
			}

			var body = new FormData();

			body.append( 'action', settings.action );
			body.append( 'nonce', settings.nonce );
			body.append( 'patient_id', patientSelect.value );
			body.append( 'mode', booking ? 'book' : 'suggest' );

			lines.forEach( function ( line ) {
				body.append( 'labs[' + line.testId + ']', line.labId || 0 );
			} );

			if ( booking ) {
				if ( pack ) {
					body.append( 'package_id', pack.id );
					body.append( 'package_lab_id', pack.lab_id );
				}

				usedLabs().forEach( function ( labId ) {
					var state = when[ labId ] || {};

					body.append( 'schedule[' + labId + '][collection]', state.collection || 'lab' );
					body.append( 'schedule[' + labId + '][date]', state.date || '' );
					body.append( 'schedule[' + labId + '][slot]', state.slot || '' );
				} );

				body.append( 'address', form.querySelector( '[name="address"]' ).value );
				body.append( 'phone', phone.value );
				body.append( 'paid', ( form.querySelector( 'input[name="paid"]:checked' ) || {} ).value || '0' );
			}

			body.append( 'notes', form.querySelector( '[name="notes"]' ).value );

			submit.disabled = true;

			var label = submit.textContent;
			submit.textContent = labels.saving;

			fetch( settings.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					if ( result && result.success ) {
						window.location.href = result.data.redirect;
						return;
					}

					submit.disabled = false;
					submit.textContent = label;
					showError( ( result && result.data && result.data.message ) || labels.generic );
				} )
				.catch( function () {
					submit.disabled = false;
					submit.textContent = label;
					showError( labels.generic );
				} );
		} );

		render();

		// "Book lab" from the Patients list: open with that patient chosen,
		// then drop the parameter so a reload doesn't reopen it.
		var preset = parseInt( modal.getAttribute( 'data-book-patient' ), 10 ) || 0;

		if ( preset ) {
			open( preset );

			try {
				var params = new URLSearchParams( window.location.search );
				params.delete( 'book_patient' );
				window.history.replaceState( null, '', window.location.pathname + ( params.toString() ? '?' + params.toString() : '' ) + window.location.hash );
			} catch ( e ) {
				// Not essential.
			}
		}
	} );
}() );
