/**
 * Business Equip CRM front-end behaviour.
 *
 * Plain JavaScript, no build step and no dependencies.
 */
( function () {
	'use strict';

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

	function init() {
		var root = document.getElementById( 'be-crm' );
		if ( root ) {
			initNavToggle( root );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
