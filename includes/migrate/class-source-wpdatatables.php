<?php
/**
 * Migration source: wpDataTables.
 *
 * Storage (wpDataTables 6.x, prefix omitted):
 * - wpdatatables: one row per table (id, title, table_type, content, mysql_table_name, advanced_settings JSON, ...).
 *   table_type: simple, manual, csv, xls, xml, json, nested_json, serialized, google_spreadsheet, mysql (and add-on types).
 *   content: for simple tables a JSON with rowNumber/colNumber/mergedCells; for the dynamic types the source (file path,
 *   URL, Google Sheets URL or a MySQL query).
 * - wpdatatables_columns: one row per column (orig_header, display_header, column_type, visible, pos, calc_formula).
 * - wpdatatables_rows: the cells of simple tables, one JSON row per record: {"cells":[{"data":"...","hidden":false,"type":"text","meta":[]}]}.
 * - Manual tables keep their rows in an own MySQL table (mysql_table_name, for example wp_wpdatatable_3, key wdt_ID).
 *
 * Simple and manual tables are read straight from the database, so they work with the plugin switched off. The other
 * types are fetched by wpDataTables itself (its own code and its own queries) and need the plugin active. Nothing is written.
 *
 * @package NitidaTables
 */

namespace NitidaTables\Migrate;

defined( 'ABSPATH' ) || exit;

// Read-only queries on wpDataTables' own tables: there is no API for them when the plugin is inactive. Table names are
// built from \$wpdb->prefix and fixed suffixes or checked against the plugin's naming pattern; values go through prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Reads tables stored by wpDataTables.
 */
final class WpDataTables extends Source {

	public function key() {
		return 'wpdatatables';
	}

	public function label() {
		return 'wpDataTables';
	}

	public function plugin() {
		return 'wpdatatables/wpdatatables.php';
	}

	public function is_active() {
		return parent::is_active() || defined( 'WDT_CURRENT_VERSION' );
	}

	public function shortcodes() {
		return array( 'wpdatatable' );
	}

	public function shortcode_id( $atts ) {
		if ( ! is_array( $atts ) || ! isset( $atts['id'] ) ) { return ''; }
		$id = absint( $atts['id'] );
		return $id ? (string) $id : '';
	}

	public function blocks() {
		return array( 'wpdatatables/wpdatatables-gutenberg-block' => 'tableID' );
	}

	public function advice() {
		return __( 'Simple and manual tables are copied from the database and do not need wpDataTables. Tables built from files, Google Sheets, JSON or MySQL queries are copied once as they are now and need wpDataTables active. Charts are not moved.', 'nitida-tables' );
	}

	/* ---------------------------------------------------------------------
	 * Pure helpers (no WordPress database access; covered by unit tests)
	 * ------------------------------------------------------------------ */

	/** Short label of a wpDataTables table type. */
	public static function type_label( $type ) {
		$map = array(
			'simple'             => __( 'Simple table', 'nitida-tables' ),
			'manual'             => __( 'Manual', 'nitida-tables' ),
			'csv'                => __( 'CSV file', 'nitida-tables' ),
			'xls'                => __( 'Excel file', 'nitida-tables' ),
			'xml'                => __( 'XML', 'nitida-tables' ),
			'json'               => __( 'JSON', 'nitida-tables' ),
			'nested_json'        => __( 'JSON (nested)', 'nitida-tables' ),
			'serialized'         => __( 'Serialized PHP', 'nitida-tables' ),
			'google_spreadsheet' => __( 'Google Sheets', 'nitida-tables' ),
			'mysql'              => __( 'MySQL query', 'nitida-tables' ),
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : ( '' !== (string) $type ? (string) $type : __( 'Other', 'nitida-tables' ) );
	}

	/** Note for tables that are copied once from a live source (empty for manual and simple tables). */
	public static function snapshot_note( $type ) {
		switch ( $type ) {
			case 'mysql':
				return __( 'Source is a MySQL query: the current rows are copied once; the query itself is not carried over.', 'nitida-tables' );
			case 'google_spreadsheet':
				return __( 'Source is a Google Sheet: the current rows are copied once and are not kept in sync.', 'nitida-tables' );
			case 'csv':
			case 'xls':
				return __( 'Source is a file: the current rows are copied once and are not kept in sync.', 'nitida-tables' );
			case 'simple':
			case 'manual':
				return '';
			default:
				return __( 'Source is external data: the current rows are copied once and are not kept in sync.', 'nitida-tables' );
		}
	}

	/** Drops scripts, event handlers and javascript: links from cell HTML. */
	public static function clean_html( $html ) {
		$html = (string) $html;
		if ( false === strpos( $html, '<' ) && false === stripos( $html, 'javascript:' ) ) { return $html; }
		$html = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$html = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*/?>#i', '', $html );
		$html = preg_replace( '#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html );
		$html = preg_replace( '#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1=$2#$2', $html );
		return $html;
	}

	/**
	 * Formats a raw stored value the way wpDataTables shows its link, email and image columns.
	 *
	 * @param mixed  $value Raw value ("url||text" for links, "image||link" for images).
	 * @param string $type  Column type.
	 */
	public static function format_cell( $value, $type ) {
		if ( null === $value ) { return ''; }
		$value = (string) $value;
		if ( '' === trim( $value ) ) { return ''; }
		switch ( $type ) {
			case 'link':
				$parts = explode( '||', $value, 2 );
				$href  = esc_url( trim( $parts[0] ) );
				if ( '' === $href ) { return esc_html( $value ); }
				$text = isset( $parts[1] ) && '' !== trim( $parts[1] ) ? trim( $parts[1] ) : trim( $parts[0] );
				return '<a href="' . esc_attr( $href ) . '">' . esc_html( $text ) . '</a>';
			case 'email':
				$parts = explode( '||', $value, 2 );
				$mail  = trim( $parts[0] );
				if ( false === strpos( $mail, '@' ) || preg_match( '/[\s<>"\']/', $mail ) ) { return esc_html( $value ); }
				$text = isset( $parts[1] ) && '' !== trim( $parts[1] ) ? trim( $parts[1] ) : $mail;
				return '<a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $text ) . '</a>';
			case 'image':
				$parts = explode( '||', $value, 2 );
				$src   = esc_url( trim( $parts[0] ) );
				if ( '' === $src ) { return ''; }
				$img  = '<img src="' . esc_attr( $src ) . '" alt="" />';
				$link = isset( $parts[1] ) ? esc_url( trim( $parts[1] ) ) : '';
				return '' !== $link ? '<a href="' . esc_attr( $link ) . '">' . $img . '</a>' : $img;
			default:
				return self::clean_html( $value );
		}
	}

	/**
	 * Evaluates a simple formula such as "$price * $qty" for one row. Only numbers, +, -, *, /, parentheses and
	 * $column references (original headers) are understood; anything else gives null.
	 *
	 * @param string               $formula Formula.
	 * @param array<string,mixed>  $row     Row values by original header.
	 * @return string|null Result, or null when the formula is not understood or a value is not numeric.
	 */
	public static function eval_formula( $formula, array $row ) {
		$f = preg_replace( '/\s+/', '', (string) $formula );
		if ( '' === $f || ! preg_match_all( '/\$\{?[A-Za-z0-9_]+\}?|\d+(?:\.\d+)?|[-+*\/()]/', $f, $m ) || implode( '', $m[0] ) !== $f ) { return null; }
		$tokens = $m[0];
		$pos    = 0;
		$ok     = true;
		$v      = self::fx_expr( $tokens, $pos, $row, $ok );
		if ( ! $ok || count( $tokens ) !== $pos || is_nan( $v ) || is_infinite( $v ) ) { return null; }
		return rtrim( rtrim( number_format( $v, 6, '.', '' ), '0' ), '.' );
	}

	private static function fx_expr( array $t, &$pos, array $row, &$ok ) {
		$v = self::fx_term( $t, $pos, $row, $ok );
		while ( $pos < count( $t ) && ( '+' === $t[ $pos ] || '-' === $t[ $pos ] ) ) {
			$op = $t[ $pos++ ];
			$r  = self::fx_term( $t, $pos, $row, $ok );
			$v  = '+' === $op ? $v + $r : $v - $r;
		}
		return $v;
	}

	private static function fx_term( array $t, &$pos, array $row, &$ok ) {
		$v = self::fx_atom( $t, $pos, $row, $ok );
		while ( $pos < count( $t ) && ( '*' === $t[ $pos ] || '/' === $t[ $pos ] ) ) {
			$op = $t[ $pos++ ];
			$r  = self::fx_atom( $t, $pos, $row, $ok );
			if ( '*' === $op ) {
				$v *= $r;
			} elseif ( 0.0 === (float) $r ) {
				$ok = false;
			} else {
				$v /= $r;
			}
		}
		return $v;
	}

	private static function fx_atom( array $t, &$pos, array $row, &$ok ) {
		if ( $pos >= count( $t ) ) { $ok = false; return 0.0; }
		$tok = $t[ $pos++ ];
		if ( '(' === $tok ) {
			$v = self::fx_expr( $t, $pos, $row, $ok );
			if ( $pos < count( $t ) && ')' === $t[ $pos ] ) { $pos++; } else { $ok = false; }
			return $v;
		}
		if ( '-' === $tok ) { return -self::fx_atom( $t, $pos, $row, $ok ); }
		if ( '$' === $tok[0] ) {
			$k = trim( $tok, '${}' );
			if ( ! isset( $row[ $k ] ) || ! is_numeric( $row[ $k ] ) ) { $ok = false; return 0.0; }
			return (float) $row[ $k ];
		}
		if ( is_numeric( $tok ) ) { return (float) $tok; }
		$ok = false;
		return 0.0;
	}

	/** The MySQL table of a manual table when its name is the plugin's own pattern (prefix + wpdatatable_...), else ''. */
	public static function data_table_name( $name, $prefix ) {
		$name = (string) $name;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $name ) ) { return ''; }
		return 0 === strpos( $name, $prefix . 'wpdatatable_' ) ? $name : '';
	}

	/**
	 * Turns the stored rows of a simple table into a plain grid.
	 *
	 * @param array   $content  Decoded `content` JSON (rowNumber, colNumber, mergedCells).
	 * @param array[] $rows     Decoded row JSON, each with 'cells' (data, hidden, meta).
	 * @return array{data:array,formatted:bool,merged:int}
	 */
	public static function simple_grid( array $content, array $rows ) {
		$cols      = isset( $content['colNumber'] ) ? max( 1, (int) $content['colNumber'] ) : 1;
		$data      = array();
		$formatted = false;
		foreach ( $rows as $r ) {
			$cells = isset( $r['cells'] ) && is_array( $r['cells'] ) ? array_values( $r['cells'] ) : array();
			$line  = array();
			for ( $j = 0; $j < $cols; $j++ ) {
				$c = isset( $cells[ $j ] ) && is_array( $cells[ $j ] ) ? $cells[ $j ] : array();
				if ( ! empty( $c['meta'] ) ) { $formatted = true; }
				$line[] = ! empty( $c['hidden'] ) ? '' : self::clean_html( isset( $c['data'] ) && is_scalar( $c['data'] ) ? (string) $c['data'] : '' );
			}
			$data[] = $line;
		}
		$merged = isset( $content['mergedCells'] ) && is_array( $content['mergedCells'] ) ? count( $content['mergedCells'] ) : 0;
		return array( 'data' => $data, 'formatted' => $formatted, 'merged' => $merged );
	}

	/* ---------------------------------------------------------------------
	 * Database
	 * ------------------------------------------------------------------ */

	private function tbl( $name ) {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	private function has_table( $full ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $full ) ) ) === $full;
	}

	public function present() {
		global $wpdb;
		$t = $this->tbl( 'wpdatatables' );
		if ( ! $this->has_table( $t ) ) { return false; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
		return (bool) $wpdb->get_var( "SELECT id FROM `{$t}` LIMIT 1" );
	}

	/** @return object|null */
	private function table_row( $id ) {
		global $wpdb;
		$t = $this->tbl( 'wpdatatables' );
		if ( ! $this->has_table( $t ) ) { return null; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", (int) $id ) );
	}

	/** @return object[] Columns of one table in display order. */
	private function columns_of( $id ) {
		global $wpdb;
		$t = $this->tbl( 'wpdatatables_columns' );
		if ( ! $this->has_table( $t ) ) { return array(); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE table_id = %d ORDER BY pos, id", (int) $id ) );
	}

	private function settings( $row ) {
		$a = isset( $row->advanced_settings ) ? json_decode( (string) $row->advanced_settings, true ) : array();
		return is_array( $a ) ? $a : array();
	}

	/** Number of charts built on a table (they are not moved). */
	private function chart_count( $id ) {
		global $wpdb;
		$t = $this->tbl( 'wpdatacharts' );
		if ( ! $this->has_table( $t ) ) { return 0; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE wpdatatable_id = %d", (int) $id ) );
	}

	/** Whether wpDataTables itself can build this table type right now. */
	private function api_ready( $type ) {
		if ( ! $this->is_active() || ! class_exists( '\WPDataTable' ) || ! class_exists( '\WDTConfigController' ) ) { return false; }
		if ( in_array( $type, array( 'csv', 'xls', 'xml', 'json', 'nested_json', 'serialized' ), true ) ) { return true; }
		return (bool) has_action( 'wpdatatables_generate_' . $type ); // Add-on types (Google Sheets, MySQL, ...).
	}

	/** Notes that follow from the table's settings and columns. */
	private function config_notes( $row, array $cols ) {
		$notes = array();
		$type  = (string) $row->table_type;
		$snap  = self::snapshot_note( $type );
		if ( '' !== $snap ) { $notes[] = $snap; }
		$formula = false;
		$rules   = false;
		foreach ( $cols as $c ) {
			if ( 'formula' === $c->column_type ) { $formula = true; }
			$fr = isset( $c->formatting_rules ) ? trim( (string) $c->formatting_rules ) : '';
			if ( '' !== $fr && '[]' !== $fr && '{}' !== $fr && 'null' !== $fr ) { $rules = true; }
		}
		if ( $formula ) { $notes[] = __( 'Formula columns are copied as values.', 'nitida-tables' ); }
		if ( $rules ) { $notes[] = __( 'Conditional formatting is not carried over.', 'nitida-tables' ); }
		if ( ! empty( $row->editable ) ) { $notes[] = __( 'Front-end editing is not carried over.', 'nitida-tables' ); }
		if ( $this->chart_count( $row->id ) ) { $notes[] = __( 'Charts built on this table are not moved.', 'nitida-tables' ); }
		return $notes;
	}

	/* ---------------------------------------------------------------------
	 * tables() / read()
	 * ------------------------------------------------------------------ */

	public function tables() {
		global $wpdb;
		$t = $this->tbl( 'wpdatatables' );
		if ( ! $this->has_table( $t ) ) { return array(); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
		$list = (array) $wpdb->get_results( "SELECT * FROM `{$t}` ORDER BY id ASC LIMIT 2000" );
		$out  = array();
		foreach ( $list as $row ) {
			$cols  = $this->columns_of( $row->id );
			$type  = (string) $row->table_type;
			$notes = $this->config_notes( $row, $cols );
			$rows  = 0;
			$ncols = count( $cols );
			$ok    = true;
			$why   = '';
			if ( 'simple' === $type ) {
				$c     = json_decode( (string) $row->content, true );
				$c     = is_array( $c ) ? $c : array();
				$rows  = isset( $c['rowNumber'] ) ? (int) $c['rowNumber'] : 0;
				$ncols = isset( $c['colNumber'] ) ? (int) $c['colNumber'] : $ncols;
				if ( ! empty( $c['mergedCells'] ) ) { $notes[] = __( 'Merged cells are not carried over.', 'nitida-tables' ); }
			} elseif ( 'manual' === $type ) {
				$dt = self::data_table_name( $row->mysql_table_name, $wpdb->prefix );
				if ( '' === $dt || ! $this->has_table( $dt ) ) {
					$ok  = false;
					$why = __( 'The data of this table is missing.', 'nitida-tables' );
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Name checked by data_table_name().
					$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$dt}`" );
				}
				if ( $ok && ! empty( $row->connection ) ) { // Separate database connection (Premium): only the plugin knows it.
					$ok  = $this->api_ready( 'manual' );
					$why = $ok ? '' : __( 'Activate wpDataTables to read this table.', 'nitida-tables' );
				}
			} else {
				if ( ! $this->is_active() ) {
					$ok  = false;
					$why = __( 'Activate wpDataTables to read this table.', 'nitida-tables' );
				} elseif ( ! $this->api_ready( $type ) ) {
					$ok  = false;
					$why = __( 'This table type needs a wpDataTables add-on that is not available.', 'nitida-tables' );
				}
				if ( ! empty( $row->server_side ) ) { $notes[] = __( 'Server-side processing is off after the move; all rows are copied.', 'nitida-tables' ); }
			}
			if ( $rows > \NitidaTables\Migrate::MAX_ROWS ) {
				/* translators: %s: row limit */
				$notes[] = sprintf( __( 'Only the first %s rows are copied.', 'nitida-tables' ), number_format_i18n( \NitidaTables\Migrate::MAX_ROWS ) );
			}
			$out[] = array(
				'id'         => (string) $row->id,
				'name'       => '' !== (string) $row->title ? (string) $row->title : sprintf( 'wpDataTables %d', (int) $row->id ),
				'rows'       => $rows,
				'cols'       => $ncols,
				'type'       => self::type_label( $type ),
				'modified'   => '',
				'notes'      => array_values( array_unique( $notes ) ),
				'importable' => $ok,
				'reason'     => $why,
			);
		}
		return $out;
	}

	public function read( $id ) {
		$row = $this->table_row( $id );
		if ( ! $row ) { return array( 'ok' => false, 'error' => __( 'The table was not found.', 'nitida-tables' ) ); }
		$type = (string) $row->table_type;
		$cols = $this->columns_of( $row->id );
		$set  = $this->settings( $row );
		$res  = ( 'simple' === $type ) ? $this->read_simple( $row, $set ) : ( ( 'manual' === $type && empty( $row->connection ) ) ? $this->read_manual( $row, $cols ) : $this->read_api( $row ) );
		if ( empty( $res['ok'] ) ) { return $res; }
		$res['name']        = '' !== (string) $row->title ? (string) $row->title : sprintf( 'wpDataTables %d', (int) $row->id );
		$res['description'] = ( ! empty( $set['show_table_description'] ) && ! empty( $set['table_description'] ) && is_string( $set['table_description'] ) ) ? wp_strip_all_tags( $set['table_description'] ) : '';
		$res['notes']       = array_values( array_unique( array_merge( $this->config_notes( $row, $cols ), isset( $res['notes'] ) ? $res['notes'] : array() ) ) );
		return $res;
	}

	private function cap( array $data, array &$notes ) {
		$max = \NitidaTables\Migrate::MAX_ROWS + 1; // Header row plus MAX_ROWS.
		if ( count( $data ) > $max ) {
			$data    = array_slice( $data, 0, $max );
			/* translators: %s: row limit */
			$notes[] = sprintf( __( 'Only the first %s rows are copied.', 'nitida-tables' ), number_format_i18n( \NitidaTables\Migrate::MAX_ROWS ) );
		}
		return $data;
	}

	/** Simple table: the first row is the header when the table has "header" on. */
	private function read_simple( $row, array $set ) {
		global $wpdb;
		$rt = $this->tbl( 'wpdatatables_rows' );
		if ( ! $this->has_table( $rt ) ) { return array( 'ok' => false, 'error' => __( 'The data of this table is missing.', 'nitida-tables' ) ); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
		$raw = (array) $wpdb->get_col( $wpdb->prepare( "SELECT data FROM `{$rt}` WHERE table_id = %d ORDER BY id ASC LIMIT %d", (int) $row->id, \NitidaTables\Migrate::MAX_ROWS + 2 ) );
		$rows = array();
		foreach ( $raw as $json ) {
			$r      = json_decode( (string) $json, true );
			$rows[] = is_array( $r ) ? $r : array();
		}
		$c    = json_decode( (string) $row->content, true );
		$grid = self::simple_grid( is_array( $c ) ? $c : array(), $rows );
		if ( ! $grid['data'] ) { return array( 'ok' => false, 'error' => __( 'The table is empty.', 'nitida-tables' ) ); }
		$notes = array();
		if ( $grid['merged'] ) { $notes[] = __( 'Merged cells are not carried over.', 'nitida-tables' ); }
		if ( $grid['formatted'] ) { $notes[] = __( 'Cell colors and fonts are not carried over.', 'nitida-tables' ); }
		$data = $this->cap( $grid['data'], $notes );
		return array(
			'ok'         => true,
			'data'       => $data,
			'options'    => array( 'table_head' => ! empty( $set['simpleHeader'] ) ? 1 : 0 ),
			'visibility' => array( 'rows' => array_fill( 0, count( $data ), 1 ), 'columns' => array_fill( 0, count( $data[0] ), 1 ) ),
			'notes'      => $notes,
		);
	}

	/** Manual table: rows come from the table's own MySQL table (read-only SELECT of a name that matches the plugin's pattern). */
	private function read_manual( $row, array $cols ) {
		global $wpdb;
		$dt = self::data_table_name( $row->mysql_table_name, $wpdb->prefix );
		if ( '' === $dt || ! $this->has_table( $dt ) ) { return array( 'ok' => false, 'error' => __( 'The data of this table is missing.', 'nitida-tables' ) ); }
		if ( ! $cols ) { return array( 'ok' => false, 'error' => __( 'The table has no columns.', 'nitida-tables' ) ); }
		$limit = \NitidaTables\Migrate::MAX_ROWS + 1; // One more than the limit shows that rows were cut.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Name checked by data_table_name().
		$have = (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$dt}`" );
		$order = in_array( 'wdt_ID', $have, true ) ? ' ORDER BY `wdt_ID` ASC' : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Name checked by data_table_name().
		$recs  = (array) $wpdb->get_results( "SELECT * FROM `{$dt}`{$order} LIMIT " . (int) $limit, ARRAY_A );
		$notes = array();
		$head  = array();
		$vis   = array();
		$bad   = false;
		foreach ( $cols as $c ) {
			$head[] = '' !== trim( (string) $c->display_header ) ? (string) $c->display_header : (string) $c->orig_header;
			$vis[]  = (int) $c->visible ? 1 : 0;
		}
		$data = array( $head );
		foreach ( $recs as $rec ) {
			$line = array();
			foreach ( $cols as $c ) {
				$k = (string) $c->orig_header;
				if ( 'formula' === $c->column_type ) {
					$v = self::eval_formula( (string) $c->calc_formula, $rec );
					if ( null === $v ) { $bad = true; $v = ''; }
					$line[] = $v;
				} else {
					$line[] = self::format_cell( isset( $rec[ $k ] ) ? $rec[ $k ] : '', (string) $c->column_type );
				}
			}
			$data[] = $line;
		}
		if ( $bad ) { $notes[] = __( 'Some formula cells could not be calculated and are empty.', 'nitida-tables' ); }
		$data = $this->cap( $data, $notes );
		return array(
			'ok'         => true,
			'data'       => $data,
			'options'    => array( 'table_head' => 1 ),
			'visibility' => array( 'rows' => array_fill( 0, count( $data ), 1 ), 'columns' => $vis ),
			'notes'      => $notes,
		);
	}

	/** Every other type: wpDataTables builds the table itself (its own code and queries), so the plugin must be active. */
	private function read_api( $row ) {
		$type = (string) $row->table_type;
		if ( ! $this->is_active() ) { return array( 'ok' => false, 'error' => __( 'Activate wpDataTables to read this table.', 'nitida-tables' ) ); }
		if ( ! $this->api_ready( $type ) ) { return array( 'ok' => false, 'error' => __( 'This table type needs a wpDataTables add-on that is not available.', 'nitida-tables' ) ); }
		try {
			$td = \WDTConfigController::loadTableFromDB( (int) $row->id, false );
			if ( ! $td ) { return array( 'ok' => false, 'error' => __( 'The table was not found.', 'nitida-tables' ) ); }
			$wt = new \WPDataTable();
			$wt->setWpId( (int) $row->id );
			$wt->fillFromData( $td, $wt->prepareColumnData( $td ) );
			$cols = $wt->getColumns();
			$recs = $wt->getDataRowsFormatted();
		} catch ( \Throwable $e ) {
			return array( 'ok' => false, 'error' => sprintf(
				/* translators: %s: error message from wpDataTables */
				__( 'wpDataTables could not load this table: %s', 'nitida-tables' ), wp_strip_all_tags( $e->getMessage() ) ) );
		}
		if ( ! $cols ) { return array( 'ok' => false, 'error' => __( 'The table has no columns.', 'nitida-tables' ) ); }
		$head = array();
		$vis  = array();
		$keys = array();
		foreach ( $cols as $c ) {
			$key    = (string) $c->getOriginalHeader();
			$title  = (string) $c->getTitle();
			$keys[] = $key;
			$head[] = '' !== trim( $title ) ? $title : $key;
			$vis[]  = $c->isVisible() ? 1 : 0;
		}
		$data = array( $head );
		foreach ( $recs as $rec ) {
			$line = array();
			foreach ( $keys as $k ) {
				$v      = isset( $rec[ $k ] ) && ( is_scalar( $rec[ $k ] ) || null === $rec[ $k ] ) ? (string) $rec[ $k ] : '';
				$line[] = self::clean_html( $v );
			}
			$data[] = $line;
		}
		$notes = array();
		if ( ! $recs && ! empty( $row->server_side ) ) {
			return array( 'ok' => false, 'error' => __( 'This table loads its rows on demand (server-side processing); turn that off in wpDataTables and try again.', 'nitida-tables' ) );
		}
		$data = $this->cap( $data, $notes );
		return array(
			'ok'         => true,
			'data'       => $data,
			'options'    => array( 'table_head' => 1 ),
			'visibility' => array( 'rows' => array_fill( 0, count( $data ), 1 ), 'columns' => $vis ),
			'notes'      => $notes,
		);
	}
}
