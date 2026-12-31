( function ( wp ) {
	'use strict';

	const registerPlugin = wp.plugins.registerPlugin;
	const PluginDocumentSettingPanel = wp.editor.PluginDocumentSettingPanel;
	const element = wp.element;
	const createElement = element.createElement;
	const useState = element.useState;
	const useEffect = element.useEffect;
	const useSelect = wp.data.useSelect;
	const components = wp.components;
	const config = window.wpeventsEditor || {};
	const i18n = config.i18n || {};
	const PREF_SCOPE = 'wp-events';
	const PREF_KEY = 'eventSections';
	const DEFAULT_ON = { time: true, venue: true, status: true };

	/**
	 * Three vertical dots, drawn inline so the sidebar needs no build step.
	 *
	 * @return {Object}
	 */
	function MoreVerticalIcon() {
		return createElement(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				viewBox: '0 0 24 24',
				width: 24,
				height: 24,
				'aria-hidden': true,
				focusable: false,
			},
			createElement( 'circle', { cx: 12, cy: 5, r: 1.5, fill: 'currentColor' } ),
			createElement( 'circle', { cx: 12, cy: 12, r: 1.5, fill: 'currentColor' } ),
			createElement( 'circle', { cx: 12, cy: 19, r: 1.5, fill: 'currentColor' } )
		);
	}

	/**
	 * @param {string} value
	 * @return {string}
	 */
	function decode( value ) {
		if ( wp.htmlEntities && typeof wp.htmlEntities.decodeEntities === 'function' ) {
			return wp.htmlEntities.decodeEntities( value );
		}
		return value;
	}

	/**
	 * @param {Object|null} record
	 * @return {string}
	 */
	function recordTitle( record ) {
		if ( ! record ) {
			return '';
		}
		const title = record.title;
		if ( typeof title === 'string' ) {
			return decode( title );
		}
		if ( title && typeof title.raw === 'string' && title.raw ) {
			return title.raw;
		}
		if ( title && typeof title.rendered === 'string' ) {
			return decode( title.rendered );
		}
		return '#' + record.id;
	}

	/**
	 * @param {*} value
	 * @return {number[]}
	 */
	function idList( value ) {
		if ( ! Array.isArray( value ) ) {
			return [];
		}
		const ids = [];
		value.forEach( function ( item ) {
			const id = parseInt( item, 10 );
			if ( id > 0 && ids.indexOf( id ) === -1 ) {
				ids.push( id );
			}
		} );
		return ids;
	}

	/**
	 * @param {*} value
	 * @return {boolean}
	 */
	function flagOn( value ) {
		return value === '1' || value === 1 || value === true;
	}

	/**
	 * @param {Object} meta
	 * @return {boolean}
	 */
	function isOccurrence( meta ) {
		return meta.is_occurrence === true || meta.is_occurrence === 1 || meta.is_occurrence === '1';
	}

	/**
	 * Selected products, including the legacy single product ID.
	 *
	 * @param {Object} meta
	 * @return {number[]}
	 */
	function productIds( meta ) {
		const ids = idList( meta.ticket_product_ids );
		if ( ids.length ) {
			return ids;
		}
		const legacy = parseInt( meta.ticket_product_id, 10 );
		return legacy > 0 ? [ legacy ] : [];
	}

	/**
	 * @param {*} value
	 * @return {Array<{product_id:number,price:string}>}
	 */
	function memberRows( value ) {
		if ( ! Array.isArray( value ) ) {
			return [];
		}
		return value.filter( function ( row ) {
			return row && parseInt( row.product_id, 10 ) > 0 && row.price !== undefined && row.price !== '';
		} );
	}

	/**
	 * @param {string} stored
	 * @return {string}
	 */
	function wallClock( stored ) {
		if ( ! stored ) {
			return '';
		}
		const text = String( stored );
		if ( /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test( text ) ) {
			return text;
		}
		if ( /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test( text ) ) {
			return text.replace( ' ', 'T' ).slice( 0, 16 );
		}
		if ( wp.date && typeof wp.date.format === 'function' ) {
			const formatted = wp.date.format( 'Y-m-d\\TH:i', text );
			if ( formatted && formatted.indexOf( 'Invalid' ) === -1 && formatted.indexOf( 'NaN' ) === -1 ) {
				return formatted;
			}
		}
		return '';
	}

	/**
	 * Format a wall-clock value without adding the site offset a second time.
	 *
	 * @param {string} wall
	 * @return {string}
	 */
	function formatWall( wall ) {
		const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec( wall );
		if ( ! match || ! wp.date || typeof wp.date.format !== 'function' ) {
			return wall ? wall.replace( 'T', ' ' ) : '';
		}
		const stamp = match[ 1 ] + '-' + match[ 2 ] + '-' + match[ 3 ] + 'T' + match[ 4 ] + ':' + match[ 5 ] + ':00Z';
		return wp.date.format( 'j. M Y H:i', stamp, 'UTC' );
	}

	/**
	 * @param {string} stored
	 * @return {string}
	 */
	function deadlineInput( stored ) {
		if ( ! stored ) {
			return '';
		}
		return String( stored ).replace( ' ', 'T' ).slice( 0, 16 );
	}

	/**
	 * @param {string} value
	 * @return {string}
	 */
	function deadlineStored( value ) {
		if ( ! value ) {
			return '';
		}
		const parts = value.split( 'T' );
		if ( parts.length < 2 ) {
			return '';
		}
		const time = parts[ 1 ].length === 5 ? parts[ 1 ] + ':00' : parts[ 1 ];
		return parts[ 0 ] + ' ' + time;
	}

	/**
	 * @param {*} value
	 * @return {string[]}
	 */
	function dateList( value ) {
		if ( ! Array.isArray( value ) ) {
			return [];
		}
		return value.map( function ( item ) {
			return String( item || '' ).slice( 0, 10 );
		} );
	}

	/**
	 * @param {*} value
	 * @return {string}
	 */
	function priceInput( value ) {
		if ( value === '' || value === null || value === undefined ) {
			return '';
		}
		const number = Number( value );
		if ( ! Number.isFinite( number ) || number <= 0 ) {
			return '';
		}
		return String( value );
	}

	/**
	 * @param {Object[]} records
	 * @return {Map<number,string>}
	 */
	function labelsFor( records ) {
		const titles = records.map( recordTitle );
		const counts = {};
		titles.forEach( function ( title ) {
			counts[ title ] = ( counts[ title ] || 0 ) + 1;
		} );
		const map = new Map();
		records.forEach( function ( record ) {
			const title = recordTitle( record );
			const label = counts[ title ] > 1 ? title + ' (#' + record.id + ')' : title;
			map.set( record.id, label );
		} );
		return map;
	}

	/**
	 * @param {Object[]} groups
	 * @return {Object[]}
	 */
	function mergeRecords( groups ) {
		const byId = new Map();
		groups.forEach( function ( group ) {
			( group || [] ).forEach( function ( record ) {
				if ( record && record.id ) {
					byId.set( record.id, record );
				}
			} );
		} );
		return Array.from( byId.values() );
	}

	/**
	 * @param {Object} meta
	 * @return {boolean}
	 */
	function sectionHasData( key, meta ) {
		const registrations = config.registrations || [];
		switch ( key ) {
			case 'recurrence':
				return !! meta.recurrence_type || dateList( meta.recurrence_dates ).some( Boolean );
			case 'organizers':
				return idList( meta.event_organizer ).length > 0;
			case 'price':
				return Number( meta.event_price ) > 0;
			case 'tickets':
				return flagOn( meta.enable_tickets ) || productIds( meta ).length > 0 || memberRows( meta.ticket_member_prices ).length > 0 || Number( meta.ticket_capacity ) > 0;
			case 'registration':
				return flagOn( meta.enable_registration ) || Number( meta.max_attendees ) > 0 || !! meta.registration_deadline || flagOn( meta.require_approval ) || registrations.length > 0;
			case 'access':
				return idList( meta.assigned_organizer_users ).length > 0;
			default:
				return false;
		}
	}

	/**
	 * A stored choice wins. Otherwise show the section when it has data,
	 * and always show time, venue, and status on a new event.
	 *
	 * @param {string} key
	 * @param {Object} meta
	 * @param {Object} prefs
	 * @return {boolean}
	 */
	function isVisible( key, meta, prefs ) {
		if ( Object.prototype.hasOwnProperty.call( prefs, key ) ) {
			return prefs[ key ] === true;
		}
		if ( sectionHasData( key, meta ) ) {
			return true;
		}
		return !! DEFAULT_ON[ key ];
	}

	/**
	 * @return {Object}
	 */
	function readPrefs() {
		const store = wp.data.select( 'core/preferences' );
		if ( ! store || typeof store.get !== 'function' ) {
			return {};
		}
		return store.get( PREF_SCOPE, PREF_KEY ) || {};
	}

	/**
	 * @param {string} key
	 */
	function toggleSection( key ) {
		const meta = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		const current = readPrefs();
		const next = Object.assign( {}, current );
		next[ key ] = ! isVisible( key, meta, current );
		const store = wp.data.dispatch( 'core/preferences' );
		if ( store && typeof store.set === 'function' ) {
			store.set( PREF_SCOPE, PREF_KEY, next );
		}
	}

	/**
	 * @param {Object} patch
	 */
	function editMeta( patch ) {
		wp.data.dispatch( 'core/editor' ).editPost( { meta: patch } );
	}

	/**
	 * @param {Object} meta
	 * @return {Array<{key:string,label:string}>}
	 */
	function sectionsFor( meta ) {
		const items = [
			{ key: 'time', label: i18n.time },
			{ key: 'recurrence', label: i18n.recurrence },
			{ key: 'venue', label: i18n.venue },
			{ key: 'organizers', label: i18n.organizers },
			{ key: 'price', label: i18n.price },
			{ key: 'status', label: i18n.status },
			{ key: 'tickets', label: i18n.tickets },
			{ key: 'registration', label: i18n.registration },
			{ key: 'access', label: i18n.access },
		];
		return items.filter( function ( item ) {
			if ( item.key === 'recurrence' && isOccurrence( meta ) ) {
				return false;
			}
			if ( item.key === 'tickets' && ! config.woo ) {
				return false;
			}
			return true;
		} );
	}

	/**
	 * @param {string} value
	 * @param {number} delay
	 * @return {string}
	 */
	function useDebounced( value, delay ) {
		const pair = useState( value );
		const debounced = pair[ 0 ];
		const setDebounced = pair[ 1 ];
		useEffect( function () {
			const timer = window.setTimeout( function () {
				setDebounced( value );
			}, delay );
			return function () {
				window.clearTimeout( timer );
			};
		}, [ value, delay ] );
		return debounced;
	}

	/**
	 * @param {string} postType
	 * @param {string} search
	 * @param {number[]} includeIds
	 * @param {boolean} enabled
	 * @return {Object[]}
	 */
	function useRecords( postType, search, includeIds, enabled ) {
		const includeKey = includeIds.join( ',' );
		return useSelect( function ( select ) {
			if ( ! enabled ) {
				return [];
			}
			const core = select( 'core' );
			const query = {
				per_page: 100,
				search: search,
				orderby: 'title',
				order: 'asc',
				status: 'publish',
			};
			const searched = core.getEntityRecords( 'postType', postType, query ) || [];
			let selected = [];
			if ( includeIds.length ) {
				selected = core.getEntityRecords( 'postType', postType, {
					include: includeIds,
					per_page: Math.max( includeIds.length, 1 ),
					status: 'publish',
				} ) || [];
			}
			return mergeRecords( [ searched, selected ] );
		}, [ postType, search, includeKey, enabled ] );
	}

	/**
	 * @param {Object} props
	 * @return {Object}
	 */
	function TextInput( props ) {
		return createElement(
			components.BaseControl,
			{ id: props.id, label: props.label, help: props.help },
			createElement( 'input', {
				id: props.id,
				className: 'components-text-control__input wpevents-event-panel__input',
				type: props.type || 'text',
				value: props.value,
				min: props.min,
				step: props.step,
				autoComplete: 'off',
				onFocus: props.onFocus,
				onBlur: props.onBlur,
				onChange: function ( event ) {
					props.onChange( event.target.value );
				},
			} )
		);
	}

	/**
	 * @param {string} title
	 * @param {Object|Object[]} children
	 * @return {Object}
	 */
	function Section( title, children ) {
		return createElement(
			'div',
			{ className: 'wpevents-event-panel__section' },
			createElement( 'h3', { className: 'wpevents-event-panel__heading' }, title ),
			children
		);
	}

	/**
	 * @param {Object[]} records
	 * @param {Object[]} extra
	 * @return {Object[]}
	 */
	function withCreated( records, extra ) {
		const created = extra.map( function ( item ) {
			return { id: item.id, title: { raw: item.title } };
		} );
		return mergeRecords( [ records, created ] );
	}

	/**
	 * Event document sidebar.
	 *
	 * @return {Object|null}
	 */
	function EventPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );
		const meta = useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		const prefs = useSelect( function ( select ) {
			const store = select( 'core/preferences' );
			if ( ! store || typeof store.get !== 'function' ) {
				return {};
			}
			return store.get( PREF_SCOPE, PREF_KEY ) || {};
		}, [] );

		const modalState = useState( null );
		const modal = modalState[ 0 ];
		const setModal = modalState[ 1 ];
		const draftState = useState( {} );
		const draft = draftState[ 0 ];
		const setDraft = draftState[ 1 ];
		const savingState = useState( false );
		const saving = savingState[ 0 ];
		const setSaving = savingState[ 1 ];
		const errorState = useState( '' );
		const formError = errorState[ 0 ];
		const setFormError = errorState[ 1 ];
		const extraVenueState = useState( [] );
		const extraVenues = extraVenueState[ 0 ];
		const setExtraVenues = extraVenueState[ 1 ];
		const extraOrgState = useState( [] );
		const extraOrganizers = extraOrgState[ 0 ];
		const setExtraOrganizers = extraOrgState[ 1 ];

		const venueQueryState = useState( '' );
		const venueQuery = venueQueryState[ 0 ];
		const setVenueQuery = venueQueryState[ 1 ];
		const orgQueryState = useState( '' );
		const orgQuery = orgQueryState[ 0 ];
		const setOrgQuery = orgQueryState[ 1 ];
		const productQueryState = useState( '' );
		const productQuery = productQueryState[ 0 ];
		const setProductQuery = productQueryState[ 1 ];

		const venueSearch = useDebounced( venueQuery, 250 );
		const orgSearch = useDebounced( orgQuery, 250 );
		const productSearch = useDebounced( productQuery, 250 );

		const enabled = postType === 'event';
		const venueId = parseInt( meta.event_venue, 10 ) || 0;
		const organizerIds = idList( meta.event_organizer );
		const selectedProducts = productIds( meta );

		const venueRecords = useRecords( 'venue', venueSearch, venueId ? [ venueId ] : [], enabled );
		const organizerRecords = useRecords( 'organizer', orgSearch, organizerIds, enabled );
		const productRecords = useRecords( 'product', productSearch, selectedProducts, enabled && !! config.woo );

		if ( ! enabled || ! PluginDocumentSettingPanel ) {
			return null;
		}

		const venues = withCreated( venueRecords, extraVenues );
		const organizers = withCreated( organizerRecords, extraOrganizers );
		const venueLabels = labelsFor( venues );
		const organizerLabels = labelsFor( organizers );
		const productLabels = labelsFor( productRecords );
		const venueName = venueId ? ( venueLabels.get( venueId ) || '' ) : '';
		const statusValue = meta.event_status || 'scheduled';
		const statusMatch = ( config.statuses || [] ).find( function ( item ) {
			return item.value === statusValue;
		} );
		const summary = [ formatWall( wallClock( meta.event_start ) ), venueName, statusMatch ? statusMatch.label : '' ].filter( Boolean ).join( ' · ' );
		const sections = sectionsFor( meta );
		const visible = {};
		sections.forEach( function ( section ) {
			visible[ section.key ] = isVisible( section.key, meta, prefs );
		} );

		return createElement(
			PluginDocumentSettingPanel,
			{
				name: 'wpevents-event-fields',
				title: i18n.panelTitle || 'Event',
				className: 'wpevents-event-panel',
				initialOpen: true,
			},
			createElement(
				'div',
				{ className: 'wpevents-event-panel' },
				createElement(
					'div',
					{ className: 'wpevents-event-panel__toolbar' },
					createElement( 'p', { className: 'wpevents-event-panel__summary' }, summary ),
					createElement( components.Dropdown, {
						popoverProps: { placement: 'bottom-end' },
						renderToggle: function ( toggle ) {
							return createElement( components.Button, {
								icon: MoreVerticalIcon,
								label: i18n.showFields || 'Show event fields',
								onClick: toggle.onToggle,
							} );
						},
						renderContent: function () {
							return createElement(
								components.MenuGroup,
								null,
								sections.map( function ( section ) {
									return createElement(
										components.MenuItem,
										{
											key: section.key,
											role: 'menuitemcheckbox',
											isSelected: !! visible[ section.key ],
											onClick: function () {
												toggleSection( section.key );
											},
										},
										section.label
									);
								} )
							);
						},
					} )
				),
				visible.time ? timeSection( meta ) : null,
				visible.recurrence ? recurrenceSection( meta ) : null,
				visible.venue ? venueSection( meta, venues, venueLabels, setVenueQuery, openModal ) : null,
				visible.organizers ? organizerSection( meta, organizers, organizerLabels, setOrgQuery, openModal ) : null,
				visible.price ? priceSection( meta ) : null,
				visible.status ? statusSection( meta ) : null,
				visible.tickets ? ticketSection( meta, productRecords, productLabels, setProductQuery ) : null,
				visible.registration ? registrationSection( meta ) : null,
				visible.access ? accessSection( meta ) : null,
				modal ? createModal() : null
			)
		);

		/**
		 * @param {string} target
		 */
		function openModal( target ) {
			setDraft( { title: '', address: '', postalCode: '', city: '', email: '', phone: '' } );
			setFormError( '' );
			setModal( target );
		}

		/**
		 * @return {Object}
		 */
		function createModal() {
			const isVenue = modal === 'venue';
			return createElement(
				components.Modal,
				{
					title: isVenue ? i18n.createVenue : i18n.createOrganizer,
					onRequestClose: function () {
						if ( ! saving ) {
							setModal( null );
						}
					},
				},
				createElement( TextInput, {
					id: 'wpevents-new-related-title',
					label: i18n.name,
					value: draft.title || '',
					onChange: function ( value ) {
						setDraft( Object.assign( {}, draft, { title: value } ) );
					},
				} ),
				isVenue ? venueDraftFields() : organizerDraftFields(),
				formError ? createElement( 'p', { className: 'wpevents-event-panel__error', role: 'alert' }, formError ) : null,
				createElement(
					components.Button,
					{
						variant: 'primary',
						disabled: saving || ! ( draft.title || '' ).trim(),
						onClick: function () {
							saveRelated( isVenue ? 'venue' : 'organizer' );
						},
					},
					saving ? i18n.saving : i18n.createAndSelect
				)
			);
		}

		/**
		 * @return {Object[]}
		 */
		function venueDraftFields() {
			return [
				createElement( TextInput, {
					key: 'address',
					id: 'wpevents-new-venue-address',
					label: i18n.address,
					value: draft.address || '',
					onChange: function ( value ) {
						setDraft( Object.assign( {}, draft, { address: value } ) );
					},
				} ),
				createElement( TextInput, {
					key: 'postal',
					id: 'wpevents-new-venue-postal',
					label: i18n.postalCode,
					value: draft.postalCode || '',
					onChange: function ( value ) {
						setDraft( Object.assign( {}, draft, { postalCode: value } ) );
					},
				} ),
				createElement( TextInput, {
					key: 'city',
					id: 'wpevents-new-venue-city',
					label: i18n.city,
					value: draft.city || '',
					onChange: function ( value ) {
						setDraft( Object.assign( {}, draft, { city: value } ) );
					},
				} ),
			];
		}

		/**
		 * @return {Object[]}
		 */
		function organizerDraftFields() {
			return [
				createElement( TextInput, {
					key: 'email',
					id: 'wpevents-new-organizer-email',
					label: i18n.email,
					type: 'email',
					value: draft.email || '',
					onChange: function ( value ) {
						setDraft( Object.assign( {}, draft, { email: value } ) );
					},
				} ),
				createElement( TextInput, {
					key: 'phone',
					id: 'wpevents-new-organizer-phone',
					label: i18n.phone,
					value: draft.phone || '',
					onChange: function ( value ) {
						setDraft( Object.assign( {}, draft, { phone: value } ) );
					},
				} ),
			];
		}

		/**
		 * @param {string} target
		 */
		async function saveRelated( target ) {
			const title = ( draft.title || '' ).trim();
			if ( ! title ) {
				setFormError( i18n.nameRequired );
				return;
			}
			setSaving( true );
			setFormError( '' );
			const body = new URLSearchParams();
			body.set( 'action', target === 'venue' ? 'wpevents_create_venue' : 'wpevents_create_organizer' );
			body.set( 'nonce', config.nonce || '' );
			body.set( 'title', title );
			if ( target === 'venue' ) {
				body.set( 'address', draft.address || '' );
				body.set( 'postal_code', draft.postalCode || '' );
				body.set( 'city', draft.city || '' );
			} else {
				body.set( 'email', draft.email || '' );
				body.set( 'phone', draft.phone || '' );
			}
			try {
				const response = await fetch( config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: body,
				} );
				const payload = await response.json();
				if ( ! payload.success ) {
					const message = typeof payload.data === 'string' ? payload.data : i18n.createFailed;
					setFormError( message || i18n.createFailed );
					return;
				}
				const created = payload.data || {};
				const createdId = parseInt( created.id, 10 );
				if ( target === 'venue' ) {
					setExtraVenues( function ( current ) {
						return current.concat( [ { id: createdId, title: created.title || title } ] );
					} );
					editMeta( { event_venue: createdId } );
				} else {
					setExtraOrganizers( function ( current ) {
						return current.concat( [ { id: createdId, title: created.title || title } ] );
					} );
					const currentMeta = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
					const ids = idList( currentMeta.event_organizer );
					if ( ids.indexOf( createdId ) === -1 ) {
						ids.push( createdId );
					}
					editMeta( { event_organizer: ids } );
				}
				setModal( null );
			} catch ( error ) {
				setFormError( i18n.createFailed );
			} finally {
				setSaving( false );
			}
		}
	}

	/**
	 * @param {Object} meta
	 * @return {Object}
	 */
	function timeSection( meta ) {
		return Section( i18n.time, [
			createElement( TextInput, {
				key: 'start',
				id: 'wpevents-event-start',
				label: i18n.start,
				type: 'datetime-local',
				value: wallClock( meta.event_start ),
				onChange: function ( value ) {
					editMeta( { event_start: value } );
				},
			} ),
			createElement( TextInput, {
				key: 'end',
				id: 'wpevents-event-end',
				label: i18n.end,
				type: 'datetime-local',
				value: wallClock( meta.event_end ),
				onChange: function ( value ) {
					editMeta( { event_end: value } );
				},
			} ),
		] );
	}

	/**
	 * @param {Object} meta
	 * @return {Object}
	 */
	function recurrenceSection( meta ) {
		const type = meta.recurrence_type || '';
		const fields = [
			createElement( components.SelectControl, {
				key: 'type',
				label: i18n.type,
				value: type,
				options: config.recurrenceTypes || [],
				onChange: function ( value ) {
					const patch = { recurrence_type: value };
					if ( value === 'custom' && ! dateList( meta.recurrence_dates ).some( Boolean ) ) {
						const startDate = wallClock( meta.event_start ).slice( 0, 10 );
						patch.recurrence_dates = startDate ? [ startDate ] : [ '' ];
					}
					editMeta( patch );
				},
			} ),
		];
		if ( type === 'custom' ) {
			fields.push( customDateFields( meta ) );
		} else if ( type ) {
			fields.push(
				createElement( TextInput, {
					key: 'interval',
					id: 'wpevents-recurrence-interval',
					label: i18n.interval,
					type: 'number',
					min: '1',
					step: '1',
					value: meta.recurrence_interval ? String( meta.recurrence_interval ) : '1',
					onChange: function ( value ) {
						const interval = parseInt( value, 10 );
						editMeta( { recurrence_interval: Number.isFinite( interval ) && interval > 0 ? interval : 1 } );
					},
				} ),
				createElement( TextInput, {
					key: 'end',
					id: 'wpevents-recurrence-end',
					label: i18n.endDate,
					type: 'date',
					value: meta.recurrence_end ? String( meta.recurrence_end ).slice( 0, 10 ) : '',
					onChange: function ( value ) {
						editMeta( { recurrence_end: value } );
					},
				} )
			);
		}
		return Section( i18n.recurrence, fields );
	}

	/**
	 * Date rows for a custom series. Each click adds one more date field.
	 *
	 * @param {Object} meta
	 * @return {Object}
	 */
	function customDateFields( meta ) {
		const dates = dateList( meta.recurrence_dates );
		const rows = dates.length ? dates : [ '' ];
		return createElement(
			'div',
			{ key: 'custom-dates' },
			createElement( 'p', { className: 'wpevents-event-panel__date-help' }, i18n.datesHelp ),
			createElement(
				'div',
				{ className: 'wpevents-event-panel__dates' },
				rows.map( function ( date, index ) {
					return createElement(
						'div',
						{ key: 'date-' + index, className: 'wpevents-event-panel__date-row' },
						createElement( TextInput, {
							id: 'wpevents-recurrence-date-' + index,
							label: ( i18n.occurrenceDate || 'Date' ) + ' ' + ( index + 1 ),
							type: 'date',
							value: date,
							onChange: function ( value ) {
								const next = rows.slice();
								next[ index ] = value;
								editMeta( { recurrence_dates: next } );
							},
						} ),
						createElement( components.Button, {
							variant: 'tertiary',
							isDestructive: true,
							label: i18n.removeDate,
							onClick: function () {
								const next = rows.slice();
								next.splice( index, 1 );
								editMeta( { recurrence_dates: next } );
							},
						}, i18n.removeDate )
					);
				} )
			),
			createElement( components.Button, {
				variant: 'secondary',
				onClick: function () {
					editMeta( { recurrence_dates: rows.concat( [ '' ] ) } );
				},
			}, i18n.addDate )
		);
	}

	/**
	 * @param {Object} meta
	 * @param {Object[]} records
	 * @param {Map<number,string>} labels
	 * @param {Function} setSearch
	 * @param {Function} openModal
	 * @return {Object}
	 */
	function venueSection( meta, records, labels, setSearch, openModal ) {
		const options = [ { value: '', label: i18n.selectVenue } ];
		records.forEach( function ( record ) {
			options.push( { value: String( record.id ), label: labels.get( record.id ) || recordTitle( record ) } );
		} );
		const selected = parseInt( meta.event_venue, 10 ) || 0;
		return Section( i18n.venue, [
			createElement( components.ComboboxControl, {
				key: 'venue',
				label: i18n.venue,
				hideLabelFromVision: true,
				value: selected ? String( selected ) : '',
				options: options,
				onChange: function ( value ) {
					editMeta( { event_venue: value ? parseInt( value, 10 ) : 0 } );
				},
				onFilterValueChange: setSearch,
			} ),
			config.canCreate ? createElement(
				components.Button,
				{
					key: 'create',
					variant: 'secondary',
					onClick: function () {
						openModal( 'venue' );
					},
				},
				i18n.createVenue
			) : null,
		] );
	}

	/**
	 * @param {Object} meta
	 * @param {Object[]} records
	 * @param {Map<number,string>} labels
	 * @param {Function} setSearch
	 * @param {Function} openModal
	 * @return {Object}
	 */
	function organizerSection( meta, records, labels, setSearch, openModal ) {
		return createElement(
			'div',
			{ className: 'wpevents-event-panel__section' },
			tokenField( {
				key: 'organizers',
				label: i18n.organizers,
				ids: idList( meta.event_organizer ),
				labels: labels,
				onSearch: setSearch,
				onChange: function ( ids ) {
					editMeta( { event_organizer: ids } );
				},
			} ),
			config.canCreate ? createElement(
				components.Button,
				{
					key: 'create',
					variant: 'secondary',
					onClick: function () {
						openModal( 'organizer' );
					},
				},
				i18n.createOrganizer
			) : null
		);
	}

	/**
	 * Keep the typed decimal while the field is focused.
	 *
	 * Committing Number("1.") on each keystroke would replace the draft with "1"
	 * and make it impossible to enter cents.
	 *
	 * @param {Object} props
	 * @return {Object}
	 */
	function PriceAmount( props ) {
		const stored = priceInput( props.value );
		const draftState = useState( stored );
		const draft = draftState[ 0 ];
		const setDraft = draftState[ 1 ];
		const focusState = useState( false );
		const focused = focusState[ 0 ];
		const setFocused = focusState[ 1 ];
		useEffect( function () {
			if ( ! focused ) {
				setDraft( stored );
			}
		}, [ stored, focused ] );
		return createElement( TextInput, {
			id: 'wpevents-event-price',
			label: i18n.priceLabel,
			help: i18n.priceHelp,
			type: 'number',
			min: '0',
			step: '0.01',
			value: draft,
			onFocus: function () {
				setFocused( true );
			},
			onBlur: function () {
				setFocused( false );
			},
			onChange: function ( value ) {
				setDraft( value );
				if ( value === '' ) {
					props.onCommit( 0 );
					return;
				}
				const amount = Number( value );
				if ( Number.isFinite( amount ) ) {
					props.onCommit( amount );
				}
			},
		} );
	}

	/**
	 * @param {Object} meta
	 * @return {Object}
	 */
	function priceSection( meta ) {
		return Section(
			i18n.price,
			createElement(
				'div',
				{ className: 'wpevents-event-panel__price' },
				createElement(
					'div',
					{ className: 'wpevents-event-panel__price-amount' },
					createElement( PriceAmount, {
						value: meta.event_price,
						onCommit: function ( amount ) {
							editMeta( { event_price: amount } );
						},
					} )
				),
				createElement(
					'div',
					{ className: 'wpevents-event-panel__price-currency' },
					createElement( components.SelectControl, {
						label: i18n.currency,
						value: meta.event_currency || 'DKK',
						options: config.currencies || [],
						onChange: function ( value ) {
							editMeta( { event_currency: value } );
						},
					} )
				)
			)
		);
	}

	/**
	 * @param {Object} meta
	 * @return {Object}
	 */
	function statusSection( meta ) {
		return Section(
			i18n.status,
			createElement( components.SelectControl, {
				label: i18n.status,
				hideLabelFromVision: true,
				help: i18n.statusHelp,
				value: meta.event_status || 'scheduled',
				options: config.statuses || [],
				onChange: function ( value ) {
					editMeta( { event_status: value } );
				},
			} )
		);
	}

	/**
	 * @param {Object} meta
	 * @param {Object[]} records
	 * @param {Map<number,string>} labels
	 * @param {Function} setSearch
	 * @return {Object}
	 */
	function ticketSection( meta, records, labels, setSearch ) {
		const ids = productIds( meta );
		const rows = memberRows( meta.ticket_member_prices ).filter( function ( row ) {
			return ids.indexOf( parseInt( row.product_id, 10 ) ) !== -1;
		} );
		const fields = [
			createElement( components.ToggleControl, {
				key: 'enable',
				label: i18n.enableTickets,
				checked: flagOn( meta.enable_tickets ),
				onChange: function ( checked ) {
					editMeta( { enable_tickets: checked ? '1' : '0' } );
				},
			} ),
		];
		if ( flagOn( meta.enable_tickets ) ) {
			fields.push(
				tokenField( {
					key: 'products',
					label: i18n.ticketProducts,
					ids: ids,
					labels: labels,
					onSearch: setSearch,
					onChange: function ( nextIds ) {
						const kept = memberRows( meta.ticket_member_prices ).filter( function ( row ) {
							return nextIds.indexOf( parseInt( row.product_id, 10 ) ) !== -1;
						} );
						editMeta( {
							ticket_product_ids: nextIds,
							ticket_product_id: nextIds.length ? nextIds[ 0 ] : 0,
							ticket_member_prices: kept,
						} );
					},
				} ),
				createElement( TextInput, {
					key: 'capacity',
					id: 'wpevents-ticket-capacity',
					label: i18n.capacity,
					help: i18n.capacityHelp,
					type: 'number',
					min: '0',
					step: '1',
					value: meta.ticket_capacity === undefined || meta.ticket_capacity === null || meta.ticket_capacity === '' ? '' : String( meta.ticket_capacity ),
					onChange: function ( value ) {
						const capacity = parseInt( value, 10 );
						editMeta( { ticket_capacity: value === '' || ! Number.isFinite( capacity ) ? 0 : capacity } );
					},
				} )
			);
			if ( ids.length ) {
				fields.push( createElement( 'p', { key: 'member-help', className: 'wpevents-event-panel__heading' }, i18n.memberPrices ) );
				fields.push( createElement( 'p', { key: 'member-note' }, i18n.memberPriceHelp ) );
				ids.forEach( function ( id ) {
					const name = labels.get( id ) || ( '#' + id );
					const current = rows.find( function ( row ) {
						return parseInt( row.product_id, 10 ) === id;
					} );
					fields.push( createElement( TextInput, {
						key: 'member-' + id,
						id: 'wpevents-member-price-' + id,
						label: ( i18n.memberPrice || 'Member price (%s)' ).replace( '%s', name ),
						type: 'number',
						min: '0',
						step: '0.01',
						value: current ? String( current.price ) : '',
						onChange: function ( value ) {
							const next = memberRows( meta.ticket_member_prices ).filter( function ( row ) {
								return parseInt( row.product_id, 10 ) !== id;
							} );
							if ( value !== '' ) {
								next.push( { product_id: id, price: String( value ) } );
							}
							editMeta( {
								ticket_product_ids: ids,
								ticket_product_id: ids[ 0 ] || 0,
								ticket_member_prices: next,
							} );
						},
					} ) );
				} );
			}
			if ( config.productNewUrl ) {
				fields.push( createElement(
					'a',
					{
						key: 'create-product',
						className: 'components-button is-secondary',
						href: config.productNewUrl,
						target: '_blank',
						rel: 'noreferrer noopener',
					},
					i18n.createProduct
				) );
			}
		}
		return Section( i18n.tickets, fields );
	}

	/**
	 * @param {Object} meta
	 * @return {Object}
	 */
	function registrationSection( meta ) {
		const fields = [
			createElement( components.ToggleControl, {
				key: 'enable',
				label: i18n.enableRegistration,
				help: i18n.enableRegistrationHelp,
				checked: flagOn( meta.enable_registration ),
				onChange: function ( checked ) {
					editMeta( { enable_registration: checked ? '1' : '0' } );
				},
			} ),
		];
		if ( flagOn( meta.enable_registration ) ) {
			fields.push(
				createElement( TextInput, {
					key: 'max',
					id: 'wpevents-max-attendees',
					label: i18n.maxAttendees,
					help: i18n.unlimited,
					type: 'number',
					min: '0',
					step: '1',
					value: meta.max_attendees === undefined || meta.max_attendees === null || meta.max_attendees === '' ? '' : String( meta.max_attendees ),
					onChange: function ( value ) {
						const attendees = parseInt( value, 10 );
						editMeta( { max_attendees: value === '' || ! Number.isFinite( attendees ) ? 0 : attendees } );
					},
				} ),
				createElement( TextInput, {
					key: 'deadline',
					id: 'wpevents-registration-deadline',
					label: i18n.deadline,
					help: i18n.deadlineHelp,
					type: 'datetime-local',
					value: deadlineInput( meta.registration_deadline ),
					onChange: function ( value ) {
						editMeta( { registration_deadline: deadlineStored( value ) } );
					},
				} ),
				createElement( components.ToggleControl, {
					key: 'approval',
					label: i18n.requireApproval,
					help: i18n.requireApprovalHelp,
					checked: flagOn( meta.require_approval ),
					onChange: function ( checked ) {
						editMeta( { require_approval: checked ? '1' : '0' } );
					},
				} )
			);
		}
		const registrations = config.registrations || [];
		if ( registrations.length ) {
			const active = registrations.filter( function ( row ) {
				return row.status !== 'rejected';
			} ).length;
			fields.push( createElement( 'h4', { key: 'reg-heading', className: 'wpevents-event-panel__heading' }, i18n.currentRegistrations + ' (' + active + ')' ) );
			fields.push( createElement(
				'div',
				{ key: 'reg-list', className: 'wpevents-event-panel__registration' },
				registrations.map( function ( row ) {
					return registrationRow( row );
				} )
			) );
		}
		return Section( i18n.registration, fields );
	}

	/**
	 * @param {Object} row
	 * @return {Object}
	 */
	function registrationRow( row ) {
		const links = [];
		if ( row.approveUrl ) {
			links.push( { href: row.approveUrl, label: i18n.approve } );
			links.push( { href: row.rejectUrl, label: i18n.reject } );
		}
		links.push( { href: row.deleteUrl, label: i18n.delete, confirm: true } );
		return createElement(
			'div',
			{ key: row.id, className: 'wpevents-event-panel__registration-row' },
			createElement(
				'div',
				null,
				createElement( 'div', { className: 'wpevents-event-panel__registration-name' }, row.name ),
				createElement( 'div', null, row.statusLabel || row.status )
			),
			createElement(
				'span',
				{ className: 'wpevents-event-panel__actions' },
				links.map( function ( link, index ) {
					return createElement(
						element.Fragment,
						{ key: link.label },
						index ? ' | ' : null,
						createElement(
							'a',
							{
								href: link.href,
								onClick: function ( event ) {
									if ( link.confirm && ! window.confirm( i18n.deleteConfirm ) ) {
										event.preventDefault();
									}
								},
							},
							link.label
						)
					);
				} )
			)
		);
	}

	/**
	 * @param {Object} meta
	 * @return {Object}
	 */
	function accessSection( meta ) {
		const users = config.users || [];
		const labels = new Map();
		users.forEach( function ( user ) {
			const label = user.email ? user.name + ' (' + user.email + ')' : user.name;
			labels.set( user.id, label );
		} );
		return createElement(
			'div',
			{ className: 'wpevents-event-panel__section' },
			createElement( 'p', { key: 'help' }, i18n.accessHelp ),
			tokenField( {
				key: 'users',
				label: i18n.access,
				ids: idList( meta.assigned_organizer_users ),
				labels: labels,
				onChange: function ( ids ) {
					editMeta( { assigned_organizer_users: ids } );
				},
			} )
		);
	}

	/**
	 * @param {Object} props
	 * @return {Object}
	 */
	function tokenField( props ) {
		const idByLabel = new Map();
		props.labels.forEach( function ( label, id ) {
			idByLabel.set( label, id );
		} );
		const value = props.ids.map( function ( id ) {
			return props.labels.get( id ) || ( '#' + id );
		} );
		const suggestions = [];
		props.labels.forEach( function ( label ) {
			suggestions.push( label );
		} );
		return createElement( components.FormTokenField, {
			key: props.key,
			label: props.label,
			help: '',
			value: value,
			suggestions: suggestions,
			tokenizeOnSpace: false,
			onInputChange: props.onSearch,
			onChange: function ( tokens ) {
				const next = [];
				tokens.forEach( function ( token ) {
					let id = idByLabel.get( token ) || 0;
					if ( ! id ) {
						const match = /^#(\d+)$/.exec( token );
						id = match ? parseInt( match[ 1 ], 10 ) : 0;
					}
					if ( id > 0 && next.indexOf( id ) === -1 ) {
						next.push( id );
					}
				} );
				props.onChange( next );
			},
		} );
	}

	registerPlugin( 'wpevents-event-sidebar', {
		render: EventPanel,
	} );
}( window.wp ) );
