<?php
/**
 * Asset metadata for the editor script (no build step).
 *
 * @package NitidaTables
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-api-fetch', 'wp-i18n', 'wp-url' ),
	'version'      => defined( 'NITIDA_TABLES_VERSION' ) ? NITIDA_TABLES_VERSION : '1.0.0',
);
