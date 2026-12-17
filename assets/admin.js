/* HelpCenter.io settings screen. */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var root = document.querySelector( '.hcio' );
	if ( ! root ) {
		return;
	}

	var live = document.createElement( 'div' );
	live.className = 'screen-reader-text';
	live.setAttribute( 'aria-live', 'polite' );
	root.appendChild( live );

	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}

		// http:// admin screens have no Clipboard API.
		return new Promise( function ( resolve, reject ) {
			var area = document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild( area );
			area.select();
			var copied = document.execCommand( 'copy' );
			document.body.removeChild( area );
			( copied ? resolve : reject )();
		} );
	}

	root.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.hcio-copy' );
		if ( ! button ) {
			return;
		}

		var label = button.dataset.label || button.textContent;
		button.dataset.label = label;

		copyText( button.dataset.copy ).then(
			function () {
				button.textContent = __( 'Copied', 'helpcenter-io' );
				button.classList.add( 'is-copied' );
				live.textContent = __( 'Copied to the clipboard.', 'helpcenter-io' );
				window.setTimeout( function () {
					button.textContent = label;
					button.classList.remove( 'is-copied' );
				}, 1600 );
			},
			function () {
				live.textContent = __( 'Could not copy. Select the text and copy it yourself.', 'helpcenter-io' );
			}
		);
	} );

	// A switch shows the options that only matter while it is on.
	root.querySelectorAll( '[data-hcio-toggle]' ).forEach( function ( input ) {
		var target = root.querySelector( '[data-hcio-depends="' + input.dataset.hcioToggle + '"]' );
		if ( ! target ) {
			return;
		}

		input.addEventListener( 'change', function () {
			target.hidden = ! input.checked;
		} );
	} );

	// The page list matters only when the widget is limited to some pages.
	var pages = root.querySelector( '[data-hcio-pages]' );
	root.querySelectorAll( 'input[name="helpcenter_io[pages_mode]"]' ).forEach( function ( radio ) {
		radio.addEventListener( 'change', function () {
			if ( ! pages || ! radio.checked ) {
				return;
			}

			pages.hidden = 'all' === radio.value;
			if ( ! pages.hidden ) {
				pages.querySelector( 'textarea' ).focus();
			}
		} );
	} );

	var disconnect = document.getElementById( 'hcio-form-disconnect' );
	if ( disconnect ) {
		disconnect.addEventListener( 'submit', function ( event ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( __( 'Disconnect HelpCenter.io? The widget and FAQ sections stop showing on this site until you connect again.', 'helpcenter-io' ) ) ) {
				event.preventDefault();
			}
		} );
	}

	var subfolderOff = document.getElementById( 'hcio-form-subfolder-off' );
	if ( subfolderOff ) {
		subfolderOff.addEventListener( 'submit', function ( event ) {
			var button = document.querySelector( 'button[form="hcio-form-subfolder-off"]' );
			var message = button && '1' === button.dataset.hcioLive
				? __( 'Turn off subfolder hosting? Your help center stops answering on this site, and its own address serves it again. Search engines move back to that address over the next weeks.', 'helpcenter-io' )
				: __( 'Turn off subfolder hosting? Your help center stops answering on this site.', 'helpcenter-io' );

			// eslint-disable-next-line no-alert
			if ( ! window.confirm( message ) ) {
				event.preventDefault();
			}
		} );
	}

	// One click, one request: these buttons call HelpCenter.io.
	// The setup check can take a while: it loads pages through this site.
	document.querySelectorAll( 'form[id^="hcio-form-"], .hcio-connect form, .hcio-subfolder__form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( event.defaultPrevented ) {
				return;
			}

			var buttons = form.id
				? document.querySelectorAll( 'button[form="' + form.id + '"]' )
				: form.querySelectorAll( 'button[type="submit"]' );

			buttons.forEach( function ( button ) {
				button.setAttribute( 'aria-disabled', 'true' );
				button.classList.add( 'is-busy' );
			} );

			if ( form.dataset.sent ) {
				event.preventDefault();
			}
			form.dataset.sent = '1';
		} );
	} );
}() );
