( function ( wp ) {
	'use strict';

	const registerPlugin = wp.plugins.registerPlugin;
	const PluginPostStatusInfo = wp.editor.PluginPostStatusInfo;
	const CheckboxControl = wp.components.CheckboxControl;
	const useSelect = wp.data.useSelect;
	const useDispatch = wp.data.useDispatch;
	const createElement = wp.element.createElement;

	/**
	 * Stored meta is "1" from PHP and a boolean from the REST editor.
	 *
	 * @param {*} value Meta value.
	 * @return {boolean}
	 */
	function isChecked( value ) {
		return true === value || 1 === value || '1' === value;
	}

	/**
	 * Sticky checkbox in the event summary panel.
	 *
	 * @return {Object|null}
	 */
	function EventStickyStatus() {
		const config = window.wpeventsSticky || {};
		if ( ! config.canStick ) {
			return null;
		}

		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const checked = useSelect( function ( select ) {
			const meta = select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
			return isChecked( meta.event_sticky );
		}, [] );

		const { editPost } = useDispatch( 'core/editor' );

		if ( postType !== 'event' ) {
			return null;
		}

		return createElement(
			PluginPostStatusInfo,
			{ className: 'wpevents-sticky-status' },
			createElement( CheckboxControl, {
				className: 'editor-post-sticky__checkbox-control',
				label: config.label,
				help: config.help,
				checked: checked,
				onChange: function ( value ) {
					editPost( { meta: { event_sticky: value === true } } );
				},
			} )
		);
	}

	registerPlugin( 'wpevents-event-sticky', {
		render: EventStickyStatus,
	} );
}( window.wp ) );
