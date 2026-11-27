<?php
/**
 * Public API. Use these functions from themes and other plugins; the classes behind them may change.
 *
 * @package NitidaTables
 */

defined( 'ABSPATH' ) || exit;

/** @return int[] Table numbers. */
function nitida_tables_ids() {
	return \NitidaTables\Store::ids();
}

/** @return bool */
function nitida_tables_exists( $id ) {
	return \NitidaTables\Store::exists( $id );
}

/**
 * @return array{id:int,post_id:int,name:string,description:string,data:array,visibility:array,options:array,modified:int,author:int}|null
 */
function nitida_tables_get( $id ) {
	return \NitidaTables\Store::get( $id );
}

/**
 * Updates a table. $patch keys: name, description, data, visibility, options.
 * Pass $expected_modified (from nitida_tables_get()) to refuse the save when the table changed in between.
 *
 * @return array{ok:bool,error:string,modified:int}
 */
function nitida_tables_save( $id, array $patch, $expected_modified = null ) {
	return \NitidaTables\Store::save( $id, $patch, $expected_modified );
}

/** @return int New table number, 0 on failure. */
function nitida_tables_create( $name, $data = null, $id = 0, $description = '', $visibility = null, $options = null ) {
	return \NitidaTables\Store::create( $name, $data, $id, $description, $visibility, $options );
}

/** Table HTML for a table number ('' when missing). Loads the front-end assets. */
function nitida_tables_render( $id ) {
	return \NitidaTables\Renderer::output( (string) (int) $id, 'api' );
}
