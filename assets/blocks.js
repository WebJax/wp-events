/**
 * WP Events Blocks - Modern WordPress Standard Implementation
 */
(function(blocks, element, serverSideRender, blockEditor, components, i18n, apiFetch) {
    var el = element.createElement;
    var __ = i18n.__;
    var useState = element.useState;
    var useEffect = element.useEffect;
    var InspectorControls = blockEditor.InspectorControls;
    var PanelBody = components.PanelBody;
    var ToggleControl = components.ToggleControl;
    var SelectControl = components.SelectControl;
    var TextControl = components.TextControl;
    
    // Event Venue Block
    blocks.registerBlockType('wp-events/venue', {
        title: __('Event Venue', 'wp-events'),
        icon: 'location',
        category: 'wp-events',
        description: __('Display event venue information', 'wp-events'),
        
        supports: {
            align: ['left', 'center', 'right'],
            anchor: true,
            className: true,
            color: {
                gradients: true,
                link: true,
                __experimentalDefaultControls: {
                    background: true,
                    text: true
                }
            },
            spacing: {
                margin: true,
                padding: true,
                __experimentalDefaultControls: {
                    margin: false,
                    padding: false
                }
            },
            typography: {
                fontSize: true,
                fontFamily: true,
                fontStyle: true,
                fontWeight: true,
                letterSpacing: true,
                lineHeight: true,
                textDecoration: true,
                textTransform: true,
                __experimentalDefaultControls: {
                    fontSize: true
                }
            }
        },
        
        attributes: {
            showAddress: {
                type: 'boolean',
                default: true
            },
            showContact: {
                type: 'boolean',
                default: false
            },
            showDirections: {
                type: 'boolean',
                default: true
            },
            linkToVenue: {
                type: 'boolean',
                default: true
            }
        },
        
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            
            return [
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Venue Settings', 'wp-events') },
                        el(ToggleControl, {
                            label: __('Show Address', 'wp-events'),
                            checked: attributes.showAddress,
                            onChange: function(value) {
                                setAttributes({ showAddress: value });
                            }
                        }),
                        el(ToggleControl, {
                            label: __('Show Contact Info', 'wp-events'),
                            checked: attributes.showContact,
                            onChange: function(value) {
                                setAttributes({ showContact: value });
                            }
                        }),
                        el(ToggleControl, {
                            label: __('Show Directions Link', 'wp-events'),
                            checked: attributes.showDirections,
                            onChange: function(value) {
                                setAttributes({ showDirections: value });
                            }
                        }),
                        el(ToggleControl, {
                            label: __('Link to Venue Page', 'wp-events'),
                            checked: attributes.linkToVenue,
                            onChange: function(value) {
                                setAttributes({ linkToVenue: value });
                            }
                        })
                    )
                ),
                el(serverSideRender, {
                    block: 'wp-events/venue',
                    attributes: attributes
                })
            ];
        },
        
        save: function() {
            return null; // Server-side rendered
        }
    });

    // Event Organizer Block
    blocks.registerBlockType('wp-events/organizer', {
        title: __('Event Organizer', 'wp-events'),
        icon: 'admin-users',
        category: 'wp-events',
        description: __('Display event organizer name', 'wp-events'),
        
        supports: {
            anchor: true,
            className: true,
            color: {
                gradients: true,
                link: true,
                __experimentalDefaultControls: {
                    background: true,
                    text: true
                }
            },
            spacing: {
                margin: true,
                padding: true,
                __experimentalDefaultControls: {
                    margin: false,
                    padding: false
                }
            },
            typography: {
                fontSize: true,
                fontFamily: true,
                fontStyle: true,
                fontWeight: true,
                letterSpacing: true,
                lineHeight: true,
                textDecoration: true,
                textTransform: true,
                __experimentalDefaultControls: {
                    fontSize: true
                }
            }
        },
        
        attributes: {
            textAlign: {
                type: 'string'
            }
        },
        
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var BlockControls = blockEditor.BlockControls;
            var AlignmentToolbar = blockEditor.AlignmentToolbar;
            
            return [
                el(BlockControls, null,
                    el(AlignmentToolbar, {
                        value: attributes.textAlign,
                        onChange: function(alignment) {
                            setAttributes({ textAlign: alignment });
                        }
                    })
                ),
                el('div', { 
                    className: 'wp-block-wp-events-organizer-preview',
                    style: { textAlign: attributes.textAlign }
                },
                    el(serverSideRender, {
                        block: 'wp-events/organizer',
                        attributes: attributes
                    })
                )
            ];
        },
        
        save: function() {
            return null; // Server-side rendered
        }
    });

    // Event Schedule Block
    blocks.registerBlockType('wp-events/event-schedule', {
        title: __('Event Schedule', 'wp-events'),
        icon: 'calendar-alt',
        category: 'wp-events',
        description: __('Display event date and time in one schedule block', 'wp-events'),

        supports: {
            align: ['left', 'center', 'right'],
            anchor: true,
            className: true,
            color: {
                gradients: true,
                link: true,
                __experimentalDefaultControls: {
                    background: true,
                    text: true
                }
            },
            spacing: {
                margin: true,
                padding: true,
                __experimentalDefaultControls: {
                    margin: false,
                    padding: false
                }
            },
            typography: {
                fontSize: true,
                fontFamily: true,
                fontStyle: true,
                fontWeight: true,
                letterSpacing: true,
                lineHeight: true,
                textDecoration: true,
                textTransform: true,
                __experimentalDefaultControls: {
                    fontSize: true
                }
            }
        },

        attributes: {
            displayMode: {
                type: 'string',
                default: 'combined'
            },
            timeSeparator: {
                type: 'string',
                default: '–'
            },
            dateFormat: {
                type: 'string',
                default: 'j. F Y'
            },
            timeFormat: {
                type: 'string',
                default: 'H:i'
            },
            showLabel: {
                type: 'boolean',
                default: false
            },
            customLabel: {
                type: 'string',
                default: ''
            },
            labelBold: {
                type: 'boolean',
                default: false
            },
            labelItalic: {
                type: 'boolean',
                default: false
            }
        },

        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;

            return [
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Schedule Settings', 'wp-events') },
                        el(SelectControl, {
                            label: __('Display Mode', 'wp-events'),
                            value: attributes.displayMode,
                            options: [
                                { label: __('Combined', 'wp-events'), value: 'combined' },
                                { label: __('Start Only', 'wp-events'), value: 'start-only' },
                                { label: __('End Only', 'wp-events'), value: 'end-only' }
                            ],
                            onChange: function(value) {
                                setAttributes({ displayMode: value });
                            }
                        }),
                        el(TextControl, {
                            label: __('Time Separator', 'wp-events'),
                            value: attributes.timeSeparator,
                            onChange: function(value) {
                                setAttributes({ timeSeparator: value });
                            }
                        }),
                        el(TextControl, {
                            label: __('Date Format', 'wp-events'),
                            value: attributes.dateFormat,
                            onChange: function(value) {
                                setAttributes({ dateFormat: value });
                            }
                        }),
                        el(TextControl, {
                            label: __('Time Format', 'wp-events'),
                            value: attributes.timeFormat,
                            onChange: function(value) {
                                setAttributes({ timeFormat: value });
                            }
                        }),
                        el(ToggleControl, {
                            label: __('Show Label', 'wp-events'),
                            checked: attributes.showLabel,
                            onChange: function(value) {
                                setAttributes({ showLabel: value });
                            }
                        }),
                        attributes.showLabel && el(TextControl, {
                            label: __('Custom Label', 'wp-events'),
                            value: attributes.customLabel,
                            onChange: function(value) {
                                setAttributes({ customLabel: value });
                            }
                        }),
                        attributes.showLabel && el(ToggleControl, {
                            label: __('Bold Label', 'wp-events'),
                            checked: attributes.labelBold,
                            onChange: function(value) {
                                setAttributes({ labelBold: value });
                            }
                        }),
                        attributes.showLabel && el(ToggleControl, {
                            label: __('Italic Label', 'wp-events'),
                            checked: attributes.labelItalic,
                            onChange: function(value) {
                                setAttributes({ labelItalic: value });
                            }
                        })
                    )
                ),
                el(serverSideRender, {
                    block: 'wp-events/event-schedule',
                    attributes: attributes
                })
            ];
        },

        save: function() {
            return null; // Server-side rendered
        }
    });

    // Events List Block
    blocks.registerBlockType('wp-events/events-list', {
        title: __('Events List', 'wp-events'),
        icon: 'calendar',
        category: 'wp-events',
        description: __('Display a list of upcoming events', 'wp-events'),
        
        supports: {
            align: ['left', 'center', 'right'],
            anchor: true,
            className: true,
            color: {
                gradients: true,
                link: true,
                __experimentalDefaultControls: {
                    background: true,
                    text: true
                }
            },
            spacing: {
                margin: true,
                padding: true,
                __experimentalDefaultControls: {
                    margin: false,
                    padding: false
                }
            },
            typography: {
                fontSize: true,
                fontFamily: true,
                fontStyle: true,
                fontWeight: true,
                letterSpacing: true,
                lineHeight: true,
                textDecoration: true,
                textTransform: true,
                __experimentalDefaultControls: {
                    fontSize: true
                }
            }
        },
        
        attributes: {
            limit: {
                type: 'number',
                default: 5
            }
        },
        
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            
            return [
                el(InspectorControls, null,
                    el(PanelBody, { title: __('List Settings', 'wp-events') },
                        el(components.RangeControl, {
                            label: __('Number of Events', 'wp-events'),
                            value: attributes.limit,
                            min: 1,
                            max: 20,
                            onChange: function(value) {
                                setAttributes({ limit: value });
                            }
                        })
                    )
                ),
                el(serverSideRender, {
                    block: 'wp-events/events-list',
                    attributes: attributes
                })
            ];
        },
        
        save: function() {
            return null; // Server-side rendered
        }
    });

    // Events Carousel Block
    blocks.registerBlockType('wp-events/events-carousel', {
        title: __('Events Carousel', 'wp-events'),
        icon: 'images-alt2',
        category: 'wp-events',
        description: __('Display events in a carousel format', 'wp-events'),
        
        supports: {
            align: ['left', 'center', 'right'],
            anchor: true,
            className: true,
            color: {
                gradients: true,
                link: true,
                __experimentalDefaultControls: {
                    background: true,
                    text: true
                }
            },
            spacing: {
                margin: true,
                padding: true,
                __experimentalDefaultControls: {
                    margin: false,
                    padding: false
                }
            },
            typography: {
                fontSize: true,
                fontFamily: true,
                fontStyle: true,
                fontWeight: true,
                letterSpacing: true,
                lineHeight: true,
                textDecoration: true,
                textTransform: true,
                __experimentalDefaultControls: {
                    fontSize: true
                }
            }
        },
        
        attributes: {
            limit: {
                type: 'number',
                default: 5
            }
        },
        
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            
            return [
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Carousel Settings', 'wp-events') },
                        el(components.RangeControl, {
                            label: __('Number of Events', 'wp-events'),
                            value: attributes.limit,
                            min: 1,
                            max: 20,
                            onChange: function(value) {
                                setAttributes({ limit: value });
                            }
                        })
                    )
                ),
                el(serverSideRender, {
                    block: 'wp-events/events-carousel',
                    attributes: attributes
                })
            ];
        },
        
        save: function() {
            return null; // Server-side rendered
        }
    });

    // Event Price Block
    blocks.registerBlockType('wp-events/event-price', {
        title: __('Event Price', 'wp-events'),
        icon: 'money-alt',
        category: 'wp-events',
        description: __('Display event price with currency', 'wp-events'),
        
        supports: {
            anchor: true,
            className: true,
            color: {
                gradients: true,
                link: true,
                __experimentalDefaultControls: {
                    background: true,
                    text: true
                }
            },
            spacing: {
                margin: true,
                padding: true,
                __experimentalDefaultControls: {
                    margin: false,
                    padding: false
                }
            },
            typography: {
                fontSize: true,
                fontFamily: true,
                fontStyle: true,
                fontWeight: true,
                letterSpacing: true,
                lineHeight: true,
                textDecoration: true,
                textTransform: true,
                __experimentalDefaultControls: {
                    fontSize: true
                }
            }
        },
        
        attributes: {
            textAlign: {
                type: 'string'
            },
            showLabel: {
                type: 'boolean',
                default: false
            },
            customLabel: {
                type: 'string',
                default: 'Pris:'
            },
            labelBold: {
                type: 'boolean',
                default: false
            },
            labelItalic: {
                type: 'boolean',
                default: false
            },
            showCurrency: {
                type: 'boolean',
                default: true
            },
            priceFormat: {
                type: 'string',
                default: 'after' // before, after
            }
        },
        
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var BlockControls = blockEditor.BlockControls;
            var AlignmentToolbar = blockEditor.AlignmentToolbar;
            
            return [
                el(BlockControls, null,
                    el(AlignmentToolbar, {
                        value: attributes.textAlign,
                        onChange: function(alignment) {
                            setAttributes({ textAlign: alignment });
                        }
                    })
                ),
                el(InspectorControls, null,
                    el(PanelBody, { title: __('Price Settings', 'wp-events') },
                        el(ToggleControl, {
                            label: __('Show Label', 'wp-events'),
                            checked: attributes.showLabel,
                            onChange: function(value) {
                                setAttributes({ showLabel: value });
                            }
                        }),
                        attributes.showLabel && el(TextControl, {
                            label: __('Custom Label', 'wp-events'),
                            value: attributes.customLabel,
                            onChange: function(value) {
                                setAttributes({ customLabel: value });
                            },
                            help: __('Enter custom text for the label', 'wp-events')
                        }),
                        attributes.showLabel && el(ToggleControl, {
                            label: __('Bold Label', 'wp-events'),
                            checked: attributes.labelBold,
                            onChange: function(value) {
                                setAttributes({ labelBold: value });
                            }
                        }),
                        attributes.showLabel && el(ToggleControl, {
                            label: __('Italic Label', 'wp-events'),
                            checked: attributes.labelItalic,
                            onChange: function(value) {
                                setAttributes({ labelItalic: value });
                            }
                        }),
                        el(ToggleControl, {
                            label: __('Show Currency Symbol', 'wp-events'),
                            checked: attributes.showCurrency,
                            onChange: function(value) {
                                setAttributes({ showCurrency: value });
                            }
                        }),
                        attributes.showCurrency && el(SelectControl, {
                            label: __('Currency Position', 'wp-events'),
                            value: attributes.priceFormat,
                            options: [
                                { label: __('After amount (100 DKK)', 'wp-events'), value: 'after' },
                                { label: __('Before amount (DKK 100)', 'wp-events'), value: 'before' }
                            ],
                            onChange: function(value) {
                                setAttributes({ priceFormat: value });
                            }
                        })
                    )
                ),
                el('div', { 
                    className: 'wp-block-wp-events-price-preview',
                    style: { textAlign: attributes.textAlign }
                },
                    el(serverSideRender, {
                        block: 'wp-events/event-price',
                        attributes: attributes
                    })
                )
            ];
        },
        
        save: function() {
            return null; // Server-side rendered
        }
    });

    function SingleEventEdit(props) {
        var attributes = props.attributes;
        var setAttributes = props.setAttributes;
        var searchState = useState('');
        var search = searchState[0];
        var setSearch = searchState[1];
        var resultsState = useState([]);
        var results = resultsState[0];
        var setResults = resultsState[1];
        var loadingState = useState(false);
        var loading = loadingState[0];
        var setLoading = loadingState[1];

        useEffect(function() {
            var query = search.trim();
            if (query.length < 2) {
                setResults([]);
                setLoading(false);
                return undefined;
            }

            var cancelled = false;
            setLoading(true);
            var timer = window.setTimeout(function() {
                apiFetch({
                    path: '/wp-events/v1/event-search?search=' + encodeURIComponent(query)
                }).then(function(items) {
                    if (!cancelled) {
                        setResults(Array.isArray(items) ? items : []);
                        setLoading(false);
                    }
                }).catch(function() {
                    if (!cancelled) {
                        setResults([]);
                        setLoading(false);
                    }
                });
            }, 250);

            return function() {
                cancelled = true;
                window.clearTimeout(timer);
            };
        }, [search]);

        function selectEvent(item) {
            setAttributes({ eventId: item.id });
            setSearch('');
            setResults([]);
        }

        function renderSearch(suffix) {
            var resultList = null;
            if (search.trim().length >= 2) {
                if (loading) {
                    resultList = el('p', { className: 'wp-events-single-event-search__status' }, __('Searching…', 'wp-events'));
                } else if (!results.length) {
                    resultList = el('p', { className: 'wp-events-single-event-search__status' }, __('No events found.', 'wp-events'));
                } else {
                    resultList = el('ul', { className: 'wp-events-single-event-search__results' },
                        results.map(function(item) {
                            return el('li', { key: suffix + '-' + item.id },
                                el('button', {
                                    type: 'button',
                                    className: 'wp-events-single-event-search__result',
                                    onClick: function() {
                                        selectEvent(item);
                                    }
                                }, item.title)
                            );
                        })
                    );
                }
            }

            return [
                el(TextControl, {
                    key: suffix + '-field',
                    label: __('Search event title', 'wp-events'),
                    value: search,
                    placeholder: __('Type at least 2 characters', 'wp-events'),
                    onChange: setSearch
                }),
                resultList
            ];
        }

        return [
            el(InspectorControls, { key: 'inspector' },
                el(PanelBody, { title: __('Event Settings', 'wp-events') },
                    renderSearch('inspector'),
                    attributes.eventId ? el(components.Button, {
                        variant: 'secondary',
                        onClick: function() {
                            setAttributes({ eventId: 0 });
                        }
                    }, __('Clear selected event', 'wp-events')) : null
                )
            ),
            el('div', { key: 'canvas', className: 'wp-events-single-event-editor' },
                el('div', { className: 'wp-events-single-event-search' },
                    renderSearch('canvas')
                ),
                attributes.eventId ? el(serverSideRender, {
                    block: 'wp-events/single-event',
                    attributes: attributes
                }) : el('p', { className: 'wp-events-single-event-search__status' }, __('Search for an event by title.', 'wp-events'))
            )
        ];
    }

    // Single Event Block
    blocks.registerBlockType('wp-events/single-event', {
        title: __('Vis Single Event', 'wp-events'),
        icon: 'calendar-alt',
        category: 'wp-events',
        description: __('Search for one event by title and display it as a compact card', 'wp-events'),

        supports: {
            align: ['left', 'center', 'right', 'wide'],
            anchor: true,
            className: true
        },

        attributes: {
            eventId: {
                type: 'number',
                default: 0
            }
        },

        edit: SingleEventEdit,

        save: function() {
            return null; // Server-side rendered
        }
    });

})(
    window.wp.blocks,
    window.wp.element,
    window.wp.serverSideRender,
    window.wp.blockEditor,
    window.wp.components,
    window.wp.i18n,
    window.wp.apiFetch
);