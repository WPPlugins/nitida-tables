<?php
/**
 * Migration source: Ninja Tables.
 *
 * Storage (Ninja Tables 5.x): every table is a post of type `ninja-table`. Columns live in the post meta
 * `_ninja_table_columns` (key, name, data_type, breakpoints; breakpoints 'hidden' hides a column), settings in
 * `_ninja_table_settings` (library 'footable' or 'datatables', default_sorting, ...), the data provider in
 * `_ninja_tables_data_provider` (missing = 'default'). Rows of default tables are JSON objects keyed by column key in
 * `{prefix}ninja_table_items`; tables using the DataTables engine keep rows in their own dynamic table, which only
 * the plugin's API can read. Other providers (CSV, Google Sheets, SQL, posts, Fluent Forms) produce rows through the
 * filter `ninja_tables_fetching_table_rows_{provider}`. Table builder (drag and drop) tables keep a cell tree in
 * `_ninja_table_builder_table_data` and show with the shortcode `ninja_table_builder`.
 *
 * Nothing is ever written to Ninja's data.
 *
 * @package NitidaTables
 */

namespace NitidaTables\Migrate;

defined( 'ABSPATH' ) || exit;

// Read-only queries on Ninja Tables' own tables: there is no API for them when the plugin is inactive. Table names are
// built from \$wpdb->prefix and fixed suffixes or checked against the plugin's naming pattern; values go through prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Reads Ninja Tables tables.
 */
final class NinjaTables extends Source {

	const CPT = 'ninja-table';

	public function key() {
		return 'ninja-tables';
	}

	public function label() {
		return 'Ninja Tables';
	}

	public function plugin() {
		return 'ninja-tables/ninja-tables.php';
	}

	public function shortcodes() {
		/** This filter is documented in Ninja Tables (app/Hooks/Handlers/PublicDataHandler.php). */
		$base = apply_filters( 'ninja_tables_shortcode_base', 'ninja_tables' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$base = is_string( $base ) && '' !== $base ? $base : 'ninja_tables';
		return array_values( array_unique( array( $base, 'ninja_table_builder' ) ) );
	}

	public function blocks() {
		return array( 'ninja-tables/guten-block' => 'tableId' );
	}

	public function advice() {
		return __( 'Tables fed by a Google Sheet, CSV address, SQL query or form are copied once as they are now.', 'nitida-tables' );
	}

	public function present() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'trash' LIMIT 1", self::CPT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/* ---------------------------------------------------------------------
	 * Listing
	 * ------------------------------------------------------------------ */

	public function tables() {
		global $wpdb;
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_modified FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'trash' ORDER BY ID ASC", self::CPT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out   = array();
		if ( ! $posts ) { return $out; }
		$counts = $this->item_counts();
		$active = $this->api_ready();
		foreach ( $posts as $p ) {
			$id       = (int) $p->ID;
			$provider = $this->provider( $id );
			$settings = $this->settings( $id );
			$cols     = $this->columns( $id );
			$notes    = array();
			$rows     = 0;
			$reason   = '';
			$ok       = true;

			if ( 'drag_and_drop' === $provider ) {
				$td   = get_post_meta( $id, '_ninja_table_builder_table_data', true );
				$b    = is_array( $td ) ? self::builder_rows( $td ) : array( 'data' => array(), 'merged' => false, 'unsupported' => false );
				$rows = count( $b['data'] );
				$cols = $rows ? count( $b['data'][0] ) : 0;
				if ( ! $rows ) { $ok = false; $reason = __( 'The table has no cells.', 'nitida-tables' ); }
				$notes = self::notes( $provider, $settings, array(), get_post_meta( $id, '_ninja_tables_custom_css', true ), $b );
			} else {
				$engine = $this->engine( $settings, $provider );
				if ( 'default' === $provider && 'footable' === $engine ) {
					$rows = isset( $counts[ $id ] ) ? $counts[ $id ] : 0;
				} elseif ( $active && 'default' === $provider ) {
					$rows = $this->engine_count( $id );
				} elseif ( 'default' !== $provider ) {
					$cache = get_post_meta( $id, '_ninja_table_cache_object', true );
					$rows  = is_array( $cache ) ? count( $cache ) : 0;
				}
				$cols  = count( $cols );
				$notes = self::notes( $provider, $settings, $this->columns( $id ), get_post_meta( $id, '_ninja_tables_custom_css', true ), array() );
				if ( ! $cols ) {
					$ok = false; $reason = __( 'The table has no columns.', 'nitida-tables' );
				} elseif ( 'default' !== $provider || 'datatables' === $engine ) {
					if ( ! $active ) {
						$ok = false; $reason = __( 'Activate Ninja Tables to read this table.', 'nitida-tables' );
					} elseif ( 'default' !== $provider && ! has_filter( 'ninja_tables_fetching_table_rows_' . ( in_array( $provider, array( 'csv', 'google-csv' ), true ) ? 'csv' : $provider ) ) ) {
						$ok = false; $reason = __( 'The source of this table is not available. Activate the add-on that reads it (for example Ninja Tables Pro).', 'nitida-tables' );
					}
				}
				if ( $rows > \NitidaTables\Migrate::MAX_ROWS ) {
					$notes[] = sprintf(
						/* translators: %s: number of rows kept */
						__( 'Only the first %s rows are copied.', 'nitida-tables' ), number_format_i18n( \NitidaTables\Migrate::MAX_ROWS ) );
				}
			}
			$edited = get_post_meta( $id, '_last_edited_time', true );
			$out[]  = array(
				'id'         => (string) $id,
				'name'       => '' !== (string) $p->post_title ? (string) $p->post_title : sprintf( /* translators: %d: table id */ __( 'Table %d', 'nitida-tables' ), $id ),
				'rows'       => (int) $rows,
				'cols'       => (int) $cols,
				'type'       => self::type_label( $provider ),
				'modified'   => is_string( $edited ) && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $edited ) ? $edited : (string) $p->post_modified,
				'notes'      => $notes,
				'importable' => $ok,
				'reason'     => $reason,
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	public function read( $id ) {
		$id   = (int) $id;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || self::CPT !== $post->post_type ) {
			return array( 'ok' => false, 'error' => __( 'The table was not found.', 'nitida-tables' ) );
		}
		$provider = $this->provider( $id );
		$settings = $this->settings( $id );
		$css      = get_post_meta( $id, '_ninja_tables_custom_css', true );
		$name     = (string) $post->post_title;
		$desc     = trim( wp_strip_all_tags( (string) $post->post_content ) );

		if ( 'drag_and_drop' === $provider ) {
			$td = get_post_meta( $id, '_ninja_table_builder_table_data', true );
			$b  = is_array( $td ) ? self::builder_rows( $td ) : array( 'data' => array(), 'merged' => false, 'unsupported' => false );
			if ( ! $b['data'] ) { return array( 'ok' => false, 'error' => __( 'The table has no cells.', 'nitida-tables' ) ); }
			$notes = self::notes( $provider, $settings, array(), $css, $b );
			$data  = $b['data'];
			if ( count( $data ) > \NitidaTables\Migrate::MAX_ROWS ) {
				$data    = array_slice( $data, 0, \NitidaTables\Migrate::MAX_ROWS );
				$notes[] = self::cut_note();
			}
			return array( 'ok' => true, 'name' => $name, 'description' => $desc, 'data' => $data, 'options' => array( 'table_head' => 0 ), 'notes' => $notes );
		}

		$columns = $this->columns( $id );
		if ( ! $columns ) { return array( 'ok' => false, 'error' => __( 'The table has no columns.', 'nitida-tables' ) ); }
		$engine = $this->engine( $settings, $provider );
		$items  = null;
		$cut    = false;
		$max    = \NitidaTables\Migrate::MAX_ROWS;

		if ( $this->api_ready() ) {
			$items = $this->items_via_api( $id, $provider, $engine, $settings, $max, $cut );
		} elseif ( 'default' === $provider && 'footable' === $engine ) {
			$items = $this->items_via_db( $id, $settings, $max, $cut );
		} else {
			return array( 'ok' => false, 'error' => __( 'Activate Ninja Tables to read this table.', 'nitida-tables' ) );
		}
		if ( null === $items ) {
			return array( 'ok' => false, 'error' => __( 'The rows of this table could not be read.', 'nitida-tables' ) );
		}
		if ( ! $items && 'default' !== $provider ) {
			return array( 'ok' => false, 'error' => __( 'The source of this table gave no rows. It may need Ninja Tables Pro or an internet connection.', 'nitida-tables' ) );
		}

		$built = self::build_rows( $columns, $items, isset( $settings['columns_only'] ) && is_array( $settings['columns_only'] ) ? array_keys( $settings['columns_only'] ) : null );
		$notes = self::notes( $provider, $settings, $columns, $css, array() );
		if ( $cut ) { $notes[] = self::cut_note(); }
		return array(
			'ok'          => true,
			'name'        => $name,
			'description' => $desc,
			'data'        => $built['data'],
			'options'     => array( 'table_head' => 1 ),
			'visibility'  => $built['visibility'],
			'notes'       => $notes,
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers that touch WordPress or Ninja Tables
	 * ------------------------------------------------------------------ */

	private function api_ready() {
		return $this->is_active() && function_exists( 'ninjaTablesGetTablesDataByID' );
	}

	private function provider( $id ) {
		$p = get_post_meta( $id, '_ninja_tables_data_provider', true );
		return is_string( $p ) && '' !== $p ? $p : 'default';
	}

	private function settings( $id ) {
		$s = get_post_meta( $id, '_ninja_table_settings', true );
		return is_array( $s ) ? $s : array();
	}

	/** Columns as Ninja shows them (the plugin normalizes them when active; the raw meta is the same shape). */
	private function columns( $id ) {
		$c = ( $this->api_ready() && function_exists( 'ninja_table_get_table_columns' ) ) ? ninja_table_get_table_columns( $id, 'public' ) : get_post_meta( $id, '_ninja_table_columns', true );
		return is_array( $c ) ? array_values( array_filter( $c, 'is_array' ) ) : array();
	}

	private function engine( array $settings, $provider ) {
		return ( 'default' === $provider && isset( $settings['library'] ) && 'datatables' === $settings['library'] ) ? 'datatables' : 'footable';
	}

	/** Row counts of the shared items table, per table, in one query. */
	private function item_counts() {
		global $wpdb;
		$t = $wpdb->prefix . 'ninja_table_items';
		if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) ) { return array(); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT table_id, COUNT(*) AS n FROM `{$t}` GROUP BY table_id" ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out[ (int) $r->table_id ] = (int) $r->n;
		}
		return $out;
	}

	private function engine_count( $id ) {
		$cls = '\\NinjaTables\\App\\Services\\Table\\RowReader';
		if ( ! class_exists( $cls ) ) { return 0; }
		try {
			return (int) ( new $cls( $id ) )->count();
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/**
	 * Rows through Ninja Tables' own code, in the order its table shows them.
	 *
	 * @return array[]|null
	 */
	private function items_via_api( $id, $provider, $engine, array $settings, $max, &$cut ) {
		try {
			if ( 'datatables' === $engine ) {
				$cls = '\\NinjaTables\\App\\Services\\Table\\RowReader';
				if ( ! class_exists( $cls ) ) { return null; }
				$out = array();
				foreach ( ( new $cls( $id ) )->each() as $row ) {
					if ( count( $out ) >= $max ) { $cut = true; break; }
					$out[] = is_array( $row->value ) ? $row->value : array();
				}
				if ( ! $cut && isset( $settings['default_sorting'] ) && 'new_first' === $settings['default_sorting'] ) { $out = array_reverse( $out ); }
				return $out;
			}
			$sorting = isset( $settings['default_sorting'] ) ? $settings['default_sorting'] : false;
			$rows    = ninjaTablesGetTablesDataByID( $id, $this->columns( $id ), $sorting, false );
			if ( ! is_array( $rows ) ) { return null; }
			if ( count( $rows ) > $max ) { $rows = array_slice( $rows, 0, $max ); $cut = true; }
			return array_values( array_filter( $rows, 'is_array' ) );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Rows of a default table straight from the shared items table (Ninja Tables not active).
	 *
	 * @return array[]|null
	 */
	private function items_via_db( $id, array $settings, $max, &$cut ) {
		global $wpdb;
		$t = $wpdb->prefix . 'ninja_table_items';
		if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) ) { return null; } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$sorting = isset( $settings['default_sorting'] ) ? $settings['default_sorting'] : '';
		if ( 'new_first' === $sorting ) {
			$order = 'created_at DESC, id DESC';
		} elseif ( 'manual_sort' === $sorting ) {
			$order = 'position ASC, id ASC';
		} else {
			$order = 'created_at ASC, id ASC';
		}
		$res = $wpdb->get_col( $wpdb->prepare( "SELECT value FROM `{$t}` WHERE table_id = %d ORDER BY {$order} LIMIT %d", $id, $max + 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $res ) ) { return null; }
		if ( count( $res ) > $max ) { $res = array_slice( $res, 0, $max ); $cut = true; }
		$out = array();
		foreach ( $res as $json ) {
			$v = json_decode( (string) $json, true );
			$out[] = is_array( $v ) ? $v : array();
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Pure helpers (unit tested)
	 * ------------------------------------------------------------------ */

	/** Short label of a data provider. */
	public static function type_label( $provider ) {
		switch ( (string) $provider ) {
			case '':
			case 'default':
				return __( 'Manual', 'nitida-tables' );
			case 'drag_and_drop':
				return __( 'Table builder', 'nitida-tables' );
			case 'csv':
			case 'external-csv':
				return __( 'CSV file', 'nitida-tables' );
			case 'google-csv':
			case 'google':
				return __( 'Google Sheets', 'nitida-tables' );
			case 'wp-posts':
				return __( 'WordPress posts', 'nitida-tables' );
			case 'raw_sql':
				return __( 'MySQL query', 'nitida-tables' );
			case 'fluent-form':
				return __( 'Fluent Forms', 'nitida-tables' );
			case 'wp_woo':
				return __( 'WooCommerce products', 'nitida-tables' );
			case 'wp_woo_reviews':
				return __( 'WooCommerce reviews', 'nitida-tables' );
			case 'wp_fct':
				return __( 'FluentCart', 'nitida-tables' );
		}
		return __( 'Connected data', 'nitida-tables' );
	}

	/** Makes one cell value a plain string without scripts or event handlers. */
	public static function clean_cell( $v ) {
		if ( is_array( $v ) ) {
			$v = implode( ', ', array_map( array( __CLASS__, 'clean_cell' ), array_values( $v ) ) );
		}
		if ( null === $v || is_bool( $v ) ) { return $v ? '1' : ''; }
		if ( ! is_scalar( $v ) ) { return ''; }
		$s = (string) $v;
		if ( false === strpos( $s, '<' ) && false === stripos( $s, 'javascript:' ) ) { return $s; }
		$s = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', $s );
		$s = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>#i', '', $s );
		$s = preg_replace( '#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $s );
		$s = preg_replace( '#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1=$2#$2', $s );
		return (string) $s;
	}

	/**
	 * Header row + data rows from Ninja columns and row values.
	 *
	 * @param array[]      $columns   Ninja columns (key, name, breakpoints).
	 * @param array[]      $items     Rows keyed by column key.
	 * @param string[]|null $only     Column keys the table is limited to (columns_only), or null for all.
	 * @return array{data:array,visibility:array}
	 */
	public static function build_rows( array $columns, array $items, $only = null ) {
		$keys = array();
		$head = array();
		$cvis = array();
		foreach ( $columns as $c ) {
			$k      = isset( $c['key'] ) ? (string) $c['key'] : '';
			$keys[] = $k;
			$n      = isset( $c['name'] ) && '' !== trim( (string) $c['name'] ) ? (string) $c['name'] : $k;
			$head[] = self::clean_cell( $n );
			$hidden = isset( $c['breakpoints'] ) && 'hidden' === $c['breakpoints'];
			if ( is_array( $only ) && ! in_array( $k, $only, true ) ) { $hidden = true; }
			$cvis[] = $hidden ? 0 : 1;
		}
		$data = array( $head );
		foreach ( $items as $item ) {
			$row = array();
			foreach ( $keys as $k ) {
				$row[] = ( is_array( $item ) && isset( $item[ $k ] ) ) ? self::clean_cell( $item[ $k ] ) : '';
			}
			$data[] = $row;
		}
		return array(
			'data'       => $data,
			'visibility' => array( 'rows' => array_fill( 0, count( $data ), 1 ), 'columns' => $cvis ),
		);
	}

	/**
	 * Rows of a table builder table.
	 *
	 * @param array $td Value of `_ninja_table_builder_table_data`.
	 * @return array{data:array,merged:bool,unsupported:bool}
	 */
	public static function builder_rows( array $td ) {
		$data   = array();
		$merged = false;
		$unsup  = false;
		$rows   = isset( $td['data'] ) && is_array( $td['data'] ) ? $td['data'] : array();
		foreach ( $rows as $row ) {
			$cells = isset( $row['rows'] ) && is_array( $row['rows'] ) ? $row['rows'] : array();
			$line  = array();
			foreach ( $cells as $cell ) {
				$st = isset( $cell['style'] ) && is_array( $cell['style'] ) ? $cell['style'] : array();
				if ( ( isset( $st['rowspan'] ) && (int) $st['rowspan'] > 1 ) || ( isset( $st['colspan'] ) && (int) $st['colspan'] > 1 ) ) { $merged = true; }
				$parts = array();
				foreach ( isset( $cell['columns'] ) && is_array( $cell['columns'] ) ? $cell['columns'] : array() as $comp ) {
					$d = isset( $comp['data'] ) && is_array( $comp['data'] ) ? $comp['data'] : array();
					$p = self::builder_component( $d, $unsup );
					if ( '' !== $p ) { $parts[] = $p; }
				}
				$line[] = implode( '<br>', $parts );
			}
			$data[] = $line;
		}
		return array( 'data' => $data, 'merged' => $merged, 'unsupported' => $unsup );
	}

	private static function builder_component( array $d, &$unsup ) {
		$type  = isset( $d['type'] ) ? (string) $d['type'] : 'text';
		$value = isset( $d['value'] ) ? $d['value'] : '';
		switch ( $type ) {
			case 'text':
			case 'custom_html':
				return self::clean_cell( $value );
			case 'button':
				$url = isset( $d['style']['url'] ) ? (string) $d['style']['url'] : '';
				$txt = self::clean_cell( $value );
				if ( '' === $url ) { return $txt; }
				return '<a href="' . htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ) . '">' . $txt . '</a>';
			case 'image':
				return '' === (string) $value ? '' : '<img src="' . htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ) . '" alt="">';
			case 'list':
				return is_array( $value ) ? implode( '<br>', array_map( array( __CLASS__, 'clean_cell' ), array_values( $value ) ) ) : self::clean_cell( $value );
			case 'star_rating':
				return is_scalar( $value ) ? str_repeat( "\xE2\x98\x85", max( 0, min( 10, (int) $value ) ) ) : '';
		}
		$unsup = true; // Icons, shortcodes and other components.
		return '';
	}

	/** Notes for what is not carried over, only for what the table really uses. */
	public static function notes( $provider, array $settings, array $columns, $css, array $builder ) {
		$n = array();
		switch ( (string) $provider ) {
			case 'csv':
			case 'external-csv':
				$n[] = __( 'Source is a CSV address: the rows are copied once. Nitida Tables Pro can keep it in sync.', 'nitida-tables' );
				break;
			case 'google-csv':
			case 'google':
				$n[] = __( 'Source is a Google Sheets address: the rows are copied once. Nitida Tables Pro can keep it in sync.', 'nitida-tables' );
				break;
			case 'default':
			case '':
			case 'drag_and_drop':
				break;
			default:
				$n[] = __( 'Source is live data (a query, posts or form entries): the rows are copied once as they are now.', 'nitida-tables' );
		}
		if ( 'drag_and_drop' === $provider ) {
			$n[] = __( 'Built with the table builder: cell text, links and images are copied, the layout is not. The first row is a normal row.', 'nitida-tables' );
			if ( ! empty( $builder['merged'] ) ) { $n[] = __( 'Merged cells are split.', 'nitida-tables' ); }
			if ( ! empty( $builder['unsupported'] ) ) { $n[] = __( 'Icons, shortcodes and other special cell parts are left out.', 'nitida-tables' ); }
		}
		if ( isset( $settings['formula_support'] ) && 'yes' === $settings['formula_support'] ) {
			$n[] = __( 'Formula cells are copied as they are stored; they are not calculated.', 'nitida-tables' );
		}
		if ( is_string( $css ) && '' !== trim( $css ) ) {
			$n[] = __( 'Custom CSS for this table is not carried over.', 'nitida-tables' );
		}
		foreach ( $columns as $c ) {
			if ( isset( $c['data_type'] ) && ! in_array( $c['data_type'], array( 'text', 'number', '' ), true ) ) {
				$n[] = __( 'Column formats such as date or image types are not carried; values are copied as stored.', 'nitida-tables' );
				break;
			}
		}
		return $n;
	}

	private static function cut_note() {
		return sprintf(
			/* translators: %s: number of rows kept */
			__( 'Only the first %s rows were copied.', 'nitida-tables' ), number_format_i18n( \NitidaTables\Migrate::MAX_ROWS ) );
	}
}
