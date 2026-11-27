<?php
/**
 * Runs when the plugin is deleted. Tables are kept unless "Delete all tables when the plugin is deleted" is enabled.
 *
 * @package NitidaTables
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Cached table bodies are not user data: always removed.
$nitida_tables_cache = get_option( 'nitida_tables_render_cache', array() );
if ( is_array( $nitida_tables_cache ) ) {
	foreach ( $nitida_tables_cache as $nitida_tables_keys ) {
		foreach ( (array) $nitida_tables_keys as $nitida_tables_key ) { delete_transient( (string) $nitida_tables_key ); }
	}
}
delete_option( 'nitida_tables_render_cache' );
delete_transient( 'nitida_tables_core_wide' );
delete_metadata( 'user', 0, 'nitida_tables_core_notice_dismissed', '', true );
delete_option( 'nitida_tables_migrations' );
delete_option( 'nitida_tables_migrate_scan_v' );
delete_metadata( 'user', 0, 'nitida_tables_migrate_notice_dismissed', '', true );
delete_transient( 'nitida_tables_core_convert' );
delete_option( 'nitida_tables_welcome' );
delete_option( 'nitida_tables_guide_on' );
foreach ( array( 'nitida_tables_guide_hidden', 'nitida_tables_guide_done', 'nitida_tables_guide_phone' ) as $nitida_tables_meta ) {
	delete_metadata( 'user', 0, $nitida_tables_meta, '', true );
}

$nitida_tables_settings = get_option( 'nitida_tables_settings', array() );
if ( ! is_array( $nitida_tables_settings ) || empty( $nitida_tables_settings['delete_on_uninstall'] ) ) {
	return;
}

$nitida_tables_posts = get_posts( array(
	'post_type'      => 'nitida_table',
	'post_status'    => 'any',
	'posts_per_page' => -1,
	'fields'         => 'ids',
) );
foreach ( $nitida_tables_posts as $nitida_tables_post_id ) {
	wp_delete_post( (int) $nitida_tables_post_id, true );
}
delete_option( 'nitida_tables_index' );
delete_option( 'nitida_tables_settings' );
