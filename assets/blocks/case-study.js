( function ( blocks, element, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var ServerSideRender = window.wp.serverSideRender;

	blocks.registerBlockType( 'masar/case-study', {
		title: __( 'Masar case study', 'masar-client-portal' ),
		icon: 'awards',
		category: 'widgets',
		attributes: {
			id: { type: 'number', default: 0 }
		},
		edit: function ( props ) {
			var inspector = el(
				components.InspectorControls,
				{},
				el(
					components.PanelBody,
					{ title: __( 'Case study', 'masar-client-portal' ) },
					el( components.TextControl, {
						label: __( 'Case study post ID', 'masar-client-portal' ),
						type: 'number',
						value: props.attributes.id || 0,
						onChange: function ( value ) {
							props.setAttributes( { id: parseInt( value, 10 ) || 0 } );
						},
						help: __( 'Leave 0 to use the current page.', 'masar-client-portal' )
					} )
				)
			);

			if ( ! ServerSideRender ) {
				return el( 'div', { className: 'masar-case-placeholder' }, inspector, __( 'Case study preview is not available here.', 'masar-client-portal' ) );
			}

			return el(
				'div',
				{},
				inspector,
				el( ServerSideRender, {
					block: 'masar/case-study',
					attributes: props.attributes
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.components, window.wp.i18n ) );
