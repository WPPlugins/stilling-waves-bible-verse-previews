/* Today's Bible Readings block: plain JavaScript, no build step. Rendered on the server. */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'swbvp/daily-readings', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Readings', 'stilling-waves-bible-verse-previews' ) },
						el( SelectControl, {
							label: __( 'Office', 'stilling-waves-bible-verse-previews' ),
							value: a.office,
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
							options: [
								{ label: __( 'Morning and Evening Prayer', 'stilling-waves-bible-verse-previews' ), value: 'both' },
								{ label: __( 'Morning Prayer', 'stilling-waves-bible-verse-previews' ), value: 'morning' },
								{ label: __( 'Evening Prayer', 'stilling-waves-bible-verse-previews' ), value: 'evening' }
							],
							onChange: function ( v ) {
								props.setAttributes( { office: v } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Heading level of the day name', 'stilling-waves-bible-verse-previews' ),
							help: __( 'Choose the level that fits the page: usually one below the page title.', 'stilling-waves-bible-verse-previews' ),
							value: String( a.headingLevel ),
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
							options: [
								{ label: 'H2', value: '2' },
								{ label: 'H3', value: '3' },
								{ label: 'H4', value: '4' }
							],
							onChange: function ( v ) {
								props.setAttributes( { headingLevel: parseInt( v, 10 ) } );
							}
						} ),
						el( ToggleControl, {
							label: __( 'Include the full text (folded)', 'stilling-waves-bible-verse-previews' ),
							checked: a.show === 'text',
							__nextHasNoMarginBottom: true,
							onChange: function ( v ) {
								props.setAttributes( { show: v ? 'text' : 'refs' } );
							}
						} )
					)
				),
				el( ServerSideRender, { block: 'swbvp/daily-readings', attributes: a } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
