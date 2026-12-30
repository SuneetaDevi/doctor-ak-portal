/**
 * Doctor AK Portal — Searchable select.
 *
 * Progressive enhancement for any <select class="dak-select-searchable">:
 * wraps it with a text input + filterable dropdown, so a long doctor/patient
 * list can be typed through instead of scrolled. The original <select>
 * stays in the DOM (visually hidden) as the single source of truth — every
 * other script keeps reading/writing its .value exactly as before; this
 * only changes how a human picks that value.
 *
 * Because other scripts routinely set a select's .value (or rebuild its
 * .innerHTML) programmatically — e.g. opening an "Edit" modal, or repopulating
 * a doctor list after a clinic changes — without that select ever
 * dispatching a native 'change' event, this exposes
 * window.DAKSearchableSelect.refresh( select ) for those call sites to
 * invoke afterwards, so the visible input stays in sync.
 */
( function () {
	'use strict';

	function init() {
		document.querySelectorAll( 'select.dak-select-searchable' ).forEach( enhance );
	}

	function enhance( select ) {
		if ( select.dakSearchableEnhanced ) {
			return;
		}

		select.dakSearchableEnhanced = true;

		var isMulti = select.multiple;

		var wrap = document.createElement( 'div' );
		wrap.className = 'dak-searchable-select' + ( isMulti ? ' is-multi' : '' );

		select.parentNode.insertBefore( wrap, select );
		wrap.appendChild( select );
		select.classList.add( 'dak-searchable-select-native' );
		select.setAttribute( 'tabindex', '-1' );
		select.setAttribute( 'aria-hidden', 'true' );

		var input = document.createElement( 'input' );
		input.type = 'text';
		input.className = 'dak-searchable-select-input';
		input.setAttribute( 'autocomplete', 'off' );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-expanded', 'false' );
		input.placeholder = select.getAttribute( 'data-placeholder' ) || '';

		// The visible box takes over the hidden select's accessible name:
		// its <label for> (or aria-label), and clicking that label focuses
		// the box instead of the hidden select.
		var label = select.id ? document.querySelector( 'label[for="' + select.id + '"]' ) : null;

		if ( label ) {
			if ( ! label.id ) {
				label.id = select.id + '-label';
			}

			input.setAttribute( 'aria-labelledby', label.id );
			label.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				input.focus();
			} );
		} else if ( select.getAttribute( 'aria-label' ) ) {
			input.setAttribute( 'aria-label', select.getAttribute( 'aria-label' ) );
		}

		if ( select.getAttribute( 'aria-describedby' ) ) {
			input.setAttribute( 'aria-describedby', select.getAttribute( 'aria-describedby' ) );
		}

		var menu = document.createElement( 'div' );
		menu.className = 'dak-searchable-select-menu dak-hidden';
		menu.setAttribute( 'role', 'listbox' );

		wrap.appendChild( input );
		wrap.appendChild( menu );

		function currentLabel() {
			if ( isMulti ) {
				var selectedOptions = Array.prototype.filter.call( select.options, function ( opt ) { return opt.selected; } );

				if ( 0 === selectedOptions.length ) {
					return '';
				}

				if ( 1 === selectedOptions.length ) {
					return selectedOptions[ 0 ].textContent;
				}

				return selectedOptions.length + ' selected';
			}

			var opt = select.options[ select.selectedIndex ];
			return opt ? opt.textContent : '';
		}

		function syncFromSelect() {
			// Don't overwrite what someone is typing just because the
			// options changed under them; the box re-syncs when it closes.
			if ( ! ( wrap.classList.contains( 'is-open' ) && document.activeElement === input ) ) {
				input.value = currentLabel();
			}

			input.disabled = select.disabled;
			wrap.classList.toggle( 'is-disabled', select.disabled );
		}

		function renderMenu( filterText ) {
			menu.innerHTML = '';

			var needle = ( filterText || '' ).toLowerCase();
			var any = false;

			Array.prototype.forEach.call( select.options, function ( opt ) {
				if ( opt.disabled ) {
					return;
				}

				var label = opt.textContent;
				// data-search lets an option be found by more than its label
				// (e.g. a patient by P number written as "P041" or phone digits).
				var haystack = ( label + ' ' + ( opt.getAttribute( 'data-search' ) || '' ) ).toLowerCase();

				if ( needle && -1 === haystack.indexOf( needle ) ) {
					return;
				}

				any = true;

				var isSelected = isMulti ? opt.selected : ( opt.value === select.value );

				var item = document.createElement( 'button' );
				item.type = 'button';
				item.className = 'dak-searchable-select-option' + ( isSelected ? ' is-selected' : '' );
				item.setAttribute( 'role', 'option' );
				item.textContent = label;

				// mousedown (not click) so this runs before the input's blur
				// handler closes the menu out from under it.
				item.addEventListener( 'mousedown', function ( event ) {
					event.preventDefault();

					if ( isMulti ) {
						// Toggle and keep the menu open so several options can
						// be picked in a row — closes only on blur/Escape,
						// same as any other multi-select dropdown.
						opt.selected = ! opt.selected;
						select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						input.value = currentLabel();
						renderMenu( '' );
						return;
					}

					select.value = opt.value;
					closeMenu();
					select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				} );

				menu.appendChild( item );
			} );

			if ( ! any ) {
				var empty = document.createElement( 'div' );
				empty.className = 'dak-searchable-select-empty';
				empty.textContent = window.dakSearchableSelectStrings && window.dakSearchableSelectStrings.noMatches
					? window.dakSearchableSelectStrings.noMatches
					: 'No matches';
				menu.appendChild( empty );
			}
		}

		function openMenu() {
			if ( select.disabled ) {
				return;
			}

			renderMenu( '' );
			menu.classList.remove( 'dak-hidden' );
			wrap.classList.add( 'is-open' );
			input.setAttribute( 'aria-expanded', 'true' );
			input.select();
		}

		function closeMenu() {
			menu.classList.add( 'dak-hidden' );
			wrap.classList.remove( 'is-open' );
			input.setAttribute( 'aria-expanded', 'false' );
			syncFromSelect();
		}

		input.addEventListener( 'focus', openMenu );
		input.addEventListener( 'click', openMenu );

		input.addEventListener( 'input', function () {
			renderMenu( input.value );
			menu.classList.remove( 'dak-hidden' );
			wrap.classList.add( 'is-open' );
			input.setAttribute( 'aria-expanded', 'true' );
		} );

		input.addEventListener( 'blur', function () {
			// A menu option's mousedown already preventDefault()s, but the
			// blur still fires first in some browsers — give its click a
			// moment to land before snapping the input back to the select's
			// current value.
			window.setTimeout( closeMenu, 150 );
		} );

		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				closeMenu();
				input.blur();
			}
		} );

		syncFromSelect();

		select.dakSearchableRefresh = syncFromSelect;

		keepInSync( select, input, syncFromSelect );
	}

	/**
	 * Keeps the visible box in step with the hidden select whatever other
	 * scripts do to it: rebuild its options, enable/disable it, set its
	 * .value or .selectedIndex in code (which never fires 'change'), reset
	 * its form, or call .focus() on it. Callers that already use refresh()
	 * keep working; new ones don't have to remember to.
	 *
	 * @param {HTMLSelectElement} select
	 * @param {HTMLInputElement}  input
	 * @param {Function}          sync
	 */
	function keepInSync( select, input, sync ) {
		select.addEventListener( 'change', sync );

		if ( window.MutationObserver ) {
			new MutationObserver( sync ).observe( select, {
				childList: true,
				subtree: true,
				characterData: true,
				attributes: true,
				attributeFilter: [ 'disabled', 'selected' ],
			} );
		}

		[ 'value', 'selectedIndex' ].forEach( function ( prop ) {
			var native = Object.getOwnPropertyDescriptor( HTMLSelectElement.prototype, prop );

			if ( ! native || ! native.set ) {
				return;
			}

			try {
				Object.defineProperty( select, prop, {
					configurable: true,
					get: function () {
						return native.get.call( this );
					},
					set: function ( next ) {
						native.set.call( this, next );
						sync();
					},
				} );
			} catch ( e ) {
				// Old browser: refresh() still works.
			}
		} );

		select.focus = function () {
			input.focus();
		};

		if ( select.form ) {
			select.form.addEventListener( 'reset', function () {
				window.setTimeout( sync, 0 );
			} );
		}
	}

	/**
	 * Re-syncs an enhanced select's visible input to its current .value/
	 * .disabled state — call this after setting either programmatically
	 * (a plain .value = assignment never fires 'change', which is what the
	 * wrapper otherwise listens for).
	 *
	 * @param {HTMLSelectElement} select
	 */
	function refresh( select ) {
		if ( select && select.dakSearchableRefresh ) {
			select.dakSearchableRefresh();
		}
	}

	document.addEventListener( 'DOMContentLoaded', init );

	// A page brought back from the back/forward cache (or with its form
	// values restored by the browser) can have a select whose value changed
	// without a 'change' event — re-sync every visible box to its select.
	window.addEventListener( 'pageshow', function () {
		document.querySelectorAll( 'select.dak-select-searchable' ).forEach( refresh );
	} );

	window.DAKSearchableSelect = { refresh: refresh, enhance: enhance };
} )();
