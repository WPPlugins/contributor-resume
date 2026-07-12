/**
 * Contributor Résumé — block editor UI.
 *
 * Vanilla JS, no build step. InspectorControls are composed with a tiny
 * control factory over wp.element.createElement.
 */
( function ( wp ) {
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelColorSettings = wp.blockEditor.PanelColorSettings;
	var components = wp.components;
	var SSR = wp.serverSideRender;
	if ( SSR && SSR.default ) {
		SSR = SSR.default;
	}

	// Section list comes from PHP (single source of truth) via wp_localize_script.
	var SECTIONS = ( window.cresumeEditor && window.cresumeEditor.sections ) || [
		{ key: 'hero', label: 'Profile hero' }
	];

	/* ---- Control factory ---------------------------------------------- */

	function panel( title, opened, children ) {
		return el( components.PanelBody, { title: title, initialOpen: opened }, children );
	}

	function toggle( label, checked, onChange, help ) {
		return el( components.ToggleControl, {
			__nextHasNoMarginBottom: true,
			label: label,
			help: help || undefined,
			checked: !! checked,
			onChange: onChange
		} );
	}

	function text( label, value, onChange, help ) {
		return el( components.TextControl, {
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
			label: label,
			help: help || undefined,
			value: value || '',
			onChange: onChange
		} );
	}

	function select( label, value, options, onChange ) {
		return el( components.SelectControl, {
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
			label: label,
			value: value,
			options: options,
			onChange: onChange
		} );
	}

	function range( label, value, min, max, onChange, help ) {
		return el( components.RangeControl, {
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
			label: label,
			help: help || undefined,
			value: value,
			min: min,
			max: max,
			allowReset: true,
			onChange: onChange
		} );
	}

	/* ---- Debounced attribute setter (600 ms) for text inputs ---------- */

	function useDebouncedAttribute( props, attribute ) {
		var state = wp.element.useState( props.attributes[ attribute ] || '' );
		var local = state[ 0 ];
		var setLocal = state[ 1 ];

		wp.element.useEffect( function () {
			var timer = setTimeout( function () {
				if ( local !== props.attributes[ attribute ] ) {
					var update = {};
					update[ attribute ] = local;
					props.setAttributes( update );
				}
			}, 600 );

			return function () {
				clearTimeout( timer );
			};
		}, [ local ] );

		return [ local, setLocal ];
	}

	/* ---- Edit component ------------------------------------------------ */

	function Edit( props ) {
		var attrs = props.attributes;
		var setAttributes = props.setAttributes;

		var usernameState = useDebouncedAttribute( props, 'username' );
		var githubState = useDebouncedAttribute( props, 'github' );

		function sectionEnabled( key ) {
			// Empty object = every section inherits "enabled" from global settings.
			if ( ! attrs.sections || ! Object.keys( attrs.sections ).length ) {
				return true;
			}
			return attrs.sections[ key ] !== false;
		}

		function setSection( key, enabled ) {
			var next = {};
			SECTIONS.forEach( function ( section ) {
				next[ section.key ] = sectionEnabled( section.key );
			} );
			next[ key ] = enabled;
			setAttributes( { sections: next } );
		}

		var inspector = el( InspectorControls, {},
			panel( __( 'Profile', 'contributor-resume' ), true, [
				text(
					__( 'WordPress.org username', 'contributor-resume' ),
					usernameState[ 0 ],
					usernameState[ 1 ],
					__( 'Leave empty to use the username from Settings → Contributor Résumé.', 'contributor-resume' )
				),
				text(
					__( 'GitHub username', 'contributor-resume' ),
					githubState[ 0 ],
					githubState[ 1 ]
				)
			] ),
			panel( __( 'Sections', 'contributor-resume' ), true,
				SECTIONS.map( function ( section ) {
					return toggle( section.label, sectionEnabled( section.key ), function ( value ) {
						setSection( section.key, value );
					} );
				} )
			),
			panel( __( 'Appearance', 'contributor-resume' ), false, [
				select( __( 'Skin', 'contributor-resume' ), attrs.skin, [
					{ value: '', label: __( 'Default (from settings)', 'contributor-resume' ) },
					{ value: 'modern', label: __( 'Modern', 'contributor-resume' ) },
					{ value: 'classic', label: __( 'Classic', 'contributor-resume' ) },
					{ value: 'mono', label: __( 'Mono', 'contributor-resume' ) }
				], function ( value ) {
					setAttributes( { skin: value } );
				} ),
				select( __( 'Shadow', 'contributor-resume' ), attrs.shadow, [
					{ value: '', label: __( 'Default (from settings)', 'contributor-resume' ) },
					{ value: 'none', label: __( 'None', 'contributor-resume' ) },
					{ value: 'subtle', label: __( 'Subtle', 'contributor-resume' ) },
					{ value: 'medium', label: __( 'Medium', 'contributor-resume' ) },
					{ value: 'strong', label: __( 'Strong', 'contributor-resume' ) }
				], function ( value ) {
					setAttributes( { shadow: value } );
				} ),
				range(
					__( 'Grid columns', 'contributor-resume' ),
					attrs.columns || undefined,
					2,
					4,
					function ( value ) {
						setAttributes( { columns: value || 0 } );
					},
					__( 'Empty = default from settings.', 'contributor-resume' )
				),
				range(
					__( 'Corner radius (px)', 'contributor-resume' ),
					'' === attrs.radius ? undefined : parseInt( attrs.radius, 10 ),
					0,
					24,
					function ( value ) {
						setAttributes( { radius: ( value === undefined || value === null ) ? '' : String( value ) } );
					}
				),
				select( __( 'Compact layout', 'contributor-resume' ), attrs.compact, [
					{ value: '', label: __( 'Default (from settings)', 'contributor-resume' ) },
					{ value: 'yes', label: __( 'Compact', 'contributor-resume' ) },
					{ value: 'no', label: __( 'Comfortable', 'contributor-resume' ) }
				], function ( value ) {
					setAttributes( { compact: value } );
				} )
			] ),
			el( PanelColorSettings, {
				title: __( 'Accent color', 'contributor-resume' ),
				initialOpen: false,
				colorSettings: [ {
					value: attrs.accent || undefined,
					label: __( 'Accent', 'contributor-resume' ),
					onChange: function ( value ) {
						setAttributes( { accent: value || '' } );
					}
				} ]
			} )
		);

		return el( wp.element.Fragment, {},
			inspector,
			el( 'div', useBlockProps(),
				el( SSR, {
					block: 'contributor-resume/resume',
					attributes: attrs,
					httpMethod: 'POST'
				} )
			)
		);
	}

	/* ---- Registration --------------------------------------------------- */

	// One block, fully configurable from its own sidebar (no preset variations:
	// the section toggles cover every "showcase" a variation used to preset).
	wp.blocks.registerBlockType( 'contributor-resume/resume', {
		edit: Edit,
		save: function () {
			return null;
		}
	} );
} )( window.wp );
