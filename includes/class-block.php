<?php
/**
 * The nitida-tables/table block (dynamic, server rendered).
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Block registration and render callback.
 */
final class Block {

	public static function register() {
		Renderer::register_assets(); // Defines the "nitida-tables" style and script handles used by block.json.
		register_block_type(
			NITIDA_TABLES_DIR . 'blocks/table',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
		$handle = generate_block_asset_handle( 'nitida-tables/table', 'editorScript' );
		wp_set_script_translations( $handle, 'nitida-tables', NITIDA_TABLES_DIR . 'languages' );
	}

	/**
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	public static function render( $attrs ) {
		$id   = isset( $attrs['id'] ) ? (int) $attrs['id'] : 0;
		$html = Renderer::output( (string) $id, 'block' );
		if ( '' === $html ) { return ''; }
		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}
}
