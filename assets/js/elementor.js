/* Starts Nitida Tables inside the Elementor editor preview, where widgets are re-rendered on the fly. */
( function () {
	function hook() {
		if ( ! window.elementorFrontend || ! window.elementorFrontend.hooks ) { return; }
		window.elementorFrontend.hooks.addAction( 'frontend/element_ready/nitida_table.default', function ( scope ) {
			var root = scope && scope[ 0 ] ? scope[ 0 ] : scope;
			if ( window.nitidaTablesInit && root ) { window.nitidaTablesInit( root ); }
		} );
	}
	if ( window.elementorFrontend && window.elementorFrontend.hooks ) { hook(); }
	else { window.addEventListener( 'elementor/frontend/init', hook ); }
}() );
