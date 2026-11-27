<?php
/**
 * Data layer.
 *
 * Tables are stored as "nitida_table" posts:
 *   post_title = name, post_excerpt = description, post_content = JSON 2D array of strings (row 0 is the header row),
 *   meta _nitida_tables_visibility = {"rows":[1,0,...],"columns":[1,...]}, meta _nitida_tables_options = table options.
 * Table numbers are independent of post IDs and live in the option "nitida_tables_index" ({"last_id":18,"map":{"6":3301}}),
 * so shortcodes like [nitida_table id=6] keep working after imports and migrations.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Table storage. All methods are static; the procedural wrappers in functions.php are the public API.
 */
final class Store {

	const POST_TYPE = 'nitida_table';
	const INDEX     = 'nitida_tables_index';
	const COL_TYPES = array( 'auto', 'text', 'number', 'date', 'link', 'key', 'image', 'button' );
	const COL_SHOW  = array( 'all', 'wide', 'phone' );

	/* ---------------------------------------------------------------------
	 * Pure helpers (unit tested)
	 * ------------------------------------------------------------------ */

	/** Rectangular, at least 1x1, string cells only. Short rows are padded. */
	public static function normalize_data( $data ) {
		if ( ! is_array( $data ) ) { return array( array( '' ) ); }
		$rows = array();
		$w    = 1;
		foreach ( array_values( $data ) as $row ) {
			$row    = is_array( $row ) ? array_values( $row ) : array( $row );
			$row    = array_map( function ( $c ) { return ( is_scalar( $c ) || null === $c ) ? (string) $c : ''; }, $row );
			$w      = max( $w, count( $row ) );
			$rows[] = $row;
		}
		if ( ! $rows ) { return array( array( '' ) ); }
		foreach ( $rows as &$r ) {
			while ( count( $r ) < $w ) { $r[] = ''; }
		}
		unset( $r );
		return $rows;
	}

	/** Visibility arrays sized to the table; missing entries are visible (1). */
	public static function normalize_visibility( $vis, $rows, $cols ) {
		$vis = is_array( $vis ) ? $vis : array();
		$out = array( 'rows' => array(), 'columns' => array() );
		foreach ( array( 'rows' => $rows, 'columns' => $cols ) as $k => $n ) {
			$src = ( isset( $vis[ $k ] ) && is_array( $vis[ $k ] ) ) ? array_values( $vis[ $k ] ) : array();
			for ( $i = 0; $i < $n; $i++ ) { $out[ $k ][] = ( isset( $src[ $i ] ) && 0 === (int) $src[ $i ] ) ? 0 : 1; }
		}
		return $out;
	}

	/** Defaults for a new table (search and sorting follow the global settings). */
	public static function default_options() {
		return array(
			'table_head'        => 1,
			'highlight'         => 0,   // Badge on the first data row (e.g. the newest release).
			'highlight_label'   => '',  // Empty: global label.
			'search_min'        => (int) Settings::get( 'search_min' ),
			'sortable'          => (int) Settings::get( 'sortable' ),
			'extra_css_classes' => '',
			'column_types'      => array(), // Per column: auto, text, number, date, link, key, image, button.
			'column_show'       => array(), // Per column: all, wide (table only), phone (cards only).
		);
	}

	public static function normalize_options( $opt, $cols = null ) {
		$d   = self::default_options();
		$opt = is_array( $opt ) ? $opt : array();
		$out = array(
			'table_head'        => isset( $opt['table_head'] ) ? (int) (bool) $opt['table_head'] : $d['table_head'],
			'highlight'         => isset( $opt['highlight'] ) ? (int) (bool) $opt['highlight'] : $d['highlight'],
			'highlight_label'   => isset( $opt['highlight_label'] ) ? mb_substr( sanitize_text_field( (string) $opt['highlight_label'] ), 0, 40 ) : '',
			'search_min'        => isset( $opt['search_min'] ) ? max( 0, min( 1000, (int) $opt['search_min'] ) ) : $d['search_min'],
			'sortable'          => isset( $opt['sortable'] ) ? (int) (bool) $opt['sortable'] : $d['sortable'],
			'extra_css_classes' => isset( $opt['extra_css_classes'] ) ? trim( preg_replace( '/[^A-Za-z0-9_\- ]/', '', (string) $opt['extra_css_classes'] ) ) : '',
			'column_types'      => array(),
			'column_show'       => array(),
		);
		$show  = ( isset( $opt['column_show'] ) && is_array( $opt['column_show'] ) ) ? array_values( $opt['column_show'] ) : array();
		$types = ( isset( $opt['column_types'] ) && is_array( $opt['column_types'] ) ) ? array_values( $opt['column_types'] ) : array();
		$n     = null === $cols ? max( count( $types ), count( $show ) ) : (int) $cols;
		for ( $i = 0; $i < $n; $i++ ) {
			$out['column_types'][] = ( isset( $types[ $i ] ) && in_array( $types[ $i ], self::COL_TYPES, true ) ) ? $types[ $i ] : 'auto';
			$out['column_show'][]  = ( isset( $show[ $i ] ) && in_array( $show[ $i ], self::COL_SHOW, true ) ) ? $show[ $i ] : 'all';
		}
		return $out;
	}

	/** Does this post content use table $id through a shortcode or the block? */
	public static function content_uses( $content, $id ) {
		$id = (int) $id;
		if ( preg_match( '/\[(?:nitida_table|table)\s+[^\]]*\bid=["\']?' . $id . '["\']?[\s\/\]]/', (string) $content ) ) { return true; }
		return (bool) preg_match( '/<!--\s+wp:nitida-tables\/table\s+\{[^}]*"id":' . $id . '[,}]/', (string) $content );
	}

	/* ---------------------------------------------------------------------
	 * Index (table number => post ID)
	 * ------------------------------------------------------------------ */

	public static function index() {
		$i = get_option( self::INDEX, array() );
		if ( ! is_array( $i ) ) { $i = array(); }
		return array(
			'last_id' => isset( $i['last_id'] ) ? (int) $i['last_id'] : 0,
			'map'     => ( isset( $i['map'] ) && is_array( $i['map'] ) ) ? array_map( 'intval', $i['map'] ) : array(),
		);
	}

	public static function save_index( array $i ) {
		ksort( $i['map'], SORT_NUMERIC );
		update_option( self::INDEX, $i, true );
	}

	/** @return int[] */
	public static function ids() {
		$ids = array_map( 'intval', array_keys( self::index()['map'] ) );
		sort( $ids );
		return $ids;
	}

	public static function post_id( $id ) {
		$m = self::index()['map'];
		return isset( $m[ (string) (int) $id ] ) ? (int) $m[ (string) (int) $id ] : 0;
	}

	public static function exists( $id ) {
		$pid = self::post_id( $id );
		return $pid && 'publish' === get_post_status( $pid ) && self::POST_TYPE === get_post_type( $pid );
	}

	/* ---------------------------------------------------------------------
	 * Read and write
	 * ------------------------------------------------------------------ */

	/**
	 * @return array{id:int,post_id:int,name:string,description:string,data:array,visibility:array,options:array,modified:int,author:int}|null
	 */
	public static function get( $id ) {
		$pid = self::post_id( $id );
		if ( ! $pid ) { return null; }
		$p = get_post( $pid );
		if ( ! $p || self::POST_TYPE !== $p->post_type || 'publish' !== $p->post_status ) { return null; }
		$data = self::normalize_data( json_decode( (string) $p->post_content, true ) );
		$vis  = json_decode( (string) get_post_meta( $pid, '_nitida_tables_visibility', true ), true );
		$opt  = json_decode( (string) get_post_meta( $pid, '_nitida_tables_options', true ), true );
		return array(
			'id'          => (int) $id,
			'post_id'     => $pid,
			'name'        => (string) $p->post_title,
			'description' => (string) $p->post_excerpt,
			'data'        => $data,
			'visibility'  => self::normalize_visibility( $vis, count( $data ), count( $data[0] ) ),
			'options'     => self::normalize_options( $opt, count( $data[0] ) ),
			'modified'    => (int) strtotime( $p->post_modified_gmt . ' UTC' ),
			'author'      => (int) get_post_meta( $pid, '_nitida_tables_last_editor', true ),
		);
	}

	/**
	 * Content is JSON, so the HTML filters (kses, link rel fixer) are paused while the post is written.
	 * Cell HTML from users without unfiltered_html is sanitized separately in save().
	 */
	public static function without_content_filters( callable $fn ) {
		$removed = array();
		foreach ( array( 'content_save_pre' => array( 'wp_filter_post_kses', 'wp_targeted_link_rel' ), 'excerpt_save_pre' => array( 'wp_filter_post_kses' ) ) as $hook => $cbs ) {
			foreach ( $cbs as $cb ) {
				$prio = has_filter( $hook, $cb );
				if ( false !== $prio ) { remove_filter( $hook, $cb, $prio ); $removed[] = array( $hook, $cb, $prio ); }
			}
		}
		try {
			return call_user_func( $fn );
		} finally {
			foreach ( $removed as $r ) { add_filter( $r[0], $r[1], $r[2] ); }
		}
	}

	/** Sanitizes cell HTML for users who may not post unfiltered HTML. Cron/CLI (no user) writes data as is. */
	public static function clean_cells( array $data ) {
		if ( ! get_current_user_id() || current_user_can( 'unfiltered_html' ) ) { return $data; }
		foreach ( $data as &$row ) { $row = array_map( 'wp_kses_post', (array) $row ); }
		unset( $row );
		return $data;
	}

	/**
	 * Updates a table. $patch keys: name, description, data, visibility, options (omitted keys are kept).
	 * With $expected_modified, the save is refused when the table changed since (another editor or an import ran).
	 *
	 * @return array{ok:bool,error:string,modified:int}
	 */
	public static function save( $id, array $patch, $expected_modified = null ) {
		$t = self::get( $id );
		if ( ! $t ) { return array( 'ok' => false, 'error' => __( 'Table not found.', 'nitida-tables' ), 'modified' => 0 ); }
		if ( null !== $expected_modified && (int) $expected_modified !== (int) $t['modified'] ) {
			return array( 'ok' => false, 'error' => __( 'This table was changed by someone else (or an import) while you were editing. Reload the page and apply your change again.', 'nitida-tables' ), 'modified' => (int) $t['modified'] );
		}
		$data = array_key_exists( 'data', $patch ) ? self::clean_cells( self::normalize_data( $patch['data'] ) ) : $t['data'];
		$cols = count( $data[0] );
		$vis  = self::normalize_visibility( array_key_exists( 'visibility', $patch ) ? $patch['visibility'] : $t['visibility'], count( $data ), $cols );
		$opt  = self::normalize_options( array_key_exists( 'options', $patch ) ? array_merge( $t['options'], (array) $patch['options'] ) : $t['options'], $cols );
		$args = array(
			'ID'           => $t['post_id'],
			'post_title'   => array_key_exists( 'name', $patch ) ? sanitize_text_field( (string) $patch['name'] ) : $t['name'],
			'post_excerpt' => array_key_exists( 'description', $patch ) ? sanitize_textarea_field( (string) $patch['description'] ) : $t['description'],
			'post_content' => wp_slash( wp_json_encode( $data ) ),
		);
		$r = self::without_content_filters( function () use ( $args ) { return wp_update_post( $args, true ); } );
		if ( is_wp_error( $r ) || ! $r ) {
			return array( 'ok' => false, 'error' => is_wp_error( $r ) ? $r->get_error_message() : __( 'The table could not be saved.', 'nitida-tables' ), 'modified' => (int) $t['modified'] );
		}
		update_post_meta( $t['post_id'], '_nitida_tables_visibility', wp_slash( wp_json_encode( $vis ) ) );
		update_post_meta( $t['post_id'], '_nitida_tables_options', wp_slash( wp_json_encode( $opt ) ) );
		update_post_meta( $t['post_id'], '_nitida_tables_last_editor', get_current_user_id() );
		clean_post_cache( $t['post_id'] );
		$new = self::get( $id );
		/**
		 * Fires after a table was saved (editor, import, revision restore or API).
		 *
		 * @param int   $id    Table number.
		 * @param array $table Table as returned by nitida_tables_get().
		 */
		do_action( 'nitida_tables_saved', (int) $id, $new );
		return array( 'ok' => true, 'error' => '', 'modified' => $new ? (int) $new['modified'] : 0 );
	}

	/**
	 * Creates a table. Pass $id to keep a specific number (imports); otherwise the next free number is used.
	 *
	 * @return int Table number, 0 on failure.
	 */
	public static function create( $name, $data = null, $id = 0, $description = '', $vis = null, $opt = null ) {
		$i  = self::index();
		$id = (int) $id;
		if ( $id > 0 && isset( $i['map'][ (string) $id ] ) ) { return 0; }
		if ( $id <= 0 ) {
			// Never reuse a number, even if last_id is behind the index.
			$id = max( $i['last_id'], $i['map'] ? max( array_map( 'intval', array_keys( $i['map'] ) ) ) : 0 ) + 1;
		}
		$data = self::clean_cells( self::normalize_data( null === $data ? array( array( __( 'Column 1', 'nitida-tables' ), __( 'Column 2', 'nitida-tables' ) ), array( '', '' ) ) : $data ) );
		$args = array(
			'post_type'    => self::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => sanitize_text_field( (string) $name ),
			'post_excerpt' => sanitize_textarea_field( (string) $description ),
			'post_content' => wp_slash( wp_json_encode( $data ) ),
		);
		$pid = self::without_content_filters( function () use ( $args ) { return wp_insert_post( $args, true ); } );
		if ( is_wp_error( $pid ) || ! $pid ) { return 0; }
		update_post_meta( $pid, '_nitida_tables_visibility', wp_slash( wp_json_encode( self::normalize_visibility( $vis, count( $data ), count( $data[0] ) ) ) ) );
		update_post_meta( $pid, '_nitida_tables_options', wp_slash( wp_json_encode( self::normalize_options( $opt, count( $data[0] ) ) ) ) );
		update_post_meta( $pid, '_nitida_tables_last_editor', get_current_user_id() );
		$i['map'][ (string) $id ] = (int) $pid;
		$i['last_id']             = max( $i['last_id'], $id );
		self::save_index( $i );
		do_action( 'nitida_tables_saved', $id, self::get( $id ) );
		return $id;
	}

	public static function copy( $id ) {
		$t = self::get( $id );
		if ( ! $t ) { return 0; }
		/* translators: %s: table name */
		return self::create( sprintf( __( '%s (copy)', 'nitida-tables' ), $t['name'] ), $t['data'], 0, $t['description'], $t['visibility'], $t['options'] );
	}

	/** Moves the table to the trash and removes it from the index. */
	public static function delete( $id ) {
		$pid = self::post_id( $id );
		if ( ! $pid ) { return false; }
		update_post_meta( $pid, '_nitida_tables_table_id', (int) $id );
		wp_trash_post( $pid );
		$i = self::index();
		unset( $i['map'][ (string) (int) $id ] );
		self::save_index( $i );
		do_action( 'nitida_tables_deleted', (int) $id );
		return true;
	}

	/**
	 * Posts and pages that use the table.
	 *
	 * @return array<int,array{id:int,title:string,status:string,type:string}>
	 */
	public static function usage( $id ) {
		$map = self::usage_map();
		return isset( $map[ (int) $id ] ) ? $map[ (int) $id ] : array();
	}

	/**
	 * Table number => posts that use it. One query for all tables, kept in the object cache until a post is saved.
	 *
	 * @return array<int,array<int,array{id:int,title:string,status:string,type:string}>>
	 */
	public static function usage_map() {
		$cached = wp_cache_get( 'usage_map', 'nitida_tables' );
		if ( is_array( $cached ) ) { return $cached; }
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Content search across post types; cached right below.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_status, post_type, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','future','private','pending') AND post_type NOT IN ('revision', %s) AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s)", self::POST_TYPE, '%' . $wpdb->esc_like( '[nitida_table' ) . '%', '%' . $wpdb->esc_like( '[table' ) . '%', '%' . $wpdb->esc_like( 'wp:nitida-tables/table' ) . '%' ), ARRAY_A );
		$map  = array();
		foreach ( (array) $rows as $r ) {
			foreach ( self::ids_in_content( (string) $r['post_content'] ) as $tid ) {
				$map[ $tid ][] = array( 'id' => (int) $r['ID'], 'title' => (string) $r['post_title'], 'status' => (string) $r['post_status'], 'type' => (string) $r['post_type'] );
			}
		}
		wp_cache_set( 'usage_map', $map, 'nitida_tables', HOUR_IN_SECONDS );
		return $map;
	}

	/** Table numbers used in a post (shortcodes and blocks). @return int[] */
	public static function ids_in_content( $content ) {
		$ids = array();
		if ( preg_match_all( '/\[(?:nitida_table|table)\s+[^\]]*\bid=["\']?(\d+)/', (string) $content, $m ) ) { $ids = array_merge( $ids, $m[1] ); }
		if ( preg_match_all( '/<!--\s+wp:nitida-tables\/table\s+\{[^}]*"id":(\d+)/', (string) $content, $m ) ) { $ids = array_merge( $ids, $m[1] ); }
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	public static function flush_usage_map() {
		wp_cache_delete( 'usage_map', 'nitida_tables' );
	}

	/** Registers the post type. Called on init. */
	public static function register_post_type() {
		register_post_type( self::POST_TYPE, array(
			'label'               => __( 'Tables', 'nitida-tables' ),
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => array( 'title', 'excerpt', 'revisions' ),
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
		) );
	}

	/** Clears caches of the posts that show the table (core object cache and common page caches). */
	public static function flush_usage_caches( $id ) {
		Renderer::flush_cache( $id ); // Extensions call this after changing how a table renders.
		foreach ( self::usage( $id ) as $u ) {
			clean_post_cache( $u['id'] );
			if ( function_exists( 'rocket_clean_post' ) ) { rocket_clean_post( $u['id'] ); }
			do_action( 'nitida_tables_flush_post_cache', $u['id'], (int) $id );
		}
	}
}
