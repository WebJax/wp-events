/**
 * Settings screen tabs and live plugin color swatches.
 */
( function () {
	'use strict';

	/**
	 * @param {string} tab
	 * @returns {void}
	 */
	function showTab( tab ) {
		const tabs = document.querySelectorAll( '.wpevents-settings-tabs .nav-tab' );
		const panels = document.querySelectorAll( '.wpevents-settings-panel' );

		tabs.forEach( function ( link ) {
			const isActive = link.getAttribute( 'data-tab' ) === tab;
			link.classList.toggle( 'nav-tab-active', isActive );
			link.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
		} );

		panels.forEach( function ( panel ) {
			const isActive = panel.getAttribute( 'data-tab' ) === tab;
			if ( isActive ) {
				panel.removeAttribute( 'hidden' );
			} else {
				panel.setAttribute( 'hidden', 'hidden' );
			}
		} );

		const form = document.getElementById( 'wpevents-settings-form' );
		if ( form ) {
			const settingsTabs = [ 'oprydning', 'udseende', 'links' ];
			if ( settingsTabs.indexOf( tab ) !== -1 ) {
				form.removeAttribute( 'hidden' );
			} else {
				form.setAttribute( 'hidden', 'hidden' );
			}
		}
	}

	/**
	 * @param {string} tab
	 * @returns {void}
	 */
	function syncUrl( tab ) {
		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', tab );
		window.history.replaceState( {}, '', url.toString() );

		const referer = document.querySelector( 'input[name="_wp_http_referer"]' );
		if ( referer instanceof HTMLInputElement ) {
			referer.value = url.pathname + url.search;
		}
	}

	/**
	 * @param {string} inputId
	 * @param {string} swatchId
	 * @param {string} valueId
	 * @returns {void}
	 */
	function bindPluginSwatch( inputId, swatchId, valueId ) {
		const input = document.getElementById( inputId );
		const swatch = document.getElementById( swatchId );
		const value = document.getElementById( valueId );

		if ( ! ( input instanceof HTMLInputElement ) || ! swatch || ! value ) {
			return;
		}

		const update = function () {
			const color = String( input.value || '' ).trim();
			if ( /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test( color ) ) {
				swatch.style.backgroundColor = color;
				swatch.classList.remove( 'wpevents-color-swatch--empty' );
				value.textContent = color;
			}
		};

		input.addEventListener( 'input', update );
		input.addEventListener( 'change', update );

		if ( window.jQuery ) {
			window.jQuery( input ).on( 'change', update );
		}

		update();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		const nav = document.querySelector( '.wpevents-settings-tabs' );
		if ( ! nav ) {
			return;
		}

		nav.addEventListener( 'click', function ( event ) {
			const target = event.target;
			if ( ! ( target instanceof Element ) ) {
				return;
			}

			const link = target.closest( '.nav-tab' );
			if ( ! ( link instanceof HTMLAnchorElement ) ) {
				return;
			}

			const tab = link.getAttribute( 'data-tab' );
			if ( ! tab ) {
				return;
			}

			event.preventDefault();
			showTab( tab );
			syncUrl( tab );
		} );

		bindPluginSwatch( 'wpevents_color_primary', 'wpevents-plugin-primary-swatch', 'wpevents-plugin-primary-value' );
		bindPluginSwatch( 'wpevents_color_accent', 'wpevents-plugin-accent-swatch', 'wpevents-plugin-accent-value' );
	} );
}() );
