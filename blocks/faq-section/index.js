/**
 * The FAQ Section block, in the editor. Pick a section; the page draws it
 * with the design set in HelpCenter.io. Plain script, no build step.
 */
( function ( blocks, element, blockEditor, components, apiFetch, i18n, url ) {
	'use strict';

	var el = element.createElement;
	var Fragment = element.Fragment;
	var useState = element.useState;
	var useEffect = element.useEffect;
	var __ = i18n.__;
	var _n = i18n._n;
	var sprintf = i18n.sprintf;

	var Button = components.Button;
	var ExternalLink = components.ExternalLink;
	var Notice = components.Notice;
	var PanelBody = components.PanelBody;
	var Placeholder = components.Placeholder;
	var SelectControl = components.SelectControl;
	var Spinner = components.Spinner;
	var TextControl = components.TextControl;
	var ToolbarButton = components.ToolbarButton;
	var ToolbarGroup = components.ToolbarGroup;

	var context = window.helpcenterIoEditor || {};
	var EMPTY = { sectionKey: '', sectionId: 0, sectionType: '', sectionTitle: '' };

	var icon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', 'aria-hidden': true, focusable: false },
		el( 'path', { d: 'M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm0 1.5a.5.5 0 0 0-.5.5v12a.5.5 0 0 0 .5.5h14a.5.5 0 0 0 .5-.5V6a.5.5 0 0 0-.5-.5H5Zm2 2.5h7v1.5H7V8Zm0 3.5h10V13H7v-1.5Zm0 3.5h6v1.5H7V15Zm9.47-7.03L17.5 9l1.03-1.03 1.06 1.06L17.5 11.1l-2.09-2.07 1.06-1.06Z' } )
	);

	/*
	 * The connected help center's sections, shared by every block on the page.
	 */
	var sectionsRequest = null;

	function loadSections( fresh ) {
		if ( ! sectionsRequest || fresh ) {
			sectionsRequest = apiFetch( {
				path: url.addQueryArgs( '/helpcenter-io/v1/faq-sections', fresh ? { fresh: true } : {} ),
			} ).catch( function ( error ) {
				sectionsRequest = null;
				throw error;
			} );
		}

		return sectionsRequest;
	}

	function useSections() {
		var state = useState( { status: context.connected ? 'loading' : 'off', sections: [], host: context.host, error: '' } );

		function reload( fresh ) {
			if ( ! context.connected ) {
				return;
			}

			state[ 1 ]( function ( previous ) {
				return Object.assign( {}, previous, { status: 'loading' } );
			} );

			loadSections( fresh ).then(
				function ( response ) {
					state[ 1 ]( { status: 'ready', sections: response.sections || [], host: response.host, error: '' } );
				},
				function ( error ) {
					state[ 1 ]( { status: 'error', sections: [], host: context.host, error: error.message || '' } );
				}
			);
		}

		function replace( response ) {
			sectionsRequest = Promise.resolve( response );
			state[ 1 ]( { status: 'ready', sections: response.sections || [], host: response.host, error: '' } );
		}

		useEffect( function () {
			reload( false );
		}, [] );

		return { state: state[ 0 ], reload: reload, replace: replace };
	}

	function usePreview( key ) {
		var state = useState( { status: 'idle', data: null, error: '' } );

		useEffect(
			function () {
				if ( ! key ) {
					state[ 1 ]( { status: 'idle', data: null, error: '' } );
					return;
				}

				var current = true;
				state[ 1 ]( { status: 'loading', data: null, error: '' } );

				apiFetch( { path: '/helpcenter-io/v1/faq-sections/' + encodeURIComponent( key ) + '/preview' } ).then(
					function ( data ) {
						if ( current ) {
							state[ 1 ]( { status: 'ready', data: data, error: '' } );
						}
					},
					function ( error ) {
						if ( current ) {
							state[ 1 ]( { status: 'error', data: null, error: error.message || '' } );
						}
					}
				);

				return function () {
					current = false;
				};
			},
			[ key ]
		);

		return state[ 0 ];
	}

	function sectionSize( section ) {
		if ( 'full' === section.type ) {
			return __( 'Every published FAQ', 'helpcenter-io' );
		}

		return sprintf(
			/* translators: %d: number of questions in the section. */
			_n( '%d question', '%d questions', section.article_count, 'helpcenter-io' ),
			section.article_count
		);
	}

	function sectionTitle( section ) {
		return section.title || __( 'Untitled section', 'helpcenter-io' );
	}

	function attributesFor( section ) {
		return {
			sectionKey: section.key,
			sectionId: section.id,
			sectionType: section.type,
			sectionTitle: section.title,
		};
	}

	/**
	 * A section's key, from the key itself or from its whole install code.
	 */
	function keyFrom( value ) {
		var match = /data-id=["']?([A-Za-z0-9]+)/.exec( value );
		var key = match ? match[ 1 ] : value;

		return key.replace( /[^A-Za-z0-9]/g, '' ).slice( 0, 32 );
	}

	function typeFrom( value ) {
		var match = /data-type=["']?(custom|full)/.exec( value );

		return match ? match[ 1 ] : '';
	}

	/*
	 * Before a section is chosen.
	 */

	function NotConnected() {
		return el(
			Placeholder,
			{
				icon: icon,
				label: __( 'FAQ Section', 'helpcenter-io' ),
				instructions: __( 'Connect HelpCenter.io to show your FAQ sections on this site.', 'helpcenter-io' ),
			},
			context.canManage
				? el( Button, { variant: 'primary', href: context.settingsUrl }, __( 'Connect HelpCenter.io', 'helpcenter-io' ) )
				: el( 'p', { className: 'hcio-faq-block__hint' }, __( 'Ask an administrator of this site to connect HelpCenter.io.', 'helpcenter-io' ) )
		);
	}

	function Picker( props ) {
		var sections = props.sections;
		var status = sections.state.status;
		var list = sections.state.sections;
		var body;

		if ( 'loading' === status ) {
			body = el( 'div', { className: 'hcio-faq-block__loading' }, el( Spinner ), __( 'Loading your FAQ sections…', 'helpcenter-io' ) );
		} else if ( 'error' === status ) {
			body = el(
				Notice,
				{
					status: 'error',
					isDismissible: false,
					actions: [ { label: __( 'Try again', 'helpcenter-io' ), onClick: function () { sections.reload( true ); } } ],
				},
				sections.state.error || __( 'HelpCenter.io could not list your FAQ sections.', 'helpcenter-io' )
			);
		} else if ( 0 === list.length ) {
			body = el(
				'div',
				{ className: 'hcio-faq-block__empty' },
				el( 'p', null, __( 'Your help center has no FAQ sections yet. Create one in HelpCenter.io, then refresh this list.', 'helpcenter-io' ) ),
				el(
					'div',
					{ className: 'hcio-faq-block__row' },
					el( Button, { variant: 'primary', href: context.faqsUrl, target: '_blank', rel: 'noopener noreferrer' }, __( 'Create a FAQ section', 'helpcenter-io' ) ),
					el( Button, { variant: 'secondary', onClick: function () { sections.reload( true ); } }, __( 'Refresh', 'helpcenter-io' ) )
				)
			);
		} else {
			body = el(
				Fragment,
				null,
				el(
					'ul',
					{ className: 'hcio-faq-block__choices', role: 'list' },
					list.map( function ( section ) {
						return el(
							'li',
							{ key: section.id },
							el(
								'button',
								{
									type: 'button',
									className: 'hcio-faq-block__choice',
									onClick: function () {
										props.onChoose( attributesFor( section ) );
									},
								},
								el( 'span', { className: 'hcio-faq-block__choice-title' }, sectionTitle( section ) ),
								el(
									'span',
									{ className: 'hcio-faq-block__choice-meta' },
									sectionSize( section ),
									section.allowed_here
										? null
										: el(
											'span',
											{ className: 'hcio-faq-block__tag' },
											/* translators: %s: this website's host name. */
											sprintf( __( 'Not on %s yet', 'helpcenter-io' ), sections.state.host )
										)
								)
							)
						);
					} )
				),
				el(
					'div',
					{ className: 'hcio-faq-block__row hcio-faq-block__row--footer' },
					el( Button, { variant: 'link', onClick: function () { sections.reload( true ); } }, __( 'Refresh list', 'helpcenter-io' ) ),
					el( ExternalLink, { href: context.faqsUrl }, __( 'Create a FAQ section', 'helpcenter-io' ) )
				)
			);
		}

		return el(
			Placeholder,
			{
				icon: icon,
				label: __( 'FAQ Section', 'helpcenter-io' ),
				instructions: __( 'Choose a section to show here. Its questions stay in sync with your help center.', 'helpcenter-io' ),
				className: 'hcio-faq-block__placeholder',
			},
			body
		);
	}

	function KeyEntry( props ) {
		var value = useState( '' );

		function submit( event ) {
			event.preventDefault();
			var key = keyFrom( value[ 0 ] );
			if ( key ) {
				props.onChoose( { sectionKey: key, sectionId: 0, sectionType: typeFrom( value[ 0 ] ), sectionTitle: '' } );
			}
		}

		return el(
			Placeholder,
			{
				icon: icon,
				label: __( 'FAQ Section', 'helpcenter-io' ),
				instructions: __( 'Paste the section’s key, or its whole install code, from Embeddables → FAQ sections in HelpCenter.io.', 'helpcenter-io' ),
				className: 'hcio-faq-block__placeholder',
			},
			el(
				'form',
				{ className: 'hcio-faq-block__key', onSubmit: submit },
				el( TextControl, {
					label: __( 'Section key or install code', 'helpcenter-io' ),
					hideLabelFromVision: true,
					placeholder: __( 'Section key or install code', 'helpcenter-io' ),
					value: value[ 0 ],
					onChange: value[ 1 ],
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el( Button, { variant: 'primary', type: 'submit', disabled: ! keyFrom( value[ 0 ] ), __next40pxDefaultSize: true }, __( 'Show section', 'helpcenter-io' ) )
			),
			context.canManage
				? el(
					'p',
					{ className: 'hcio-faq-block__hint' },
					__( 'Connect with an API key to pick sections from a list instead.', 'helpcenter-io' ),
					' ',
					el( 'a', { href: context.settingsUrl }, __( 'Open HelpCenter.io settings', 'helpcenter-io' ) )
				)
				: null
		);
	}

	/*
	 * After.
	 */

	function NotAllowedHere( props ) {
		var busy = useState( false );
		var failure = useState( '' );

		function allow() {
			busy[ 1 ]( true );
			failure[ 1 ]( '' );

			apiFetch( { path: '/helpcenter-io/v1/faq-sections/' + props.section.id + '/allow', method: 'POST' } ).then(
				function ( response ) {
					busy[ 1 ]( false );
					props.sections.replace( response );
				},
				function ( error ) {
					busy[ 1 ]( false );
					failure[ 1 ]( error.message || __( 'HelpCenter.io did not save the change.', 'helpcenter-io' ) );
				}
			);
		}

		var host = props.sections.state.host;

		return el(
			Notice,
			{ status: 'warning', isDismissible: false, className: 'hcio-faq-block__notice' },
			el(
				'p',
				null,
				el(
					'strong',
					null,
					/* translators: %s: this website's host name. */
					sprintf( __( 'This section does not show on %s yet.', 'helpcenter-io' ), host )
				),
				' ',
				__( 'HelpCenter.io draws a section only on the websites listed under its Display on URLs.', 'helpcenter-io' )
			),
			failure[ 0 ] ? el( 'p', { className: 'hcio-faq-block__failure' }, failure[ 0 ] ) : null,
			context.canManage
				? el(
					Button,
					{ variant: 'primary', onClick: allow, isBusy: busy[ 0 ], disabled: busy[ 0 ], __next40pxDefaultSize: true },
					/* translators: %s: this website's host name. */
					sprintf( __( 'Show it on %s', 'helpcenter-io' ), host )
				)
				: el( 'p', null, __( 'Ask an administrator to allow it in HelpCenter.io settings.', 'helpcenter-io' ) )
		);
	}

	function Preview( props ) {
		var preview = props.preview;
		var attributes = props.attributes;

		if ( 'loading' === preview.status || 'idle' === preview.status ) {
			return el( 'div', { className: 'hcio-faq-block__card hcio-faq-block__loading' }, el( Spinner ), __( 'Loading the section…', 'helpcenter-io' ) );
		}

		if ( 'error' === preview.status ) {
			return el(
				Notice,
				{
					status: 'error',
					isDismissible: false,
					actions: [ { label: __( 'Choose another section', 'helpcenter-io' ), onClick: props.onReset } ],
				},
				preview.error || __( 'HelpCenter.io could not show this FAQ section.', 'helpcenter-io' )
			);
		}

		var data = preview.data;
		var more = data.count - data.questions.length;

		return el(
			'div',
			{ className: 'hcio-faq-block__card' },
			el(
				'div',
				{ className: 'hcio-faq-block__head' },
				el( 'span', { className: 'hcio-faq-block__icon' }, icon ),
				el(
					'div',
					null,
					el( 'strong', { className: 'hcio-faq-block__title' }, data.title || attributes.sectionTitle || __( 'FAQ section', 'helpcenter-io' ) ),
					el(
						'span',
						{ className: 'hcio-faq-block__meta' },
						sprintf(
							/* translators: %d: number of questions. */
							_n( '%d question', '%d questions', data.count, 'helpcenter-io' ),
							data.count
						)
					)
				)
			),
			0 === data.count
				? el( 'p', { className: 'hcio-faq-block__hint' }, __( 'This section has no published questions yet. It shows on the page once it has some.', 'helpcenter-io' ) )
				: el(
					'ul',
					{ className: 'hcio-faq-block__questions', role: 'list' },
					data.questions.map( function ( question, index ) {
						return el( 'li', { key: index }, question );
					} ),
					more > 0
						? el(
							'li',
							{ className: 'hcio-faq-block__more' },
							/* translators: %d: number of further questions. */
							sprintf( _n( 'and %d more', 'and %d more', more, 'helpcenter-io' ), more )
						)
						: null
				),
			el( 'p', { className: 'hcio-faq-block__note' }, __( 'Visitors see this section with the design and answers set in HelpCenter.io.', 'helpcenter-io' ) )
		);
	}

	function Inspector( props ) {
		var attributes = props.attributes;
		var list = props.sections.state.sections;
		var shortcode = '[helpcenter_faq id="' + attributes.sectionKey + '"]';

		var chooser =
			context.connected && list.length > 0
				? el( SelectControl, {
					label: __( 'Section', 'helpcenter-io' ),
					value: attributes.sectionKey,
					options: list.map( function ( section ) {
						return { value: section.key, label: sectionTitle( section ) };
					} ),
					onChange: function ( key ) {
						var section = list.find( function ( candidate ) {
							return candidate.key === key;
						} );
						if ( section ) {
							props.onChoose( attributesFor( section ) );
						}
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
				: el( TextControl, {
					label: __( 'Section key', 'helpcenter-io' ),
					value: attributes.sectionKey,
					onChange: function ( value ) {
						props.onChoose( { sectionKey: keyFrom( value ), sectionId: 0, sectionType: typeFrom( value ), sectionTitle: '' } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} );

		return el(
			blockEditor.InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'FAQ section', 'helpcenter-io' ) },
				el( 'div', { className: 'hcio-faq-block__panel' },
					chooser,
					el( TextControl, {
						label: __( 'Shortcode', 'helpcenter-io' ),
						help: __( 'The same section, for the classic editor, widgets and page builders.', 'helpcenter-io' ),
						value: shortcode,
						readOnly: true,
						onChange: function () {},
						onFocus: function ( event ) {
							event.target.select();
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( ExternalLink, { href: context.faqsUrl }, __( 'Edit questions and design in HelpCenter.io', 'helpcenter-io' ) )
				)
			)
		);
	}

	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = blockEditor.useBlockProps( { className: 'hcio-faq-block' } );
		var sections = useSections();
		var preview = usePreview( attributes.sectionKey );

		function reset() {
			setAttributes( EMPTY );
		}

		if ( ! context.hasWidgetId ) {
			return el( 'div', blockProps, el( NotConnected ) );
		}

		if ( ! attributes.sectionKey ) {
			return el(
				'div',
				blockProps,
				context.connected ? el( Picker, { sections: sections, onChoose: setAttributes } ) : el( KeyEntry, { onChoose: setAttributes } )
			);
		}

		var known = sections.state.sections.find( function ( section ) {
			return section.key === attributes.sectionKey;
		} );

		return el(
			Fragment,
			null,
			el(
				blockEditor.BlockControls,
				null,
				el( ToolbarGroup, null, el( ToolbarButton, { onClick: reset }, __( 'Change section', 'helpcenter-io' ) ) )
			),
			el( Inspector, { attributes: attributes, sections: sections, onChoose: setAttributes } ),
			el(
				'div',
				blockProps,
				known && ! known.allowed_here ? el( NotAllowedHere, { section: known, sections: sections } ) : null,
				el( Preview, { preview: preview, attributes: attributes, onReset: reset } )
			)
		);
	}

	blocks.registerBlockType( 'helpcenter-io/faq-section', {
		icon: icon,
		edit: Edit,
		save: function () {
			return null;
		},
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.apiFetch, window.wp.i18n, window.wp.url ) );
