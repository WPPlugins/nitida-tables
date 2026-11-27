/**
 * "Convert to Nitida Table" button in the toolbar of the WordPress table block (core/table).
 * Plain ES5, no build step.
 */
( function ( wp ) {
	if ( ! wp || ! wp.hooks || ! wp.element || ! wp.blockEditor || ! wp.components || ! wp.data || ! wp.blocks || ! wp.apiFetch ) { return; }

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var BlockControls = wp.blockEditor.BlockControls;
	var ToolbarGroup = wp.components.ToolbarGroup;
	var ToolbarButton = wp.components.ToolbarButton;

	// Caption HTML of the block ('' when there is none). Newer editors keep it as a RichTextData object.
	function captionOf( attributes ) {
		var c = attributes && attributes.caption ? String( attributes.caption ) : '';
		return c.replace( /<[^>]*>/g, '' ).trim() ? c : '';
	}

	function hasCells( attributes ) {
		var n = 0;
		[ 'head', 'body', 'foot' ].forEach( function ( part ) {
			( attributes[ part ] || [] ).forEach( function ( row ) {
				n += ( row.cells || [] ).length;
			} );
		} );
		return n > 0;
	}

	// The post being edited, or 0 where there is none (widget editor, site editor templates).
	function currentPostId() {
		var ed = wp.data.select( 'core/editor' );
		if ( ! ed || 'function' !== typeof ed.getCurrentPostId ) { return 0; }
		var type = 'function' === typeof ed.getCurrentPostType ? ed.getCurrentPostType() : '';
		if ( type && 0 === String( type ).indexOf( 'wp_' ) ) { return 0; }
		return parseInt( ed.getCurrentPostId(), 10 ) || 0;
	}

	function ConvertControl( props ) {
		var state = useState( false );
		var busy = state[ 0 ];
		var setBusy = state[ 1 ];
		var blockEditor = wp.data.useDispatch( 'core/block-editor' );
		var notices = wp.data.useDispatch( 'core/notices' );

		function convert() {
			var block = wp.data.select( 'core/block-editor' ).getBlock( props.clientId );
			if ( ! block || busy ) { return; }
			var body = { html: wp.blocks.getBlockContent( block ) };
			var postId = currentPostId();
			if ( postId ) { body.post_id = postId; }
			setBusy( true );
			wp.apiFetch( { path: '/nitida-tables/v1/convert', method: 'POST', data: body } ).then( function ( res ) {
				// The caption stays on the page as a paragraph under the table (Nitida tables have no caption).
				var blocks = [ wp.blocks.createBlock( 'nitida-tables/table', { id: res.id } ) ];
				var caption = captionOf( block.attributes );
				if ( caption ) {
					blocks.push( wp.blocks.createBlock( 'core/paragraph', { content: caption, align: 'center', fontSize: 'small' } ) );
				}
				blockEditor.replaceBlocks( props.clientId, blocks, 0 ); // Keep the table selected.
				notices.createSuccessNotice( __( 'Converted to a Nitida table.', 'nitida-tables' ), {
					type: 'snackbar',
					actions: [ { label: __( 'Edit table', 'nitida-tables' ), url: res.edit_url } ]
				} );
			} ).catch( function ( err ) {
				setBusy( false );
				notices.createErrorNotice( ( err && err.message ) || __( 'The table could not be converted.', 'nitida-tables' ), { type: 'snackbar' } );
			} );
		}

		return el( BlockControls, { group: 'other' },
			el( ToolbarGroup, null,
				// A text button: the table block already has a table icon ("Edit table") next to it.
				el( ToolbarButton, {
					onClick: convert,
					disabled: busy || ! hasCells( props.attributes ),
					isBusy: busy
				}, __( 'Convert to Nitida Table', 'nitida-tables' ) )
			)
		);
	}

	wp.hooks.addFilter( 'editor.BlockEdit', 'nitida-tables/core-convert', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( 'core/table' !== props.name ) {
				return el( BlockEdit, props );
			}
			// Same tree whether selected or not, so the block is never remounted.
			return el( Fragment, null,
				el( BlockEdit, props ),
				props.isSelected ? el( ConvertControl, { clientId: props.clientId, attributes: props.attributes } ) : null
			);
		};
	}, 'withNitidaConvert' ) );
}( window.wp ) );
