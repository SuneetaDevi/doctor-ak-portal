/**
 * Doctor AK Portal — CRM screen (admin dashboard section and the doctor
 * dashboard's CRM tab).
 *
 * One list of leads and patients. The simple screen (the default) has the
 * six stages as tabs, a search box and one-click buttons per person ("Not
 * booked", "Came", "No-show", "Undo"). "More tools" adds the rest: extra
 * views, a filter bar with removable chips, saved segments, bulk actions,
 * inline owner, CSV import/export and the Calendar / Timeline layouts,
 * shown
 * as a table, a month calendar (follow-ups can be dragged to another day)
 * or a timeline per person, a side panel per person
 * (summary, details, possible duplicates, email, tasks, notes, timeline), a
 * Tasks list and — for clinic staff — an Emails tab (group emails and
 * templates) with the email composer shown in the side panel, and a
 * "Doctors" chip: the clinic's active doctors, to email one or many.
 *
 * Everything shown comes from Crm_Handler, which re-checks every action:
 * doctors only ever receive their own patients, and the buttons they
 * can't use simply aren't drawn.
 */
( function () {
	'use strict';

	var config = window.dakCrm;
	var root = document.querySelector( '[data-dak-crm]' );

	if ( ! config || ! root ) {
		return;
	}

	var staff = !! config.isStaff;
	var drawer = document.querySelector( '[data-crm-drawer]' );
	var panelBody = drawer.querySelector( '[data-crm-panel-body]' );
	var dialog = document.getElementById( 'dak-crm-dialog' );

	var LAYOUTS = [
		{ id: 'list', label: 'List' },
		{ id: 'calendar', label: 'Calendar' },
		{ id: 'timeline', label: 'Timeline' },
	];

	var savedLayout = '';

	try {
		savedLayout = window.localStorage.getItem( 'dakCrmLayout' ) || '';
	} catch ( e ) {
		savedLayout = '';
	}

	// "More tools": off by default — the simple screen.
	var advanced = false;

	try {
		advanced = '1' === window.localStorage.getItem( 'dakCrmAdvanced' );
	} catch ( e ) {
		advanced = false;
	}

	var state = {
		advanced: advanced,
		layout: advanced && LAYOUTS.some( function ( l ) {
			return l.id === savedLayout;
		} ) ? savedLayout : 'list',
		moreOpen: false,
		// Calendar: the month shown, the day picked, event types switched off.
		cal: { month: String( config.today ).slice( 0, 8 ) + '01', day: config.today, off: { created: true }, events: [], types: [], truncated: false, drag: null },
		// Timeline: days shown and the first day (null = keep today in view).
		gantt: { span: 90, start: null, tasks: [] },
		view: 'all',
		filters: { q: '', stage: '', source: '', doctor: '', owner: '', tag: '', date_from: '', date_to: '', last_visit_from: '', last_visit_to: '', sort: '' },
		page: 1,
		pages: 1,
		total: 0,
		rows: [],
		counts: {},
		selected: {},
		contact: null,
		taskWho: 'mine',
		taskUpcoming: false,
		returnFocus: null,
		segment: '',
		segments: ( config.email && config.email.segments ) || [],
		emailsTab: 'campaigns',
		templates: null,
		sending: {},
	};

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	function h( tag, attrs, kids ) {
		var el = document.createElement( tag );

		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];

			if ( null === v || undefined === v || false === v ) {
				return;
			}

			if ( 'class' === k ) {
				el.className = v;
			} else if ( 'text' === k ) {
				el.textContent = v;
			} else if ( 'value' === k ) {
				el.value = v;
			} else if ( 'checked' === k ) {
				el.checked = !! v;
			} else if ( 'selected' === k ) {
				el.selected = !! v;
			} else if ( 'on' === k.slice( 0, 2 ) ) {
				el.addEventListener( k.slice( 2 ), v );
			} else {
				el.setAttribute( k, true === v ? '' : v );
			}
		} );

		( kids || [] ).forEach( function ( kid ) {
			if ( kid ) {
				el.appendChild( 'string' === typeof kid ? document.createTextNode( kid ) : kid );
			}
		} );

		return el;
	}

	function btn( text, cls, onclick, extra ) {
		var attrs = { type: 'button', class: 'dak-button ' + ( cls || 'dak-button-secondary' ) + ' dak-button-sm', text: text, onclick: onclick };

		Object.keys( extra || {} ).forEach( function ( k ) {
			attrs[ k ] = extra[ k ];
		} );

		return h( 'button', attrs );
	}

	var ICONS = {
		edit: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12.5 3.5l4 4L7 17H3v-4z"/><path d="M11 5l4 4"/></svg>',
		delete: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3.5 5.5h13"/><path d="M8 5.5V3.5h4v2"/><path d="M5 5.5l.8 11h8.4l.8-11"/><path d="M8.5 9v5M11.5 9v5"/></svg>',
		search: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="8.5" cy="8.5" r="5.5"/><path d="M12.6 12.6L17 17"/></svg>',
		filter: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M3 5h14M5.5 10h9M8 15h4"/></svg>',
		list: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M7 5h10M7 10h10M7 15h10"/><path d="M3 5h.01M3 10h.01M3 15h.01" stroke-width="2.4"/></svg>',
		calendar: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4.5" width="14" height="12.5" rx="2"/><path d="M3 8.5h14M7 3v3M13 3v3"/></svg>',
		timeline: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M3 5h8M6 10h10M4 15h6"/></svg>',
		prev: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12.5 4.5L7 10l5.5 5.5"/></svg>',
		next: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7.5 4.5L13 10l-5.5 5.5"/></svg>',
		mail: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2.5" y="4.5" width="15" height="11" rx="2"/><path d="M3 5.5l7 5.5 7-5.5"/></svg>',
		doctor: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="10" cy="6" r="3"/><path d="M4 17c.6-3.2 3-5 6-5s5.4 1.8 6 5"/><path d="M13.5 13.5v2.5M12.25 14.75h2.5"/></svg>',
	};

	/** A decorative icon (the text beside it carries the meaning). */
	function icon( name ) {
		var s = h( 'span', { class: 'dak-crm-ico', 'aria-hidden': 'true' } );

		s.innerHTML = ICONS[ name ];

		return s;
	}

	/**
	 * A small icon-only button (row actions). The label is for screen
	 * readers; the tooltip says the same (or why it's unavailable).
	 */
	function iconBtn( icon, label, tip, onclick, unavailable ) {
		var b = h( 'button', {
			type: 'button',
			class: 'dak-crm-icon-btn is-' + icon,
			'aria-label': label,
			'aria-disabled': unavailable ? 'true' : null,
			title: tip,
			onclick: onclick,
		} );

		b.innerHTML = ICONS[ icon ];

		return b;
	}

	function select( options, value, attrs ) {
		var el = h( 'select', attrs || {} );

		options.forEach( function ( o ) {
			el.appendChild( h( 'option', { value: String( o.id ), text: o.label, selected: String( o.id ) === String( value ) } ) );
		} );

		return el;
	}

	function mapToOptions( map ) {
		return Object.keys( map ).map( function ( k ) {
			return { id: k, label: map[ k ] };
		} );
	}

	var MONTHS = [ 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ];
	var MONTHS_LONG = [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
	var WEEKDAYS = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];

	/** A Date as Y-m-d (local). */
	function ymd( d ) {
		return d.getFullYear() + '-' + ( '0' + ( d.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + d.getDate() ).slice( -2 );
	}

	/** Whole days from Y-m-d $a to Y-m-d $b. */
	function daysBetween( a, b ) {
		return Math.round( ( parse( b ) - parse( a ) ) / 86400000 );
	}

	/** "14:30" → "2:30 pm". */
	function fmtTime( hm ) {
		var m = /^(\d{1,2}):(\d{2})/.exec( String( hm || '' ) );

		if ( ! m ) {
			return '';
		}

		return ( +m[ 1 ] % 12 || 12 ) + ':' + m[ 2 ] + ' ' + ( +m[ 1 ] < 12 ? 'am' : 'pm' );
	}

	function parse( value ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec( String( value || '' ) );

		return m ? new Date( +m[ 1 ], +m[ 2 ] - 1, +m[ 3 ], m[ 4 ] ? +m[ 4 ] : 0, m[ 5 ] ? +m[ 5 ] : 0 ) : null;
	}

	function fmtDate( value ) {
		var d = parse( value );

		return d ? d.getDate() + ' ' + MONTHS[ d.getMonth() ] + ' ' + d.getFullYear() : '';
	}

	function fmtDateTime( value ) {
		var d = parse( value );

		if ( ! d ) {
			return '';
		}

		var hr = d.getHours() % 12 || 12;

		return fmtDate( value ) + ', ' + hr + ':' + ( '0' + d.getMinutes() ).slice( -2 ) + ' ' + ( d.getHours() < 12 ? 'am' : 'pm' );
	}

	function relative( value ) {
		var d = parse( value );
		var today = parse( config.today );

		if ( ! d || ! today ) {
			return '';
		}

		var days = Math.round( ( new Date( today.getFullYear(), today.getMonth(), today.getDate() ) - new Date( d.getFullYear(), d.getMonth(), d.getDate() ) ) / 86400000 );

		if ( 0 === days ) {
			return 'Today';
		}

		if ( 1 === days ) {
			return 'Yesterday';
		}

		if ( days > 1 && days < 7 ) {
			return days + ' days ago';
		}

		return fmtDate( value );
	}

	function money( n ) {
		return 'PKR ' + Number( n || 0 ).toLocaleString( 'en-PK', { maximumFractionDigits: 0 } );
	}

	function addDays( ymd, n ) {
		var d = parse( ymd );
		d.setDate( d.getDate() + n );
		return d.getFullYear() + '-' + ( '0' + ( d.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + d.getDate() ).slice( -2 );
	}

	function staffName( id ) {
		var s = ( config.staff || [] ).filter( function ( o ) {
			return o.id === Number( id );
		} )[ 0 ];

		return s ? s.label : '';
	}

	var flashTimer = null;

	function flash( text, isError ) {
		var el = root.querySelector( '[data-crm-flash]' );

		clearTimeout( flashTimer );
		el.textContent = text || '';
		el.hidden = ! text;
		el.classList.toggle( 'is-error', !! isError );
		el.setAttribute( 'role', isError ? 'alert' : 'status' );

		if ( text && ! isError ) {
			flashTimer = setTimeout( function () {
				flash( '' );
			}, 6000 );
		}
	}

	function post( op, fields, button ) {
		var body = new FormData();
		body.append( 'action', 'doctor_ak_crm' );
		body.append( 'nonce', config.nonce );
		body.append( 'op', op );

		Object.keys( fields || {} ).forEach( function ( k ) {
			var v = fields[ k ];

			if ( Array.isArray( v ) ) {
				if ( ! v.length ) {
					body.append( k + '[]', '' );
				}

				v.forEach( function ( item ) {
					body.append( k + '[]', item );
				} );
			} else if ( null !== v && undefined !== v ) {
				body.append( k, v );
			}
		} );

		if ( button ) {
			button.disabled = true;
		}

		return fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.catch( function () {
				return { success: false, data: { message: 'Something went wrong. Please check your connection and try again.' } };
			} )
			.then( function ( res ) {
				if ( button ) {
					button.disabled = false;
				}

				res = res || { success: false, data: {} };

				if ( ! res.success ) {
					flash( ( res.data && res.data.message ) || 'Something went wrong.', true );
				}

				return res;
			} );
	}

	/** Call / WhatsApp links; a click is noted as a reach-out (Reports). */
	function reachLinks( c, cls ) {
		if ( ! c.phone ) {
			return null;
		}

		var log = function ( mode ) {
			return function () {
				post( 'reach', { id: c.id, mode: mode } );
			};
		};

		return h( 'span', { class: 'dak-crm-reach' + ( cls ? ' ' + cls : '' ) }, [
			h( 'a', { href: 'tel:' + c.phone.replace( /[^0-9+]/g, '' ), text: c.phone, title: 'Call ' + c.name, onclick: log( 'call' ) } ),
			c.whatsapp ? h( 'a', { href: 'https://wa.me/' + c.whatsapp, target: '_blank', rel: 'noopener noreferrer', class: 'dak-crm-wa', text: 'WhatsApp', title: 'WhatsApp ' + c.name, onclick: log( 'whatsapp' ) } ) : null,
		] );
	}

	/** "★ High priority" (staff), with the reasons as a tooltip. */
	function priorityTag( c ) {
		var p = ( c.summary || {} ).priority;

		if ( ! p || ! p.high || ( c.flags || [] ).indexOf( 'priority' ) === -1 ) {
			return null;
		}

		return h( 'span', { class: 'dak-crm-flag is-priority', title: p.reasons.map( function ( x ) {
			return x.label;
		} ).join( ' · ' ), text: '★ High priority' } );
	}

	function stagePill( stage ) {
		return h( 'span', { class: 'dak-crm-stage is-' + stage, text: config.stages[ stage ] || stage } );
	}

	/** "Thu 1 Jan, 10:30 am" (the year only when it isn't this year). */
	function fmtShort( value ) {
		var d = parse( value );
		var today = parse( config.today );

		if ( ! d ) {
			return '';
		}

		return WEEKDAYS[ d.getDay() ].slice( 0, 3 ) + ' ' + d.getDate() + ' ' + MONTHS[ d.getMonth() ] + ( today && d.getFullYear() !== today.getFullYear() ? ' ' + d.getFullYear() : '' ) + ', ' + fmtTime( ( '0' + d.getHours() ).slice( -2 ) + ':' + ( '0' + d.getMinutes() ).slice( -2 ) );
	}

	/** "Added today", "Added 3 days ago", "Added 1 Dec 2026". */
	function since( prefix, value ) {
		var r = relative( value );

		if ( ! r ) {
			return '';
		}

		return prefix + ' ' + ( /^\d/.test( r ) ? r : r.charAt( 0 ).toLowerCase() + r.slice( 1 ) );
	}

	/**
	 * One line on where the person stands: the booking that decides their
	 * stage, or how long they've been a lead.
	 */
	function stageNote( c ) {
		var cur = c.current;

		if ( cur && cur.walkIn ) {
			return since( 'Walk-in visit', cur.at );
		}

		if ( cur ) {
			var when = fmtShort( cur.at ) + ( cur.doctor ? ' · ' + cur.doctor : '' );

			if ( 'no_show' === c.stage ) {
				return 'Missed ' + when + ( cur.markedBy ? ' · marked by ' + cur.markedBy : '' );
			}

			if ( 'converted' === c.stage ) {
				return 'Visited ' + when + ( 'attended' === cur.mark && cur.markedBy ? ' · “Came” marked by ' + cur.markedBy : '' );
			}

			if ( 'not_converted' === c.stage ) {
				return 'Not checked in · ' + when;
			}

			return when;
		}

		if ( 'not_booked' === c.stage ) {
			return c.lostReason ? 'Reason: ' + c.lostReason : since( 'Since', c.stageChangedAt );
		}

		if ( 'new' === c.stage ) {
			return since( 'Added', c.createdAt );
		}

		return '';
	}

	/**
	 * The one-click buttons for where a person is:
	 * - New lead → "Not booked" (staff);
	 * - a booking whose time has started → "Came" / "No-show";
	 * - a mark someone made → "Undo";
	 * - in the panel only, Not booked → "Back to New lead".
	 *
	 * @param {Object}   c     Contact.
	 * @param {Function} done  Gets the server's answer.
	 * @param {boolean}  panel In the side panel (shows the extra button).
	 * @return {Element[]}
	 */
	function stageActions( c, done, panel ) {
		var out = [];
		var cur = c.current;

		function mark( outcome, label, cls, tip ) {
			return btn( label, cls, function ( e ) {
				post( 'outcome', { id: c.id, appointment_id: cur.id, outcome: outcome }, e.currentTarget ).then( done );
			}, { title: tip } );
		}

		if ( cur && cur.id && cur.canMark ) {
			if ( 'no_show' === cur.mark ) {
				out.push( mark( '', 'Undo no-show', 'dak-button-secondary', 'Remove the no-show mark' ) );
			} else if ( 'attended' === cur.mark ) {
				out.push( mark( '', 'Undo “Came”', 'dak-button-secondary', 'Remove the “Came” mark' ) );
			} else if ( 'booked' === c.stage || 'not_converted' === c.stage ) {
				out.push( mark( 'attended', 'Came', 'dak-button-primary dak-crm-came', 'They came (seen without a check-in) — Converted' ) );
				out.push( mark( 'no_show', 'No-show', 'dak-button-secondary dak-crm-noshow', 'They didn’t come for ' + fmtShort( cur.at ) ) );
			}
		}

		if ( staff && c.canStage && 'new' === c.stage ) {
			out.push( btn( 'Not booked', 'dak-button-secondary', function ( e ) {
				post( 'update', { id: c.id, stage: 'not_booked' }, e.currentTarget ).then( done );
			}, { title: 'They didn’t book — move them to Not booked' } ) );
		}

		if ( panel && staff && c.canStage && 'not_booked' === c.stage ) {
			out.push( btn( 'Back to New lead', 'dak-button-secondary', function ( e ) {
				post( 'update', { id: c.id, stage: 'new' }, e.currentTarget ).then( done );
			} ) );
		}

		return out;
	}

	/** After a one-click action in the table. */
	function rowDone( res ) {
		if ( res.success ) {
			flash( 'Saved.' === res.data.message && res.data.contact ? 'Moved to ' + config.stages[ res.data.contact.stage ] + '.' : res.data.message );
			load();
		}
	}

	/**
	 * Admins, once: move everyone to the simpler stages. A preview first
	 * (nothing saved), then the update in batches.
	 */
	function stagesBanner() {
		if ( ! config.canUpdateStages || config.stagesDone ) {
			return;
		}

		var box = h( 'div', { class: 'dak-crm-stages-banner', role: 'region', 'aria-label': 'Update stages' } );
		var body = h( 'div', { class: 'dak-crm-stages-body' } );
		var actions = h( 'div', { class: 'dak-crm-actions' } );

		box.appendChild( h( 'h2', { text: 'Update everyone to the new stages' } ) );
		box.appendChild( body );
		box.appendChild( actions );
		root.insertBefore( box, root.querySelector( '.dak-crm-switch' ) );

		function intro() {
			body.textContent = '';
			actions.textContent = '';
			body.appendChild( h( 'p', { text: 'The CRM now has six stages: ' + Object.keys( config.stages ).map( function ( k ) {
				return config.stages[ k ];
			} ).join( ', ' ) + '. A no-show is only ever marked by a person. People added before this change keep their old stage until you update them, so some may show “Booked” after their appointment has passed.' } ) );
			body.appendChild( h( 'p', { class: 'dak-crm-help', text: 'Preview first: it shows what would change and saves nothing.' } ) );
			actions.appendChild( btn( 'Preview the update', 'dak-button-primary', preview ) );
		}

		function preview( e ) {
			var counts = {};
			var changes = {};
			var checked = 0;
			var button = e.currentTarget;

			button.disabled = true;
			body.appendChild( h( 'p', { class: 'dak-crm-help', 'aria-live': 'polite', text: 'Checking…' } ) );

			( function step( after ) {
				post( 'stages_preview', { after: after } ).then( function ( res ) {
					if ( ! res.success ) {
						button.disabled = false;
						return;
					}

					checked += res.data.checked;
					Object.keys( res.data.counts ).forEach( function ( k ) {
						counts[ k ] = ( counts[ k ] || 0 ) + res.data.counts[ k ];
					} );
					Object.keys( res.data.changes ).forEach( function ( k ) {
						changes[ k ] = ( changes[ k ] || 0 ) + res.data.changes[ k ];
					} );

					if ( res.data.done ) {
						showPreview( checked, counts, changes );
					} else {
						body.lastChild.textContent = 'Checking… ' + checked + ' people so far.';
						step( res.data.last_id );
					}
				} );
			}( 0 ) );
		}

		function showPreview( checked, counts, changes ) {
			var moving = 0;

			body.textContent = '';
			actions.textContent = '';

			Object.keys( changes ).forEach( function ( k ) {
				moving += changes[ k ];
			} );

			body.appendChild( h( 'p', { text: checked + ' people checked. ' + ( moving ? moving + ' would move to a different stage:' : 'Nobody would change stage.' ) } ) );

			if ( moving ) {
				body.appendChild( h( 'ul', { class: 'dak-crm-stages-list' }, Object.keys( changes ).sort( function ( a, b ) {
					return changes[ b ] - changes[ a ];
				} ).map( function ( k ) {
					var p = k.split( '|' );

					return h( 'li', {}, [ stagePill( p[ 0 ] ), ' → ', stagePill( p[ 1 ] ), h( 'strong', { text: String( changes[ k ] ) } ) ] );
				} ) ) );
			}

			body.appendChild( h( 'p', { class: 'dak-crm-help', text: 'After the update: ' + Object.keys( config.stages ).map( function ( s ) {
				return config.stages[ s ] + ' ' + ( counts[ s ] || 0 );
			} ).join( ' · ' ) + '. Their notes, tasks and bookings aren’t touched; each move is noted in the person’s history. From then on stages are re-checked every hour.' } ) );

			actions.appendChild( btn( moving ? 'Update ' + checked + ' people' : 'Finish the update', 'dak-button-primary', apply ) );
			actions.appendChild( btn( 'Not now', 'dak-button-secondary', intro ) );
		}

		function apply( e ) {
			var done = 0;

			actions.textContent = '';
			body.textContent = '';
			body.appendChild( h( 'p', { 'aria-live': 'polite', text: 'Updating…' } ) );
			e.currentTarget.disabled = true;

			( function step( after ) {
				post( 'stages_apply', { after: after } ).then( function ( res ) {
					if ( ! res.success ) {
						body.firstChild.textContent = 'The update stopped. Reload the page to try again.';
						return;
					}

					done += res.data.updated;

					if ( res.data.done ) {
						config.stagesDone = true;
						box.remove();
						flash( 'Stages updated for ' + done + ' people.' );
						load();
					} else {
						body.firstChild.textContent = 'Updating… ' + done + ' people so far.';
						step( res.data.last_id );
					}
				} );
			}( 0 ) );
		}

		intro();
	}

	function tagChips( tags ) {
		return h( 'span', { class: 'dak-crm-tags' }, ( tags || [] ).map( function ( t ) {
			return h( 'span', { class: 'dak-crm-tag', text: t } );
		} ) );
	}

	/* ------------------------------------------------------------------
	 * First run: import existing patients, bookings and requests
	 * ---------------------------------------------------------------- */

	function importExisting( done ) {
		var box = root.querySelector( '[data-crm-import]' );

		box.hidden = false;
		box.textContent = 'Setting up the CRM: bringing in existing patients, bookings and service requests…';

		( function step() {
			post( 'sync', {} ).then( function ( res ) {
				if ( ! res.success ) {
					box.textContent = 'Couldn’t finish bringing in existing records. Reload the page to continue where it stopped.';
					return;
				}

				var labels = { patients: 'patients', appointments: 'bookings', requests: 'service requests' };

				if ( res.data.done ) {
					box.hidden = true;
					config.imported = true;
					done();
				} else {
					box.textContent = 'Setting up the CRM: ' + res.data.imported + ' records brought in so far (now: ' + ( labels[ res.data.phase ] || res.data.phase ) + ')…';
					step();
				}
			} );
		}() );
	}

	/* ------------------------------------------------------------------
	 * Head actions, views, filters
	 * ---------------------------------------------------------------- */

	function renderHeadActions() {
		var box = root.querySelector( '[data-crm-head-actions]' );

		box.textContent = '';

		if ( ! staff ) {
			return;
		}

		if ( state.advanced ) {
			box.appendChild( btn( 'Import CSV', 'dak-button-secondary', function ( e ) {
				openImport( e.currentTarget );
			} ) );
			box.appendChild( btn( 'Export CSV', 'dak-button-secondary', exportCsv ) );
		}

		box.appendChild( btn( '+ Add lead', 'dak-button-primary', openAddDialog ) );
	}

	function renderViews() {
		var box = root.querySelector( '[data-crm-views]' );

		box.textContent = '';

		Object.keys( config.views ).forEach( function ( key ) {
			var on = key === state.view;
			var n = state.counts[ key ];

			box.appendChild( h( 'button', {
				type: 'button',
				role: 'tab',
				class: 'dak-crm-view' + ( config.stages[ key ] ? ' is-stage is-' + key : '' ) + ( on ? ' is-active' : '' ),
				'aria-selected': on ? 'true' : 'false',
				title: ( config.stageHints || {} )[ key ] || null,
				onclick: function () {
					state.view = key;
					state.page = 1;
					state.selected = {};

					if ( state.segment ) {
						state.segment = '';
						renderFilters();
					}

					load();
				},
			}, [ config.views[ key ], undefined === n ? null : h( 'span', { class: 'dak-crm-count', text: String( n ) } ) ] ) );
		} );

		// What the chosen tab means, in one line.
		var hint = root.querySelector( '[data-crm-view-hint]' );
		var hintText = config.stages[ state.view ] ? ( config.stageHints || {} )[ state.view ] || '' : '';

		if ( hint ) {
			hint.hidden = ! hintText;
			hint.className = 'dak-crm-view-hint' + ( config.stages[ state.view ] ? ' is-' + state.view : '' );
			hint.textContent = hintText;
		}

		// Staff: the clinic's doctors — a different list, set apart.
		if ( staff && state.advanced ) {
			var docsOn = 'doctors' === state.view;

			box.appendChild( h( 'span', { class: 'dak-crm-view-sep', 'aria-hidden': 'true' } ) );
			box.appendChild( h( 'button', {
				type: 'button',
				role: 'tab',
				class: 'dak-crm-view is-doctors' + ( docsOn ? ' is-active' : '' ),
				'aria-selected': docsOn ? 'true' : 'false',
				title: 'Your panel doctors — to email them',
				onclick: function () {
					if ( 'doctors' === state.view ) {
						return;
					}

					state.view = 'doctors';
					state.selected = {};
					renderBulk();
					loadDoctors();
				},
			}, [ icon( 'doctor' ), 'Doctors', docs.list ? h( 'span', { class: 'dak-crm-count', text: String( docs.list.length ) } ) : null ] ) );
		}
	}

	/** List / Calendar / Timeline switch, next to the saved views. */
	function renderLayouts() {
		var box = root.querySelector( '[data-crm-layouts]' );

		box.textContent = '';

		( state.advanced ? LAYOUTS : [] ).forEach( function ( l ) {
			var on = l.id === state.layout;

			box.appendChild( h( 'button', {
				type: 'button',
				class: 'dak-crm-layout' + ( on ? ' is-active' : '' ),
				'aria-pressed': on ? 'true' : 'false',
				onclick: function () {
					setLayout( l.id );
				},
			}, [ icon( l.id ), h( 'span', { text: l.label } ) ] ) );
		} );

		box.appendChild( h( 'button', {
			type: 'button',
			class: 'dak-crm-layout dak-crm-tools' + ( state.advanced ? ' is-active' : '' ),
			'aria-pressed': state.advanced ? 'true' : 'false',
			title: state.advanced ? 'Back to the simple screen' : 'Filters, calendar, timeline, owners, tags, segments, bulk actions and CSV',
			onclick: function () {
				setAdvanced( ! state.advanced );
			},
		}, [ icon( 'filter' ), h( 'span', { text: 'More tools' } ) ] ) );
	}

	/** Turns "More tools" on or off (remembered in this browser). */
	function setAdvanced( on ) {
		state.advanced = on;

		try {
			window.localStorage.setItem( 'dakCrmAdvanced', on ? '1' : '0' );
		} catch ( e ) {
			// Private browsing: the choice just isn't remembered.
		}

		if ( ! on ) {
			// The simple screen shows stages, search and doctor only, so
			// nothing it can't show stays applied.
			Object.keys( state.filters ).forEach( function ( k ) {
				if ( 'q' !== k && 'doctor' !== k ) {
					state.filters[ k ] = '';
				}
			} );
			state.segment = '';
			state.moreOpen = false;
			state.layout = 'list';

			if ( 'doctors' === state.view ) {
				state.view = 'all';
			}
		}

		state.selected = {};
		state.page = 1;
		renderHeadActions();
		renderLayouts();
		renderFilters();
		load();
	}

	function setLayout( id ) {
		if ( id === state.layout ) {
			return;
		}

		state.layout = id;
		state.page = 1;
		state.selected = {};

		try {
			window.localStorage.setItem( 'dakCrmLayout', id );
		} catch ( e ) {
			// Private browsing: the choice just isn't remembered.
		}

		renderLayouts();
		renderFilters();
		load();
	}

	var SORTS = [
		{ id: '', label: 'Sort: Recommended' },
		{ id: 'activity', label: 'Sort: Latest activity' },
		{ id: 'follow_up', label: 'Sort: Follow-up date' },
		{ id: 'name', label: 'Sort: Name (A–Z)' },
		{ id: 'created', label: 'Sort: Newest added' },
	];

	/** "1 Dec 2026 – 31 Dec 2026", "from 1 Dec 2026", "until 31 Dec 2026". */
	function rangeText( from, to ) {
		if ( from && to ) {
			return fmtDate( from ) + ' – ' + fmtDate( to );
		}

		return from ? 'from ' + fmtDate( from ) : 'until ' + fmtDate( to );
	}

	/**
	 * The filters in use, in words, each with the filter keys that clear it
	 * (for the chips under the filter bar).
	 */
	function activeFilters() {
		var f = state.filters;
		var out = [];
		var label = function ( list, id ) {
			var o = ( list || [] ).filter( function ( x ) {
				return String( x.id ) === String( id );
			} )[ 0 ];

			return o ? o.label : '';
		};

		if ( f.q ) {
			out.push( { keys: [ 'q' ], text: 'Search: “' + f.q + '”' } );
		}

		if ( f.stage ) {
			out.push( { keys: [ 'stage' ], text: 'Stage: ' + ( config.stages[ f.stage ] || f.stage ) } );
		}

		if ( f.source ) {
			out.push( { keys: [ 'source' ], text: 'Source: ' + ( config.sources[ f.source ] || f.source ) } );
		}

		if ( f.doctor ) {
			out.push( { keys: [ 'doctor' ], text: label( config.doctors, f.doctor ) || 'Doctor' } );
		}

		if ( '' !== String( f.owner ) ) {
			out.push( { keys: [ 'owner' ], text: 'Owner: ' + ( staffName( f.owner ) || 'Unassigned' ) } );
		}

		if ( f.tag ) {
			out.push( { keys: [ 'tag' ], text: 'Tag: ' + f.tag } );
		}

		if ( f.date_from || f.date_to ) {
			out.push( { keys: [ 'date_from', 'date_to' ], text: 'Added ' + rangeText( f.date_from, f.date_to ), more: true } );
		}

		if ( f.last_visit_from || f.last_visit_to ) {
			out.push( { keys: [ 'last_visit_from', 'last_visit_to' ], text: 'Last visit ' + rangeText( f.last_visit_from, f.last_visit_to ), more: true } );
		}

		return out;
	}

	/**
	 * The filter bar: search, the three filters people use most, "More
	 * filters" (owner, tag, date ranges, saved segments) and sorting, with
	 * the filters in use shown underneath as removable chips.
	 */
	function renderFilters() {
		var form = root.querySelector( '[data-crm-filters]' );
		var timer = null;
		var controls = {};
		var segmentSelect = null;
		var deleteSegmentBtn = null;

		form.textContent = '';
		form.onsubmit = function ( e ) {
			e.preventDefault();
		};

		function changed( key, value ) {
			state.filters[ key ] = value;
			state.page = 1;
			state.selected = {};
			// Edited filters are no longer the saved segment.
			state.segment = '';
			sync();
			load();
		}

		function quick( key, anyLabel, options, label ) {
			var s = select( [ { id: '', label: anyLabel } ].concat( options ), state.filters[ key ], { class: 'dak-crm-input dak-crm-quick', 'aria-label': label } );

			s.addEventListener( 'change', function () {
				changed( key, s.value );
			} );
			controls[ key ] = s;

			return s;
		}

		/* Main bar ---------------------------------------------------- */
		var search = h( 'input', {
			type: 'search',
			class: 'dak-crm-input dak-crm-search-input',
			placeholder: staff ? 'Search by name, phone or email' : 'Search your patients',
			'aria-label': 'Search people',
			value: state.filters.q,
		} );

		search.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( function () {
				changed( 'q', search.value.trim() );
			}, 300 );
		} );
		controls.q = search;

		// The stages are the tabs above, so no stage filter here.
		var bar = h( 'div', { class: 'dak-crm-toolbar' }, [
			h( 'div', { class: 'dak-crm-search' }, [ icon( 'search' ), search ] ),
			staff ? quick( 'doctor', 'All doctors', config.doctors, 'Doctor' ) : null,
			quick( 'source', 'All sources', mapToOptions( config.sources ), 'Source' ),
		] );

		var badge = h( 'span', { class: 'dak-crm-more-count' } );
		var moreBtn = h( 'button', {
			type: 'button',
			class: 'dak-crm-more-btn',
			'aria-expanded': state.moreOpen ? 'true' : 'false',
			'aria-controls': 'dak-crm-more',
			onclick: function () {
				state.moreOpen = ! state.moreOpen;
				more.hidden = ! state.moreOpen;
				moreBtn.setAttribute( 'aria-expanded', state.moreOpen ? 'true' : 'false' );
			},
		}, [ icon( 'filter' ), h( 'span', { text: 'More filters' } ), badge ] );

		if ( state.advanced ) {
			bar.appendChild( moreBtn );
		}

		bar.appendChild( h( 'span', { class: 'dak-crm-toolbar-gap' } ) );

		// Sorting means nothing on the calendar.
		if ( state.advanced && 'calendar' !== state.layout ) {
			var sort = select( SORTS, state.filters.sort, { class: 'dak-crm-input dak-crm-quick dak-crm-sort', 'aria-label': 'Sort by' } );

			sort.addEventListener( 'change', function () {
				changed( 'sort', sort.value );
			} );
			bar.appendChild( sort );
		}

		form.appendChild( bar );

		/* More filters ------------------------------------------------ */
		var more = h( 'div', { class: 'dak-crm-more', id: 'dak-crm-more', hidden: ! state.moreOpen } );

		function group( label, kids, cls ) {
			return h( 'div', { class: 'dak-crm-more-field' + ( cls ? ' ' + cls : '' ), role: 'group', 'aria-label': label }, [ h( 'span', { class: 'dak-crm-more-label', 'aria-hidden': 'true', text: label } ) ].concat( kids ) );
		}

		function dateInput( key, label ) {
			var d = h( 'input', { type: 'date', class: 'dak-crm-input', 'aria-label': label, value: state.filters[ key ] } );

			d.addEventListener( 'change', function () {
				changed( key, d.value );
			} );
			controls[ key ] = d;

			return d;
		}

		if ( staff ) {
			more.appendChild( group( 'Owner', [ quick( 'owner', 'Anyone', [ { id: '0', label: 'Unassigned' } ].concat( config.staff ), 'Owner' ) ] ) );
		}

		if ( ( config.tags || [] ).length ) {
			more.appendChild( group( 'Tag', [ quick( 'tag', 'Any tag', config.tags.map( function ( t ) {
				return { id: t, label: t };
			} ), 'Tag' ) ] ) );
		}

		more.appendChild( group( 'Added to the CRM', [ h( 'span', { class: 'dak-crm-range' }, [
			dateInput( 'date_from', 'Added from' ),
			h( 'span', { class: 'dak-crm-range-sep', 'aria-hidden': 'true', text: 'to' } ),
			dateInput( 'date_to', 'Added to' ),
		] ) ], 'is-wide' ) );

		more.appendChild( group( 'Last visit', [ h( 'span', { class: 'dak-crm-range' }, [
			dateInput( 'last_visit_from', 'Last visit from' ),
			h( 'span', { class: 'dak-crm-range-sep', 'aria-hidden': 'true', text: 'to' } ),
			dateInput( 'last_visit_to', 'Last visit to' ),
		] ) ], 'is-wide' ) );

		if ( staff ) {
			segmentSelect = select( [ { id: '', label: state.segments.length ? 'Choose a saved segment…' : 'None saved yet' } ].concat( state.segments.map( function ( s ) {
				return { id: s.id, label: s.name };
			} ) ), state.segment, { class: 'dak-crm-input', 'aria-label': 'Saved segment' } );

			segmentSelect.addEventListener( 'change', function () {
				var seg = state.segments.filter( function ( s ) {
					return s.id === segmentSelect.value;
				} )[ 0 ];

				Object.keys( state.filters ).forEach( function ( k ) {
					state.filters[ k ] = seg && seg.filters[ k ] ? seg.filters[ k ] : '';
				} );
				state.segment = seg ? seg.id : '';
				// A segment saved on a view that no longer exists opens on All.
				state.view = seg && config.views[ seg.view ] ? seg.view : 'all';
				state.page = 1;
				state.selected = {};
				renderFilters();
				load();
			} );

			deleteSegmentBtn = btn( 'Delete', 'dak-button-secondary', deleteSegment, { hidden: ! state.segment, 'aria-label': 'Delete this saved segment' } );

			more.appendChild( group( 'Saved segments', [ h( 'span', { class: 'dak-crm-segment-row' }, [
				segmentSelect,
				deleteSegmentBtn,
				btn( 'Save current filters', 'dak-button-secondary', saveSegment ),
			] ) ], 'is-wide' ) );
		}

		if ( state.advanced ) {
			form.appendChild( more );
		}

		/* Chips ------------------------------------------------------- */
		var chips = h( 'div', { class: 'dak-crm-fchips', role: 'group', 'aria-label': 'Filters in use' } );

		form.appendChild( chips );

		function clearAll() {
			Object.keys( state.filters ).forEach( function ( k ) {
				state.filters[ k ] = '';
			} );
			state.segment = '';
			state.page = 1;
			state.selected = {};
			renderFilters();
			load();
			root.querySelector( '.dak-crm-search-input' ).focus();
		}

		function renderChips() {
			var list = activeFilters();
			var seg = state.segments.filter( function ( s ) {
				return s.id === state.segment;
			} )[ 0 ];

			chips.textContent = '';
			chips.hidden = ! list.length && ! seg;

			if ( seg ) {
				chips.appendChild( h( 'span', { class: 'dak-crm-fchip is-segment', text: 'Segment: ' + seg.name } ) );
			}

			list.forEach( function ( item, i ) {
				chips.appendChild( h( 'button', {
					type: 'button',
					class: 'dak-crm-fchip',
					'aria-label': 'Remove filter: ' + item.text,
					onclick: function () {
						item.keys.forEach( function ( k ) {
							state.filters[ k ] = '';
						} );
						state.segment = '';
						state.page = 1;
						state.selected = {};
						renderFilters();
						load();

						// Keep keyboard users in the chip row.
						var left = root.querySelectorAll( '.dak-crm-fchips .dak-crm-fchip' );
						var next = left[ Math.min( i, left.length - 1 ) ] || root.querySelector( '.dak-crm-search-input' );
						next.focus();
					},
				}, [ h( 'span', { text: item.text } ), h( 'span', { class: 'dak-crm-fchip-x', 'aria-hidden': 'true', text: '×' } ) ] ) );
			} );

			if ( list.length || seg ) {
				chips.appendChild( h( 'button', { type: 'button', class: 'dak-crm-fchip-clear', text: 'Clear all', onclick: clearAll } ) );
			}
		}

		/** Highlights filters in use, counts the hidden ones, redraws the chips. */
		function sync() {
			Object.keys( controls ).forEach( function ( k ) {
				controls[ k ].classList.toggle( 'is-set', '' !== String( state.filters[ k ] ) );
			} );

			var hidden = activeFilters().filter( function ( item ) {
				return item.more || 'owner' === item.keys[ 0 ] || 'tag' === item.keys[ 0 ];
			} ).length;

			badge.textContent = hidden ? String( hidden ) : '';
			badge.hidden = ! hidden;
			moreBtn.setAttribute( 'aria-label', 'More filters' + ( hidden ? ' (' + hidden + ' in use)' : '' ) );

			if ( segmentSelect ) {
				segmentSelect.value = state.segment;
				deleteSegmentBtn.hidden = ! state.segment;
			}

			renderChips();
		}

		sync();
	}

	/** Saves the current view + filters under a name (staff). */
	function saveSegment( e ) {
		var name = window.prompt( 'Name this segment — the current view and filters are saved together (e.g. “Diabetic patients, no visit in 6 months”):', '' ); // eslint-disable-line no-alert

		if ( null === name || ! name.trim() ) {
			return;
		}

		var fields = { name: name.trim(), view: state.view };

		Object.keys( state.filters ).forEach( function ( k ) {
			fields[ k ] = state.filters[ k ];
		} );

		post( 'segment_save', fields, e.currentTarget ).then( function ( res ) {
			if ( res.success ) {
				state.segments = res.data.segments;
				state.segment = state.segments[ state.segments.length - 1 ].id;
				flash( res.data.message );
				renderFilters();
			}
		} );
	}

	function deleteSegment( e ) {
		var seg = state.segments.filter( function ( s ) {
			return s.id === state.segment;
		} )[ 0 ];

		if ( ! seg || ! window.confirm( 'Delete the saved segment “' + seg.name + '”? The people in it aren’t affected.' ) ) { // eslint-disable-line no-alert
			return;
		}

		post( 'segment_delete', { segment_id: seg.id }, e.currentTarget ).then( function ( res ) {
			if ( res.success ) {
				state.segments = res.data.segments;
				state.segment = '';
				flash( res.data.message );
				renderFilters();
			}
		} );
	}

	/** "everyone in “Converted” · Tag: Diabetic" — the current list, in words. */
	function audienceLabel() {
		var parts = [ '“' + config.views[ state.view ] + '”' ];
		var f = state.filters;
		var seg = state.segments.filter( function ( s ) {
			return s.id === state.segment;
		} )[ 0 ];

		if ( seg ) {
			return 'Segment “' + seg.name + '”';
		}

		if ( f.q ) {
			parts.push( 'search “' + f.q + '”' );
		}

		if ( f.stage ) {
			parts.push( 'stage ' + config.stages[ f.stage ] );
		}

		if ( f.source ) {
			parts.push( 'source ' + config.sources[ f.source ] );
		}

		if ( f.doctor ) {
			var d = ( config.doctors || [] ).filter( function ( o ) {
				return String( o.id ) === String( f.doctor );
			} )[ 0 ];
			parts.push( d ? d.label : 'a doctor' );
		}

		if ( '' !== f.owner ) {
			parts.push( 'owner ' + ( staffName( f.owner ) || 'unassigned' ) );
		}

		if ( f.tag ) {
			parts.push( 'tag ' + f.tag );
		}

		if ( f.date_from || f.date_to ) {
			parts.push( 'added ' + [ f.date_from ? 'from ' + fmtDate( f.date_from ) : '', f.date_to ? 'to ' + fmtDate( f.date_to ) : '' ].filter( Boolean ).join( ' ' ) );
		}

		if ( f.last_visit_from || f.last_visit_to ) {
			parts.push( 'last visit ' + [ f.last_visit_from ? 'from ' + fmtDate( f.last_visit_from ) : '', f.last_visit_to ? 'to ' + fmtDate( f.last_visit_to ) : '' ].filter( Boolean ).join( ' ' ) );
		}

		return parts.join( ' · ' );
	}

	/* ------------------------------------------------------------------
	 * Table
	 * ---------------------------------------------------------------- */

	var loadSeq = 0;

	/**
	 * Fetches and draws the people list in the chosen layout (table,
	 * calendar or timeline) for the current view and filters. Only the
	 * latest request is drawn, so fast typing can't show stale results.
	 */
	function load() {
		var seq = ++loadSeq;
		var layout = state.layout;

		if ( 'doctors' === state.view ) {
			return loadDoctors();
		}

		if ( staff ) {
			setDoctorsMode( false );
		}

		var boxes = {
			list: root.querySelector( '[data-crm-table]' ),
			calendar: root.querySelector( '[data-crm-calendar]' ),
			timeline: root.querySelector( '[data-crm-gantt]' ),
		};

		Object.keys( boxes ).forEach( function ( k ) {
			boxes[ k ].hidden = k !== layout;
			boxes[ k ].removeAttribute( 'aria-busy' );
		} );
		root.querySelector( '[data-crm-people]' ).setAttribute( 'data-layout', layout );
		boxes[ layout ].setAttribute( 'aria-busy', 'true' );

		var fields = listFields();
		var op = 'list';

		fields.page = state.page;

		if ( 'calendar' === layout ) {
			var range = calRange();

			op = 'calendar';
			fields.from = range.from;
			fields.to = range.to;
		} else if ( 'timeline' === layout ) {
			op = 'timeline';
		}

		return post( op, fields ).then( function ( res ) {
			if ( seq !== loadSeq ) {
				return;
			}

			boxes[ layout ].removeAttribute( 'aria-busy' );

			if ( ! res.success ) {
				return;
			}

			state.counts = res.data.counts;
			state.total = res.data.total;

			if ( 'calendar' === layout ) {
				state.cal.events = res.data.events;
				state.cal.types = res.data.types;
				state.cal.truncated = !! res.data.truncated;
				state.pages = 1;
				state.rows = [];
			} else {
				state.rows = res.data.rows;
				state.pages = res.data.pages;
				state.page = res.data.page;
				state.gantt.tasks = res.data.tasks || [];
			}

			renderViews();
			renderBulk();
			renderPager();
			renderSummary();

			if ( 'calendar' === layout ) {
				renderCalendar();
			} else if ( 'timeline' === layout ) {
				renderGantt();
			} else {
				renderTable();
			}
		} );
	}

	function renderSummary() {
		var n = state.total;

		root.querySelector( '[data-crm-summary]' ).textContent = n + ' ' + ( 1 === n ? 'person' : 'people' ) + ' in “' + config.views[ state.view ] + '”' + ( 'timeline' === state.layout && state.pages > 1 ? ' · page ' + state.page + ' of ' + state.pages : '' ) + '.';

		var actions = root.querySelector( '[data-crm-summary-actions]' );
		actions.textContent = '';

		if ( staff && n ) {
			actions.appendChild( btn( 1 === n ? 'Email this person' : 'Email these ' + n + ' people', 'dak-button-secondary', function ( e ) {
				openComposer( { mode: 'group', audience: { type: 'filter', label: audienceLabel(), count: state.total } }, e.currentTarget );
			} ) );
		}
	}

	/** The current view and filters, as request fields. */
	function listFields() {
		var fields = { view: state.view };

		Object.keys( state.filters ).forEach( function ( k ) {
			fields[ k ] = state.filters[ k ];
		} );

		return fields;
	}

	function emptyText() {
		var texts = {
			all: 'No one here yet. People appear automatically when they book, request a service or register.',
			new: 'No new leads waiting.',
			booked: 'Nobody with an upcoming booking.',
			not_booked: 'Nobody here. Leads who don’t book within ' + config.notBookedDays + ' days, or that you mark “Not booked”, appear here.',
			converted: 'No converted patients yet.',
			not_converted: 'Nobody here. People whose latest appointment passed without a check-in appear here — mark them “Came” or “No-show”.',
			no_show: 'No no-shows. A no-show is only ever marked by a doctor or staff member.',
		};

		return texts[ state.view ] || texts.all;
	}

	function renderTable() {
		var box = root.querySelector( '[data-crm-table]' );

		box.textContent = '';

		if ( ! state.rows.length ) {
			box.appendChild( h( 'div', { class: 'dak-crm-empty', text: emptyText() } ) );
			return;
		}

		var allOn = state.rows.every( function ( r ) {
			return state.selected[ r.id ];
		} );
		var head = [];
		var adv = state.advanced;
		var picks = staff && adv;

		if ( picks ) {
			var all = h( 'input', { type: 'checkbox', checked: allOn, 'aria-label': 'Select everyone on this page' } );
			all.addEventListener( 'change', function () {
				state.rows.forEach( function ( r ) {
					if ( all.checked ) {
						state.selected[ r.id ] = true;
					} else {
						delete state.selected[ r.id ];
					}
				} );
				renderTable();
				renderBulk();
			} );
			head.push( h( 'th', { scope: 'col', class: 'dak-crm-col-check' }, [ all ] ) );
		}

		[ 'Name', 'Stage', 'Doctor / service', 'Source' ].concat( adv ? [ 'Last activity', 'Next follow-up', 'Owner', 'Tags' ] : [], [ 'Next step' ], staff ? [ 'Actions' ] : [] ).forEach( function ( t ) {
			head.push( h( 'th', { scope: 'col', class: 'Actions' === t ? 'dak-crm-col-actions' : null, text: t } ) );
		} );

		var tbody = h( 'tbody' );

		state.rows.forEach( function ( r ) {
			var cells = [];

			if ( picks ) {
				var check = h( 'input', { type: 'checkbox', checked: !! state.selected[ r.id ], 'aria-label': 'Select ' + r.name } );
				check.addEventListener( 'change', function () {
					if ( check.checked ) {
						state.selected[ r.id ] = true;
					} else {
						delete state.selected[ r.id ];
					}
					renderBulk();
				} );
				cells.push( h( 'td', { class: 'dak-crm-col-check dak-col-select', 'data-label': 'Select' }, [ check ] ) );
			}

			cells.push( h( 'td', { 'data-label': 'Name', class: 'dak-crm-col-name dak-col-primary' }, [
				h( 'span', { class: 'dak-crm-name-line' }, [
					h( 'button', { type: 'button', class: 'dak-crm-name', text: r.name, 'aria-label': 'Open ' + r.name, onclick: function ( e ) {
						openPanel( r.id, e.currentTarget );
					} } ),
					r.patientNumber ? h( 'span', { class: 'dak-crm-badge', text: r.patientNumber } ) : null,
					priorityTag( r ),
				] ),
				reachLinks( r, 'dak-cell-sub' ),
				r.email ? h( 'span', { class: 'dak-cell-sub dak-crm-clip', title: r.email, text: r.email } ) : null,
			] ) );

			var note = stageNote( r );

			// One block per cell, so phones keep the lines together.
			cells.push( h( 'td', { 'data-label': 'Stage', class: 'dak-crm-col-stage' }, [ h( 'span', { class: 'dak-crm-cell' }, [
				stagePill( r.stage ),
				note ? h( 'span', { class: 'dak-cell-sub', text: note } ) : null,
			] ) ] ) );

			cells.push( h( 'td', { 'data-label': 'Doctor / service', class: 'dak-crm-col-doctor' }, [ h( 'span', { class: 'dak-crm-cell' }, [
				h( 'span', { text: r.doctors.join( ', ' ) || '—' } ),
				r.services.length ? h( 'span', { class: 'dak-cell-sub', text: r.services.join( ', ' ) } ) : null,
				r.flags.indexOf( 'pending_payment' ) !== -1 ? h( 'span', { class: 'dak-crm-flag is-amber', text: 'Unpaid online booking' } ) : null,
			] ) ] ) );

			// How they came to us, and who made their first booking.
			var by = ( r.summary || {} ).booked_by;

			cells.push( h( 'td', { 'data-label': 'Source', class: 'dak-crm-col-source' }, [ h( 'span', { class: 'dak-crm-cell' }, [
				h( 'span', { text: config.sources[ r.source ] || r.source } ),
				by && by.label ? h( 'span', { class: 'dak-cell-sub', text: by.label } ) : null,
			] ) ] ) );

			if ( adv ) {

				cells.push( h( 'td', { 'data-label': 'Last activity' }, [
					h( 'span', { text: r.lastActivity } ),
					h( 'span', { class: 'dak-cell-sub', text: relative( r.lastActivityAt ) } ),
				] ) );

				var overdue = r.followUp && r.followUp <= config.today;
				cells.push( h( 'td', { 'data-label': 'Next follow-up', class: 'dak-crm-nowrap' }, [
					r.followUp ? h( 'span', { class: 'dak-crm-due' + ( overdue ? ' is-due' : '' ), text: fmtDate( r.followUp ) } ) : h( 'span', { class: 'dak-cell-sub', text: '—' } ),
					r.followUp && overdue ? h( 'span', { class: 'dak-cell-sub dak-crm-due is-due', text: r.followUp < config.today ? 'Overdue' : 'Today' } ) : null,
				] ) );

				if ( staff ) {
					var ow = select( [ { id: 0, label: 'Unassigned' } ].concat( config.staff ), r.ownerId, { class: 'dak-crm-inline', 'aria-label': 'Owner for ' + r.name } );
					ow.addEventListener( 'change', function () {
						setField( r.id, { owner_id: ow.value }, ow, r.ownerId );
					} );
					cells.push( h( 'td', { 'data-label': 'Owner' }, [ ow ] ) );
				} else {
					cells.push( h( 'td', { 'data-label': 'Owner', text: r.ownerName || '—' } ) );
				}

				cells.push( h( 'td', { 'data-label': 'Tags' }, [ r.tags.length ? tagChips( r.tags ) : h( 'span', { class: 'dak-cell-sub', text: '—' } ) ] ) );
			}

			var acts = stageActions( r, rowDone, false );

			cells.push( h( 'td', { 'data-label': 'Next step', class: 'dak-crm-col-next' }, [
				acts.length ? h( 'span', { class: 'dak-crm-next' }, acts ) : h( 'span', { class: 'dak-cell-sub', text: '—' } ),
			] ) );

			if ( staff ) {
				cells.push( h( 'td', { 'data-label': 'Actions', class: 'dak-crm-col-actions' }, [ h( 'span', { class: 'dak-crm-row-actions' }, [
					iconBtn( 'edit', 'Edit ' + r.name, 'Edit', function () {
						openEditDialog( r );
					} ),
					iconBtn( 'delete', 'Delete ' + r.name, r.deleteBlock ? 'Can’t delete: ' + r.deleteBlock : 'Delete', function ( e ) {
						deleteContact( r, e.currentTarget );
					}, r.deleteBlock ),
				] ) ] ) );
			}

			tbody.appendChild( h( 'tr', { 'data-row': '', id: 'dak-crm-row-' + r.id }, cells ) );
		} );

		box.appendChild( h( 'table', { class: 'dak-data-table dak-crm-table' }, [ h( 'thead', {}, [ h( 'tr', {}, head ) ] ), tbody ] ) );
	}

	/** Inline change from the table (owner). */
	function setField( id, fields, control, previous ) {
		fields.id = id;
		post( 'update', fields, control ).then( function ( res ) {
			if ( res.success ) {
				flash( 'Saved.' );
				load();
			} else {
				control.value = previous;
			}
		} );
	}

	function renderPager() {
		var nav = root.querySelector( '[data-crm-pager]' );

		nav.textContent = '';

		if ( state.pages <= 1 ) {
			return;
		}

		nav.appendChild( btn( 'Previous', 'dak-button-secondary', function () {
			state.page -= 1;
			load();
		}, { disabled: state.page <= 1 } ) );
		nav.appendChild( h( 'span', { text: 'Page ' + state.page + ' of ' + state.pages } ) );
		nav.appendChild( btn( 'Next', 'dak-button-secondary', function () {
			state.page += 1;
			load();
		}, { disabled: state.page >= state.pages } ) );
	}

	/** A prev/next arrow button that can be found again after a redraw. */
	function navBtn( dir, label, onclick ) {
		var b = iconBtn( dir, label, label, onclick );

		b.setAttribute( 'data-nav', dir );

		return b;
	}

	/** Re-focuses a control after its container was redrawn. */
	function refocus( box, selector ) {
		var el = box.querySelector( selector );

		if ( el ) {
			el.focus();
		}
	}

	/* ------------------------------------------------------------------
	 * Calendar: follow-ups, tasks, appointments, visits and new contacts
	 * for the people in the current view, by day.
	 * ---------------------------------------------------------------- */

	var CAL_TYPES = [
		{ id: 'follow_up', label: 'Follow-ups', one: 'Follow-up' },
		{ id: 'task', label: 'Tasks', one: 'Task' },
		{ id: 'appointment', label: 'Appointments', one: 'Appointment' },
		{ id: 'visit', label: 'Last visits', one: 'Last visit' },
		{ id: 'created', label: 'New contacts', one: 'Added' },
	];
	var CAL_ORDER = { appointment: 0, follow_up: 1, task: 2, visit: 3, created: 4 };
	var CAL_MAX = 3;

	function calTypeName( type ) {
		var t = CAL_TYPES.filter( function ( x ) {
			return x.id === type;
		} )[ 0 ];

		return t ? t.one : type;
	}

	/** The days the month grid shows: whole weeks, Monday first. */
	function calRange() {
		var first = parse( state.cal.month );
		var lead = ( first.getDay() + 6 ) % 7;
		var days = new Date( first.getFullYear(), first.getMonth() + 1, 0 ).getDate();
		var weeks = Math.ceil( ( lead + days ) / 7 );
		var from = addDays( state.cal.month, -lead );

		return { from: from, to: addDays( from, ( weeks * 7 ) - 1 ), weeks: weeks };
	}

	function calGo( month, day, focusSelector ) {
		state.cal.month = month;
		state.cal.day = day;
		load().then( function () {
			refocus( root.querySelector( '[data-crm-calendar]' ), focusSelector );
		} );
	}

	function calShift( months, focusSelector ) {
		var m = parse( state.cal.month );
		var month = ymd( new Date( m.getFullYear(), m.getMonth() + months, 1 ) );

		calGo( month, month.slice( 0, 7 ) === config.today.slice( 0, 7 ) ? config.today : month, focusSelector );
	}

	function evOverdue( ev ) {
		return ev.date < config.today && ( 'follow_up' === ev.type || ( 'task' === ev.type && 'open' === ev.status ) );
	}

	function evDone( ev ) {
		return 'task' === ev.type && 'open' !== ev.status;
	}

	/** "Task · Ayesha Khan · Call back about results (done)" — for tooltips and screen readers. */
	function evText( ev ) {
		var parts = [ calTypeName( ev.type ) + ( ev.time ? ' at ' + fmtTime( ev.time ) : '' ), ev.name ];

		if ( 'task' === ev.type ) {
			parts.push( ev.title + ( evDone( ev ) ? ' (' + String( config.taskStatus[ ev.status ] || ev.status ).toLowerCase() + ')' : '' ) );
		}

		if ( evOverdue( ev ) ) {
			parts.push( 'overdue' );
		}

		return parts.join( ' · ' );
	}

	function calChip( ev ) {
		var movable = 'follow_up' === ev.type;
		var text = evText( ev );
		var chip = h( 'button', {
			type: 'button',
			class: 'dak-crm-ev is-' + ev.type + ( evOverdue( ev ) ? ' is-overdue' : '' ) + ( evDone( ev ) ? ' is-done' : '' ),
			title: text + ( movable ? ' — drag to another day to move it' : '' ),
			'aria-label': text,
			draggable: movable ? 'true' : null,
			onclick: function ( e ) {
				openPanel( ev.contactId, e.currentTarget );
			},
		}, [
			h( 'span', { class: 'dak-crm-ev-dot', 'aria-hidden': 'true' } ),
			h( 'span', { class: 'dak-crm-ev-text', text: ( ev.time ? fmtTime( ev.time ) + ' ' : '' ) + ev.name } ),
		] );

		if ( movable ) {
			chip.addEventListener( 'dragstart', function ( e ) {
				state.cal.drag = ev;
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/plain', String( ev.contactId ) );
				chip.classList.add( 'is-dragging' );
			} );
			chip.addEventListener( 'dragend', function () {
				state.cal.drag = null;
				chip.classList.remove( 'is-dragging' );
				Array.prototype.forEach.call( root.querySelectorAll( '.dak-crm-cal-day.is-drop' ), function ( c ) {
					c.classList.remove( 'is-drop' );
				} );
			} );
		}

		return chip;
	}

	/** Drag-and-drop: a follow-up dropped on another day. */
	function moveFollowUp( ev, date ) {
		if ( ! ev || ev.date === date ) {
			return;
		}

		post( 'update', { id: ev.contactId, follow_up_date: date } ).then( function ( res ) {
			if ( res.success ) {
				flash( 'Follow-up with ' + ev.name + ' moved to ' + fmtDate( date ) + '.' );
				state.cal.day = date;
				load();
			}
		} );
	}

	function calDay( date, events, month ) {
		var d = parse( date );
		var picked = date === state.cal.day;
		var label = WEEKDAYS[ d.getDay() ] + ' ' + d.getDate() + ' ' + MONTHS_LONG[ d.getMonth() ] + ( events.length ? ', ' + events.length + ( 1 === events.length ? ' item' : ' items' ) : '' );
		var cell = h( 'div', {
			class: 'dak-crm-cal-day' + ( d.getMonth() === month.getMonth() ? '' : ' is-out' ) + ( date === config.today ? ' is-today' : '' ) + ( picked ? ' is-picked' : '' ) + ( events.length ? ' has-events' : '' ),
			'data-date': date,
		} );

		cell.appendChild( h( 'button', {
			type: 'button',
			class: 'dak-crm-cal-num',
			'aria-label': label,
			'aria-pressed': picked ? 'true' : 'false',
			text: String( d.getDate() ),
			onclick: function () {
				pickDay( date, false );
			},
		} ) );

		var list = h( 'div', { class: 'dak-crm-cal-evs' } );

		events.slice( 0, CAL_MAX ).forEach( function ( ev ) {
			list.appendChild( calChip( ev ) );
		} );

		if ( events.length > CAL_MAX ) {
			list.appendChild( h( 'button', {
				type: 'button',
				class: 'dak-crm-cal-more',
				text: '+' + ( events.length - CAL_MAX ) + ' more',
				'aria-label': 'Show all ' + events.length + ' on ' + WEEKDAYS[ d.getDay() ] + ' ' + d.getDate() + ' ' + MONTHS_LONG[ d.getMonth() ],
				onclick: function () {
					pickDay( date, true );
				},
			} ) );
		}

		cell.appendChild( list );

		// Small screens show coloured dots; tapping the day lists them below.
		if ( events.length ) {
			var kinds = [];

			events.forEach( function ( ev ) {
				if ( kinds.indexOf( ev.type ) === -1 ) {
					kinds.push( ev.type );
				}
			} );

			cell.appendChild( h( 'span', { class: 'dak-crm-cal-dots', 'aria-hidden': 'true' }, kinds.map( function ( k ) {
				return h( 'span', { class: 'dak-crm-ev-dot is-' + k } );
			} ) ) );
		}

		cell.addEventListener( 'click', function ( e ) {
			if ( e.target === cell || e.target.closest( '.dak-crm-cal-dots' ) ) {
				pickDay( date, false );
			}
		} );

		cell.addEventListener( 'dragover', function ( e ) {
			if ( state.cal.drag ) {
				e.preventDefault();
				e.dataTransfer.dropEffect = 'move';
				cell.classList.add( 'is-drop' );
			}
		} );
		cell.addEventListener( 'dragleave', function ( e ) {
			if ( ! cell.contains( e.relatedTarget ) ) {
				cell.classList.remove( 'is-drop' );
			}
		} );
		cell.addEventListener( 'drop', function ( e ) {
			var ev = state.cal.drag;

			e.preventDefault();
			cell.classList.remove( 'is-drop' );
			state.cal.drag = null;
			moveFollowUp( ev, date );
		} );

		return cell;
	}

	function pickDay( date, toAgenda ) {
		var box = root.querySelector( '[data-crm-calendar]' );

		state.cal.day = date;
		renderCalendar();
		refocus( box, toAgenda ? '#dak-crm-agenda-title' : '[data-date="' + date + '"] .dak-crm-cal-num' );
	}

	function renderCalendar() {
		var box = root.querySelector( '[data-crm-calendar]' );
		var range = calRange();
		var month = parse( state.cal.month );
		var monthKey = state.cal.month.slice( 0, 7 );
		var allowed = CAL_TYPES.filter( function ( t ) {
			return state.cal.types.indexOf( t.id ) !== -1;
		} );
		var counts = {};
		var byDay = {};

		state.cal.events.forEach( function ( ev ) {
			if ( ev.date.slice( 0, 7 ) === monthKey ) {
				counts[ ev.type ] = ( counts[ ev.type ] || 0 ) + 1;
			}
		} );

		state.cal.events.filter( function ( ev ) {
			return ! state.cal.off[ ev.type ];
		} ).sort( function ( a, b ) {
			return ( CAL_ORDER[ a.type ] - CAL_ORDER[ b.type ] ) || String( a.time ).localeCompare( String( b.time ) ) || a.name.localeCompare( b.name );
		} ).forEach( function ( ev ) {
			( byDay[ ev.date ] = byDay[ ev.date ] || [] ).push( ev );
		} );

		box.textContent = '';

		/* Head: month navigation and what to show ------------------- */
		box.appendChild( h( 'div', { class: 'dak-crm-cal-head' }, [
			h( 'div', { class: 'dak-crm-cal-nav' }, [
				navBtn( 'prev', 'Previous month', function () {
					calShift( -1, '[data-nav="prev"]' );
				} ),
				btn( 'Today', 'dak-button-secondary', function () {
					calGo( config.today.slice( 0, 8 ) + '01', config.today, '[data-date="' + config.today + '"] .dak-crm-cal-num' );
				} ),
				navBtn( 'next', 'Next month', function () {
					calShift( 1, '[data-nav="next"]' );
				} ),
				h( 'h2', { class: 'dak-crm-cal-title', 'aria-live': 'polite', text: MONTHS_LONG[ month.getMonth() ] + ' ' + month.getFullYear() } ),
			] ),
			h( 'div', { class: 'dak-crm-cal-legend', role: 'group', 'aria-label': 'Show on the calendar' }, allowed.map( function ( t ) {
				var on = ! state.cal.off[ t.id ];

				return h( 'button', {
					type: 'button',
					class: 'dak-crm-cal-legend-item is-' + t.id,
					'aria-pressed': on ? 'true' : 'false',
					'data-type': t.id,
					onclick: function () {
						state.cal.off[ t.id ] = on;
						renderCalendar();
						refocus( box, '[data-type="' + t.id + '"]' );
					},
				}, [
					h( 'span', { class: 'dak-crm-ev-dot', 'aria-hidden': 'true' } ),
					h( 'span', { text: t.label } ),
					h( 'span', { class: 'dak-crm-cal-legend-n', text: String( counts[ t.id ] || 0 ) } ),
				] );
			} ) ),
		] ) );

		if ( state.cal.truncated ) {
			box.appendChild( h( 'p', { class: 'dak-crm-cal-note', text: 'There’s a lot this month, so some items aren’t shown. Narrow the view or filters to see everything.' } ) );
		}

		/* Month grid -------------------------------------------------- */
		var grid = h( 'div', { class: 'dak-crm-cal-grid' } );

		[ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ].forEach( function ( wd ) {
			grid.appendChild( h( 'div', { class: 'dak-crm-cal-wd', 'aria-hidden': 'true', text: wd } ) );
		} );

		for ( var i = 0; i < range.weeks * 7; i++ ) {
			var date = addDays( range.from, i );
			grid.appendChild( calDay( date, byDay[ date ] || [], month ) );
		}

		/* The picked day, in full ------------------------------------- */
		var day = state.cal.day;
		var dd = parse( day );
		var dayEvents = byDay[ day ] || [];
		var agenda = h( 'section', { class: 'dak-crm-cal-agenda', 'aria-labelledby': 'dak-crm-agenda-title' }, [
			h( 'h3', { id: 'dak-crm-agenda-title', tabindex: '-1', text: WEEKDAYS[ dd.getDay() ] + ', ' + fmtDate( day ) + ( day === config.today ? ' · Today' : '' ) } ),
		] );

		if ( ! dayEvents.length ) {
			agenda.appendChild( h( 'p', { class: 'dak-crm-cal-none', text: 'Nothing on this day.' } ) );
		} else {
			agenda.appendChild( h( 'ul', { class: 'dak-crm-agenda' }, dayEvents.map( function ( ev ) {
				return h( 'li', { class: 'is-' + ev.type + ( evDone( ev ) ? ' is-done' : '' ) }, [
					h( 'span', { class: 'dak-crm-agenda-type' }, [
						h( 'span', { class: 'dak-crm-ev-dot is-' + ev.type, 'aria-hidden': 'true' } ),
						calTypeName( ev.type ) + ( ev.time ? ' · ' + fmtTime( ev.time ) : '' ),
						evOverdue( ev ) ? h( 'span', { class: 'dak-crm-agenda-late', text: 'Overdue' } ) : null,
						evDone( ev ) ? h( 'span', { class: 'dak-crm-agenda-doneflag', text: config.taskStatus[ ev.status ] || ev.status } ) : null,
					] ),
					h( 'button', { type: 'button', class: 'dak-crm-name', text: ev.name, onclick: function ( e ) {
						openPanel( ev.contactId, e.currentTarget );
					} } ),
					'task' === ev.type ? h( 'span', { class: 'dak-cell-sub', text: ev.title } ) : null,
					stagePill( ev.stage ),
				] );
			} ) ) );
		}

		agenda.appendChild( h( 'p', { class: 'dak-crm-cal-hint', text: 'Tip: drag a follow-up to another day to move it.' } ) );

		box.appendChild( h( 'div', { class: 'dak-crm-cal-body' }, [ grid, agenda ] ) );
	}

	/* ------------------------------------------------------------------
	 * Timeline (Gantt): one row per person on this page — how long
	 * they've been in the CRM, their current stage, and their visits,
	 * appointment, follow-up and tasks on a shared time axis.
	 * ---------------------------------------------------------------- */

	var GANTT_SPANS = [
		{ days: 30, label: '1 month' },
		{ days: 90, label: '3 months' },
		{ days: 180, label: '6 months' },
		{ days: 365, label: '1 year' },
	];

	function ganttStart() {
		return state.gantt.start || addDays( config.today, -Math.round( state.gantt.span * 0.7 ) );
	}

	/** Axis labels: Mondays for a month, the 1st of each month otherwise. */
	function ganttTicks( start, end, span ) {
		var out = [];
		var d = parse( start );

		if ( span <= 45 ) {
			d.setDate( d.getDate() + ( ( 8 - d.getDay() ) % 7 ) );

			while ( ymd( d ) <= end ) {
				out.push( { date: ymd( d ), label: d.getDate() + ' ' + MONTHS[ d.getMonth() ] } );
				d.setDate( d.getDate() + 7 );
			}

			return out;
		}

		d = new Date( d.getFullYear(), d.getMonth() + ( 1 === d.getDate() ? 0 : 1 ), 1 );

		while ( ymd( d ) <= end ) {
			out.push( { date: ymd( d ), label: MONTHS[ d.getMonth() ] + ( 0 === d.getMonth() || ! out.length ? ' ' + d.getFullYear() : '' ) } );
			d = new Date( d.getFullYear(), d.getMonth() + 1, 1 );
		}

		return out;
	}

	/** The dated points of one person's row. */
	function ganttMarks( r, tasks ) {
		var marks = [];
		var oneVisit = r.firstVisit && r.firstVisit === r.lastVisit;

		if ( r.firstVisit ) {
			marks.push( { type: 'visit', date: r.firstVisit, text: oneVisit ? 'Visit' : 'First visit' } );
		}

		if ( r.lastVisit && ! oneVisit ) {
			marks.push( { type: 'visit', date: r.lastVisit, text: 'Last visit' } );
		}

		if ( r.nextAppointment ) {
			marks.push( { type: 'appointment', date: r.nextAppointment.slice( 0, 10 ), text: 'Next appointment' + ( r.nextAppointment.length > 10 ? ' at ' + fmtTime( r.nextAppointment.slice( 11, 16 ) ) : '' ) } );
		}

		if ( r.followUp ) {
			marks.push( { type: 'follow_up', date: r.followUp, text: 'Follow-up', overdue: r.followUp < config.today } );
		}

		( tasks || [] ).forEach( function ( t ) {
			var open = 'open' === t.status;

			marks.push( {
				type: 'task',
				date: t.dueDate,
				text: 'Task: ' + t.title + ( open ? '' : ' (' + String( config.taskStatus[ t.status ] || t.status ).toLowerCase() + ')' ),
				overdue: open && t.dueDate < config.today,
				done: ! open,
			} );
		} );

		return marks;
	}

	function renderGantt() {
		var box = root.querySelector( '[data-crm-gantt]' );
		var span = state.gantt.span;
		var start = ganttStart();
		var end = addDays( start, span );
		var tasksBy = {};

		function pct( date ) {
			return Math.round( daysBetween( start, date ) / span * 10000 ) / 100;
		}

		function shift( dir ) {
			state.gantt.start = addDays( start, dir * Math.round( span / 2 ) );
			renderGantt();
			refocus( box, '[data-nav="' + ( dir < 0 ? 'prev' : 'next' ) + '"]' );
		}

		state.gantt.tasks.forEach( function ( t ) {
			( tasksBy[ t.contactId ] = tasksBy[ t.contactId ] || [] ).push( t );
		} );

		box.textContent = '';

		box.appendChild( h( 'div', { class: 'dak-crm-cal-head' }, [
			h( 'div', { class: 'dak-crm-cal-nav' }, [
				navBtn( 'prev', 'Earlier', function () {
					shift( -1 );
				} ),
				btn( 'Today', 'dak-button-secondary', function () {
					state.gantt.start = null;
					renderGantt();
					refocus( box, '[data-nav="today"]' );
				}, { 'data-nav': 'today' } ),
				navBtn( 'next', 'Later', function () {
					shift( 1 );
				} ),
				h( 'h2', { class: 'dak-crm-cal-title', 'aria-live': 'polite', text: fmtDate( start ) + ' – ' + fmtDate( end ) } ),
			] ),
			h( 'div', { class: 'dak-crm-zoom', role: 'group', 'aria-label': 'Time span' }, GANTT_SPANS.map( function ( s ) {
				return h( 'button', {
					type: 'button',
					class: 'dak-crm-zoom-btn',
					'aria-pressed': s.days === span ? 'true' : 'false',
					'data-span': String( s.days ),
					text: s.label,
					onclick: function () {
						state.gantt.span = s.days;
						state.gantt.start = null;
						renderGantt();
						refocus( box, '[data-span="' + s.days + '"]' );
					},
				} );
			} ) ),
		] ) );

		if ( ! state.rows.length ) {
			box.appendChild( h( 'div', { class: 'dak-crm-empty', text: emptyText() } ) );
			return;
		}

		var ticks = ganttTicks( start, end, span );
		var showToday = config.today >= start && config.today <= end;

		function gridLines( track ) {
			ticks.forEach( function ( t ) {
				track.appendChild( h( 'span', { class: 'dak-crm-gantt-line', style: 'left:' + pct( t.date ) + '%' } ) );
			} );

			if ( showToday ) {
				track.appendChild( h( 'span', { class: 'dak-crm-gantt-today', style: 'left:' + pct( config.today ) + '%' } ) );
			}

			return track;
		}

		var scale = gridLines( h( 'div', { class: 'dak-crm-gantt-track' } ) );

		ticks.forEach( function ( t ) {
			scale.appendChild( h( 'span', { class: 'dak-crm-gantt-tick', style: 'left:' + pct( t.date ) + '%', text: t.label } ) );
		} );

		if ( showToday ) {
			scale.appendChild( h( 'span', { class: 'dak-crm-gantt-today-label', style: 'left:' + pct( config.today ) + '%', text: 'Today' } ) );
		}

		var body = h( 'div', { class: 'dak-crm-gantt-rows', role: 'list', 'aria-label': 'People' } );

		state.rows.forEach( function ( r ) {
			var created = String( r.createdAt ).slice( 0, 10 );
			var since = String( r.stageChangedAt || r.createdAt ).slice( 0, 10 );
			var marks = ganttMarks( r, tasksBy[ r.id ] );
			var last = [ config.today ].concat( marks.map( function ( m ) {
				return m.date;
			} ) ).sort().pop();
			var from = created > start ? created : start;
			var to = last < end ? last : end;
			var open = function ( e ) {
				openPanel( r.id, e.currentTarget );
			};
			var track = gridLines( h( 'div', { class: 'dak-crm-gantt-track' } ) );
			var stageName = config.stages[ r.stage ] || r.stage;

			if ( from <= to ) {
				var barDays = daysBetween( from, to );
				var stageFrom = since > from ? since : from;
				var about = r.name + ': added ' + fmtDate( created ) + ' · ' + stageName + ' since ' + fmtDate( since );

				track.appendChild( h( 'button', {
					type: 'button',
					class: 'dak-crm-gantt-bar is-' + r.stage + ( created < start ? ' is-cut-start' : '' ) + ( last > end ? ' is-cut-end' : '' ),
					style: 'left:' + pct( from ) + '%;width:' + Math.max( pct( to ) - pct( from ), 0.8 ) + '%',
					title: about,
					'aria-label': about,
					onclick: open,
				}, [
					since <= to ? h( 'span', { class: 'dak-crm-gantt-stage', style: 'left:' + ( barDays ? Math.round( daysBetween( from, stageFrom ) / barDays * 1000 ) / 10 : 0 ) + '%' } ) : null,
				] ) );
			}

			marks.forEach( function ( m ) {
				if ( m.date < start || m.date > end ) {
					return;
				}

				var text = m.text + ' · ' + fmtDate( m.date ) + ( m.overdue ? ' (overdue)' : '' );

				track.appendChild( h( 'button', {
					type: 'button',
					class: 'dak-crm-gantt-mark is-' + m.type + ( m.overdue ? ' is-overdue' : '' ) + ( m.done ? ' is-done' : '' ),
					style: 'left:' + pct( m.date ) + '%',
					title: text,
					'aria-label': r.name + ': ' + text,
					onclick: open,
				} ) );
			} );

			body.appendChild( h( 'div', { class: 'dak-crm-gantt-row', role: 'listitem' }, [
				h( 'div', { class: 'dak-crm-gantt-label' }, [
					h( 'button', { type: 'button', class: 'dak-crm-name', text: r.name, onclick: open } ),
					stagePill( r.stage ),
				] ),
				track,
			] ) );
		} );

		box.appendChild( h( 'div', { class: 'dak-crm-gantt-chart' }, [
			h( 'div', { class: 'dak-crm-gantt-inner' }, [
				h( 'div', { class: 'dak-crm-gantt-row is-scale', 'aria-hidden': 'true' }, [ h( 'div', { class: 'dak-crm-gantt-label', text: 'Person' } ), scale ] ),
				body,
			] ),
		] ) );

		var keys = [ [ 'bar', 'Time in the CRM (darker: current stage)' ] ];

		if ( staff ) {
			keys.push( [ 'visit', 'Visit' ], [ 'appointment', 'Next appointment' ] );
		}

		keys.push( [ 'follow_up', 'Follow-up' ], [ 'task', 'Task' ], [ 'done', 'Task done' ], [ 'overdue', 'Overdue' ] );

		box.appendChild( h( 'div', { class: 'dak-crm-gantt-keys' }, keys.map( function ( k ) {
			return h( 'span', { class: 'dak-crm-gantt-key is-' + k[ 0 ] }, [ h( 'span', { class: 'dak-crm-gantt-swatch', 'aria-hidden': 'true' } ), k[ 1 ] ] );
		} ).concat( [ h( 'span', { class: 'dak-crm-cal-hint', text: 'Click a bar or marker to open the person.' } ) ] ) ) );
	}

	/* ------------------------------------------------------------------
	 * Bulk actions (staff)
	 * ---------------------------------------------------------------- */

	function renderBulk() {
		var box = root.querySelector( '[data-crm-bulk]' );
		var ids = Object.keys( state.selected ).map( Number );

		box.textContent = '';
		box.hidden = ! staff || ! ids.length || 'list' !== state.layout;

		if ( box.hidden ) {
			return;
		}

		function run( action, value, button ) {
			post( 'bulk', { bulk_action: action, value: value, ids: ids }, button ).then( function ( res ) {
				if ( res.success ) {
					flash( res.data.message + ( res.data.failed.length ? ' Not changed: ' + res.data.failed.join( ' ' ) : '' ), !! res.data.failed.length );
					state.selected = {};
					load();
				}
			} );
		}

		// Only the lead stages are set by hand; the rest follow bookings.
		var stage = select( [ { id: '', label: 'Set lead stage…' } ].concat( mapToOptions( config.manualStages ) ), '', { class: 'dak-crm-input', 'aria-label': 'Set the lead stage of selected' } );
		stage.addEventListener( 'change', function () {
			if ( stage.value ) {
				run( 'stage', stage.value, stage );
			}
		} );

		var owner = select( [ { id: '', label: 'Assign owner…' }, { id: 0, label: 'Unassigned' } ].concat( config.staff ), '', { class: 'dak-crm-input', 'aria-label': 'Assign owner to selected' } );
		owner.addEventListener( 'change', function () {
			if ( '' !== owner.value ) {
				run( 'owner', owner.value, owner );
			}
		} );

		var tag = h( 'input', { type: 'text', class: 'dak-crm-input', placeholder: 'Tag', list: 'dak-crm-tag-list', 'aria-label': 'Tag for selected' } );
		var date = h( 'input', { type: 'date', class: 'dak-crm-input', 'aria-label': 'Follow-up date for selected' } );

		box.appendChild( h( 'strong', { text: ids.length + ' selected' } ) );
		box.appendChild( stage );
		box.appendChild( owner );
		box.appendChild( h( 'span', { class: 'dak-crm-bulk-group' }, [
			tag,
			btn( 'Add tag', 'dak-button-secondary', function ( e ) {
				if ( tag.value.trim() ) {
					run( 'tag_add', tag.value.trim(), e.currentTarget );
				} else {
					tag.focus();
				}
			} ),
			btn( 'Remove tag', 'dak-button-secondary', function ( e ) {
				if ( tag.value.trim() ) {
					run( 'tag_remove', tag.value.trim(), e.currentTarget );
				} else {
					tag.focus();
				}
			} ),
		] ) );
		box.appendChild( h( 'span', { class: 'dak-crm-bulk-group' }, [
			date,
			btn( 'Set follow-up', 'dak-button-secondary', function ( e ) {
				if ( date.value ) {
					run( 'follow_up', date.value, e.currentTarget );
				} else {
					date.focus();
				}
			} ),
		] ) );
		box.appendChild( btn( 'Email selected', 'dak-button-secondary', function ( e ) {
			openComposer( { mode: 'group', audience: { type: 'ids', ids: ids, label: ids.length + ' selected ' + ( 1 === ids.length ? 'person' : 'people' ), count: ids.length } }, e.currentTarget );
		} ) );
		box.appendChild( btn( 'Clear selection', 'dak-button-secondary', function () {
			state.selected = {};
			renderTable();
			renderBulk();
		} ) );
		box.appendChild( tagDatalist() );
	}

	function tagDatalist() {
		return h( 'datalist', { id: 'dak-crm-tag-list' }, ( config.tags || [] ).map( function ( t ) {
			return h( 'option', { value: t } );
		} ) );
	}

	/* ------------------------------------------------------------------
	 * Side panel
	 * ---------------------------------------------------------------- */

	/**
	 * Opens the side panel empty (or clears it when it's already open —
	 * focus then still returns to what opened it first).
	 */
	function showDrawer( trigger ) {
		if ( drawer.hidden ) {
			state.returnFocus = trigger || document.activeElement;
		}

		drawer.hidden = false;
		drawer.querySelector( '.dak-crm-panel' ).classList.remove( 'is-wide' );
		document.body.classList.add( 'dak-modal-open' );
		state.contact = null;
		panelBody.textContent = '';
	}

	/** Moves focus to the panel's heading (after drawing a view). */
	function focusTitle() {
		var title = document.getElementById( 'dak-crm-panel-title' );

		if ( title ) {
			title.setAttribute( 'tabindex', '-1' );
			title.focus();
		}
	}

	function openPanel( id, trigger ) {
		showDrawer( trigger );
		panelBody.appendChild( h( 'p', { class: 'dak-crm-loading', role: 'status', text: 'Loading…' } ) );
		drawer.querySelector( '.dak-crm-panel' ).focus();

		post( 'contact', { id: id } ).then( function ( res ) {
			if ( res.success ) {
				renderPanel( res.data );
			} else {
				closePanel();
			}
		} );
	}

	function closePanel() {
		drawer.hidden = true;
		document.body.classList.remove( 'dak-modal-open' );
		state.contact = null;

		if ( state.returnFocus && document.body.contains( state.returnFocus ) ) {
			state.returnFocus.focus();
		}
	}

	drawer.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-crm-close]' ) ) {
			closePanel();
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! dialog.classList.contains( 'is-open' ) && ! drawer.hidden ) {
			closePanel();
		}

		// Keep Tab inside whichever overlay is open.
		if ( 'Tab' === e.key ) {
			var box = dialog.classList.contains( 'is-open' ) ? dialog.querySelector( '[role="dialog"]' ) : ( drawer.hidden ? null : drawer.querySelector( '.dak-crm-panel' ) );

			if ( ! box ) {
				return;
			}

			var focusable = Array.prototype.filter.call( box.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])' ), function ( el ) {
				return el.offsetParent !== null;
			} );

			if ( ! focusable.length ) {
				return;
			}

			var first = focusable[ 0 ];
			var last = focusable[ focusable.length - 1 ];

			if ( e.shiftKey && ( document.activeElement === first || ! box.contains( document.activeElement ) ) ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	} );

	function section( title, kids ) {
		return h( 'section', { class: 'dak-crm-section' }, [ h( 'h3', { text: title } ) ].concat( kids ) );
	}

	/** After a change in the panel: redraw it and the table behind it. */
	function updated( res ) {
		if ( res.success ) {
			flash( res.data.message || 'Saved.' );
			renderPanel( res.data.contact );
			load();
		}
	}

	function renderPanel( c ) {
		state.contact = c;
		panelBody.textContent = '';

		// Header.
		var contactLine = [];

		if ( c.phone ) {
			contactLine.push( reachLinks( c ) );
		}

		if ( c.email ) {
			contactLine.push( h( 'a', { href: 'mailto:' + c.email, text: c.email } ) );
		}

		var prio = priorityTag( c );

		panelBody.appendChild( h( 'header', { class: 'dak-crm-panel-head' }, [
			h( 'h2', { id: 'dak-crm-panel-title', text: c.name } ),
			h( 'p', { class: 'dak-crm-panel-meta' }, [
				stagePill( c.stage ),
				h( 'span', { class: 'dak-crm-badge', text: c.hasAccount ? 'Patient account ' + c.patientNumber : 'No account' } ),
				h( 'span', { class: 'dak-cell-sub', text: 'Added ' + fmtDate( c.createdAt ) + ' · ' + ( config.sources[ c.source ] || c.source ) } ),
			] ),
			contactLine.length ? h( 'p', { class: 'dak-crm-panel-contact' }, contactLine ) : null,
			prio ? h( 'p', { class: 'dak-crm-priority-line' }, [ prio, h( 'span', { class: 'dak-cell-sub', text: c.summary.priority.reasons.map( function ( x ) {
				return x.label;
			} ).join( ' · ' ) } ) ] ) : null,
		] ) );

		// Where they stand, with the one-click buttons.
		var stageButtons = stageActions( c, updated, true );
		var stageText = stageNote( c );

		panelBody.appendChild( h( 'div', { class: 'dak-crm-stagebox is-' + c.stage }, [
			h( 'p', { class: 'dak-crm-stagebox-text' }, [ h( 'strong', { text: config.stages[ c.stage ] || c.stage } ), stageText ? ' · ' + stageText : '' ] ),
			c.current && c.current.id && ! c.current.canMark && 'booked' === c.stage ? h( 'p', { class: 'dak-crm-help', text: '“Came” and “No-show” appear here once the appointment time has started.' } ) : null,
			stageButtons.length ? h( 'div', { class: 'dak-crm-actions' }, stageButtons ) : null,
		] ) );

		// At a glance (staff).
		if ( staff && c.summary ) {
			var s = c.summary;
			var stats = [
				[ 'Visits', String( s.visits || 0 ) ],
				[ 'Last visit', s.last_visit ? fmtDate( s.last_visit ) : '—' ],
				[ 'Next appointment', s.next_appointment ? fmtDateTime( s.next_appointment ) : '—' ],
				[ 'Paid', money( s.total_paid ) ],
				[ 'Unpaid bookings', s.unpaid ? money( s.unpaid ) : '—' ],
				[ 'No-shows', String( s.no_shows || 0 ) ],
			];

			panelBody.appendChild( h( 'dl', { class: 'dak-crm-stats' }, stats.map( function ( pair ) {
				return h( 'div', {}, [ h( 'dt', { text: pair[ 0 ] } ), h( 'dd', { text: pair[ 1 ] } ) ] );
			} ) ) );
		}

		panelBody.appendChild( detailsForm( c ) );

		if ( staff && c.duplicates && c.duplicates.length ) {
			panelBody.appendChild( section( 'Possible duplicates', [
				h( 'p', { class: 'dak-crm-help', text: 'Same phone or email. Families often share a phone, so only merge when it’s the same person.' } ),
				h( 'ul', { class: 'dak-crm-list' }, c.duplicates.map( function ( d ) {
					return h( 'li', {}, [
						h( 'span', {}, [ h( 'strong', { text: d.name } ), ' ', h( 'span', { class: 'dak-cell-sub', text: [ d.phone, d.email, config.stages[ d.stage ], d.hasAccount ? 'patient account' : '' ].filter( Boolean ).join( ' · ' ) } ) ] ),
						btn( 'Merge into this record', 'dak-button-secondary', function ( e ) {
							if ( window.confirm( 'Merge “' + d.name + '” into “' + c.name + '”? Their bookings, notes and tasks move here and the other record is removed. This can’t be undone.' ) ) { // eslint-disable-line no-alert
								post( 'merge', { id: c.id, source_id: d.id }, e.currentTarget ).then( updated );
							}
						}, { 'aria-label': 'Merge ' + d.name + ' into this record' } ),
					] );
				} ) ),
			] ) );
		}

		if ( staff ) {
			panelBody.appendChild( emailSection( c ) );
		}

		panelBody.appendChild( tasksSection( c ) );
		panelBody.appendChild( notesSection( c ) );
		panelBody.appendChild( timelineSection( c ) );
		focusTitle();
	}

	/** Email: offers & news status, and writing one email (staff). */
	function emailSection( c ) {
		var kids = [];
		var m = c.marketing || {};

		if ( ! c.hasEmail ) {
			kids.push( h( 'p', { class: 'dak-crm-help', text: c.hasAccount ? 'No email address on their account.' : 'No email address yet — add one under Details to email them.' } ) );
			return section( 'Email', kids );
		}

		var status;

		if ( m.allowed ) {
			status = 'Gets offers & news emails.';
		} else if ( m.optedOutAt ) {
			status = 'Unsubscribed from offers & news on ' + fmtDate( m.optedOutAt ) + ( 'link' === m.via ? ' (using the link in an email).' : ' (marked by staff).' );
		} else if ( m.accountOff ) {
			status = 'Turned off announcement emails in their account settings, so they don’t get offers & news.';
		} else {
			status = 'Doesn’t get offers & news: someone else on file with the same email address unsubscribed.';
		}

		var toggle = null;

		if ( m.allowed ) {
			toggle = btn( 'Stop offers & news', 'dak-button-secondary', function ( e ) {
				if ( window.confirm( 'Stop sending offers & news emails to ' + c.name + '? Care messages about their own visits still go to them.' ) ) { // eslint-disable-line no-alert
					post( 'opt_out', { id: c.id, out: '1' }, e.currentTarget ).then( updated );
				}
			} );
		} else if ( m.optedOutAt ) {
			toggle = btn( 'Allow offers & news again', 'dak-button-secondary', function ( e ) {
				if ( window.confirm( 'Only do this if ' + c.name + ' asked to get offers & news again. Allow them?' ) ) { // eslint-disable-line no-alert
					post( 'opt_out', { id: c.id, out: '0' }, e.currentTarget ).then( updated );
				}
			} );
		}

		kids.push( h( 'p', { class: 'dak-crm-help' }, [ status, m.accountOff && m.optedOutAt ? ' Their account’s announcement setting is off too — only they can turn it back on.' : '' ] ) );
		kids.push( h( 'div', { class: 'dak-crm-actions' }, [
			btn( 'Write an email', 'dak-button-primary', function () {
				openComposer( { mode: 'single', contact: c } );
			} ),
			toggle,
		] ) );

		return section( 'Email', kids );
	}

	function labelled( id, label, control, help ) {
		control.id = id;

		return h( 'div', { class: 'dak-crm-field' }, [
			h( 'label', { for: id, text: label } ),
			control,
			help ? h( 'p', { class: 'dak-crm-help', text: help } ) : null,
		] );
	}

	/**
	 * A contact's editable fields (shared by the side panel's Details and
	 * the table's Edit dialog).
	 *
	 * @param {Object} c      Contact (as in the list or panel).
	 * @param {string} prefix ID prefix, unique per place it's shown.
	 * @return {Object} { grid, fields, data() } — data() gives the 'update' request fields.
	 */
	function contactFields( c, prefix ) {
		var fields = {};

		if ( staff ) {
			var editable = ! c.hasAccount;

			fields.name = h( 'input', { type: 'text', class: 'dak-crm-input', value: c.name, readonly: ! editable, maxlength: '191' } );
			fields.phone = h( 'input', { type: 'tel', class: 'dak-crm-input', value: c.phone, readonly: ! editable, maxlength: '40', inputmode: 'tel' } );
			fields.email = h( 'input', { type: 'email', class: 'dak-crm-input', value: c.email, readonly: ! editable, maxlength: '191' } );
			fields.stage = select( mapToOptions( config.manualStages ), config.manualStages[ c.stage ] ? c.stage : 'new', { class: 'dak-crm-input' } );
			fields.lost_reason = h( 'input', { type: 'text', class: 'dak-crm-input', value: c.lostReason, maxlength: '191', placeholder: 'e.g. Went to another clinic' } );
			fields.owner_id = select( [ { id: 0, label: 'Unassigned' } ].concat( config.staff ), c.ownerId, { class: 'dak-crm-input' } );
			fields.source = select( mapToOptions( config.sources ), c.source, { class: 'dak-crm-input' } );
			fields.tags = h( 'input', { type: 'text', class: 'dak-crm-input', value: c.tags.join( ', ' ), list: 'dak-crm-tag-list', placeholder: 'e.g. VIP, Diabetic follow-up' } );
		}

		fields.follow_up_date = h( 'input', { type: 'date', class: 'dak-crm-input', value: c.followUp } );

		var grid = h( 'div', { class: 'dak-crm-form-grid' } );

		if ( staff ) {
			grid.appendChild( labelled( prefix + 'name', 'Name', fields.name ) );
			grid.appendChild( labelled( prefix + 'phone', 'Phone', fields.phone ) );
			grid.appendChild( labelled( prefix + 'email', 'Email', fields.email, c.hasAccount ? 'From their patient account — change it there.' : '' ) );
			// Leads only: once they book, the stage follows the booking.
			if ( c.canStage ) {
				grid.appendChild( labelled( prefix + 'stage', 'Stage', fields.stage, 'Booked, Converted, Not converted and No-show follow their bookings.' ) );

				var lost = labelled( prefix + 'lost', 'Why not booked (optional)', fields.lost_reason );
				lost.hidden = 'not_booked' !== fields.stage.value;
				fields.stage.addEventListener( 'change', function () {
					lost.hidden = 'not_booked' !== fields.stage.value;
				} );
				grid.appendChild( lost );
			}

			grid.appendChild( labelled( prefix + 'owner', 'Owner', fields.owner_id ) );
			grid.appendChild( labelled( prefix + 'source', 'Source', fields.source ) );
			grid.appendChild( labelled( prefix + 'tags', 'Tags', fields.tags, 'Separate with commas.' ) );
		}

		grid.appendChild( labelled( prefix + 'follow', 'Next follow-up', fields.follow_up_date, staff ? '' : 'Reception sees this in the CRM calendar.' ) );

		return {
			grid: grid,
			fields: fields,
			data: function () {
				var data = { id: c.id, follow_up_date: fields.follow_up_date.value };

				if ( staff ) {
					if ( c.canStage ) {
						data.stage = fields.stage.value;
						data.lost_reason = fields.lost_reason.value;
					}

					data.owner_id = fields.owner_id.value;
					data.source = fields.source.value;
					data.tags = fields.tags.value.split( ',' ).map( function ( t ) {
						return t.trim();
					} ).filter( Boolean );

					if ( ! c.hasAccount ) {
						data.name = fields.name.value;
						data.phone = fields.phone.value;
						data.email = fields.email.value;
					}
				}

				return data;
			},
		};
	}

	function detailsForm( c ) {
		var form = h( 'form', { class: 'dak-crm-form', novalidate: true } );
		var cf = contactFields( c, 'dak-crm-f-' );

		form.appendChild( cf.grid );
		form.appendChild( tagDatalist() );

		var save = h( 'button', { type: 'submit', class: 'dak-button dak-button-primary dak-button-sm', text: 'Save details' } );
		form.appendChild( h( 'div', { class: 'dak-crm-actions' }, [ save ] ) );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			post( 'update', cf.data(), save ).then( updated );
		} );

		return section( 'Details', [ form ] );
	}

	/** The table's Edit button: the same fields in a dialog. */
	function openEditDialog( c ) {
		var cf = contactFields( c, 'dak-crm-x-' );
		var error = h( 'p', { class: 'dak-crm-error', role: 'alert', hidden: true } );
		var save = h( 'button', { type: 'submit', class: 'dak-button dak-button-primary', text: 'Save changes' } );
		var form = h( 'form', { class: 'dak-crm-form', novalidate: true }, [
			c.hasAccount ? h( 'p', { class: 'dak-crm-help', text: 'Has a patient account (' + c.patientNumber + '): name, phone and email come from the account.' } ) : null,
			cf.grid,
			error,
			h( 'div', { class: 'dak-crm-actions' }, [ save, btn( 'Cancel', 'dak-button-secondary', closeDialog ) ] ),
		] );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			error.hidden = true;

			post( 'update', cf.data(), save ).then( function ( res ) {
				if ( ! res.success ) {
					flash( '' );
					error.textContent = res.data.message;
					error.hidden = false;

					var field = { name: cf.fields.name, phone: cf.fields.phone, email: cf.fields.email }[ res.data.field ];

					if ( field ) {
						field.focus();
					}

					return;
				}

				closeDialog();
				flash( c.name + ' updated.' );
				load();
			} );
		} );

		openDialog( 'Edit ' + c.name, form );

		// Start where most edits happen for account holders.
		( c.hasAccount ? cf.fields.stage : cf.fields.name ).focus();
	}

	/** The table's Delete button. */
	function deleteContact( c, button ) {
		if ( c.deleteBlock ) {
			window.alert( c.name + ' can’t be deleted.\n\n' + c.deleteBlock ); // eslint-disable-line no-alert
			return;
		}

		if ( ! window.confirm( 'Delete ' + c.name + ' from the CRM?\n\nTheir notes, tasks and CRM history are removed too. This can’t be undone.' ) ) { // eslint-disable-line no-alert
			return;
		}

		post( 'delete', { id: c.id }, button ).then( function ( res ) {
			if ( res.success ) {
				delete state.selected[ c.id ];
				flash( res.data.message );
				load();
			}
		} );
	}

	function tasksSection( c ) {
		var list = h( 'ul', { class: 'dak-crm-list dak-crm-tasks' } );

		c.tasks.forEach( function ( t ) {
			var open = 'open' === t.status;
			var actions = h( 'span', { class: 'dak-crm-row-actions' } );

			if ( open ) {
				actions.appendChild( btn( 'Done', 'dak-button-secondary', function ( e ) {
					taskStatus( t, 'done', e.currentTarget );
				}, { 'aria-label': 'Mark done: ' + t.title } ) );
				actions.appendChild( btn( 'Not reached', 'dak-button-secondary', function ( e ) {
					taskStatus( t, 'not_reached', e.currentTarget );
				}, { 'aria-label': 'Could not reach: ' + t.title } ) );
			} else {
				actions.appendChild( btn( 'Reopen', 'dak-button-secondary', function ( e ) {
					taskStatus( t, 'open', e.currentTarget );
				}, { 'aria-label': 'Reopen: ' + t.title } ) );
			}

			list.appendChild( h( 'li', { class: open ? ( t.overdue ? 'is-overdue' : '' ) : 'is-closed' }, [
				h( 'span', {}, [
					h( 'strong', { text: t.title } ),
					h( 'span', { class: 'dak-cell-sub', text: [ ( open ? ( t.overdue ? 'Overdue · due ' : 'Due ' ) : config.taskStatus[ t.status ] + ' · was due ' ) + fmtDate( t.due_date ), t.assignee_name ? 'for ' + t.assignee_name : 'unassigned', t.outcome ? '“' + t.outcome + '”' : '' ].filter( Boolean ).join( ' · ' ) } ),
				] ),
				actions,
			] ) );
		} );

		var title = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '191', placeholder: 'e.g. Call to book a review visit' } );
		var due = h( 'input', { type: 'date', class: 'dak-crm-input', value: addDays( config.today, 1 ) } );
		var assignee = select( [ { id: 0, label: 'Unassigned' } ].concat( config.staff ), staff ? config.userId : 0, { class: 'dak-crm-input' } );
		var addBtn = h( 'button', { type: 'submit', class: 'dak-button dak-button-secondary dak-button-sm', text: 'Add task' } );
		var form = h( 'form', { class: 'dak-crm-form dak-crm-inline-form', novalidate: true }, [
			labelled( 'dak-crm-t-title', 'New task', title ),
			labelled( 'dak-crm-t-due', 'Due', due ),
			labelled( 'dak-crm-t-who', 'For', assignee ),
			h( 'div', { class: 'dak-crm-actions' }, [ addBtn ] ),
		] );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			if ( ! title.value.trim() ) {
				title.focus();
				return;
			}

			post( 'task_add', { id: c.id, title: title.value, due_date: due.value, assignee_id: assignee.value }, addBtn ).then( updated );
		} );

		return section( 'Tasks', [ c.tasks.length ? list : h( 'p', { class: 'dak-crm-help', text: 'No tasks yet.' } ), form ] );
	}

	function taskStatus( t, status, button ) {
		var outcome = '';

		if ( 'open' !== status ) {
			outcome = window.prompt( 'Anything to note? (optional, e.g. “Booked for Monday”)', '' ); // eslint-disable-line no-alert

			if ( null === outcome ) {
				return null;
			}
		}

		return post( 'task_update', { task_id: t.id, status: status, outcome: outcome }, button ).then( function ( res ) {
			if ( state.contact && res.success ) {
				updated( res );
			}

			if ( ! root.querySelector( '[data-crm-tasks]' ).hidden ) {
				loadTasks();
			}

			return res;
		} );
	}

	function notesSection( c ) {
		var body = h( 'textarea', { class: 'dak-crm-input', rows: '3', maxlength: '4000', placeholder: 'e.g. Prefers evening appointments. Asked about the diabetes package.' } );
		var addBtn = h( 'button', { type: 'submit', class: 'dak-button dak-button-secondary dak-button-sm', text: 'Add note' } );
		var form = h( 'form', { class: 'dak-crm-form', novalidate: true }, [
			labelled( 'dak-crm-note', 'New note', body, 'Staff notes about contact and bookings — keep clinical notes in the encounter.' ),
			h( 'div', { class: 'dak-crm-actions' }, [ addBtn ] ),
		] );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();

			if ( ! body.value.trim() ) {
				body.focus();
				return;
			}

			post( 'note', { id: c.id, body: body.value }, addBtn ).then( updated );
		} );

		return section( 'Notes', [ form ] );
	}

	function timelineSection( c ) {
		var icons = { appointment: 'Booking', visit: 'Visit', request: 'Request', note: 'Note', activity: 'Update', email: 'Email', review: 'Review', hidden: '' };
		var list = h( 'ol', { class: 'dak-crm-timeline' } );

		c.timeline.forEach( function ( item ) {
			var link = null;

			if ( item.meta && item.meta.appointment_id && config.urls.appointments ) {
				link = h( 'a', { href: config.urls.appointments + '#dak-appointment-' + item.meta.appointment_id, text: 'Open in Appointments' } );
			} else if ( item.meta && item.meta.encounter_id && config.urls.encounter ) {
				link = h( 'a', { href: config.urls.encounter + '&encounter_id=' + item.meta.encounter_id, text: 'Open encounter' } );
			} else if ( item.meta && item.meta.campaign_id && staff ) {
				link = h( 'button', { type: 'button', class: 'dak-crm-linkish', text: 'Open group email', onclick: function () {
					openCampaign( item.meta.campaign_id );
				} } );
			}

			var body = item.meta && item.meta.body ? h( 'details', { class: 'dak-crm-tl-message' }, [
				h( 'summary', { text: 'Show message' } ),
				h( 'div', { class: 'dak-crm-prewrap', text: item.meta.body } ),
			] ) : null;

			list.appendChild( h( 'li', { class: 'is-' + item.type + ( item.meta && item.meta.rating && item.meta.rating <= 2 ? ' is-low' : '' ) }, [
				icons[ item.type ] ? h( 'span', { class: 'dak-crm-tl-type', text: icons[ item.type ] } ) : null,
				h( 'span', { class: 'dak-crm-tl-body' }, [
					h( 'strong', { text: item.title } ),
					item.detail ? h( 'span', { class: 'dak-crm-tl-detail', text: item.detail } ) : null,
					body,
					link,
				] ),
				item.at ? h( 'time', { datetime: item.at, text: fmtDateTime( item.at ) } ) : null,
			] ) );
		} );

		return section( 'History', [ c.timeline.length ? list : h( 'p', { class: 'dak-crm-help', text: 'Nothing yet.' } ) ] );
	}

	/* ------------------------------------------------------------------
	 * Doctors view (staff): the clinic's active doctors, to email one or
	 * many. Not CRM contacts — read live from their accounts (Crm_Doctors).
	 * ---------------------------------------------------------------- */

	var docs = { list: null, q: '', specialty: '', clinic: '', emailed: '', selected: {}, loading: false };

	/** The box the Doctors view draws into (made on first use). */
	function doctorsBox() {
		var people = root.querySelector( '[data-crm-people]' );
		var box = people.querySelector( '[data-crm-doctors]' );

		if ( ! box ) {
			box = h( 'div', { class: 'dak-crm-doctors', 'data-crm-doctors': '' } );
			people.querySelector( '.dak-crm-viewbar' ).insertAdjacentElement( 'afterend', box );
		}

		return box;
	}

	/** Switches the People card between patients and doctors. */
	function setDoctorsMode( on ) {
		root.querySelector( '[data-crm-people]' ).setAttribute( 'data-mode', on ? 'doctors' : 'people' );
		doctorsBox().hidden = ! on;
	}

	function loadDoctors( force ) {
		setDoctorsMode( true );
		renderViews();

		if ( docs.list && ! force ) {
			renderDoctors();
			return Promise.resolve();
		}

		var box = doctorsBox();

		docs.loading = true;
		box.setAttribute( 'aria-busy', 'true' );

		if ( ! docs.list ) {
			box.textContent = '';
			box.appendChild( h( 'p', { class: 'dak-crm-loading', role: 'status', text: 'Loading doctors…' } ) );
		}

		return post( 'doctors', {} ).then( function ( res ) {
			docs.loading = false;
			box.removeAttribute( 'aria-busy' );

			if ( res.success ) {
				docs.list = res.data.doctors || [];

				// Drop selections of doctors no longer listed.
				Object.keys( docs.selected ).forEach( function ( id ) {
					if ( ! docById( id ) ) {
						delete docs.selected[ id ];
					}
				} );
			}

			renderViews();

			if ( 'doctors' === state.view ) {
				renderDoctors();
			}
		} );
	}

	function docById( id ) {
		return ( docs.list || [] ).filter( function ( d ) {
			return String( d.id ) === String( id );
		} )[ 0 ] || null;
	}

	/** Doctors matching the search and filters. */
	function filteredDoctors() {
		var words = docs.q.toLowerCase().split( /\s+/ ).filter( Boolean );
		var cutoff = addDays( config.today, -90 );

		return ( docs.list || [] ).filter( function ( d ) {
			var text = [ d.name, d.email, d.phone ].concat( d.specialties, d.clinics ).join( ' ' ).toLowerCase();

			if ( words.some( function ( w ) {
				return -1 === text.indexOf( w );
			} ) ) {
				return false;
			}

			if ( docs.specialty && -1 === d.specialties.indexOf( docs.specialty ) ) {
				return false;
			}

			if ( docs.clinic && ( '__video' === docs.clinic ? ! d.video : -1 === d.clinics.indexOf( docs.clinic ) ) ) {
				return false;
			}

			if ( 'never' === docs.emailed && d.lastEmailed ) {
				return false;
			}

			if ( 'stale' === docs.emailed && d.lastEmailed && d.lastEmailed.slice( 0, 10 ) >= cutoff ) {
				return false;
			}

			return true;
		} );
	}

	function uniqueSorted( lists ) {
		var seen = {};

		lists.forEach( function ( list ) {
			list.forEach( function ( v ) {
				seen[ v ] = true;
			} );
		} );

		return Object.keys( seen ).sort( function ( a, b ) {
			return a.localeCompare( b );
		} );
	}

	function doctorAvatar( d, size ) {
		var initials = d.name.replace( /^Dr\.?\s+/i, '' ).split( /\s+/ ).map( function ( w ) {
			return w.charAt( 0 );
		} ).join( '' ).slice( 0, 2 ).toUpperCase();
		var wrap = h( 'span', { class: 'dak-crm-doc-avatar' + ( 'lg' === size ? ' is-lg' : '' ), 'aria-hidden': 'true' }, [ h( 'span', { text: initials } ) ] );

		if ( d.photo ) {
			var img = h( 'img', { src: d.photo, alt: '', loading: 'lazy' } );

			img.addEventListener( 'error', function () {
				img.remove();
			} );
			wrap.appendChild( img );
		}

		return wrap;
	}

	/** Opens the composer for some doctors (ids) or all of them. */
	function emailDoctors( ids, trigger ) {
		var all = ! ids;
		var count = all ? ( docs.list || [] ).length : ids.length;

		openComposer( {
			mode: 'group',
			audience: {
				type: 'doctors',
				all: all,
				ids: ids || [],
				count: count,
				label: all ? 'All active doctors (' + count + ')' : ( 1 === count ? '1 selected doctor' : count + ' selected doctors' ),
			},
		}, trigger );
	}

	function renderDoctors() {
		var box = doctorsBox();
		var list = docs.list || [];

		box.textContent = '';

		// Toolbar: search and filters, then the email actions.
		var search = h( 'input', { type: 'search', class: 'dak-crm-input dak-crm-search-input', placeholder: 'Search name, email, specialty, clinic', value: docs.q, 'aria-label': 'Search doctors' } );
		var specialties = uniqueSorted( list.map( function ( d ) {
			return d.specialties;
		} ) );
		var clinics = uniqueSorted( list.map( function ( d ) {
			return d.clinics;
		} ) );
		var hasVideo = list.some( function ( d ) {
			return d.video;
		} );

		var spec = select( [ { id: '', label: 'All specialties' } ].concat( specialties.map( function ( s ) {
			return { id: s, label: s };
		} ) ), docs.specialty, { class: 'dak-crm-input dak-crm-quick' + ( docs.specialty ? ' is-set' : '' ), 'aria-label': 'Specialty' } );
		var clin = select( [ { id: '', label: 'All clinics' } ].concat( hasVideo ? [ { id: '__video', label: 'Video consultation' } ] : [] ).concat( clinics.map( function ( s ) {
			return { id: s, label: s };
		} ) ), docs.clinic, { class: 'dak-crm-input dak-crm-quick' + ( docs.clinic ? ' is-set' : '' ), 'aria-label': 'Clinic' } );
		var emailed = select( [
			{ id: '', label: 'Any email history' },
			{ id: 'never', label: 'Never emailed' },
			{ id: 'stale', label: 'Not emailed in 90 days' },
		], docs.emailed, { class: 'dak-crm-input dak-crm-quick' + ( docs.emailed ? ' is-set' : '' ), 'aria-label': 'Email history' } );

		search.addEventListener( 'input', function () {
			docs.q = search.value;
			renderDoctorRows();
		} );
		[ [ spec, 'specialty' ], [ clin, 'clinic' ], [ emailed, 'emailed' ] ].forEach( function ( pair ) {
			pair[ 0 ].addEventListener( 'change', function () {
				docs[ pair[ 1 ] ] = pair[ 0 ].value;
				pair[ 0 ].classList.toggle( 'is-set', !! pair[ 0 ].value );
				renderDoctorRows();
			} );
		} );

		box.appendChild( h( 'div', { class: 'dak-crm-doc-intro' }, [
			h( 'p', { class: 'dak-crm-help', text: 'Active doctors on your panel. Tick doctors to email them together, or open one for their details and the emails they’ve had from the CRM.' } ),
		] ) );

		box.appendChild( h( 'div', { class: 'dak-crm-toolbar dak-crm-doc-toolbar' }, [
			h( 'label', { class: 'dak-crm-search' }, [ icon( 'search' ), search ] ),
			spec,
			clin,
			emailed,
			h( 'span', { class: 'dak-crm-toolbar-gap' } ),
			list.length ? btn( 'Email all doctors (' + list.length + ')', 'dak-button-secondary', function ( e ) {
				emailDoctors( null, e.currentTarget );
			} ) : null,
		] ) );

		box.appendChild( h( 'div', { class: 'dak-crm-bulk dak-crm-doc-bulk', 'data-crm-doc-bulk': '', hidden: true } ) );
		box.appendChild( h( 'p', { class: 'dak-crm-summary', 'aria-live': 'polite', 'data-crm-doc-summary': '' } ) );
		box.appendChild( h( 'div', { class: 'dak-crm-table-wrap', 'data-crm-doc-table': '' } ) );

		renderDoctorRows();
	}

	function renderDoctorBulk() {
		var bar = root.querySelector( '[data-crm-doc-bulk]' );
		var ids = Object.keys( docs.selected ).map( Number );

		if ( ! bar ) {
			return;
		}

		bar.textContent = '';
		bar.hidden = ! ids.length;

		if ( ! ids.length ) {
			return;
		}

		bar.appendChild( h( 'strong', { text: ids.length + ( 1 === ids.length ? ' doctor selected' : ' doctors selected' ) } ) );
		bar.appendChild( btn( 1 === ids.length ? 'Email this doctor' : 'Email these ' + ids.length + ' doctors', 'dak-button-primary', function ( e ) {
			emailDoctors( ids, e.currentTarget );
		} ) );
		bar.appendChild( btn( 'Clear selection', 'dak-button-secondary', function () {
			docs.selected = {};
			renderDoctorRows();
		} ) );
	}

	function renderDoctorRows() {
		var wrap = root.querySelector( '[data-crm-doc-table]' );
		var summary = root.querySelector( '[data-crm-doc-summary]' );
		var rows = filteredDoctors();
		var total = ( docs.list || [] ).length;

		if ( ! wrap ) {
			return;
		}

		wrap.textContent = '';
		summary.textContent = rows.length === total
			? total + ( 1 === total ? ' active doctor.' : ' active doctors.' )
			: rows.length + ' of ' + total + ' doctors match.';

		renderDoctorBulk();

		if ( ! total ) {
			wrap.appendChild( h( 'div', { class: 'dak-crm-empty', text: 'No active doctors yet. Doctors appear here once their registration is approved.' } ) );
			return;
		}

		if ( ! rows.length ) {
			wrap.appendChild( h( 'div', { class: 'dak-crm-empty', text: 'No doctors match. Try another search or clear the filters.' } ) );
			return;
		}

		var allOn = rows.every( function ( d ) {
			return docs.selected[ d.id ] || ! d.hasEmail;
		} );
		var all = h( 'input', { type: 'checkbox', checked: allOn, 'aria-label': 'Select all doctors shown' } );

		all.addEventListener( 'change', function () {
			rows.forEach( function ( d ) {
				if ( all.checked && d.hasEmail ) {
					docs.selected[ d.id ] = true;
				} else {
					delete docs.selected[ d.id ];
				}
			} );
			renderDoctorRows();
		} );

		var head = [ h( 'th', { scope: 'col', class: 'dak-crm-col-check' }, [ all ] ) ];

		[ 'Doctor', 'Contact', 'Clinics', 'Last emailed', 'Actions' ].forEach( function ( t ) {
			head.push( h( 'th', { scope: 'col', class: 'Actions' === t ? 'dak-crm-col-actions' : null, text: t } ) );
		} );

		var tbody = h( 'tbody' );

		rows.forEach( function ( d ) {
			var check = h( 'input', { type: 'checkbox', checked: !! docs.selected[ d.id ], disabled: ! d.hasEmail, 'aria-label': 'Select ' + d.name, title: d.hasEmail ? null : 'No valid email address' } );

			check.addEventListener( 'change', function () {
				if ( check.checked ) {
					docs.selected[ d.id ] = true;
				} else {
					delete docs.selected[ d.id ];
				}

				check.closest( 'tr' ).classList.toggle( 'is-selected', check.checked );
				renderDoctorBulk();
			} );

			var clinicChips = d.clinics.slice( 0, 2 ).map( function ( c ) {
				return h( 'span', { class: 'dak-crm-doc-chip', title: c, text: c } );
			} );

			if ( d.clinics.length > 2 ) {
				clinicChips.push( h( 'span', { class: 'dak-crm-doc-chip is-more', title: d.clinics.slice( 2 ).join( ', ' ), text: '+' + ( d.clinics.length - 2 ) } ) );
			}

			if ( d.video ) {
				clinicChips.push( h( 'span', { class: 'dak-crm-doc-chip is-video', text: 'Video' } ) );
			}

			var mailBtn = iconBtn( 'mail', 'Email ' + d.name, d.hasEmail ? 'Write an email' : 'No valid email address', function ( e ) {
				if ( d.hasEmail ) {
					openComposer( { mode: 'single', doctor: d }, e.currentTarget );
				}
			}, ! d.hasEmail );

			tbody.appendChild( h( 'tr', { 'data-row': '', class: docs.selected[ d.id ] ? 'is-selected' : null }, [
				h( 'td', { class: 'dak-crm-col-check dak-col-select', 'data-label': 'Select' }, [ check ] ),
				h( 'td', { 'data-label': 'Doctor', class: 'dak-crm-col-name dak-col-primary' }, [
					h( 'span', { class: 'dak-crm-doc-cell' }, [
						doctorAvatar( d ),
						h( 'span', { class: 'dak-crm-doc-id' }, [
							h( 'button', { type: 'button', class: 'dak-crm-name', text: d.name, 'aria-label': 'Open ' + d.name, onclick: function ( e ) {
								openDoctorPanel( d.id, e.currentTarget );
							} } ),
							h( 'span', { class: 'dak-cell-sub', text: d.specialties.length ? d.specialties.join( ', ' ) : 'No specialty set' } ),
						] ),
					] ),
				] ),
				h( 'td', { 'data-label': 'Contact' }, [
					d.email ? h( 'span', { class: 'dak-crm-clip' + ( d.hasEmail ? '' : ' dak-crm-doc-bad' ), title: d.email, text: d.email } ) : h( 'span', { class: 'dak-cell-sub', text: 'No email' } ),
					d.phone ? h( 'span', { class: 'dak-cell-sub', text: d.phone } ) : null,
				] ),
				h( 'td', { 'data-label': 'Clinics' }, [ clinicChips.length ? h( 'span', { class: 'dak-crm-doc-chips' }, clinicChips ) : h( 'span', { class: 'dak-cell-sub', text: '—' } ) ] ),
				h( 'td', { 'data-label': 'Last emailed', class: 'dak-crm-nowrap' }, [
					d.lastEmailed ? h( 'span', { text: relative( d.lastEmailed ) } ) : h( 'span', { class: 'dak-cell-sub', text: 'Never' } ),
					d.emailCount ? h( 'span', { class: 'dak-cell-sub', text: d.emailCount + ( 1 === d.emailCount ? ' email' : ' emails' ) } ) : null,
				] ),
				h( 'td', { 'data-label': 'Actions', class: 'dak-crm-col-actions' }, [ h( 'span', { class: 'dak-crm-row-actions' }, [ mailBtn ] ) ] ),
			] ) );
		} );

		wrap.appendChild( h( 'table', { class: 'dak-data-table dak-crm-table dak-crm-doc-table' }, [ h( 'thead', {}, [ h( 'tr', {}, head ) ] ), tbody ] ) );
	}

	function openDoctorPanel( id, trigger ) {
		showDrawer( trigger );
		panelBody.appendChild( h( 'p', { class: 'dak-crm-loading', role: 'status', text: 'Loading…' } ) );
		drawer.querySelector( '.dak-crm-panel' ).focus();

		post( 'doctor', { doctor_id: id } ).then( function ( res ) {
			if ( res.success ) {
				renderDoctorPanel( res.data );
			} else {
				closePanel();
			}
		} );
	}

	function renderDoctorPanel( d ) {
		panelBody.textContent = '';

		var contactLine = [];

		if ( d.phone ) {
			contactLine.push( h( 'a', { href: 'tel:' + d.phone.replace( /[^0-9+]/g, '' ), text: d.phone } ) );
		}

		if ( d.email ) {
			contactLine.push( h( 'a', { href: 'mailto:' + d.email, text: d.email } ) );
		}

		panelBody.appendChild( h( 'header', { class: 'dak-crm-panel-head dak-crm-doc-head' }, [
			doctorAvatar( d, 'lg' ),
			h( 'div', {}, [
				h( 'h2', { id: 'dak-crm-panel-title', text: d.name } ),
				h( 'p', { class: 'dak-crm-panel-meta' }, [
					h( 'span', { class: 'dak-crm-badge', text: 'Doctor' } ),
					h( 'span', { class: 'dak-cell-sub', text: d.specialties.length ? d.specialties.join( ', ' ) : 'No specialty set' } ),
				] ),
				contactLine.length ? h( 'p', { class: 'dak-crm-panel-contact' }, contactLine ) : null,
			] ),
		] ) );

		panelBody.appendChild( h( 'dl', { class: 'dak-crm-stats' }, [
			[ 'Clinics', String( d.clinics.length ) + ( d.video ? ' + video' : '' ) ],
			[ 'Emails from the CRM', String( d.emailCount || 0 ) ],
			[ 'Last emailed', d.lastEmailed ? fmtDate( d.lastEmailed ) : 'Never' ],
		].map( function ( pair ) {
			return h( 'div', {}, [ h( 'dt', { text: pair[ 0 ] } ), h( 'dd', { text: pair[ 1 ] } ) ] );
		} ) ) );

		panelBody.appendChild( section( 'Email', [
			d.hasEmail
				? h( 'p', { class: 'dak-crm-help', text: 'Emails to doctors go out as clinic messages (no unsubscribe link) and are kept in the history below.' } )
				: h( 'p', { class: 'dak-crm-help', text: 'This doctor has no valid email address on their account, so they can’t be emailed.' } ),
			h( 'div', { class: 'dak-crm-actions' }, [
				d.hasEmail ? btn( 'Write an email', 'dak-button-primary', function () {
					openComposer( { mode: 'single', doctor: d } );
				} ) : null,
				d.profileUrl ? h( 'a', { class: 'dak-button dak-button-secondary dak-button-sm', href: d.profileUrl, target: '_blank', rel: 'noopener', text: 'View public profile' } ) : null,
			] ),
		] ) );

		panelBody.appendChild( section( 'Clinics', [
			d.clinics.length || d.video ? h( 'ul', { class: 'dak-crm-doc-clinics' }, d.clinics.map( function ( c ) {
				return h( 'li', { text: c } );
			} ).concat( d.video ? [ h( 'li', { class: 'is-video', text: 'Video consultation' } ) ] : [] ) ) : h( 'p', { class: 'dak-crm-help', text: 'No clinics set up.' } ),
		] ) );

		var list = h( 'ol', { class: 'dak-crm-timeline' } );

		( d.history || [] ).forEach( function ( m ) {
			var detail = [];

			if ( m.campaign ) {
				detail.push( 'Group email “' + m.campaign + '”' );
			}

			if ( 'sent' !== m.status ) {
				detail.push( m.statusLabel + ( m.error ? ': ' + m.error : '' ) );
			}

			if ( m.by ) {
				detail.push( 'by ' + m.by );
			}

			list.appendChild( h( 'li', { class: 'is-email' }, [
				h( 'span', { class: 'dak-crm-tl-type', text: 'Email' } ),
				h( 'span', { class: 'dak-crm-tl-body' }, [
					h( 'strong', { text: m.subject } ),
					detail.length ? h( 'span', { class: 'dak-crm-tl-detail', text: detail.join( ' · ' ) } ) : null,
					m.body ? h( 'details', { class: 'dak-crm-tl-message' }, [
						h( 'summary', { text: 'Show message' } ),
						h( 'div', { class: 'dak-crm-prewrap', text: m.body } ),
					] ) : null,
					m.campaignId ? h( 'button', { type: 'button', class: 'dak-crm-linkish', text: 'Open group email', onclick: function () {
						openCampaign( m.campaignId );
					} } ) : null,
				] ),
				m.at ? h( 'time', { datetime: m.at, text: fmtDateTime( m.at ) } ) : null,
			] ) );
		} );

		panelBody.appendChild( section( 'Email history', [ ( d.history || [] ).length ? list : h( 'p', { class: 'dak-crm-help', text: 'No emails from the CRM yet.' } ) ] ) );
		focusTitle();
	}

	/* ------------------------------------------------------------------
	 * Tasks tab
	 * ---------------------------------------------------------------- */

	function loadTasks() {
		var box = root.querySelector( '[data-crm-tasks]' );

		return post( 'tasks', { who: state.taskWho, upcoming: state.taskUpcoming ? '1' : '' } ).then( function ( res ) {
			if ( ! res.success ) {
				return;
			}

			box.textContent = '';

			var controls = h( 'div', { class: 'dak-crm-task-controls' } );

			if ( staff ) {
				var who = select( [ { id: 'mine', label: 'My tasks' }, { id: 'all', label: 'Everyone’s tasks' } ], state.taskWho, { class: 'dak-crm-input', 'aria-label': 'Whose tasks' } );
				who.addEventListener( 'change', function () {
					state.taskWho = who.value;
					loadTasks();
				} );
				controls.appendChild( who );
			}

			var upcoming = h( 'input', { type: 'checkbox', id: 'dak-crm-upcoming', checked: state.taskUpcoming } );
			upcoming.addEventListener( 'change', function () {
				state.taskUpcoming = upcoming.checked;
				loadTasks();
			} );
			controls.appendChild( h( 'label', { class: 'dak-crm-check', for: 'dak-crm-upcoming' }, [ upcoming, ' Include tasks due later' ] ) );
			box.appendChild( controls );

			var tasks = res.data.tasks;
			var groups = [
				[ 'Overdue', tasks.filter( function ( t ) {
					return t.due_date < config.today;
				} ) ],
				[ 'Today', tasks.filter( function ( t ) {
					return t.due_date === config.today;
				} ) ],
				[ 'Later', tasks.filter( function ( t ) {
					return t.due_date > config.today;
				} ) ],
			];

			if ( ! tasks.length ) {
				box.appendChild( h( 'div', { class: 'dak-crm-empty', text: state.taskUpcoming ? 'No open tasks.' : 'Nothing due today. Open tasks due later appear when you tick “Include tasks due later”.' } ) );
			}

			groups.forEach( function ( g ) {
				if ( ! g[ 1 ].length ) {
					return;
				}

				box.appendChild( h( 'h3', { class: 'dak-crm-group-title', text: g[ 0 ] + ' (' + g[ 1 ].length + ')' } ) );
				box.appendChild( h( 'ul', { class: 'dak-crm-list dak-crm-tasks' }, g[ 1 ].map( function ( t ) {
					return h( 'li', { class: t.overdue ? 'is-overdue' : '' }, [
						h( 'span', {}, [
							h( 'button', { type: 'button', class: 'dak-crm-name', text: t.contact_name, onclick: function ( e ) {
								openPanel( t.contact_id, e.currentTarget );
							} } ),
							h( 'strong', { class: 'dak-crm-task-title', text: t.title } ),
							h( 'span', { class: 'dak-cell-sub', text: [ 'Due ' + fmtDate( t.due_date ), t.contact_phone, t.assignee_name ? 'for ' + t.assignee_name : 'unassigned' ].filter( Boolean ).join( ' · ' ) } ),
						] ),
						h( 'span', { class: 'dak-crm-row-actions' }, [
							btn( 'Done', 'dak-button-secondary', function ( e ) {
								taskStatus( t, 'done', e.currentTarget );
							}, { 'aria-label': 'Mark done: ' + t.title + ' for ' + t.contact_name } ),
							btn( 'Not reached', 'dak-button-secondary', function ( e ) {
								taskStatus( t, 'not_reached', e.currentTarget );
							}, { 'aria-label': 'Could not reach ' + t.contact_name } ),
						] ),
					] );
				} ) ) );
			} );

			updateTaskCount( tasks );
		} );
	}

	function updateTaskCount( tasks ) {
		var badge = root.querySelector( '[data-crm-task-count]' );
		var due = tasks.filter( function ( t ) {
			return t.due_date <= config.today;
		} ).length;

		badge.textContent = String( due );
		badge.hidden = ! due;
	}

	/* ------------------------------------------------------------------
	 * People / Tasks switch
	 * ---------------------------------------------------------------- */

	var tabs = Array.prototype.slice.call( root.querySelectorAll( '[data-crm-switch]' ) );

	function switchTo( name, focus ) {
		tabs.forEach( function ( t ) {
			var on = t.getAttribute( 'data-crm-switch' ) === name;
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.setAttribute( 'tabindex', on ? '0' : '-1' );
			t.classList.toggle( 'is-active', on );

			if ( on && focus ) {
				t.focus();
			}
		} );

		root.querySelector( '[data-crm-people]' ).hidden = 'people' !== name;
		root.querySelector( '[data-crm-tasks]' ).hidden = 'tasks' !== name;

		var emails = root.querySelector( '[data-crm-emails]' );

		if ( emails ) {
			emails.hidden = 'emails' !== name;
		}

		if ( 'tasks' === name ) {
			loadTasks();
		} else if ( 'emails' === name ) {
			loadEmails();
		}

		var reports = root.querySelector( '[data-crm-reports]' );

		if ( reports ) {
			reports.hidden = 'reports' !== name;

			if ( 'reports' === name ) {
				loadReports();
			}
		}
	}

	tabs.forEach( function ( t, i ) {
		t.addEventListener( 'click', function () {
			switchTo( t.getAttribute( 'data-crm-switch' ), false );
		} );
		t.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowRight' === e.key || 'ArrowLeft' === e.key ) {
				e.preventDefault();
				var next = tabs[ ( i + ( 'ArrowRight' === e.key ? 1 : tabs.length - 1 ) ) % tabs.length ];
				switchTo( next.getAttribute( 'data-crm-switch' ), true );
			}
		} );
	} );

	/* ------------------------------------------------------------------
	 * Add contact dialog, export (staff)
	 * ---------------------------------------------------------------- */

	function openDialog( title, content ) {
		state.returnFocus = document.activeElement;
		dialog.querySelector( '[data-crm-dialog-title]' ).textContent = title;
		var body = dialog.querySelector( '[data-crm-dialog-body]' );
		body.textContent = '';
		body.appendChild( content );
		dialog.classList.add( 'is-open' );
		dialog.setAttribute( 'aria-hidden', 'false' );
		document.body.classList.add( 'dak-modal-open' );
		( body.querySelector( 'input, select' ) || dialog.querySelector( '[role="dialog"]' ) ).focus();
	}

	function closeDialog() {
		dialog.classList.remove( 'is-open' );
		dialog.setAttribute( 'aria-hidden', 'true' );

		if ( drawer.hidden ) {
			document.body.classList.remove( 'dak-modal-open' );
		}

		if ( state.returnFocus && document.body.contains( state.returnFocus ) ) {
			state.returnFocus.focus();
		}
	}

	dialog.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-crm-dialog-close]' ) ) {
			closeDialog();
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && dialog.classList.contains( 'is-open' ) ) {
			closeDialog();
		}
	} );

	function openAddDialog() {
		var name = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '191', autocomplete: 'off' } );
		var phone = h( 'input', { type: 'tel', class: 'dak-crm-input', maxlength: '40', inputmode: 'tel', placeholder: 'e.g. 0300 1234567' } );
		var email = h( 'input', { type: 'email', class: 'dak-crm-input', maxlength: '191' } );
		var source = select( mapToOptions( config.sources ), 'phone', { class: 'dak-crm-input' } );
		var owner = select( [ { id: 0, label: 'Unassigned' } ].concat( config.staff ), config.userId, { class: 'dak-crm-input' } );
		var error = h( 'p', { class: 'dak-crm-error', role: 'alert', hidden: true } );
		var save = h( 'button', { type: 'submit', class: 'dak-button dak-button-primary', text: 'Add contact' } );
		var form = h( 'form', { class: 'dak-crm-form', novalidate: true }, [
			labelled( 'dak-crm-a-name', 'Name', name ),
			labelled( 'dak-crm-a-phone', 'Phone', phone, 'A phone number or an email is needed.' ),
			labelled( 'dak-crm-a-email', 'Email', email ),
			labelled( 'dak-crm-a-source', 'Where did they come from?', source ),
			labelled( 'dak-crm-a-owner', 'Owner', owner ),
			error,
			h( 'div', { class: 'dak-crm-actions' }, [ save, btn( 'Cancel', 'dak-button-secondary', closeDialog ) ] ),
		] );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			error.hidden = true;

			post( 'create', { name: name.value, phone: phone.value, email: email.value, source: source.value, owner_id: owner.value }, save ).then( function ( res ) {
				if ( ! res.success ) {
					flash( '' );
					error.textContent = res.data.message;
					error.hidden = false;
					var field = { name: name, phone: phone, email: email }[ res.data.field ];
					( field || name ).focus();
					return;
				}

				closeDialog();
				flash( res.data.message );
				load();
				openPanel( res.data.id, root.querySelector( '[data-crm-head-actions] .dak-button-primary' ) );
			} );
		} );

		openDialog( 'Add contact', form );
	}

	function exportCsv( e ) {
		var fields = { view: state.view };

		Object.keys( state.filters ).forEach( function ( k ) {
			fields[ k ] = state.filters[ k ];
		} );

		post( 'export', fields, e.currentTarget ).then( function ( res ) {
			if ( ! res.success ) {
				return;
			}

			var blob = new Blob( [ '﻿' + res.data.csv ], { type: 'text/csv;charset=utf-8' } );
			var a = h( 'a', { href: URL.createObjectURL( blob ), download: res.data.filename } );
			document.body.appendChild( a );
			a.click();
			setTimeout( function () {
				URL.revokeObjectURL( a.href );
				a.remove();
			}, 1000 );
			flash( res.data.count + ' contacts exported.' );
		} );
	}

	/* ------------------------------------------------------------------
	 * Import from CSV (staff)
	 * ---------------------------------------------------------------- */

	/**
	 * Rows of a CSV file (quoted fields, "" escapes, line breaks inside
	 * quotes). The delimiter is whichever of , ; or tab the header uses most.
	 */
	function parseCsv( text ) {
		text = text.replace( /^﻿/, '' );

		var first = text.split( /\r?\n/ )[ 0 ] || '';
		var delim = [ ',', ';', '\t' ].map( function ( d ) {
			return [ d, first.split( d ).length ];
		} ).sort( function ( a, b ) {
			return b[ 1 ] - a[ 1 ];
		} )[ 0 ][ 0 ];
		var rows = [];
		var row = [];
		var field = '';
		var quoted = false;

		for ( var i = 0; i < text.length; i++ ) {
			var c = text[ i ];

			if ( quoted ) {
				if ( '"' === c && '"' === text[ i + 1 ] ) {
					field += '"';
					i++;
				} else if ( '"' === c ) {
					quoted = false;
				} else {
					field += c;
				}
			} else if ( '"' === c ) {
				quoted = true;
			} else if ( c === delim ) {
				row.push( field );
				field = '';
			} else if ( '\n' === c ) {
				row.push( field );
				rows.push( row );
				row = [];
				field = '';
			} else if ( '\r' !== c ) {
				field += c;
			}
		}

		if ( '' !== field || row.length ) {
			row.push( field );
			rows.push( row );
		}

		return rows.filter( function ( r ) {
			return r.some( function ( v ) {
				return '' !== v.trim();
			} );
		} );
	}

	/** Best guess of the field a column header means. */
	function guessField( header ) {
		var hd = String( header ).toLowerCase().replace( /[^a-z0-9]+/g, ' ' ).trim();
		var guesses = {
			name: [ 'name', 'full name', 'patient', 'patient name', 'contact', 'contact name' ],
			phone: [ 'phone', 'mobile', 'cell', 'phone number', 'mobile number', 'contact number', 'whatsapp', 'tel', 'telephone' ],
			email: [ 'email', 'e mail', 'email address' ],
			source: [ 'source', 'lead source', 'channel' ],
			stage: [ 'stage', 'status' ],
			owner: [ 'owner', 'assigned to', 'staff' ],
			tags: [ 'tags', 'tag', 'labels' ],
			follow_up: [ 'next follow up', 'follow up', 'follow up date', 'followup' ],
			note: [ 'note', 'notes', 'comment', 'comments', 'remarks' ],
		};

		return Object.keys( guesses ).filter( function ( f ) {
			return guesses[ f ].indexOf( hd ) !== -1;
		} )[ 0 ] || '';
	}

	function downloadSample() {
		var csv = 'Name,Phone,Email,Source,Stage,Owner,Tags,Next follow-up,Note\r\n'
			+ 'Ayesha Khan,0300 1234567,ayesha@example.com,Phone call,New lead,,VIP,' + addDays( config.today, 7 ) + ',Asked about a skin consultation\r\n'
			+ 'Bilal Ahmed,0321 7654321,,Walk-in,Contacted,,"Diabetes, Follow-up",,\r\n';
		var a = h( 'a', { href: URL.createObjectURL( new Blob( [ '﻿' + csv ], { type: 'text/csv;charset=utf-8' } ) ), download: 'crm-import-sample.csv' } );

		document.body.appendChild( a );
		a.click();
		setTimeout( function () {
			URL.revokeObjectURL( a.href );
			a.remove();
		}, 1000 );
	}

	function openImport( trigger ) {
		var cfg = config.import;
		var file = null;
		var header = [];
		var data = [];
		var mapping = [];

		showDrawer( trigger );
		drawer.querySelector( '.dak-crm-panel' ).classList.add( 'is-wide' );

		panelBody.appendChild( h( 'header', { class: 'dak-crm-panel-head' }, [
			h( 'h2', { id: 'dak-crm-panel-title', text: 'Import people from a CSV file' } ),
			h( 'p', { class: 'dak-crm-help', text: 'Each row becomes one person. A name and a phone number or email are needed; everything else is optional. Save spreadsheets as “CSV UTF-8”. Nothing is saved until you press Import.' } ),
		] ) );

		var status = h( 'p', { class: 'dak-crm-panel-status', role: 'status', 'aria-live': 'polite', hidden: true } );
		var error = h( 'p', { class: 'dak-crm-error', role: 'alert', hidden: true } );
		var input = h( 'input', { type: 'file', accept: '.csv,text/csv', class: 'dak-crm-input dak-crm-file' } );
		var step2 = h( 'div', { class: 'dak-crm-import-step' } );
		var results = h( 'div', { class: 'dak-crm-import-step', 'aria-live': 'polite' } );

		function fail( text ) {
			error.textContent = text;
			error.hidden = ! text;
		}

		panelBody.appendChild( section( '1. Choose the file', [
			labelled( 'dak-crm-i-file', 'CSV file', input, 'Up to ' + num( cfg.maxRows ) + ' rows. The CRM’s own “Export CSV” file can be imported too.' ),
			h( 'div', { class: 'dak-crm-actions' }, [ btn( 'Download a sample CSV', 'dak-button-secondary', downloadSample ) ] ),
			error,
		] ) );
		panelBody.appendChild( step2 );
		panelBody.appendChild( results );

		input.addEventListener( 'change', function () {
			fail( '' );
			step2.textContent = '';
			results.textContent = '';
			file = input.files && input.files[ 0 ];

			if ( ! file ) {
				return;
			}

			if ( file.size > 5 * 1024 * 1024 ) {
				fail( 'That file is larger than 5 MB. Split it into smaller files.' );
				return;
			}

			read( 'utf-8' );
		} );

		function read( encoding ) {
			var reader = new FileReader();

			reader.onload = function () {
				var text = String( reader.result || '' );

				// Not UTF-8 (older Excel “CSV”)? Try the Windows encoding instead.
				if ( 'utf-8' === encoding && -1 !== text.indexOf( '�' ) ) {
					read( 'windows-1252' );
					return;
				}

				var rows = parseCsv( text );

				if ( rows.length < 2 ) {
					fail( 'This file has no rows under the header. The first row should be the column names, e.g. Name, Phone, Email.' );
					return;
				}

				header = rows[ 0 ];
				data = rows.slice( 1 );

				if ( data.length > cfg.maxRows ) {
					fail( 'This file has ' + num( data.length ) + ' rows; at most ' + num( cfg.maxRows ) + ' can be imported at once. Split it into smaller files.' );
					return;
				}

				mapping = header.map( guessField );
				renderMapping();
			};
			reader.onerror = function () {
				fail( 'The file couldn’t be read. Try saving it again as CSV.' );
			};
			reader.readAsText( file, encoding );
		}

		var opts = {};

		function renderMapping() {
			step2.textContent = '';
			results.textContent = '';

			var fieldOptions = [ { id: '', label: 'Don’t import' } ].concat( mapToOptions( cfg.fields ) );
			var tbody = h( 'tbody' );

			header.forEach( function ( col, i ) {
				var example = data.filter( function ( r ) {
					return r[ i ] && r[ i ].trim();
				} )[ 0 ];
				var s = select( fieldOptions, mapping[ i ], { class: 'dak-crm-input', 'aria-label': 'Import column “' + col + '” as' } );

				s.addEventListener( 'change', function () {
					mapping[ i ] = s.value;
					results.textContent = '';
				} );
				tbody.appendChild( h( 'tr', {}, [
					h( 'td', { 'data-label': 'Column in your file', class: 'dak-col-primary' }, [ h( 'strong', { text: col || '(no name)' } ) ] ),
					h( 'td', { 'data-label': 'Example' }, [ h( 'span', { class: 'dak-cell-sub', text: example ? example[ i ] : '—' } ) ] ),
					h( 'td', { 'data-label': 'Import as' }, [ s ] ),
				] ) );
			} );

			opts.source = select( mapToOptions( config.sources ), 'other', { class: 'dak-crm-input' } );
			opts.tag = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '30', value: 'Imported ' + fmtDate( config.today ) } );
			opts.skip = h( 'input', { type: 'radio', name: 'dak-crm-i-existing', id: 'dak-crm-i-skip', value: 'skip', checked: true } );
			opts.update = h( 'input', { type: 'radio', name: 'dak-crm-i-existing', id: 'dak-crm-i-update', value: 'update' } );
			[ opts.source, opts.tag, opts.skip, opts.update ].forEach( function ( el ) {
				el.addEventListener( 'change', function () {
					results.textContent = '';
				} );
			} );

			var check = h( 'button', { type: 'button', class: 'dak-button dak-button-primary dak-button-sm', text: 'Check the file' } );
			check.addEventListener( 'click', function () {
				runCheck( check );
			} );

			step2.appendChild( section( '2. Match the columns', [
				h( 'p', { class: 'dak-crm-help', text: num( data.length ) + ( 1 === data.length ? ' row' : ' rows' ) + ' found in ' + file.name + '. Columns with a recognised name are matched already — check them, and choose “Don’t import” for anything you don’t need.' } ),
				h( 'div', { class: 'dak-crm-table-wrap' }, [ h( 'table', { class: 'dak-data-table dak-crm-table dak-crm-map' }, [
					h( 'thead', {}, [ h( 'tr', {}, [ 'Column in your file', 'Example', 'Import as' ].map( function ( t ) {
						return h( 'th', { scope: 'col', text: t } );
					} ) ) ] ),
					tbody,
				] ) ] ),
			] ) );
			step2.appendChild( section( '3. Options', [
				h( 'div', { class: 'dak-crm-form-grid' }, [
					labelled( 'dak-crm-i-source', 'Source for rows without one', opts.source ),
					labelled( 'dak-crm-i-tag', 'Tag everyone imported (optional)', opts.tag, 'Makes it easy to find this import later.' ),
				] ),
				h( 'fieldset', { class: 'dak-crm-purposes' }, [
					h( 'legend', { text: 'People already in the CRM (same name and phone or email)' } ),
					h( 'label', { class: 'dak-crm-purpose-option', for: 'dak-crm-i-skip' }, [ opts.skip, h( 'span', {}, [ h( 'strong', { text: 'Skip them' } ), h( 'span', { class: 'dak-crm-help', text: 'Leave their CRM record exactly as it is.' } ) ] ) ] ),
					h( 'label', { class: 'dak-crm-purpose-option', for: 'dak-crm-i-update' }, [ opts.update, h( 'span', {}, [ h( 'strong', { text: 'Update them' } ), h( 'span', { class: 'dak-crm-help', text: 'Use the file’s source, stage, owner and follow-up; add its tags and note. Name, phone and email aren’t changed.' } ) ] ) ] ),
				] ),
				h( 'div', { class: 'dak-crm-actions' }, [ check ] ),
			] ) );
		}

		/** The mapped rows, as { field: value, _row: line number }. */
		function mappedRows() {
			return data.map( function ( r, n ) {
				var out = { _row: n + 2 };

				mapping.forEach( function ( f, i ) {
					if ( f && undefined !== r[ i ] ) {
						// Undo the export's protection against spreadsheet formulas.
						var v = r[ i ].replace( /^'(?=[=+\-@])/, '' );
						out[ f ] = out[ f ] ? out[ f ] + ', ' + v : v;
					}
				} );

				return out;
			} );
		}

		function request( mode, rows ) {
			return post( 'import', {
				mode: mode,
				rows: JSON.stringify( rows ),
				existing: opts.update.checked ? 'update' : 'skip',
				default_source: opts.source.value,
				tag: opts.tag.value.trim(),
				file: file.name,
			} );
		}

		function runCheck( button ) {
			results.textContent = '';

			if ( mapping.indexOf( 'name' ) === -1 || ( mapping.indexOf( 'phone' ) === -1 && mapping.indexOf( 'email' ) === -1 ) ) {
				results.appendChild( h( 'p', { class: 'dak-crm-error', role: 'alert', text: 'Match a column to Name, and at least one to Phone or Email.' } ) );
				return;
			}

			button.disabled = true;
			button.textContent = 'Checking…';

			request( 'check', mappedRows() ).then( function ( res ) {
				button.disabled = false;
				button.textContent = 'Check the file';

				if ( ! res.success ) {
					results.appendChild( h( 'p', { class: 'dak-crm-error', role: 'alert', text: res.data.message } ) );
					return;
				}

				var d = res.data;
				var update = opts.update.checked;
				var go = d.added + ( update ? d.updated : 0 );
				var importBtn = h( 'button', { type: 'button', class: 'dak-button dak-button-primary dak-button-sm', text: go ? 'Import ' + num( go ) + ( 1 === go ? ' person' : ' people' ) : 'Nothing to import', disabled: ! go } );

				importBtn.addEventListener( 'click', function () {
					runImport();
				} );

				results.appendChild( section( '4. Check and import', [
					h( 'div', { class: 'dak-crm-tiles is-compact' }, [
						tile( 'New people', num( d.added ), 'will be added' ),
						tile( 'Already in the CRM', num( d.updated + d.skipped ), update ? 'will be updated' : 'will be skipped' ),
						tile( 'Can’t be imported', num( d.failed ), d.failed ? 'see the list below' : '' ),
						tile( 'Imported with a note', num( d.warnings ), d.warnings ? 'see the list below' : '' ),
					] ),
					problemList( d ),
					h( 'div', { class: 'dak-crm-actions' }, [ importBtn ] ),
				] ) );
				importBtn.focus();
			} );
		}

		function problemList( d ) {
			if ( ! d.problems.length ) {
				return h( 'p', { class: 'dak-crm-help', text: 'No problems found.' } );
			}

			return h( 'div', {}, [
				h( 'ul', { class: 'dak-crm-list dak-crm-problems' }, d.problems.map( function ( p ) {
					return h( 'li', { class: 'is-' + p.level }, [ h( 'span', {}, [
						h( 'strong', { text: 'Row ' + p.row + ( p.name ? ' · ' + p.name : '' ) } ),
						h( 'span', { class: 'dak-cell-sub', text: ( 'error' === p.level ? 'Not imported: ' : 'Imported, but: ' ) + p.message } ),
					] ) ] );
				} ) ),
				d.more ? h( 'p', { class: 'dak-crm-help', text: '…and ' + num( d.more ) + ' more.' } ) : null,
			] );
		}

		function runImport() {
			var rows = mappedRows();
			var total = { added: 0, updated: 0, skipped: 0, failed: 0, warnings: 0, problems: [], more: 0 };
			var bar = h( 'progress', { class: 'dak-crm-progress', max: String( rows.length ), value: '0', 'aria-label': 'Import progress' } );
			var text = h( 'p', { class: 'dak-crm-panel-status', role: 'status', 'aria-live': 'polite', text: 'Importing…' } );
			var done = 0;

			step2.textContent = '';
			results.textContent = '';
			input.disabled = true;
			results.appendChild( section( 'Importing', [ bar, text ] ) );

			( function next() {
				var chunk = rows.slice( done, done + cfg.batch );

				if ( ! chunk.length ) {
					finish();
					return;
				}

				request( 'run', chunk ).then( function ( res ) {
					if ( ! res.success ) {
						text.textContent = 'Stopped after ' + num( done ) + ' rows: ' + res.data.message + ' Rows already imported are saved; importing the same file again skips them.';
						load();
						return;
					}

					[ 'added', 'updated', 'skipped', 'failed', 'warnings', 'more' ].forEach( function ( k ) {
						total[ k ] += res.data[ k ];
					} );
					total.problems = total.problems.concat( res.data.problems ).slice( 0, 200 );
					done += chunk.length;
					bar.value = String( done );
					text.textContent = 'Importing… ' + num( done ) + ' of ' + num( rows.length ) + ' rows.';
					next();
				} );
			}() );

			function finish() {
				var tag = opts.tag.value.trim();
				var summary = num( total.added ) + ' added' + ( total.updated ? ', ' + num( total.updated ) + ' updated' : '' ) + ( total.skipped ? ', ' + num( total.skipped ) + ' already in the CRM (skipped)' : '' ) + ( total.failed ? ', ' + num( total.failed ) + ' couldn’t be imported' : '' ) + '.';

				text.textContent = 'Done: ' + summary;
				flash( 'Import finished: ' + summary );
				config.tags = tag && config.tags.indexOf( tag ) === -1 ? config.tags.concat( [ tag ] ) : config.tags;
				results.appendChild( problemList( total ) );
				results.appendChild( h( 'div', { class: 'dak-crm-actions' }, [
					tag && ( total.added || total.updated ) ? btn( 'Show the imported people', 'dak-button-primary', function () {
						Object.keys( state.filters ).forEach( function ( k ) {
							state.filters[ k ] = '';
						} );
						state.filters.tag = tag;
						state.view = 'all';
						state.segment = '';
						state.page = 1;
						closePanel();
						renderFilters();
						load();
					} ) : null,
					btn( 'Close', 'dak-button-secondary', closePanel ),
				] ) );
				load();
			}
		}

		input.focus();
	}

	/* ------------------------------------------------------------------
	 * Email (staff): composer, group emails, templates
	 * ---------------------------------------------------------------- */

	function purposePill( purpose ) {
		var p = config.email.purposes[ purpose ];

		return h( 'span', { class: 'dak-crm-purpose is-' + purpose, text: p ? p.label : purpose } );
	}

	function loadTemplates( force ) {
		if ( state.templates && ! force ) {
			return Promise.resolve( state.templates );
		}

		return post( 'templates', {} ).then( function ( res ) {
			if ( res.success ) {
				state.templates = res.data.templates;
			}

			return state.templates || [];
		} );
	}

	/**
	 * The email composer, in the side panel.
	 *
	 * @param {Object} opts { mode: 'group'|'single'|'template', audience: { type: 'filter'|'ids'|'doctors', ids, all, label, count }, contact, doctor, template }
	 *                      Doctors: `doctor` (single) or audience type 'doctors'
	 *                      (group) — always a care message, "Dear Dr." greeting.
	 */
	function openComposer( opts, trigger ) {
		var mode = opts.mode;
		var doc = opts.doctor || null;
		var forDoctors = !! doc || !! ( opts.audience && 'doctors' === opts.audience.type );
		var c = doc ? { id: 0, name: doc.name, email: doc.email, marketing: null } : opts.contact;
		var tpl = opts.template || null;
		var list = 'group' === mode && 'filter' === opts.audience.type ? listFields() : null;
		var sampleId = 'single' === mode ? ( doc ? doc.id : c.id ) : 0;
		var sampleKey = forDoctors ? 'doctor_id' : 'contact_id';
		var lastField = null;

		showDrawer( trigger );
		drawer.querySelector( '.dak-crm-panel' ).classList.add( 'is-wide' );

		var title;

		if ( 'group' === mode && forDoctors ) {
			title = 'Email ' + ( opts.audience.all ? 'all doctors' : ( 1 === opts.audience.count ? '1 doctor' : opts.audience.count + ' doctors' ) );
		} else if ( 'group' === mode ) {
			title = 'Email ' + ( 1 === opts.audience.count ? '1 person' : opts.audience.count + ' people' );
		} else if ( 'single' === mode ) {
			title = 'Email ' + c.name;
		} else {
			title = tpl ? 'Edit template' : 'New template';
		}

		panelBody.appendChild( h( 'header', { class: 'dak-crm-panel-head' }, [
			'single' === mode ? h( 'button', { type: 'button', class: 'dak-crm-linkish dak-crm-back', text: '← Back to ' + c.name, onclick: function () {
				if ( doc ) {
					openDoctorPanel( doc.id );
				} else {
					openPanel( c.id );
				}
			} } ) : null,
			h( 'h2', { id: 'dak-crm-panel-title', text: title } ),
			'group' === mode ? h( 'p', { class: 'dak-crm-panel-meta', text: 'To: ' + opts.audience.label } ) : null,
			'single' === mode ? h( 'p', { class: 'dak-crm-panel-meta', text: 'To: ' + c.email } ) : null,
			'template' === mode ? h( 'p', { class: 'dak-crm-help', text: 'Templates are starting points: whoever uses one can still change the wording before sending.' } ) : null,
		] ) );

		var check = 'group' === mode ? h( 'p', { class: 'dak-crm-recipients', role: 'status', 'aria-live': 'polite', text: 'Checking who can receive it…' } ) : null;
		var status = h( 'p', { class: 'dak-crm-panel-status', role: 'status', 'aria-live': 'polite', hidden: true } );
		var error = h( 'p', { class: 'dak-crm-error', role: 'alert', hidden: true } );

		function say( text, isError ) {
			error.hidden = ! isError;
			status.hidden = !! isError || ! text;
			( isError ? error : status ).textContent = text || '';
		}

		// Fields.
		var f = {};
		var radios = {};
		var purposeBox = h( 'fieldset', { class: 'dak-crm-purposes', hidden: forDoctors }, [ h( 'legend', { text: 'Type of email' } ) ] );

		Object.keys( config.email.purposes ).forEach( function ( key ) {
			var p = config.email.purposes[ key ];
			var blocked = 'single' === mode && 'marketing' === key && c.marketing && ! c.marketing.allowed;
			var id = 'dak-crm-p-' + key;

			radios[ key ] = h( 'input', { type: 'radio', name: 'dak-crm-purpose', id: id, value: key, disabled: blocked } );
			purposeBox.appendChild( h( 'label', { class: 'dak-crm-purpose-option', for: id }, [
				radios[ key ],
				h( 'span', {}, [ h( 'strong', { text: p.label } ), h( 'span', { class: 'dak-crm-help', text: blocked ? 'Not available — they unsubscribed from offers & news.' : p.help } ) ] ),
			] ) );
			radios[ key ].addEventListener( 'change', function () {
				if ( check ) {
					recheck();
				}
			} );
		} );

		function purpose() {
			var on = Object.keys( radios ).filter( function ( k ) {
				return radios[ k ].checked;
			} )[ 0 ];

			return on || '';
		}

		function setPurpose( key ) {
			Object.keys( radios ).forEach( function ( k ) {
				radios[ k ].checked = k === key && ! radios[ k ].disabled;
			} );
		}

		f.name = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '191', placeholder: 'template' === mode ? 'e.g. Review visit reminder' : 'e.g. Eid closure notice' } );
		f.subject = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '191' } );
		f.heading = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '191' } );
		f.body = h( 'textarea', { class: 'dak-crm-input', rows: '9', maxlength: '5000' } );
		f.button_label = h( 'input', { type: 'text', class: 'dak-crm-input', maxlength: '60', placeholder: 'e.g. Book an appointment' } );
		f.button_url = h( 'input', { type: 'url', class: 'dak-crm-input', maxlength: '500', placeholder: 'https://' } );

		[ f.subject, f.heading, f.body ].forEach( function ( el ) {
			el.addEventListener( 'focus', function () {
				lastField = el;
			} );
		} );

		function fill( t ) {
			[ 'subject', 'heading', 'body', 'button_label', 'button_url' ].forEach( function ( k ) {
				f[ k ].value = t[ k ] || '';
			} );
			setPurpose( t.purpose );

			if ( 'template' === mode ) {
				f.name.value = t.name || '';
			}

			if ( check ) {
				recheck();
			}
		}

		var templateSelect = null;

		if ( 'template' !== mode ) {
			templateSelect = select( [ { id: '', label: 'Loading templates…' } ], '', { class: 'dak-crm-input' } );
			loadTemplates().then( function ( list ) {
				templateSelect.textContent = '';
				templateSelect.appendChild( h( 'option', { value: '', text: 'Start from scratch' } ) );
				list.filter( function ( t ) {
					return 'active' === t.status;
				} ).forEach( function ( t ) {
					templateSelect.appendChild( h( 'option', { value: String( t.id ), text: t.name + ' (' + config.email.purposes[ t.purpose ].label + ')' } ) );
				} );
			} );
			templateSelect.addEventListener( 'change', function () {
				var t = ( state.templates || [] ).filter( function ( x ) {
					return String( x.id ) === templateSelect.value;
				} )[ 0 ];
				var dirty = f.subject.value.trim() || f.body.value.trim();

				if ( ! t ) {
					return;
				}

				if ( dirty && ! window.confirm( 'Replace what you’ve written with the template “' + t.name + '”?' ) ) { // eslint-disable-line no-alert
					return;
				}

				fill( t );
			} );
		}

		// Merge-field buttons insert at the cursor of the last field used.
		var chips = h( 'div', { class: 'dak-crm-chips' }, [ h( 'span', { class: 'dak-crm-help', text: 'Insert:' } ) ] );

		Object.keys( config.email.mergeFields ).forEach( function ( token ) {
			// Doctors have no visits or appointments with the clinic.
			if ( forDoctors && ( 'last_visit' === token || 'next_appointment' === token ) ) {
				return;
			}

			chips.appendChild( h( 'button', { type: 'button', class: 'dak-crm-chip', text: config.email.mergeFields[ token ], 'aria-label': 'Insert ' + config.email.mergeFields[ token ], onclick: function () {
				var el = lastField || f.body;
				var start = 'number' === typeof el.selectionStart ? el.selectionStart : el.value.length;
				var end = 'number' === typeof el.selectionEnd ? el.selectionEnd : start;
				var text = '{' + token + '}';

				el.value = el.value.slice( 0, start ) + text + el.value.slice( end );
				el.focus();
				el.setSelectionRange( start + text.length, start + text.length );
			} } ) );
		} );

		var form = h( 'form', { class: 'dak-crm-form', novalidate: true } );

		if ( 'group' === mode ) {
			form.appendChild( check );
		}

		form.appendChild( purposeBox );

		if ( forDoctors ) {
			form.appendChild( h( 'p', { class: 'dak-crm-doc-note' }, [
				icon( 'doctor' ),
				h( 'span', { text: 'Sent as a message from the clinic to doctors on your panel — no unsubscribe link, and not counted in patient reports.' } ),
			] ) );
		}

		if ( templateSelect ) {
			form.appendChild( labelled( 'dak-crm-e-template', 'Start from a template', templateSelect ) );
		}

		if ( 'single' !== mode ) {
			form.appendChild( labelled( 'dak-crm-e-name', 'template' === mode ? 'Template name' : 'Name for your records (optional)', f.name, 'group' === mode ? 'Shown in the Emails tab. Recipients don’t see it.' : '' ) );
		}

		form.appendChild( labelled( 'dak-crm-e-subject', 'Subject', f.subject ) );
		form.appendChild( labelled( 'dak-crm-e-heading', 'Heading (optional)', f.heading, 'Large text at the top of the email. Leave empty to use the subject.' ) );
		form.appendChild( labelled( 'dak-crm-e-body', 'Message', f.body, forDoctors ? 'A greeting (“Dear Dr. Ahmed,”) is added for you. Leave a blank line between paragraphs.' : 'A greeting (“Hi Sara,”) is added for you. Leave a blank line between paragraphs. Merge fields are filled in for each person; an empty one (e.g. no next appointment) is left out.' ) );
		form.appendChild( chips );
		form.appendChild( h( 'div', { class: 'dak-crm-form-grid' }, [
			labelled( 'dak-crm-e-blabel', 'Button text (optional)', f.button_label ),
			labelled( 'dak-crm-e-burl', 'Button link', f.button_url ),
		] ) );
		form.appendChild( error );
		form.appendChild( status );

		var primaryText = { group: 'Send', single: 'Send email', template: 'Save template' }[ mode ];
		var primary = h( 'button', { type: 'submit', class: 'dak-button dak-button-primary dak-button-sm', text: primaryText } );
		var previewBtn = btn( 'Preview', 'dak-button-secondary', function ( e ) {
			showPreview( e.currentTarget );
		} );
		var testBtn = btn( 'Send a test to me', 'dak-button-secondary', function ( e ) {
			var data = content();
			data[ sampleKey ] = sampleId || '';
			say( '' );
			post( 'email_test', data, e.currentTarget ).then( function ( res ) {
				if ( res.success ) {
					say( res.data.message );
				} else {
					fieldError( res );
				}
			} );
		}, { title: config.email.myEmail ? 'Sends to ' + config.email.myEmail : '' } );

		form.appendChild( h( 'div', { class: 'dak-crm-actions' }, [ primary, previewBtn, testBtn ] ) );

		var previewBox = h( 'div', { class: 'dak-crm-preview', hidden: true } );
		form.appendChild( previewBox );
		panelBody.appendChild( form );

		if ( tpl ) {
			fill( tpl );
		} else {
			setPurpose( 'care' );
		}

		function content() {
			var data = { purpose: purpose(), template_id: templateSelect ? templateSelect.value : ( tpl ? tpl.id : '' ) };

			Object.keys( f ).forEach( function ( k ) {
				data[ k ] = f[ k ].value;
			} );

			return data;
		}

		function audienceFields( data ) {
			if ( forDoctors ) {
				data.audience = opts.audience.all ? 'all' : 'ids';
				data.ids = opts.audience.all ? [] : opts.audience.ids;
				return data;
			}

			if ( 'ids' === opts.audience.type ) {
				data.audience = 'ids';
				data.ids = opts.audience.ids;
			} else {
				data.audience = 'filter';
				Object.keys( list ).forEach( function ( k ) {
					data[ k ] = list[ k ];
				} );
			}

			return data;
		}

		function fieldError( res ) {
			var message = ( res.data && res.data.message ) || 'Something went wrong.';
			var map = { name: f.name, subject: f.subject, heading: f.heading, body: f.body, button_label: f.button_label, button_url: f.button_url, purpose: radios.care };

			flash( '' );
			say( message, true );

			if ( res.data && map[ res.data.field ] ) {
				map[ res.data.field ].focus();
			}
		}

		var willSend = 0;

		function recheck() {
			post( forDoctors ? 'doctor_email_check' : 'email_check', audienceFields( { purpose: purpose() } ) ).then( function ( res ) {
				if ( ! res.success ) {
					check.textContent = res.data.message;
					primary.disabled = true;
					return;
				}

				var d = res.data;
				var skipped = [];

				if ( d.counts.no_email ) {
					skipped.push( d.counts.no_email + ' without a valid email address' );
				}

				if ( d.counts.unsubscribed ) {
					skipped.push( d.counts.unsubscribed + ' unsubscribed from offers & news' );
				}

				if ( d.counts.duplicate ) {
					skipped.push( d.counts.duplicate + ' sharing an email with someone else on the list (they get one copy)' );
				}

				willSend = d.send;
				sampleId = d.sample ? d.sample.id : 0;
				var one = forDoctors ? '1 doctor' : '1 person';
				var many = d.send + ( forDoctors ? ' doctors' : ' people' );

				check.textContent = ( 1 === d.send ? one : many ) + ' will get it.' + ( skipped.length ? ' Skipped: ' + skipped.join( '; ' ) + '.' : '' );
				primary.textContent = d.send ? 'Send to ' + ( 1 === d.send ? one : many ) : 'No one to send to';
				primary.disabled = ! d.send;
			} );
		}

		if ( check ) {
			primary.disabled = true;
			recheck();
		}

		function showPreview( button ) {
			var data = content();
			data[ sampleKey ] = sampleId || '';
			say( '' );

			post( 'email_preview', data, button ).then( function ( res ) {
				if ( ! res.success ) {
					fieldError( res );
					return;
				}

				previewBox.textContent = '';
				previewBox.hidden = false;
				previewBox.appendChild( h( 'p', { class: 'dak-crm-help' }, [
					h( 'strong', { text: 'Subject: ' + res.data.subject } ),
					' — ' + ( res.data.example ? 'shown with example details.' : 'shown as it will look for one recipient.' ),
				] ) );

				var frame = h( 'iframe', { class: 'dak-crm-preview-frame', title: 'Email preview', sandbox: '' } );
				frame.srcdoc = res.data.html;
				previewBox.appendChild( frame );
				previewBox.scrollIntoView( { block: 'nearest' } );
			} );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			say( '' );

			var data = content();

			if ( 'template' === mode ) {
				data.template_id = tpl ? tpl.id : '';
				post( 'template_save', data, primary ).then( function ( res ) {
					if ( ! res.success ) {
						fieldError( res );
						return;
					}

					state.templates = res.data.templates;
					closePanel();
					flash( res.data.message );

					if ( ! root.querySelector( '[data-crm-emails]' ).hidden ) {
						loadEmails();
					}
				} );
				return;
			}

			if ( 'single' === mode && doc ) {
				data.doctor_id = doc.id;
				data.purpose = 'care';
				post( 'doctor_email_send', data, primary ).then( function ( res ) {
					if ( ! res.success ) {
						fieldError( res );
						return;
					}

					flash( res.data.message );

					if ( res.data.doctor ) {
						renderDoctorPanel( res.data.doctor );
					} else {
						closePanel();
					}

					if ( 'doctors' === state.view ) {
						loadDoctors( true );
					}
				} );
				return;
			}

			if ( 'single' === mode ) {
				data.id = c.id;
				post( 'email_send', data, primary ).then( function ( res ) {
					if ( ! res.success ) {
						fieldError( res );
						return;
					}

					flash( res.data.message );
					renderPanel( res.data.contact );
					load();
				} );
				return;
			}

			if ( ! window.confirm( 'Send “' + f.subject.value.trim() + '” to ' + ( 1 === willSend ? ( forDoctors ? '1 doctor' : '1 person' ) : willSend + ( forDoctors ? ' doctors' : ' people' ) ) + ' now? Emails can’t be called back once sent.' ) ) { // eslint-disable-line no-alert
				return;
			}

			data = audienceFields( data );
			data.audience_label = forDoctors ? 'Doctors: ' + opts.audience.label : opts.audience.label;

			if ( forDoctors ) {
				data.purpose = 'care';
			}

			post( forDoctors ? 'doctor_campaign_create' : 'campaign_create', data, primary ).then( function ( res ) {
				if ( ! res.success ) {
					fieldError( res );
					return;
				}

				showProgress( res.data.id, f.subject.value.trim() );
			} );
		} );

		focusTitle();
	}

	/** "30 sent · 1 failed · 3 skipped". */
	function resultText( counts ) {
		var parts = [];
		var labels = { sent: 'sent', failed: 'failed', skipped: 'skipped', cancelled: 'cancelled' };
		var waiting = ( counts.queued || 0 ) + ( counts.sending || 0 );

		Object.keys( labels ).forEach( function ( k ) {
			if ( counts[ k ] ) {
				parts.push( counts[ k ] + ' ' + labels[ k ] );
			}
		} );

		if ( waiting ) {
			parts.push( waiting + ' waiting' );
		}

		return parts.join( ' · ' ) || '—';
	}

	/**
	 * Sends a group email batch by batch while the page is open (the
	 * server's scheduled sender does the same, more slowly, if it's closed)
	 * — within the sending limits: the server sends only what they allow
	 * and says how long to wait (d.throttle.wait). A short wait (the pace
	 * within the hour) is waited out here; a long one (the hourly or daily
	 * limit, or a pause after the mail server refused emails) is left to
	 * the scheduled sender.
	 *
	 * onUpdate( data, finished, throttle, keepsGoing )
	 */
	function sendLoop( id, onUpdate ) {
		if ( state.sending[ id ] ) {
			return;
		}

		state.sending[ id ] = true;

		( function step() {
			post( 'campaign_process', { campaign_id: id } ).then( function ( res ) {
				var d = res.success ? res.data : null;
				var more = d && 'sending' === d.status && d.counts.queued > 0;
				var t = d && d.throttle ? d.throttle : null;
				var wait = more && t && t.wait ? t.wait : 0;
				var keep = more && wait <= 120;

				if ( onUpdate ) {
					onUpdate( d, ! more, t, keep );
				}

				if ( keep ) {
					setTimeout( step, wait ? wait * 1000 + 500 : 0 );
				} else {
					delete state.sending[ id ];
				}
			} );
		}() );
	}

	/** Why sending is waiting, in words ('' for the usual pace). */
	function throttleReason( t ) {
		if ( ! t ) {
			return '';
		}

		if ( 'hour' === t.reason ) {
			return 'This hour’s limit of ' + num( t.hour ) + ' emails is reached.';
		}

		if ( 'day' === t.reason ) {
			return 'Today’s limit of ' + num( t.day ) + ' emails is reached.';
		}

		if ( 'refused' === t.reason ) {
			return 'The mail server refused the last few emails, so sending is paused' + ( t.error ? ' (' + t.error + ')' : '' ) + '.';
		}

		return '';
	}

	function showProgress( id, subject ) {
		showDrawer();

		var text = h( 'p', { class: 'dak-crm-panel-status', role: 'status', 'aria-live': 'polite', text: 'Starting…' } );
		var bar = h( 'progress', { class: 'dak-crm-progress', max: '1', value: '0', 'aria-label': 'Sending progress' } );

		panelBody.appendChild( h( 'header', { class: 'dak-crm-panel-head' }, [
			h( 'h2', { id: 'dak-crm-panel-title', text: 'Sending “' + subject + '”' } ),
		] ) );
		panelBody.appendChild( h( 'section', { class: 'dak-crm-section' }, [
			bar,
			text,
			h( 'p', { class: 'dak-crm-help', text: 'Emails go out a few at a time, within the sending limits, so the site’s mailbox isn’t blocked as spam. You can close this panel — sending carries on in the background.' } ),
			h( 'div', { class: 'dak-crm-actions' }, [
				btn( 'View details', 'dak-button-secondary', function () {
					openCampaign( id );
				} ),
				btn( 'Close', 'dak-button-secondary', closePanel ),
			] ),
		] ) );
		focusTitle();

		sendLoop( id, function ( d, finished, t, keep ) {
			if ( ! d ) {
				text.textContent = 'Sending paused. It continues in the background — open the email in the Emails tab to check on it.';
				return;
			}

			var c = d.counts;
			var total = c.queued + c.sending + c.sent + c.failed + c.cancelled;
			var done = c.sent + c.failed + c.cancelled;

			bar.max = String( total || 1 );
			bar.value = String( done );

			if ( finished ) {
				text.textContent = 'Done: ' + resultText( c ) + '.' + ( c.failed ? ' Open the details to see who and try again.' : '' );
			} else if ( ! keep ) {
				// The hourly/daily limit, or paused: the scheduled sender carries on.
				text.textContent = 'Waiting: ' + done + ' of ' + total + ' done. ' + throttleReason( t ) + ' The rest go out automatically' + ( t && t.resumeAt ? ' from about ' + t.resumeAt : '' ) + ' — you can close this.';
			} else {
				text.textContent = 'Sending… ' + done + ' of ' + total + ' done' + ( t && t.wait ? ' — a few at a time (up to ' + num( t.minute ) + ' a minute) to protect the mailbox.' : '.' );
			}

			if ( finished ) {
				flash( 'Group email sent: ' + resultText( c ) + '.' );

				// "Last emailed" on the Doctors list.
				if ( 'doctors' === state.view ) {
					docs.selected = {};
					loadDoctors( true );
				}
			}
		} );
	}

	/** One group email: what was sent, to whom, and how it went. */
	function openCampaign( id, trigger, filter, page ) {
		filter = filter || '';
		page = page || 1;
		showDrawer( trigger );
		drawer.querySelector( '.dak-crm-panel' ).classList.add( 'is-wide' );
		panelBody.appendChild( h( 'p', { class: 'dak-crm-loading', role: 'status', text: 'Loading…' } ) );

		post( 'campaign', { campaign_id: id, status: filter, page: page } ).then( function ( res ) {
			if ( ! res.success ) {
				closePanel();
				return;
			}

			var c = res.data;
			var counts = c.counts;
			var reopen = function () {
				openCampaign( id, null, filter, page );
			};

			panelBody.textContent = '';
			panelBody.appendChild( h( 'header', { class: 'dak-crm-panel-head' }, [
				h( 'h2', { id: 'dak-crm-panel-title', text: c.name } ),
				h( 'p', { class: 'dak-crm-panel-meta' }, [
					purposePill( c.purpose ),
					h( 'span', { class: 'dak-crm-badge', text: { sending: 'Sending', sent: 'Finished', cancelled: 'Stopped' }[ c.status ] || c.status } ),
					h( 'span', { class: 'dak-cell-sub', text: 'Started ' + fmtDateTime( c.createdAt ) + ( c.createdBy ? ' by ' + c.createdBy : '' ) } ),
				] ),
				h( 'p', { class: 'dak-cell-sub', text: 'To: ' + c.audience } ),
			] ) );

			var actions = h( 'div', { class: 'dak-crm-actions' } );

			if ( 'sending' === c.status ) {
				actions.appendChild( btn( state.sending[ id ] ? 'Sending…' : 'Send the rest now', 'dak-button-primary', function ( e ) {
					e.currentTarget.disabled = true;
					e.currentTarget.textContent = 'Sending…';
					sendLoop( id, function ( d, finished ) {
						if ( finished ) {
							reopen();
						}
					} );
				}, { disabled: !! state.sending[ id ] } ) );
				actions.appendChild( btn( 'Stop sending', 'dak-button-secondary', function ( e ) {
					if ( window.confirm( 'Stop sending? People who haven’t been sent it yet won’t get it. Emails already sent can’t be called back.' ) ) { // eslint-disable-line no-alert
						post( 'campaign_cancel', { campaign_id: id }, e.currentTarget ).then( function ( r ) {
							if ( r.success ) {
								flash( r.data.message );
								reopen();
							}
						} );
					}
				} ) );
			} else if ( counts.failed ) {
				actions.appendChild( btn( 'Try the failed ones again', 'dak-button-primary', function ( e ) {
					post( 'campaign_retry', { campaign_id: id }, e.currentTarget ).then( function ( r ) {
						if ( r.success ) {
							flash( r.data.message );
							sendLoop( id, function ( d, finished ) {
								if ( finished ) {
									reopen();
								}
							} );
							reopen();
						}
					} );
				} ) );
			}

			var filters = h( 'div', { class: 'dak-crm-views', role: 'group', 'aria-label': 'Show recipients' } );
			[ [ '', 'Everyone' ], [ 'sent', 'Sent' ], [ 'failed', 'Failed' ], [ 'skipped', 'Skipped' ], [ 'queued', 'Waiting' ], [ 'cancelled', 'Cancelled' ] ].forEach( function ( pair ) {
				var n = '' === pair[ 0 ] ? Object.keys( counts ).reduce( function ( s, k ) {
					return s + counts[ k ];
				}, 0 ) : counts[ pair[ 0 ] ];

				if ( pair[ 0 ] && ! n ) {
					return;
				}

				filters.appendChild( h( 'button', { type: 'button', class: 'dak-crm-view' + ( filter === pair[ 0 ] ? ' is-active' : '' ), 'aria-pressed': filter === pair[ 0 ] ? 'true' : 'false', onclick: function () {
					openCampaign( id, null, pair[ 0 ], 1 );
				} }, [ pair[ 1 ], h( 'span', { class: 'dak-crm-count', text: String( n ) } ) ] ) );
			} );

			panelBody.appendChild( h( 'section', { class: 'dak-crm-section' }, [
				h( 'h3', { text: 'Result' } ),
				h( 'p', { text: resultText( counts ) } ),
				actions.childNodes.length ? actions : null,
			] ) );

			panelBody.appendChild( section( 'Message', [
				h( 'dl', { class: 'dak-crm-message' }, [
					h( 'dt', { text: 'Subject' } ), h( 'dd', { text: c.subject } ),
					c.heading ? h( 'dt', { text: 'Heading' } ) : null, c.heading ? h( 'dd', { text: c.heading } ) : null,
					h( 'dt', { text: 'Message' } ), h( 'dd', { class: 'dak-crm-prewrap', text: c.body } ),
					c.buttonLabel ? h( 'dt', { text: 'Button' } ) : null, c.buttonLabel ? h( 'dd', { text: c.buttonLabel + ' → ' + c.buttonUrl } ) : null,
				] ),
				h( 'p', { class: 'dak-crm-help', text: 'Merge fields like {first_name} were filled in for each person.' } ),
			] ) );

			var rows = h( 'tbody' );

			c.recipients.forEach( function ( r ) {
				rows.appendChild( h( 'tr', {}, [
					h( 'td', { 'data-label': 'Name', class: 'dak-col-primary' }, [ r.contactId ? h( 'button', { type: 'button', class: 'dak-crm-name', text: r.name, onclick: function () {
						openPanel( r.contactId );
					} } ) : h( 'span', { text: r.name } ) ] ),
					h( 'td', { 'data-label': 'Email', text: r.email || '—' } ),
					h( 'td', { 'data-label': 'Status' }, [ h( 'span', { class: 'dak-crm-msg is-' + r.status, text: config.email.statuses[ r.status ] || r.status } ) ] ),
					h( 'td', { 'data-label': 'Note', text: r.error || ( r.sentAt && 'sent' === r.status ? fmtDateTime( r.sentAt ) : '' ) } ),
				] ) );
			} );

			var pager = h( 'nav', { class: 'dak-crm-pager', 'aria-label': 'Recipient pages' } );

			if ( c.pages > 1 ) {
				pager.appendChild( btn( 'Previous', 'dak-button-secondary', function () {
					openCampaign( id, null, filter, page - 1 );
				}, { disabled: page <= 1 } ) );
				pager.appendChild( h( 'span', { text: 'Page ' + page + ' of ' + c.pages } ) );
				pager.appendChild( btn( 'Next', 'dak-button-secondary', function () {
					openCampaign( id, null, filter, page + 1 );
				}, { disabled: page >= c.pages } ) );
			}

			panelBody.appendChild( section( 'Recipients', [
				filters,
				c.recipients.length ? h( 'table', { class: 'dak-data-table dak-crm-table' }, [
					h( 'thead', {}, [ h( 'tr', {}, [ 'Name', 'Email', 'Status', 'Note' ].map( function ( t ) {
						return h( 'th', { scope: 'col', text: t } );
					} ) ) ] ),
					rows,
				] ) : h( 'p', { class: 'dak-crm-help', text: 'No one here.' } ),
				pager,
			] ) );
			focusTitle();
		} );
	}

	/* Emails tab ------------------------------------------------------- */

	function loadEmails( page ) {
		var box = root.querySelector( '[data-crm-emails]' );
		var listBox = h( 'div', { class: 'dak-crm-table-wrap' } );
		var tabsBar = h( 'div', { class: 'dak-crm-views', role: 'group', 'aria-label': 'Emails' } );

		[ [ 'campaigns', 'Group emails' ], [ 'templates', 'Templates' ] ].forEach( function ( pair ) {
			var on = state.emailsTab === pair[ 0 ];

			tabsBar.appendChild( h( 'button', { type: 'button', class: 'dak-crm-view' + ( on ? ' is-active' : '' ), 'aria-pressed': on ? 'true' : 'false', text: pair[ 1 ], onclick: function () {
				state.emailsTab = pair[ 0 ];
				loadEmails();
			} } ) );
		} );

		box.textContent = '';
		box.appendChild( h( 'div', { class: 'dak-crm-emails-bar' }, [
			tabsBar,
			'templates' === state.emailsTab ? btn( '+ New template', 'dak-button-primary', function ( e ) {
				openComposer( { mode: 'template' }, e.currentTarget );
			} ) : null,
		] ) );
		box.appendChild( listBox );
		listBox.appendChild( h( 'p', { class: 'dak-crm-loading', role: 'status', text: 'Loading…' } ) );

		if ( 'templates' === state.emailsTab ) {
			loadTemplates( true ).then( function ( list ) {
				renderTemplateList( listBox, list );
			} );
			return;
		}

		post( 'campaigns', { page: page || 1 } ).then( function ( res ) {
			if ( res.success ) {
				if ( res.data.throttle ) {
					box.insertBefore( limitsStrip( res.data.throttle ), listBox );
				}

				renderCampaignList( listBox, res.data );
			}
		} );
	}

	/**
	 * The sending limits above the group emails: how much is used, whether
	 * sending is waiting, "Try again now" after a pause, and (admins)
	 * changing the limits.
	 */
	function limitsStrip( t ) {
		var strip = h( 'div', { class: 'dak-crm-limits' + ( 'refused' === t.reason ? ' is-paused' : ( 'hour' === t.reason || 'day' === t.reason ? ' is-waiting' : '' ) ) } );
		var canEdit = config.email && config.email.canLimits;

		function render( state2 ) {
			t = state2;
			strip.className = 'dak-crm-limits' + ( 'refused' === t.reason ? ' is-paused' : ( 'hour' === t.reason || 'day' === t.reason ? ' is-waiting' : '' ) );
			strip.textContent = '';

			var line = h( 'p', { class: 'dak-crm-limits-line' }, [
				h( 'strong', { text: 'Sending limit: ' } ),
				num( t.hour ) + ' an hour · ' + num( t.day ) + ' a day · up to ' + num( t.minute ) + ' a minute.',
				h( 'span', { class: 'dak-crm-limits-used', text: ' Used: ' + num( t.sentHour ) + ' in the last hour, ' + num( t.sentDay ) + ' in the last 24 hours.' } ),
			] );
			var actions = h( 'span', { class: 'dak-crm-limits-actions' } );

			if ( 'refused' === t.reason ) {
				actions.appendChild( btn( 'Try again now', 'dak-button-secondary', function ( e ) {
					post( 'send_resume', {}, e.currentTarget ).then( function ( res ) {
						if ( res.success ) {
							render( res.data );
							flash( 'Sending will try again within a minute.' );
						}
					} );
				} ) );
			}

			if ( canEdit ) {
				actions.appendChild( btn( 'Change', 'dak-button-secondary', function () {
					edit();
				} ) );
			}

			line.appendChild( actions );
			strip.appendChild( line );

			var why = throttleReason( t );

			if ( why ) {
				strip.appendChild( h( 'p', { class: 'dak-crm-limits-note', role: 'status', text: why + ' Waiting emails go out automatically' + ( t.resumeAt ? ' from about ' + t.resumeAt : '' ) + '.' } ) );
			}
		}

		function edit() {
			var hour = h( 'input', { type: 'number', id: 'dak-crm-lim-hour', min: '1', max: '1000', value: String( t.hour ), class: 'dak-crm-limits-input' } );
			var day = h( 'input', { type: 'number', id: 'dak-crm-lim-day', min: '1', max: '10000', value: String( t.day ), class: 'dak-crm-limits-input' } );
			var err = h( 'p', { class: 'dak-crm-limits-error', role: 'alert', hidden: true } );
			var save = btn( 'Save', 'dak-button-primary', function () {
				post( 'send_limits_save', { hour: hour.value, day: day.value }, save ).then( function ( res ) {
					if ( ! res.success ) {
						err.textContent = ( res.data && res.data.message ) || 'Couldn’t save.';
						err.hidden = false;
						return;
					}

					render( res.data );
					flash( 'Sending limits saved.' );
				} );
			} );

			strip.textContent = '';
			strip.appendChild( h( 'div', { class: 'dak-crm-limits-form' }, [
				h( 'label', { for: 'dak-crm-lim-hour' }, [ 'Emails an hour', hour ] ),
				h( 'label', { for: 'dak-crm-lim-day' }, [ 'Emails a day', day ] ),
				h( 'span', { class: 'dak-crm-limits-actions' }, [
					save,
					btn( 'Cancel', 'dak-button-secondary', function () {
						render( t );
					} ),
				] ),
			] ) );
			strip.appendChild( h( 'p', { class: 'dak-crm-limits-note', text: 'Your mail host limits how many emails the site’s mailbox may send — Hostinger Business Email Starter allows 1,000 a day, and that includes appointment, receipt and review emails. Keep these well below it. Counts group and one-off CRM emails.' } ) );
			strip.appendChild( err );
			hour.focus();
		}

		render( t );

		return strip;
	}

	function renderCampaignList( box, data ) {
		box.textContent = '';

		if ( ! data.rows.length ) {
			box.appendChild( h( 'div', { class: 'dak-crm-empty', text: 'No group emails yet. On the People tab, filter the list (or tick people), then use “Email these people”.' } ) );
			return;
		}

		var tbody = h( 'tbody' );

		data.rows.forEach( function ( c ) {
			var sending = 'sending' === c.status;

			// Keep sending while someone has the CRM open.
			if ( sending ) {
				sendLoop( c.id, function ( d, finished ) {
					if ( finished && ! root.querySelector( '[data-crm-emails]' ).hidden && drawer.hidden ) {
						loadEmails( data.page );
					}
				} );
			}

			tbody.appendChild( h( 'tr', {}, [
				h( 'td', { 'data-label': 'Email', class: 'dak-col-primary' }, [
					h( 'button', { type: 'button', class: 'dak-crm-name', text: c.name, onclick: function ( e ) {
						openCampaign( c.id, e.currentTarget );
					} } ),
					c.name !== c.subject ? h( 'span', { class: 'dak-cell-sub', text: c.subject } ) : null,
				] ),
				h( 'td', { 'data-label': 'Type' }, [ purposePill( c.purpose ) ] ),
				h( 'td', { 'data-label': 'Sent to', text: c.audience || '—' } ),
				h( 'td', { 'data-label': 'Started' }, [ h( 'span', { text: fmtDateTime( c.createdAt ) } ), c.createdBy ? h( 'span', { class: 'dak-cell-sub', text: 'by ' + c.createdBy } ) : null ] ),
				h( 'td', { 'data-label': 'Result' }, [
					h( 'span', { text: resultText( c.counts ) } ),
					sending ? h( 'span', { class: 'dak-crm-flag is-amber', text: 'Sending' } ) : null,
					'cancelled' === c.status ? h( 'span', { class: 'dak-crm-flag', text: 'Stopped' } ) : null,
				] ),
			] ) );
		} );

		box.appendChild( h( 'table', { class: 'dak-data-table dak-crm-table' }, [
			h( 'thead', {}, [ h( 'tr', {}, [ 'Email', 'Type', 'Sent to', 'Started', 'Result' ].map( function ( t ) {
				return h( 'th', { scope: 'col', text: t } );
			} ) ) ] ),
			tbody,
		] ) );

		if ( data.pages > 1 ) {
			box.appendChild( h( 'nav', { class: 'dak-crm-pager', 'aria-label': 'Pages' }, [
				btn( 'Previous', 'dak-button-secondary', function () {
					loadEmails( data.page - 1 );
				}, { disabled: data.page <= 1 } ),
				h( 'span', { text: 'Page ' + data.page + ' of ' + data.pages } ),
				btn( 'Next', 'dak-button-secondary', function () {
					loadEmails( data.page + 1 );
				}, { disabled: data.page >= data.pages } ),
			] ) );
		}
	}

	function renderTemplateList( box, list ) {
		box.textContent = '';

		if ( ! list.length ) {
			box.appendChild( h( 'div', { class: 'dak-crm-empty', text: 'No templates yet. Templates save wording you send often, like a review-visit reminder.' } ) );
			return;
		}

		var tbody = h( 'tbody' );

		list.forEach( function ( t ) {
			var active = 'active' === t.status;

			tbody.appendChild( h( 'tr', { class: active ? '' : 'is-archived' }, [
				h( 'td', { 'data-label': 'Template', class: 'dak-col-primary' }, [
					h( 'button', { type: 'button', class: 'dak-crm-name', text: t.name, onclick: function ( e ) {
						openComposer( { mode: 'template', template: t }, e.currentTarget );
					} } ),
					h( 'span', { class: 'dak-cell-sub', text: t.subject } ),
					active ? null : h( 'span', { class: 'dak-crm-badge', text: 'Archived' } ),
				] ),
				h( 'td', { 'data-label': 'Type' }, [ purposePill( t.purpose ) ] ),
				h( 'td', { 'data-label': 'Last changed' }, [ h( 'span', { text: fmtDate( t.updated_at ) } ), t.updated_by ? h( 'span', { class: 'dak-cell-sub', text: 'by ' + t.updated_by } ) : null ] ),
				h( 'td', { 'data-label': 'Actions' }, [ h( 'span', { class: 'dak-crm-row-actions' }, [
					btn( 'Edit', 'dak-button-secondary', function ( e ) {
						openComposer( { mode: 'template', template: t }, e.currentTarget );
					}, { 'aria-label': 'Edit ' + t.name } ),
					btn( active ? 'Archive' : 'Restore', 'dak-button-secondary', function ( e ) {
						post( 'template_status', { template_id: t.id, active: active ? '0' : '1' }, e.currentTarget ).then( function ( res ) {
							if ( res.success ) {
								state.templates = res.data.templates;
								flash( res.data.message );
								renderTemplateList( box, state.templates );
							}
						} );
					}, { 'aria-label': ( active ? 'Archive ' : 'Restore ' ) + t.name } ),
				] ) ] ),
			] ) );
		} );

		box.appendChild( h( 'table', { class: 'dak-data-table dak-crm-table' }, [
			h( 'thead', {}, [ h( 'tr', {}, [ 'Template', 'Type', 'Last changed', 'Actions' ].map( function ( th ) {
				return h( 'th', { scope: 'col', text: th } );
			} ) ) ] ),
			tbody,
		] ) );
	}

	/* ------------------------------------------------------------------
	 * Reports (staff)
	 * ---------------------------------------------------------------- */

	var reportState = { preset: '30', from: '', to: '' };

	function ymd( d ) {
		return d.getFullYear() + '-' + ( '0' + ( d.getMonth() + 1 ) ).slice( -2 ) + '-' + ( '0' + d.getDate() ).slice( -2 );
	}

	/** [from, to] for a preset, from the clinic's today. */
	function presetRange( preset ) {
		var today = parse( config.today );
		var y = today.getFullYear();
		var m = today.getMonth();

		switch ( preset ) {
			case '7':
			case '30':
			case '90':
				return [ addDays( config.today, 1 - Number( preset ) ), config.today ];
			case 'month':
				return [ ymd( new Date( y, m, 1 ) ), config.today ];
			case 'last_month':
				return [ ymd( new Date( y, m - 1, 1 ) ), ymd( new Date( y, m, 0 ) ) ];
			case 'year':
				return [ ymd( new Date( y, 0, 1 ) ), config.today ];
		}

		return [ reportState.from || addDays( config.today, -29 ), reportState.to || config.today ];
	}

	function pct( n ) {
		return null === n || undefined === n ? '—' : ( Math.round( n * 10 ) / 10 ) + '%';
	}

	/**
	 * Admins: re-check every person now (stage, high priority, who booked),
	 * in batches. Otherwise each person is re-checked when something
	 * changes for them.
	 */
	function recheckAll() {
		var status = h( 'span', { class: 'dak-crm-report-help', role: 'status' } );
		var btn = h( 'button', { type: 'button', class: 'dak-button dak-button-secondary dak-button-sm', text: 'Re-check everyone now' } );
		var done = 0;

		btn.addEventListener( 'click', function () {
			if ( ! window.confirm( 'Re-check every person’s stage, high priority and who booked, from their bookings, payments and visits? Nothing is deleted. Keep this page open until it finishes.' ) ) {
				return;
			}

			btn.disabled = true;

			( function step( after ) {
				post( 'stages_apply', { after: after } ).then( function ( res ) {
					if ( ! res.success ) {
						btn.disabled = false;
						status.textContent = ( res.data && res.data.message ) || 'Couldn’t finish. Click again to carry on.';
						return;
					}

					done += res.data.updated;
					status.textContent = 'Re-checked ' + num( done ) + ' people…';

					if ( res.data.done ) {
						status.textContent = 'Done — ' + num( done ) + ' people re-checked.';
						loadReports();
						return;
					}

					step( res.data.last_id );
				} );
			}( 0 ) );
		} );

		return h( 'p', { class: 'dak-crm-recheck' }, [ btn, status ] );
	}

	/** Minutes as "45 min", "3.5 h" or "2 days". */
	function kpiDur( mins ) {
		var x;

		if ( null === mins || undefined === mins ) {
			return '—';
		}

		if ( mins < 60 ) {
			return Math.round( mins ) + ' min';
		}

		x = mins < 1440 ? mins / 60 : mins / 1440;
		x = x < 10 ? Math.round( x * 10 ) / 10 : Math.round( x );

		return x + ( mins < 1440 ? ' h' : ( 1 === x ? ' day' : ' days' ) );
	}

	function kpiDays( d ) {
		if ( null === d || undefined === d ) {
			return '—';
		}

		if ( d < 1 ) {
			return 0 === d ? 'Same day' : 'Under a day';
		}

		return d + ( 1 === d ? ' day' : ' days' );
	}

	function num( n ) {
		return Number( n || 0 ).toLocaleString( 'en-PK' );
	}

	/** Shared tooltip for chart marks (hover and keyboard focus). */
	var tipEl = null;

	function withTip( el, text ) {
		el.setAttribute( 'tabindex', '0' );
		el.setAttribute( 'aria-label', text );

		function show() {
			if ( ! tipEl ) {
				tipEl = h( 'div', { class: 'dak-crm-tip', role: 'presentation' } );
				document.body.appendChild( tipEl );
			}

			var r = el.getBoundingClientRect();
			tipEl.textContent = text;
			tipEl.hidden = false;
			tipEl.style.left = Math.max( 8, Math.min( window.innerWidth - tipEl.offsetWidth - 8, r.left + r.width / 2 - tipEl.offsetWidth / 2 ) ) + 'px';
			tipEl.style.top = Math.max( 8, r.top - tipEl.offsetHeight - 8 ) + 'px';
		}

		function hide() {
			if ( tipEl ) {
				tipEl.hidden = true;
			}
		}

		el.addEventListener( 'mouseenter', show );
		el.addEventListener( 'focus', show );
		el.addEventListener( 'mouseleave', hide );
		el.addEventListener( 'blur', hide );

		return el;
	}

	function tile( label, value, sub ) {
		return h( 'div', { class: 'dak-crm-tile' }, [
			h( 'span', { class: 'dak-crm-tile-label', text: label } ),
			h( 'strong', { class: 'dak-crm-tile-value', text: value } ),
			sub ? h( 'span', { class: 'dak-crm-tile-sub', text: sub } ) : null,
		] );
	}

	/** A tile whose value is a word (e.g. a source), in smaller type. */
	function textTile( label, value, sub ) {
		var t = tile( label, value, sub );

		t.className += ' is-text';

		return t;
	}

	function card( title, help, kids ) {
		return h( 'section', { class: 'dak-dashboard-card dak-crm-card dak-crm-report-card' }, [
			h( 'h2', { class: 'dak-crm-report-title', text: title } ),
			help ? h( 'p', { class: 'dak-crm-report-help', text: help } ) : null,
		].concat( kids ) );
	}

	function dataTable( headings, rows ) {
		return h( 'div', { class: 'dak-crm-table-wrap' }, [ h( 'table', { class: 'dak-data-table dak-crm-table dak-crm-report-table' }, [
			h( 'thead', {}, [ h( 'tr', {}, headings.map( function ( t, i ) {
				return h( 'th', { scope: 'col', class: i ? 'is-num' : '', text: t } );
			} ) ) ] ),
			h( 'tbody', {}, rows.map( function ( cells ) {
				return h( 'tr', {}, cells.map( function ( c, i ) {
					return h( 'td', { 'data-label': headings[ i ], class: i ? 'is-num' : 'dak-col-primary' }, [ 'object' === typeof c && c ? c : String( null === c || undefined === c ? '—' : c ) ] );
				} ) );
			} ) ),
		] ) ] );
	}

	/** Horizontal bars, one series (one hue), each labelled with its value. */
	function barList( items, total ) {
		var max = Math.max.apply( null, items.map( function ( i ) {
			return i.value;
		} ).concat( [ 1 ] ) );

		return h( 'ul', { class: 'dak-crm-bars' }, items.map( function ( i ) {
			var share = total ? ' (' + pct( 100 * i.value / total ) + ')' : '';
			var bar = withTip( h( 'span', { class: 'dak-crm-bar-fill', style: 'width:' + ( i.value ? Math.max( 1, 100 * i.value / max ) : 0 ) + '%' } ), i.label + ': ' + num( i.value ) + share );

			return h( 'li', {}, [
				h( 'span', { class: 'dak-crm-bar-label', text: i.label } ),
				h( 'span', { class: 'dak-crm-bar-track' }, [ bar ] ),
				h( 'span', { class: 'dak-crm-bar-value', text: num( i.value ) + share } ),
			] );
		} ) );
	}

	/** Stacked columns: new (series 1) + returning (series 2) per bucket. */
	function patientsChart( series ) {
		var max = Math.max.apply( null, series.map( function ( s ) {
			return s.new + s.returning;
		} ).concat( [ 1 ] ) );
		var top = Math.max( 2, Math.ceil( max / 2 ) * 2 );
		var cols = h( 'div', { class: 'dak-crm-cols', role: 'img', 'aria-label': 'Patients who visited, new and returning, per period. The same numbers are in the table below.' } );

		series.forEach( function ( s ) {
			var stack = h( 'div', { class: 'dak-crm-col-stack' } );

			if ( s.returning ) {
				stack.appendChild( withTip( h( 'span', { class: 'dak-crm-seg is-returning', style: 'height:' + ( 100 * s.returning / top ) + '%' } ), s.label + ': ' + s.returning + ' returning' ) );
			}

			if ( s.new ) {
				stack.appendChild( withTip( h( 'span', { class: 'dak-crm-seg is-new', style: 'height:' + ( 100 * s.new / top ) + '%' } ), s.label + ': ' + s.new + ' new' ) );
			}

			cols.appendChild( h( 'div', { class: 'dak-crm-col' }, [ stack, h( 'span', { class: 'dak-crm-col-label', text: s.label.replace( 'Week of ', '' ) } ) ] ) );
		} );

		return h( 'div', { class: 'dak-crm-chart' }, [
			h( 'div', { class: 'dak-crm-legend' }, [
				h( 'span', {}, [ h( 'i', { class: 'dak-crm-key is-new' } ), 'New patients' ] ),
				h( 'span', {}, [ h( 'i', { class: 'dak-crm-key is-returning' } ), 'Returning patients' ] ),
			] ),
			h( 'div', { class: 'dak-crm-plot' }, [
				h( 'div', { class: 'dak-crm-axis', 'aria-hidden': 'true' }, [ h( 'span', { text: String( top ) } ), h( 'span', { text: String( top / 2 ) } ), h( 'span', { text: '0' } ) ] ),
				cols,
			] ),
		] );
	}

	function loadReports() {
		var box = root.querySelector( '[data-crm-reports]' );
		var range = presetRange( reportState.preset );

		reportState.from = range[ 0 ];
		reportState.to = range[ 1 ];
		box.textContent = '';

		// Controls.
		var preset = select( [
			{ id: '7', label: 'Last 7 days' },
			{ id: '30', label: 'Last 30 days' },
			{ id: '90', label: 'Last 90 days' },
			{ id: 'month', label: 'This month' },
			{ id: 'last_month', label: 'Last month' },
			{ id: 'year', label: 'This year' },
			{ id: 'custom', label: 'Custom dates' },
		], reportState.preset, { class: 'dak-crm-input', id: 'dak-crm-r-preset' } );
		var from = h( 'input', { type: 'date', class: 'dak-crm-input', id: 'dak-crm-r-from', value: reportState.from, max: config.today } );
		var to = h( 'input', { type: 'date', class: 'dak-crm-input', id: 'dak-crm-r-to', value: reportState.to, max: config.today } );
		var custom = 'custom' === reportState.preset;

		preset.addEventListener( 'change', function () {
			reportState.preset = preset.value;
			loadReports();
		} );
		[ from, to ].forEach( function ( input ) {
			input.disabled = ! custom;
			input.addEventListener( 'change', function () {
				if ( from.value && to.value ) {
					reportState.from = from.value;
					reportState.to = to.value;
					loadReports();
				}
			} );
		} );

		box.appendChild( h( 'div', { class: 'dak-dashboard-card dak-crm-card dak-crm-report-controls' }, [
			h( 'label', { class: 'dak-crm-filter', for: 'dak-crm-r-preset' }, [ h( 'span', { text: 'Period' } ), preset ] ),
			h( 'label', { class: 'dak-crm-filter', for: 'dak-crm-r-from' }, [ h( 'span', { text: 'From' } ), from ] ),
			h( 'label', { class: 'dak-crm-filter', for: 'dak-crm-r-to' }, [ h( 'span', { text: 'To' } ), to ] ),
			h( 'p', { class: 'dak-crm-report-range', text: fmtDate( reportState.from ) + ' – ' + fmtDate( reportState.to ) } ),
		] ) );

		var body = h( 'div', { class: 'dak-crm-report-body', 'aria-live': 'polite', 'aria-busy': 'true' }, [ h( 'p', { class: 'dak-crm-loading', role: 'status', text: 'Working out the numbers…' } ) ] );
		box.appendChild( body );

		post( 'report', { from: reportState.from, to: reportState.to } ).then( function ( res ) {
			body.removeAttribute( 'aria-busy' );
			body.textContent = '';

			if ( res.success ) {
				renderReport( body, res.data );
			} else {
				body.appendChild( h( 'p', { class: 'dak-crm-empty', text: res.data.message } ) );
			}
		} );
	}

	function renderReport( body, r ) {
		var p = r.patients;
		var l = r.leads;
		var a = r.appointments;
		var rev = r.revenue;
		var f = r.followups;
		var e = r.emails;
		var fb = r.feedback;

		if ( ! r.complete ) {
			body.appendChild( h( 'p', { class: 'dak-crm-import', text: 'Older records are still being brought into the CRM, so some numbers may be low until that finishes.' } ) );
		}

		// Headline KPIs.
		var k = r.kpis;
		var kf = k.frequency;
		var kr = k.first_reach;
		var kb = k.to_booking;
		var kc = k.to_conversion;
		var kp = k.priority;
		var modes = { call: 'Phone call', whatsapp: 'WhatsApp', email: 'Email', task: 'Follow-up task', in_person: 'In person (walk-in)' };
		var topMode = Object.keys( kr.by_mode ).sort( function ( x, y ) {
			return kr.by_mode[ y ] - kr.by_mode[ x ];
		} )[ 0 ];
		var fewReached = kf.total > 0 && kr.reached < Math.max( 5, kf.total * 0.2 );
		var change = null === kf.change ? ( kf.total ? 'none the period before' : '' ) : ( kf.change > 0 ? '▲ ' + pct( kf.change ) + ' vs the period before' : ( kf.change < 0 ? '▼ ' + pct( -kf.change ) + ' vs the period before' : 'same as the period before' ) );

		body.appendChild( h( 'div', { class: 'dak-crm-tiles' }, [
			tile( 'New leads', num( kf.total ), num( kf.per_week ) + ' a week' + ( change ? ' · ' + change : '' ) ),
			textTile( 'Top source', k.top_source ? k.top_source.label : '—', k.top_source ? pct( k.top_source.share ) + ' of new leads (' + num( k.top_source.count ) + ')' : 'no new leads' ),
			tile( 'Time to first reach-out', kpiDur( kr.median_minutes ), kr.reached ? num( kr.reached ) + ' of ' + num( kf.total ) + ' reached' + ( fewReached ? ' — few recorded yet' : ' · ' + num( kr.within_hour ) + ' within an hour' ) : 'none recorded yet' ),
			tile( 'Time to first booking', null === kb.median_hours ? ( kb.booked ? 'Straight away' : '—' ) : kpiDur( kb.median_hours * 60 ), num( kb.booked ) + ' of ' + num( kf.total ) + ' booked · ' + num( kb.straight_away ) + ' straight away' ),
			tile( 'Time to conversion', kpiDays( kc.median_days ), num( kc.converted ) + ' checked in or paid · ' + num( kc.same_day ) + ' the same day' ),
			tile( 'High-priority clients', num( kp.count ), 'right now — list below' ),
		] ) );
		body.appendChild( h( 'p', { class: 'dak-crm-report-help', text: 'Times are typical (median) values for the people first heard from in this period.' } ) );

		// How often leads come in.
		body.appendChild( card( 'New leads over time', 'People the clinic first heard from in each ' + ( /^Week/.test( ( kf.series[ 0 ] || {} ).label || '' ) ? 'week' : 'month' ) + ' — ' + num( kf.per_day ) + ' a day on average. Where they came from is under “Leads and conversion”.', [
			kf.total ? barList( kf.series.map( function ( s ) {
				return { label: s.label, value: s.count };
			} ), 0 ) : h( 'p', { class: 'dak-crm-empty', text: 'No new leads in this period.' } ),
		] ) );

		// Reaching out.
		body.appendChild( card( 'Reaching out to new leads', 'The first time someone reached out to each new person, and how. Counts a call or WhatsApp started from the CRM (tap the phone number or “WhatsApp”), a personal email from the CRM, or a follow-up task done or tried — or the conversation itself when they phoned, messaged on WhatsApp or walked in.', [
			fewReached ? h( 'p', { class: 'dak-crm-import', text: 'Only a few reach-outs are recorded so far. Calls and WhatsApp messages count when started from the CRM — tap the phone number or “WhatsApp” in People. Calls from a desk phone can be logged as a follow-up task.' } ) : null,
			h( 'div', { class: 'dak-crm-tiles is-compact' }, [
				tile( 'Reached out', num( kr.reached ), 'of ' + num( kf.total ) + ' new' ),
				tile( 'Not yet', num( kr.waiting ) ),
				tile( 'Within an hour', num( kr.within_hour ) ),
				tile( 'Within a day', num( kr.within_day ) ),
				tile( 'Typical time', kpiDur( kr.median_minutes ) ),
			] ),
			kr.reached ? h( 'h3', { class: 'dak-crm-report-sub', text: 'First reached by' } ) : null,
			kr.reached ? barList( Object.keys( modes ).map( function ( m ) {
				return { label: modes[ m ], value: kr.by_mode[ m ] || 0 };
			} ), kr.reached ) : null,
		] ) );

		// Booking and conversion times.
		body.appendChild( card( 'Time to booking and conversion', 'First booking = when their first appointment was booked. “Straight away” = within an hour of first contact (usually the booking itself was how they reached us); the typical time to book is for the people who got in touch first and booked later. Converted = their first check-in (or a visit marked “Came”) or their first payment, whichever came first.', [
			h( 'div', { class: 'dak-crm-tiles is-compact' }, [
				tile( 'Booked', num( kb.booked ), 'of ' + num( kf.total ) + ' new' ),
				tile( 'Straight away', num( kb.straight_away ), 'booking was the first contact' ),
				tile( 'Typical time to book', null === kb.median_hours ? '—' : kpiDur( kb.median_hours * 60 ), num( kb.enquired_first ) + ' got in touch first' ),
				tile( 'Converted', num( kc.converted ), num( kc.via.visit ) + ' by check-in · ' + num( kc.via.payment ) + ' by payment' ),
				tile( 'Typical time to convert', kpiDays( kc.median_days ) ),
			] ),
		] ) );

		// High-priority clients.
		var pr = kp.rules;

		body.appendChild( card( 'High-priority clients', 'Everyone, as of now (not just this period). High priority = at least ' + pr.signals + ' of: paid PKR ' + num( pr.high_paying ) + '+ in total · nothing owed for visits · ' + pr.regular_visits + '+ visits, the last within ' + pr.regular_months + ' months · ' + pr.followups + '+ follow-ups (tasks, calls, WhatsApp) · signed in to the portal on ' + pr.portal_days + '+ of the last ' + pr.portal_window + ' days. ' + pr.no_shows + '+ no-shows count against. Look for “★ High priority” in People.', [
			kp.top.length ? h( 'ul', { class: 'dak-crm-list dak-crm-priority' }, kp.top.map( function ( x ) {
				return h( 'li', {}, [
					h( 'span', {}, [
						h( 'button', { type: 'button', class: 'dak-crm-name', text: x.name, onclick: function ( ev ) {
							openPanel( x.contactId, ev.currentTarget );
						} } ),
						h( 'span', { class: 'dak-cell-sub', text: x.reasons.join( ' · ' ) } ),
					] ),
					h( 'span', { class: 'dak-crm-flag is-priority', text: money( x.paid ) + ' · ' + num( x.visits ) + ( 1 === x.visits ? ' visit' : ' visits' ) } ),
				] );
			} ) ) : h( 'p', { class: 'dak-crm-empty', text: 'No one is high priority yet.' } ),
			kp.count > kp.top.length ? h( 'p', { class: 'dak-crm-report-help', text: 'And ' + num( kp.count - kp.top.length ) + ' more.' } ) : null,
			config.canUpdateStages ? recheckAll() : null,
		] ) );

		// Patients over time.
		var hasVisits = p.series.some( function ( s ) {
			return s.new || s.returning;
		} );
		body.appendChild( card( 'Patients who visited', 'Each person is counted once per ' + ( /^Week/.test( ( p.series[ 0 ] || {} ).label || '' ) ? 'week' : 'month' ) + '. New = their first-ever visit; returning = they had visited before.', [
			hasVisits ? patientsChart( p.series ) : h( 'p', { class: 'dak-crm-empty', text: 'No visits in this period.' } ),
			hasVisits ? h( 'details', { class: 'dak-crm-details' }, [
				h( 'summary', { text: 'Show as a table' } ),
				dataTable( [ 'Period', 'New', 'Returning' ], p.series.map( function ( s ) {
					return [ s.label, s.new, s.returning ];
				} ) ),
			] ) : null,
		] ) );

		// Leads.
		body.appendChild( card( 'Leads and conversion', 'People the clinic first heard from in this period — by booking, request, registration or added by hand — and how far they have got so far.', [
			l.added ? barList( [
				{ label: 'New people', value: l.added },
				{ label: 'Booked', value: l.booked },
				{ label: 'Converted (visited)', value: l.visited },
				{ label: 'Not booked', value: l.lost },
			], l.added ) : h( 'p', { class: 'dak-crm-empty', text: 'No new people in this period.' } ),
			l.added ? h( 'h3', { class: 'dak-crm-report-sub', text: 'By source' } ) : null,
			l.added ? dataTable( [ 'Source', 'New people', 'Booked', 'Converted', 'Not booked', 'Booking rate' ], l.by_source.map( function ( s ) {
				return [ s.label, num( s.added ), num( s.booked ), num( s.visited ), num( s.lost ), pct( s.booking_rate ) ];
			} ) ) : null,
			l.lost ? h( 'h3', { class: 'dak-crm-report-sub', text: 'Why leads didn’t book (' + l.lost + ')' } ) : null,
			l.lost ? h( 'ul', { class: 'dak-crm-reasons' }, l.lost_reasons.map( function ( x ) {
				return h( 'li', {}, [ h( 'span', { text: x.reason } ), h( 'strong', { text: num( x.count ) } ) ] );
			} ) ) : null,
		] ) );

		// Doctors.
		body.appendChild( card( 'Appointments, no-shows and ratings by doctor', 'Appointments dated in this period. Converted = checked in, completed by the doctor or marked “Came”. Not converted = more than 3 hours past the start with no check-in and not marked. No-shows are only those a doctor or staff member marked.', [
			a.by_doctor.length ? dataTable( [ 'Doctor', 'Appointments', 'Converted', 'Not converted', 'No-shows', 'No-show rate', 'Cancelled', 'Still to come', 'Rating' ], a.by_doctor.map( function ( d ) {
				return [ d.label, num( d.total ), num( d.attended ), num( d.missed || 0 ), num( d.no_show ), pct( d.no_show_rate ), num( d.cancelled ), num( d.upcoming ), d.rating ? d.rating.average + ' (' + d.rating.count + ')' : '—' ];
			} ) ) : h( 'p', { class: 'dak-crm-empty', text: 'No appointments in this period.' } ),
		] ) );

		// Revenue.
		body.appendChild( card( 'Revenue', 'Money collected in this period, from the same records as Earnings and Billing (refunds already taken off). Includes bills raised during visits.', [
			h( 'div', { class: 'dak-crm-tiles is-compact' }, [
				tile( 'Collected', money( rev.collected ) ),
				tile( 'Paying patients', num( rev.patients ) ),
				tile( 'Per patient', null === rev.per_patient ? '—' : money( rev.per_patient ) ),
				tile( 'From new patients', money( rev.from_new ) ),
			] ),
			rev.unlinked ? h( 'p', { class: 'dak-crm-report-help', text: money( rev.unlinked ) + ' couldn’t be matched to a person in the CRM (for example a booking that hasn’t synced yet), so it’s in “Collected” but not in “Per patient”.' } ) : null,
		] ) );

		// Follow-ups.
		body.appendChild( card( 'Follow-up tasks', 'Tasks that were due in this period and what happened to them.', [
			f.due ? barList( [
				{ label: 'Done on time', value: f.on_time },
				{ label: 'Done late', value: f.late },
				{ label: 'Couldn’t reach', value: f.not_reached },
				{ label: 'Cancelled', value: f.cancelled },
				{ label: 'Overdue, still open', value: f.overdue },
				{ label: 'Open, not yet due', value: f.open },
			], f.due ) : h( 'p', { class: 'dak-crm-empty', text: 'No tasks were due in this period.' } ),
			f.due ? dataTable( [ 'Person', 'Due', 'Done on time', 'Done late', 'Couldn’t reach', 'Overdue' ], f.by_person.map( function ( x ) {
				return [ x.label, num( x.due ), num( x.on_time ), num( x.late ), num( x.not_reached ), num( x.overdue ) ];
			} ) ) : null,
		] ) );

		// Emails.
		body.appendChild( card( 'Emails', 'Emails sent from the CRM in this period (automatic booking emails aren’t counted here).', [
			h( 'div', { class: 'dak-crm-tiles is-compact' }, [
				tile( 'Group emails', num( e.group_emails ) ),
				tile( 'Emails sent', num( e.sent ) ),
				tile( 'Failed', num( e.failed ) ),
				tile( 'Skipped', num( e.skipped ), 'no address or unsubscribed' ),
				tile( 'Unsubscribed', num( e.unsubscribed ), 'from offers & news' ),
			] ),
		] ) );

		// Feedback.
		var starRows = [ 5, 4, 3, 2, 1 ].map( function ( s ) {
			return { label: s + ( 1 === s ? ' star' : ' stars' ), value: fb.stars[ s ] || 0 };
		} );
		var taskLabel = { open: 'Call-back open', done: 'Called back', not_reached: 'Couldn’t reach', cancelled: 'Task cancelled', '': 'No task' };

		body.appendChild( card( 'Patient feedback', 'Reviews patients left (or changed) in this period, from their profile page or the “How was your appointment?” email. Ratings of ' + fb.low_threshold + ' stars or fewer get a call-back task for reception.', [
			h( 'div', { class: 'dak-crm-tiles is-compact' }, [
				tile( 'Reviews', num( fb.count ) ),
				tile( 'Average', null === fb.average ? '—' : fb.average + ' / 5' ),
				tile( 'Review emails answered', pct( fb.response_rate ), num( fb.requests_used ) + ' of ' + num( fb.requests_sent ) + ' sent in this period' ),
			] ),
			fb.count ? barList( starRows, fb.count ) : null,
			fb.low.length ? h( 'h3', { class: 'dak-crm-report-sub', text: 'Low ratings' } ) : null,
			fb.low.length ? h( 'ul', { class: 'dak-crm-list dak-crm-low' }, fb.low.map( function ( x ) {
				return h( 'li', {}, [
					h( 'span', {}, [
						x.contactId ? h( 'button', { type: 'button', class: 'dak-crm-name', text: x.name, onclick: function ( ev ) {
							openPanel( x.contactId, ev.currentTarget );
						} } ) : h( 'strong', { text: x.name } ),
						h( 'span', { class: 'dak-cell-sub', text: x.rating + ' of 5 for ' + x.doctor + ' · ' + fmtDate( x.at ) } ),
						x.comment ? h( 'span', { class: 'dak-crm-quote', text: '“' + x.comment + '”' } ) : null,
					] ),
					h( 'span', { class: 'dak-crm-flag' + ( 'open' === x.task ? ' is-amber' : '' ), text: taskLabel[ x.task ] || x.task } ),
				] );
			} ) ) : null,
		] ) );
	}

	/* ------------------------------------------------------------------ */

	function start() {
		stagesBanner();
		renderHeadActions();
		renderLayouts();
		renderFilters();
		load();
		post( 'tasks', { who: 'mine' } ).then( function ( res ) {
			if ( res.success ) {
				updateTaskCount( res.data.tasks );
			}
		} );
	}

	/** Once, on sites set up before Reports: re-summarise every contact. */
	function refreshExisting( done ) {
		var box = root.querySelector( '[data-crm-import]' );

		box.hidden = false;
		box.textContent = 'Updating CRM records for the new reports…';

		( function step() {
			post( 'refresh', {} ).then( function ( res ) {
				if ( ! res.success ) {
					box.textContent = 'Couldn’t finish updating records. Reload the page to continue where it stopped.';
					done();
					return;
				}

				if ( res.data.done ) {
					box.hidden = true;
					config.refreshed = true;
					done();
				} else {
					box.textContent = 'Updating CRM records for the new reports: ' + Math.min( res.data.after, res.data.total ) + ' checked so far…';
					step();
				}
			} );
		}() );
	}

	if ( ! config.imported ) {
		// A fresh import also fills in everything Reports needs.
		importExisting( function () {
			config.refreshed = true;
			start();
		} );
	} else if ( ! config.refreshed ) {
		refreshExisting( start );
	} else {
		start();
	}
}() );
