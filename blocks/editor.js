( function ( blocks, element, blockEditor, ServerSideRender, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	[
		[ 'chairside/plans', __( 'Membership plans', 'chairside' ), 'heart' ],
		[ 'chairside/join', __( 'Membership sign-up', 'chairside' ), 'id-alt' ],
	].forEach( function ( b ) {
		blocks.registerBlockType( b[ 0 ], {
			apiVersion: 3,
			title: b[ 1 ],
			icon: b[ 2 ],
			category: 'widgets',
			edit: function Edit() {
				return el( 'div', blockEditor.useBlockProps(), el( ServerSideRender, { block: b[ 0 ] } ) );
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender, window.wp.i18n );
