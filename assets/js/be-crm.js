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
	 * Submit a form as soon as a select with data-auto-submit changes.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initAutoSubmit( root ) {
		root.addEventListener( 'change', function ( event ) {
			if ( event.target.matches( 'select[data-auto-submit]' ) && event.target.form ) {
				event.target.form.submit();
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
	 * e.g. only show contacts linked to the chosen organisation. data-filter can
	 * hold several values separated by spaces.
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
					var match = filter === null || value === '' || filter.split( ' ' ).indexOf( value ) !== -1;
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
	 * Print the page from buttons with data-print.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initPrint( root ) {
		root.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-print]' ) ) {
				window.print();
			}
		} );
	}

	/**
	 * Fill an input from the record chosen in another field (data-default-from),
	 * e.g. a project's hourly rate from the client's rate. A value the user typed is kept.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initDefaultFrom( root ) {
		var inputs = root.querySelectorAll( '[data-default-from]' );

		Array.prototype.forEach.call( inputs, function ( input ) {
			var source = document.getElementById( input.getAttribute( 'data-default-from' ) );
			var defaults = JSON.parse( input.getAttribute( 'data-defaults' ) || '{}' );
			var filled = '';

			if ( ! source ) {
				return;
			}

			function update() {
				if ( input.value !== '' && input.value !== filled ) {
					return;
				}
				filled = defaults[ source.value ] || '';
				input.value = filled;
			}

			source.addEventListener( 'change', update );
			update();
		} );
	}

	/**
	 * Tick or untick every checkbox matching a selector from a data-select-all checkbox.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initSelectAll( root ) {
		root.addEventListener( 'change', function ( event ) {
			var selector = event.target.getAttribute( 'data-select-all' );
			if ( ! selector ) {
				return;
			}
			Array.prototype.forEach.call( root.querySelectorAll( selector ), function ( box ) {
				box.checked = event.target.checked;
			} );
		} );
	}

	/**
	 * Warn before uploading a file that is larger than the server accepts.
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initFileSize( root ) {
		root.querySelectorAll( 'input[type="file"][data-max-size]' ).forEach( function ( input ) {
			var max = parseInt( input.getAttribute( 'data-max-size' ), 10 );
			// The files travel with the rest of the form, so leave some room for it.
			var maxTotal = parseInt( input.getAttribute( 'data-max-total' ) || '0', 10 ) * 0.95;

			input.addEventListener( 'change', function () {
				var total = 0;
				var tooBig = Array.prototype.filter.call( input.files, function ( file ) {
					total += file.size;
					return max > 0 && file.size > max;
				} ).map( function ( file ) {
					return file.name;
				} );
				var message = '';

				if ( tooBig.length ) {
					message = 'Too large to upload: ' + tooBig.join( ', ' );
				} else if ( maxTotal > 0 && total > maxTotal ) {
					message = 'These files are too large to upload together. Please add some of them later.';
				}

				input.setCustomValidity( message );
				input.reportValidity();
			} );

			// Forms with novalidate would send them anyway, and everything typed would be lost.
			input.form.addEventListener( 'submit', function ( event ) {
				if ( input.validationMessage && input.validity.customError ) {
					event.preventDefault();
					input.reportValidity();
				}
			} );
		} );
	}

	/**
	 * Show a link's free-text name only while its type is "Other".
	 *
	 * @param {HTMLElement} row Link row.
	 */
	function updateLinkName( row ) {
		row.querySelector( '[data-links-name]' ).hidden = row.querySelector( '[data-links-type]' ).value !== 'other';
	}

	/**
	 * Add and remove rows in a list of links (data-links).
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initLinks( root ) {
		root.querySelectorAll( '[data-links]' ).forEach( function ( list ) {
			var rows = list.querySelector( '[data-links-rows]' );
			var template = list.querySelector( 'template' );
			var add = list.querySelector( '[data-links-add]' );
			var next = parseInt( list.getAttribute( 'data-next' ), 10 );

			function addRow() {
				var holder = document.createElement( 'div' );
				holder.innerHTML = template.innerHTML.replace( /__index__/g, String( next ) );
				next += 1;

				var row = holder.firstElementChild;
				row.querySelector( '[data-links-remove]' ).hidden = false;
				rows.appendChild( row );
				updateLinkName( row );
				row.querySelector( 'select' ).focus();
			}

			add.hidden = false;
			rows.querySelectorAll( '[data-links-remove]' ).forEach( function ( button ) {
				button.hidden = false;
			} );

			rows.querySelectorAll( '[data-links-row]' ).forEach( updateLinkName );

			add.addEventListener( 'click', addRow );

			rows.addEventListener( 'change', function ( event ) {
				if ( event.target.matches( '[data-links-type]' ) ) {
					updateLinkName( event.target.closest( '[data-links-row]' ) );
				}
			} );

			rows.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-links-remove]' );
				if ( ! button ) {
					return;
				}
				button.closest( '[data-links-row]' ).remove();
				if ( rows.children.length ) {
					add.focus();
				} else {
					addRow();
				}
			} );
		} );
	}

	/**
	 * Email form: fill in the subject and message from the chosen template and recipient
	 * (data-email holds the templates, signature and placeholder values).
	 *
	 * @param {HTMLElement} root CRM root element.
	 */
	function initEmail( root ) {
		var form = root.querySelector( '[data-email]' );
		if ( ! form ) {
			return;
		}

		var data = JSON.parse( form.getAttribute( 'data-email' ) );
		var to = form.querySelector( '[name="be_crm_to"]' );
		var template = form.querySelector( '[name="be_crm_template"]' );
		var subject = form.querySelector( '[name="be_crm_subject"]' );
		var body = form.querySelector( '[name="be_crm_body"]' );
		var attach = form.querySelector( '[name="be_crm_attach"]' );
		var submit = form.querySelector( '[type="submit"]' );
		var current = template.value;
		var filled = null;

		function complete( text ) {
			var values = data.placeholders[ to.value ] || {};
			return text.replace( /\{[a-z_]+\}/g, function ( name ) {
				return Object.prototype.hasOwnProperty.call( values, name ) ? values[ name ] : name;
			} );
		}

		function isUntouched() {
			return filled !== null && subject.value === filled.subject && body.value === filled.body;
		}

		function fill() {
			var chosen = data.templates[ template.value ] || { subject: '', body: '' };
			subject.value = complete( chosen.subject );
			body.value = complete( chosen.body ) + ( data.signature ? '\n\n' + data.signature : '' );
			filled = { subject: subject.value, body: body.value };
		}

		template.addEventListener( 'change', function () {
			if ( ! isUntouched() && ( subject.value || body.value ) && ! window.confirm( form.getAttribute( 'data-replace' ) ) ) {
				template.value = current;
				return;
			}
			current = template.value;
			fill();
			if ( attach ) {
				attach.checked = !! ( data.templates[ current ] && data.templates[ current ].attach );
			}
		} );

		// What the user has typed or changed is left alone.
		to.addEventListener( 'change', function () {
			if ( isUntouched() ) {
				fill();
			}
		} );

		// Attaching invoices takes a few seconds: do not create the draft twice.
		form.addEventListener( 'submit', function () {
			submit.disabled = true;
			submit.textContent = submit.getAttribute( 'data-busy' );
		} );

		if ( ! data.keep ) {
			fill();
		}
	}

	function init() {
		var root = document.getElementById( 'be-crm' );
		if ( ! root ) {
			return;
		}

		initNavToggle( root );
		initConfirm( root );
		initShowIf( root );
		initAutoSubmit( root );
		initFilterBy( root );
		initPrint( root );
		initDefaultFrom( root );
		initSelectAll( root );
		initFileSize( root );
		initLinks( root );
		initEmail( root );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
