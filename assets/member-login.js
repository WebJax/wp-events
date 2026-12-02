/**
 * Member-price login dialog.
 */
( function () {
	'use strict';

	const config = window.wpeventsMemberLogin || {};
	const dialog = document.getElementById( 'wp-events-login-dialog' );

	if ( ! dialog || typeof dialog.showModal !== 'function' ) {
		return;
	}

	const form = dialog.querySelector( '[data-wpevents-login-form]' );
	const errorEl = dialog.querySelector( '[data-wpevents-login-error]' );
	let lastOpener = null;
	let submitting = false;

	/**
	 * @param {string} message
	 */
	function showError( message ) {
		if ( ! errorEl ) {
			return;
		}

		errorEl.hidden = false;
		errorEl.textContent = message;
	}

	function clearError() {
		if ( ! errorEl ) {
			return;
		}

		errorEl.hidden = true;
		errorEl.textContent = '';
	}

	/**
	 * @param {HTMLElement|null} opener
	 */
	function openDialog( opener ) {
		lastOpener = opener;
		clearError();

		if ( ! dialog.open ) {
			dialog.showModal();
		}

		const userField = form ? form.querySelector( '[name="login"]' ) : null;
		if ( userField ) {
			userField.focus();
		}
	}

	function closeDialog() {
		if ( dialog.open ) {
			dialog.close();
		}
	}

	document.addEventListener( 'click', function ( event ) {
		const opener = event.target.closest( '[data-wpevents-open-login]' );
		if ( opener ) {
			event.preventDefault();
			openDialog( opener );
			return;
		}

		if ( event.target.closest( '[data-wpevents-close-login]' ) ) {
			event.preventDefault();
			closeDialog();
		}
	} );

	dialog.addEventListener( 'click', function ( event ) {
		if ( event.target === dialog ) {
			closeDialog();
		}
	} );

	dialog.addEventListener( 'close', function () {
		if ( lastOpener && typeof lastOpener.focus === 'function' ) {
			lastOpener.focus();
		}
	} );

	if ( ! form ) {
		return;
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();

		if ( submitting ) {
			return;
		}

		submitLogin();
	} );

	async function submitLogin() {
		const submitButton = form.querySelector( '[type="submit"]' );
		const body = new URLSearchParams();

		submitting = true;
		clearError();

		if ( submitButton ) {
			submitButton.disabled = true;
		}

		body.set( 'action', 'wpevents_member_login' );
		body.set( 'nonce', config.nonce || '' );
		const loginField = form.elements.namedItem( 'login' );
		const passwordField = form.elements.namedItem( 'password' );
		const rememberField = form.elements.namedItem( 'remember' );

		body.set( 'login', loginField ? loginField.value : '' );
		body.set( 'password', passwordField ? passwordField.value : '' );

		if ( rememberField && rememberField.checked ) {
			body.set( 'remember', '1' );
		}

		try {
			const response = await fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: body,
			} );
			const payload = await response.json();

			if ( payload && payload.success ) {
				window.location.reload();
				return;
			}

			const message = payload && payload.data && payload.data.message
				? payload.data.message
				: config.genericError;
			showError( message || config.genericError );
		} catch ( unusedError ) {
			showError( config.genericError );
		} finally {
			submitting = false;

			if ( submitButton ) {
				submitButton.disabled = false;
			}
		}
	}
}() );
