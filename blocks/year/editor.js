/**
 * Contributor Résumé: «Your year in WordPress» block in the editor.
 *
 * Vanilla JS, no build step. The block is drawn by the server; the sidebar
 * picks the year and the style, downloads the images and can make one the
 * featured image of the post.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var c = wp.components;
	var SSR = wp.serverSideRender;

	if ( SSR && SSR.default ) {
		SSR = SSR.default;
	}

	var CFG = window.cresumeYearEditor || {};

	function yearOptions() {
		var out = [ { label: __( 'As in the settings', 'contributor-resume' ), value: '' } ];

		( CFG.years || [] ).forEach( function ( y ) {
			out.push( { label: String( y ), value: String( y ) } );
		} );

		return out;
	}

	function styleOptions() {
		return [
			{ label: __( 'As in the settings', 'contributor-resume' ), value: '' },
			{ label: __( 'Passport', 'contributor-resume' ), value: 'passport' },
			{ label: __( 'Impact', 'contributor-resume' ), value: 'impact' },
			{ label: __( 'Like your résumé', 'contributor-resume' ), value: 'resume' }
		];
	}

	function imageUrl( kind, year ) {
		if ( ! CFG.imageUrl ) {
			return '';
		}

		var url = new window.URL( CFG.imageUrl, window.location.href );
		url.searchParams.set( 'kind', kind );
		url.searchParams.set( 'year', year || '' );

		return url.toString();
	}

	function currentPostId() {
		var editor = wp.data && wp.data.select( 'core/editor' );

		return editor && editor.getCurrentPostId ? editor.getCurrentPostId() : 0;
	}

	function Edit( props ) {
		var attrs = props.attributes;
		var set = props.setAttributes;
		var status = useState( { busy: false, text: '', error: false } );
		var state = status[ 0 ];
		var setState = status[ 1 ];
		var postId = currentPostId();
		var postType = wp.data && wp.data.select( 'core/editor' ) && wp.data.select( 'core/editor' ).getCurrentPostType ? wp.data.select( 'core/editor' ).getCurrentPostType() : '';

		function makeFeatured( kind ) {
			var body = new window.FormData();

			body.append( 'action', 'cresume_year_featured' );
			body.append( 'nonce', CFG.nonce || '' );
			body.append( 'post_id', String( postId ) );
			body.append( 'kind', kind );
			body.append( 'year', attrs.year || '' );

			setState( { busy: true, text: __( 'Drawing the image…', 'contributor-resume' ), error: false } );

			window.fetch( CFG.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( res && res.success && res.data && res.data.id ) {
						wp.data.dispatch( 'core/editor' ).editPost( { featured_media: parseInt( res.data.id, 10 ) } );
						setState( { busy: false, text: __( 'Featured image set. Save the post to keep it.', 'contributor-resume' ), error: false } );
					} else {
						setState( {
							busy: false,
							text: ( res && res.data && res.data.message ) || __( 'Something went wrong. Try again.', 'contributor-resume' ),
							error: true
						} );
					}
				} )
				.catch( function () {
					setState( { busy: false, text: __( 'Something went wrong. Try again.', 'contributor-resume' ), error: true } );
				} );
		}

		var settings = el( c.PanelBody, { title: __( 'Year in review', 'contributor-resume' ), initialOpen: true },
			el( c.SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Year', 'contributor-resume' ),
				value: attrs.year || '',
				options: yearOptions(),
				help: __( 'A closed year shows the photo kept on 1 January; the current year shows its data until today.', 'contributor-resume' ),
				onChange: function ( v ) {
					set( { year: v } );
				}
			} ),
			el( c.SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Style', 'contributor-resume' ),
				value: attrs.style || '',
				options: styleOptions(),
				onChange: function ( v ) {
					set( { style: v } );
				}
			} ),
			CFG.settingsUrl ? el( 'p', {},
				el( c.ExternalLink, { href: CFG.settingsUrl }, __( 'What shows and where it is published', 'contributor-resume' ) )
			) : null
		);

		var images;

		if ( ! CFG.gd ) {
			images = el( c.PanelBody, { title: __( 'Images to share', 'contributor-resume' ), initialOpen: false },
				el( 'p', {}, __( 'This site cannot draw the images: it needs the GD extension of PHP with FreeType support.', 'contributor-resume' ) )
			);
		} else if ( CFG.imageUrl ) {
			images = el( c.PanelBody, { title: __( 'Images to share', 'contributor-resume' ), initialOpen: true },
				el( 'p', {}, __( 'They show the same as the block. You choose what in the Year in review settings.', 'contributor-resume' ) ),
				el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: '8px' } },
					el( c.Button, { variant: 'secondary', href: imageUrl( 'passport', attrs.year ), target: '_blank', rel: 'noopener noreferrer' }, __( 'Passport, horizontal', 'contributor-resume' ) ),
					el( c.Button, { variant: 'secondary', href: imageUrl( 'impact', attrs.year ), target: '_blank', rel: 'noopener noreferrer' }, __( 'Impact, horizontal', 'contributor-resume' ) ),
					el( c.Button, { variant: 'secondary', href: imageUrl( 'story', attrs.year ), target: '_blank', rel: 'noopener noreferrer' }, __( 'Impact, vertical', 'contributor-resume' ) )
				),
				postId && 'wp_template' !== postType && 'wp_template_part' !== postType ? el( 'div', { style: { marginTop: '16px' } },
					el( 'p', {}, __( 'Use as featured image', 'contributor-resume' ) ),
					el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: '8px' } },
						el( c.Button, { variant: 'primary', isBusy: state.busy, disabled: state.busy, onClick: function () {
							makeFeatured( 'passport' );
						} }, __( 'Open passport', 'contributor-resume' ) ),
						el( c.Button, { variant: 'secondary', isBusy: state.busy, disabled: state.busy, onClick: function () {
							makeFeatured( 'impact' );
						} }, __( 'Impact', 'contributor-resume' ) )
					)
				) : null,
				state.text ? el( 'p', { role: 'status', style: { color: state.error ? '#b32d2e' : undefined } }, state.text ) : null
			);
		}

		return el( wp.element.Fragment, {},
			el( InspectorControls, {}, settings, images || null ),
			el( 'div', useBlockProps(),
				el( SSR, {
					block: 'contributor-resume/year',
					attributes: attrs,
					httpMethod: 'POST'
				} )
			)
		);
	}

	wp.blocks.registerBlockType( 'contributor-resume/year', {
		edit: Edit,
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
