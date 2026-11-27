( function ( wp ) {
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var apiFetch = wp.apiFetch;
	var Placeholder = wp.components.Placeholder;
	var SelectControl = wp.components.SelectControl;
	var Spinner = wp.components.Spinner;
	var Button = wp.components.Button;
	var PanelBody = wp.components.PanelBody;
	var ExternalLink = wp.components.ExternalLink;
	var ToolbarGroup = wp.components.ToolbarGroup;
	var ToolbarButton = wp.components.ToolbarButton;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var BlockControls = wp.blockEditor.BlockControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;

	var NEW_URL = 'admin.php?page=nitida-tables&action=new';
	var IMPORT_URL = 'admin.php?page=nitida-tables&action=import';

	function editUrl( id ) {
		return 'admin.php?page=nitida-tables&action=edit&id=' + id;
	}

	function useTables() {
		var state = useState( null );
		var tables = state[ 0 ];
		var setTables = state[ 1 ];
		useEffect( function () {
			var alive = true;
			apiFetch( { path: '/nitida-tables/v1/tables' } ).then(
				function ( list ) { if ( alive ) { setTables( list ); } },
				function () { if ( alive ) { setTables( [] ); } }
			);
			return function () { alive = false; };
		}, [] );
		return tables;
	}

	function options( tables, withEmpty ) {
		var out = ( tables || [] ).map( function ( t ) {
			return { value: String( t.id ), label: '#' + t.id + ' ' + ( t.name || __( '(untitled)', 'nitida-tables' ) ) };
		} );
		if ( withEmpty ) {
			out.unshift( { value: '0', label: __( 'Select a table', 'nitida-tables' ), disabled: true } );
		}
		return out;
	}

	function Picker( props ) {
		var tables = props.tables;
		if ( null === tables ) {
			return el( Spinner );
		}
		return el( 'div', { className: 'nitida-tables-placeholder__field' },
			tables.length ?
				el( SelectControl, {
					label: __( 'Table', 'nitida-tables' ),
					value: String( props.value || 0 ),
					options: options( tables, true ),
					onChange: function ( v ) { props.onSelect( parseInt( v, 10 ) || 0 ); },
					__nextHasNoMarginBottom: true
				} ) :
				el( 'p', null, __( 'No tables yet. Create or import one to get started.', 'nitida-tables' ) )
		);
	}

	wp.blocks.registerBlockType( 'nitida-tables/table', {
		edit: function ( props ) {
			var id = props.attributes.id || 0;
			var changing = useState( false );
			var tables = useTables();
			var blockProps = useBlockProps();

			function select( v ) {
				props.setAttributes( { id: v } );
				changing[ 1 ]( false );
			}

			if ( ! id || changing[ 0 ] ) {
				return el( 'div', blockProps,
					el( Placeholder, {
						className: 'nitida-tables-placeholder',
						icon: 'editor-table',
						label: __( 'Nitida Table', 'nitida-tables' ),
						instructions: __( 'Choose a table to display.', 'nitida-tables' )
					},
						el( Picker, { tables: tables, value: id, onSelect: select } ),
						el( 'div', { className: 'nitida-tables-placeholder__links' },
							el( 'a', { href: NEW_URL, target: '_blank', rel: 'noopener' }, __( 'Create a table', 'nitida-tables' ) ),
							el( 'a', { href: IMPORT_URL, target: '_blank', rel: 'noopener' }, __( 'Import', 'nitida-tables' ) ),
							id ? el( Button, { variant: 'link', onClick: function () { changing[ 1 ]( false ); } }, __( 'Cancel', 'nitida-tables' ) ) : null
						)
					)
				);
			}

			return el( Fragment, null,
				el( BlockControls, null,
					el( ToolbarGroup, null,
						el( ToolbarButton, {
							icon: 'update',
							label: __( 'Change table', 'nitida-tables' ),
							onClick: function () { changing[ 1 ]( true ); }
						} )
					)
				),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Table', 'nitida-tables' ), initialOpen: true },
						null === tables ? el( Spinner ) : el( SelectControl, {
							label: __( 'Table', 'nitida-tables' ),
							value: String( id ),
							options: options( tables, false ),
							onChange: function ( v ) { props.setAttributes( { id: parseInt( v, 10 ) || 0 } ); },
							__nextHasNoMarginBottom: true
						} ),
						el( 'p', null,
							el( ExternalLink, { href: editUrl( id ) }, __( 'Edit table', 'nitida-tables' ) )
						)
					)
				),
				el( 'div', blockProps,
					el( ServerSideRender, {
						block: 'nitida-tables/table',
						attributes: props.attributes,
						EmptyResponsePlaceholder: function () {
							return el( Placeholder, { icon: 'editor-table', label: __( 'Nitida Table', 'nitida-tables' ) },
								sprintf(
									/* translators: %d: table number */
									__( 'Table %d was not found.', 'nitida-tables' ),
									id
								)
							);
						}
					} )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
