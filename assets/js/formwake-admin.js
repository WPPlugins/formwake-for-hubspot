/**
 * FormWake settings page: copy-to-clipboard for the shortcode example.
 * Loaded on Settings → FormWake only.
 */
( function () {
	'use strict';

	function selectText( element ) {
		const range = document.createRange();
		range.selectNodeContents( element );
		const selection = window.getSelection();
		selection.removeAllRanges();
		selection.addRange( range );
	}

	function showCopied( button ) {
		const label = button.textContent;
		const status = document.querySelector( '.formwake-copy-status' );

		button.textContent = button.dataset.labelCopied;
		button.classList.add( 'is-copied' );
		if ( status ) {
			status.textContent = button.dataset.labelCopied;
		}

		window.setTimeout( function () {
			button.textContent = label;
			button.classList.remove( 'is-copied' );
			if ( status ) {
				status.textContent = '';
			}
		}, 2000 );
	}

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.formwake-copy' );
		if ( ! button ) {
			return;
		}

		const source = document.getElementById( button.dataset.copyTarget );
		if ( ! source ) {
			return;
		}

		// Clipboard API needs a secure context (HTTPS or localhost); otherwise select the text for Ctrl+C.
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( source.textContent ).then(
				function () {
					showCopied( button );
				},
				function () {
					selectText( source );
				}
			);
		} else {
			selectText( source );
		}
	} );
} )();
