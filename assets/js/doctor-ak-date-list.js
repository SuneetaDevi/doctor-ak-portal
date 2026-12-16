/**
 * Doctor AK Portal — a list of dates (a lab's closed days, the clinic's
 * holidays) edited with a date picker instead of typing YYYY-MM-DD lines.
 *
 * Markup: `<div data-dak-date-list [data-with-name]>` holding the field's
 * `<textarea>` (one "YYYY-MM-DD[ name]" per line). The textarea stays the
 * form value — it's hidden and kept in step, so without this script it
 * still works as before. Past dates are listed (dimmed) but can't be added.
 */
( function () {
	'use strict';

	var MONTHS = [ 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ];
	var DAYS = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];

	function today() {
		var d = new Date();

		return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
	}

	function pretty( value ) {
		var p = value.split( '-' );
		var d = new Date( +p[0], +p[1] - 1, +p[2] );

		return DAYS[ d.getDay() ] + ' ' + d.getDate() + ' ' + MONTHS[ d.getMonth() ] + ' ' + d.getFullYear();
	}

	function parse( text ) {
		var out = {};

		String( text || '' ).split( /[\r\n,]+/ ).forEach( function ( line ) {
			var m = line.trim().match( /^(\d{4}-\d{2}-\d{2})\s*(.*)$/ );

			if ( m ) {
				out[ m[1] ] = m[2].trim();
			}
		} );

		return out;
	}

	function wire( box ) {
		var area = box.querySelector( 'textarea' );

		if ( ! area || box.getAttribute( 'data-dak-date-list-ready' ) ) {
			return;
		}

		box.setAttribute( 'data-dak-date-list-ready', '1' );

		var withName = box.hasAttribute( 'data-with-name' );
		var entries = parse( area.value );
		var list = document.createElement( 'ul' );
		var row = document.createElement( 'div' );
		var date = document.createElement( 'input' );
		var name = document.createElement( 'input' );
		var add = document.createElement( 'button' );
		var empty = document.createElement( 'p' );

		list.className = 'dak-date-list';
		row.className = 'dak-date-list-add';
		empty.className = 'dak-date-list-empty';
		empty.textContent = 'No dates yet.';

		date.type = 'date';
		date.min = today();
		date.setAttribute( 'aria-label', 'Date to add' );

		name.type = 'text';
		name.maxLength = 80;
		name.placeholder = 'Name (optional), e.g. Eid ul-Fitr';
		name.setAttribute( 'aria-label', 'Holiday name' );

		add.type = 'button';
		add.className = 'dak-button dak-button-secondary dak-button-sm';
		add.textContent = 'Add date';

		row.appendChild( date );

		if ( withName ) {
			row.appendChild( name );
		}

		row.appendChild( add );

		function save() {
			area.value = Object.keys( entries ).sort().map( function ( key ) {
				return ( key + ' ' + ( withName ? entries[ key ] : '' ) ).trim();
			} ).join( '\n' );
		}

		function render() {
			var keys = Object.keys( entries ).sort();
			var now = today();

			list.innerHTML = '';
			empty.hidden = keys.length > 0;

			keys.forEach( function ( key ) {
				var li = document.createElement( 'li' );
				var text = document.createElement( 'span' );
				var remove = document.createElement( 'button' );

				li.className = key < now ? 'is-past' : '';
				text.textContent = pretty( key ) + ( withName && entries[ key ] ? ' — ' + entries[ key ] : '' );
				remove.type = 'button';
				remove.className = 'dak-date-list-remove';
				remove.setAttribute( 'aria-label', 'Remove ' + pretty( key ) );
				remove.textContent = '×';
				remove.addEventListener( 'click', function () {
					delete entries[ key ];
					save();
					render();
				} );

				li.appendChild( text );
				li.appendChild( remove );
				list.appendChild( li );
			} );
		}

		add.addEventListener( 'click', function () {
			if ( ! /^\d{4}-\d{2}-\d{2}$/.test( date.value ) ) {
				date.focus();
				return;
			}

			entries[ date.value ] = name.value.trim();
			date.value = '';
			name.value = '';
			save();
			render();
			date.focus();
		} );

		area.hidden = true;
		area.setAttribute( 'aria-hidden', 'true' );
		area.parentNode.insertBefore( list, area );
		area.parentNode.insertBefore( empty, area );
		area.parentNode.insertBefore( row, area );

		// The label points at the date input now.
		var label = box.querySelector( 'label[for="' + area.id + '"]' );

		if ( label && area.id ) {
			date.id = area.id + '-picker';
			label.setAttribute( 'for', date.id );
		}

		render();
	}

	function init() {
		document.querySelectorAll( '[data-dak-date-list]' ).forEach( wire );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
