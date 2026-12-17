/* Bible Passage block: plain JavaScript, no build step. The passage is rendered on the server. */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'swbvp/bible-passage', {
		edit: function ( props ) {
			var ref = props.attributes.ref;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Passage', 'stilling-waves-bible-verse-previews' ) },
						el( TextControl, {
							label: __( 'Bible reference', 'stilling-waves-bible-verse-previews' ),
							help: __( 'For example John 3:16-18, Psalm 23 or 1 Cor 13:4-7.', 'stilling-waves-bible-verse-previews' ),
							value: ref,
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
							onChange: function ( v ) {
								props.setAttributes( { ref: v } );
							}
						} )
					)
				),
				el( TextControl, {
					label: __( 'Bible reference', 'stilling-waves-bible-verse-previews' ),
					value: ref,
					__next40pxDefaultSize: true,
					__nextHasNoMarginBottom: true,
					onChange: function ( v ) {
						props.setAttributes( { ref: v } );
					}
				} ),
				el( ServerSideRender, { block: 'swbvp/bible-passage', attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
