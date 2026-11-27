<?php
/**
 * Converts a WordPress table block (core/table) into a Nitida table from the block editor.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * REST route, editor script and counts for converting core table blocks.
 */
final class CoreConvert {

	const CACHE     = 'nitida_tables_core_convert';
	const MAX_ITEMS = 50;
	const HANDLE    = 'nitida-tables-core-convert';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
		// A saved or deleted post can add or remove table blocks: count again next time.
		add_action( 'save_post', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/* ---------------------------------------------------------------------
	 * REST
	 * ------------------------------------------------------------------ */

	public static function register_route() {
		register_rest_route(
			Rest::NAMESPACE_,
			'/convert',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'convert' ),
				'permission_callback' => array( __CLASS__, 'can_convert' ),
				'args'                => array(
					'html'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'post_id' => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/** Needs the table-management capability, and edit access to the post when one is given. */
	public static function can_convert( $request = null ) {
		$post_id = ( $request instanceof \WP_REST_Request ) ? absint( $request->get_param( 'post_id' ) ) : 0;
		return self::permits( current_user_can( Settings::capability() ), $post_id, $post_id > 0 && current_user_can( 'edit_post', $post_id ) );
	}

	/**
	 * The permission rule: the table-management capability, plus edit access to the post when a post is given.
	 *
	 * @param bool $can_manage Has the table-management capability.
	 * @param int  $post_id    Post given in the request, 0 for none.
	 * @param bool $can_edit   May edit that post.
	 */
	public static function permits( $can_manage, $post_id, $can_edit ) {
		return (bool) $can_manage && ( (int) $post_id <= 0 || (bool) $can_edit );
	}

	/** Text of the first figcaption, without tags, at most 100 characters. */
	public static function caption( $html ) {
		if ( ! preg_match( '#<figcaption\b[^>]*>(.*?)</figcaption>#is', (string) $html, $m ) ) { return ''; }
		$t = wp_strip_all_tags( $m[1] );
		$t = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) ) );
		return mb_substr( $t, 0, 100 );
	}

	/**
	 * Table name: the caption, else "Table from {post title}", else a generic name.
	 *
	 * @param string $caption Caption text.
	 * @param string $title   Post title.
	 */
	public static function name_for( $caption, $title ) {
		$caption = trim( (string) $caption );
		if ( '' !== $caption ) { return $caption; }
		$title = trim( wp_strip_all_tags( (string) $title ) );
		if ( '' !== $title ) {
			/* translators: %s: title of the post that holds the table */
			return mb_substr( sprintf( __( 'Table from %s', 'nitida-tables' ), $title ), 0, 200 );
		}
		return __( 'Converted table', 'nitida-tables' );
	}

	/**
	 * Turns the saved HTML of a core table block into table data, options, name and description.
	 *
	 * The header row is kept when the block has a header section (thead). The footer section (tfoot) stays as the
	 * last rows, because tables here have no separate footer. Merged cells keep their placeholders.
	 *
	 * @param string $html    Block HTML.
	 * @param string $title   Title of the post that holds the block.
	 * @return array|\WP_Error array( data, options, name, description ).
	 */
	public static function parse( $html, $title = '' ) {
		$html = (string) $html;
		if ( strlen( $html ) > Importer::MAX_BYTES ) {
			return new \WP_Error( 'nitida_tables_too_big', __( 'This table is too large to convert.', 'nitida-tables' ), array( 'status' => 413 ) );
		}
		$data = Importer::parse_html( $html );
		if ( is_wp_error( $data ) ) {
			return new \WP_Error( 'nitida_tables_empty', __( 'This table has no cells to convert.', 'nitida-tables' ), array( 'status' => 400 ) );
		}
		$filled = false;
		foreach ( $data as $row ) {
			foreach ( $row as $cell ) {
				if ( '' !== trim( (string) $cell ) && ! Merge::is_placeholder( $cell ) ) { $filled = true; break 2; }
			}
		}
		if ( ! $filled ) {
			return new \WP_Error( 'nitida_tables_empty', __( 'This table is empty. Add some content first.', 'nitida-tables' ), array( 'status' => 400 ) );
		}
		$caption = self::caption( $html );
		return array(
			'data'        => $data,
			'options'     => array( 'table_head' => preg_match( '#<thead\b#i', $html ) ? 1 : 0 ),
			'name'        => self::name_for( $caption, $title ),
			'description' => $caption,
		);
	}

	public static function convert( \WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$title   = $post_id > 0 ? get_the_title( $post_id ) : '';
		$p       = self::parse( (string) $request->get_param( 'html' ), $title );
		if ( is_wp_error( $p ) ) { return $p; }
		$id = Store::create( $p['name'], $p['data'], 0, $p['description'], null, $p['options'] );
		if ( ! $id ) {
			return new \WP_Error( 'nitida_tables_create_failed', __( 'The table could not be created.', 'nitida-tables' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response(
			array(
				'id'       => (int) $id,
				'name'     => $p['name'],
				'edit_url' => Rest::edit_url( $id ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Editor script
	 * ------------------------------------------------------------------ */

	public static function enqueue() {
		if ( ! current_user_can( Settings::capability() ) ) { return; }
		wp_enqueue_script(
			self::HANDLE,
			NITIDA_TABLES_URL . 'assets/admin/core-convert.js',
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-blocks', 'wp-api-fetch', 'wp-i18n', 'wp-notices' ),
			NITIDA_TABLES_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::HANDLE, 'nitida-tables', NITIDA_TABLES_DIR . 'languages' );
	}

	/* ---------------------------------------------------------------------
	 * Counts
	 * ------------------------------------------------------------------ */

	/**
	 * All table blocks in posts and pages (any column count) and the posts that hold them. Cached for 12 hours.
	 *
	 * @return array{tables:int,posts:int,items:array}
	 */
	public static function stats() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['tables'], $cached['posts'], $cached['items'] ) ) { return $cached; }
		require_once __DIR__ . '/class-core-notice.php'; // Shares count_in(); the file is otherwise loaded in admin only.
		global $wpdb;
		$out  = array( 'tables' => 0, 'posts' => 0, 'items' => array() );
		$last = 0;
		// In batches so a large site never loads every post at once.
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One batched read; the result is cached in a transient.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_status IN ('publish','draft','pending','future','private') AND post_type IN ('post','page') AND post_content LIKE %s ORDER BY ID ASC LIMIT 200",
				$last,
				'%' . $wpdb->esc_like( 'wp-block-table' ) . '%'
			) );
			foreach ( (array) $rows as $r ) {
				$last = (int) $r->ID;
				$c    = CoreNotice::count_in( $r->post_content, 1 );
				if ( ! $c ) { continue; }
				$out['tables'] += $c;
				$out['posts']++;
				if ( count( $out['items'] ) < self::MAX_ITEMS ) {
					$t = trim( wp_strip_all_tags( (string) $r->post_title ) );
					$out['items'][] = array(
						'id'    => (int) $r->ID,
						'title' => '' !== $t ? $t : __( '(no title)', 'nitida-tables' ),
						'count' => $c,
					);
				}
			}
		} while ( is_array( $rows ) && 200 === count( $rows ) );
		set_transient( self::CACHE, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/** The WordPress tables section of the migration assistant. */
	public static function list_url() {
		if ( ! class_exists( __NAMESPACE__ . '\\MigrateAdmin' ) ) { return ''; }
		return MigrateAdmin::url() . '#tt-src-core';
	}
}

CoreConvert::init();
