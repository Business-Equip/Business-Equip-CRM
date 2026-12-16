/**
 * Business Equip CRM front-end behaviour.
 *
 * Plain JavaScript, no build step and no dependencies.
 */
( function () {
	'use strict';

	/**
	 * Mobile navigation toggle.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initNavToggle( root ) {
		var toggle = root.querySelector( '.be-crm__nav-toggle' );
		var menu = root.querySelector( '.be-crm__menu' );

		if ( ! toggle || ! menu ) {
			return;
		}

		toggle.addEventListener( 'click', function () {
			var open = toggle.getAttribute( 'aria-expanded' ) === 'true';
			toggle.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
			menu.classList.toggle( 'is-open', ! open );
		} );
	}

	/**
	 * Ask for confirmation before submitting buttons with data-confirm.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initConfirm( root ) {
		root.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-confirm]' );
			if ( button && ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	}

	/**
	 * Show fields with data-show-if only when the named field has the given value.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initShowIf( root ) {
		var wrappers = root.querySelectorAll( '[data-show-if]' );

		Array.prototype.forEach.call( wrappers, function ( wrapper ) {
			var rules = JSON.parse( wrapper.getAttribute( 'data-show-if' ) || '{}' );
			var inputs = Object.keys( rules ).map( function ( column ) {
				return document.getElementById( 'be-crm-' + column );
			} ).filter( Boolean );

			function update() {
				var visible = inputs.every( function ( input ) {
					var column = input.id.replace( 'be-crm-', '' );
					return String( input.value ) === String( rules[ column ] );
				} );
				wrapper.hidden = ! visible;
				Array.prototype.forEach.call( wrapper.querySelectorAll( 'input, select, textarea' ), function ( el ) {
					el.disabled = ! visible;
				} );
			}

			inputs.forEach( function ( input ) {
				input.addEventListener( 'change', update );
			} );
			update();
		} );
	}

	/**
	 * Narrow a dropdown's options to those matching another field,
	 * e.g. only show contacts that belong to the chosen organisation.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initFilterBy( root ) {
		var selects = root.querySelectorAll( 'select[data-filter-by]' );

		Array.prototype.forEach.call( selects, function ( select ) {
			var source = document.getElementById( select.getAttribute( 'data-filter-by' ) );
			if ( ! source ) {
				return;
			}

			function update() {
				var value = source.value;
				Array.prototype.forEach.call( select.options, function ( option ) {
					var filter = option.getAttribute( 'data-filter' );
					var match = filter === null || value === '' || filter === value;
					option.hidden = ! match;
					option.disabled = ! match;
					if ( ! match && option.selected ) {
						select.value = '';
					}
				} );
			}

			source.addEventListener( 'change', update );
			update();
		} );
	}

	/**
	 * Stretch the CRM to the full browser width.
	 *
	 * Themes place content in many different ways (centred columns, block
	 * layouts that force margins with !important, sidebars), so instead of
	 * guessing with CSS this measures where the CRM sits and offsets it so it
	 * starts at the left edge of the window and spans its visible width.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initFullWidth( root ) {
		if ( ! root.classList.contains( 'be-crm--full' ) ) {
			return;
		}

		function fit() {
			root.style.removeProperty( 'margin-left' );
			root.style.removeProperty( 'width' );
			root.style.removeProperty( 'max-width' );

			var left = root.getBoundingClientRect().left;
			var width = document.documentElement.clientWidth;

			root.style.setProperty( 'max-width', 'none', 'important' );
			root.style.setProperty( 'width', width + 'px', 'important' );
			root.style.setProperty( 'margin-left', ( -Math.round( left ) ) + 'px', 'important' );
			root.classList.add( 'is-stretched' );
		}

		var timer;
		window.addEventListener( 'resize', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( fit, 100 );
		} );
		fit();
	}

	function init() {
		var root = document.getElementById( 'be-crm' );
		if ( ! root ) {
			return;
		}

		initFullWidth( root );
		initNavToggle( root );
		initConfirm( root );
		initShowIf( root );
		initFilterBy( root );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
