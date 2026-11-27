<?php
/**
 * Data Tables Generator by Supsystic: tables live in {prefix}supsystic_tbl_tables (title, type, serialized settings and
 * meta) and {prefix}supsystic_tbl_rows (one serialized row per record: array( 'cells' => array( cell, ... ) )). Cells use
 * short keys: d = value (or "=FORMULA"), cv = calculated value, fv = formatted value, h = covered by a merged cell,
 * hc = hidden column cell, t = type, ft = format type, m = cell classes, c = comment. Merged areas are in the table
 * meta ("mergedCells": row, col, rowspan, colspan). The header is on when settings["elements"]["head"] exists, with
 * settings["headerRowsCount"] rows (default 1). The plugin's tables are read straight from the database, so the plugin
 * does not have to be active.
 *
 * @package NitidaTables
 */

namespace NitidaTables\Migrate;

defined( 'ABSPATH' ) || exit;

// Read-only queries on Data Tables Generator's own tables: there is no API for them when the plugin is inactive. Table names are
// built from \$wpdb->prefix and fixed suffixes or checked against the plugin's naming pattern; values go through prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Data Tables Generator by Supsystic source.
 */
final class Supsystic extends Source {

	public function key() {
		return 'supsystic';
	}

	public function label() {
		return 'Data Tables Generator by Supsystic';
	}

	public function plugin() {
		return 'data-tables-generator-by-supsystic/index.php';
	}

	public function advice() {
		return __( 'Formulas become their calculated values and merged cells are split. WooCommerce product tables and pricing tables cannot be moved. Shortcodes that show only a part of a table or a single cell are not taken over.', 'nitida-tables' );
	}

	public function shortcodes() {
		return array( defined( 'SUPSYSTIC_TABLES_SHORTCODE_NAME' ) ? (string) SUPSYSTIC_TABLES_SHORTCODE_NAME : 'supsystic-tables' );
	}

	public function shortcode_id( $atts ) {
		$id = ( is_array( $atts ) && isset( $atts['id'] ) ) ? (int) $atts['id'] : 0;
		return $id > 0 ? (string) $id : '';
	}

	public function blocks() {
		return array( 'supsystic-tables/data-table' => 'tableId' );
	}

	/* ---------------------------------------------------------------------------------------------------------- */
	/* Database access                                                                                            */
	/* ---------------------------------------------------------------------------------------------------------- */

	/** Full table name of a plugin table ('tables', 'rows', ...). */
	private function tbl( $suffix ) {
		global $wpdb;
		return $wpdb->prefix . 'supsystic_tbl_' . $suffix;
	}

	/** Whether a plugin table exists. */
	private function has_table( $suffix ) {
		global $wpdb;
		$name = $this->tbl( $suffix );
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
	}

	public function present() {
		global $wpdb;
		if ( ! $this->has_table( 'tables' ) || ! $this->has_table( 'rows' ) ) { return false; }
		return (bool) $wpdb->get_var( 'SELECT id FROM `' . $this->tbl( 'tables' ) . '` LIMIT 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** table_id => count for an optional plugin table (conditions, diagrams); empty when it does not exist. */
	private function counts( $suffix ) {
		global $wpdb;
		if ( ! $this->has_table( $suffix ) ) { return array(); }
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT table_id, COUNT(*) AS n FROM `' . $this->tbl( $suffix ) . '` GROUP BY table_id' ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $r->table_id ] = (int) $r->n;
		}
		return $out;
	}

	/* ---------------------------------------------------------------------------------------------------------- */
	/* Listing                                                                                                    */
	/* ---------------------------------------------------------------------------------------------------------- */

	public function tables() {
		global $wpdb;
		if ( ! $this->has_table( 'tables' ) || ! $this->has_table( 'rows' ) ) { return array(); }
		$list = (array) $wpdb->get_results( 'SELECT id, title, table_type, created_at, settings, meta FROM `' . $this->tbl( 'tables' ) . '` ORDER BY id' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $list ) { return array(); }
		$rows = array();
		foreach ( (array) $wpdb->get_results( 'SELECT table_id, COUNT(*) AS n FROM `' . $this->tbl( 'rows' ) . '` GROUP BY table_id' ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows[ (int) $r->table_id ] = (int) $r->n;
		}
		$cond = $this->counts( 'conditions' );
		$diag = $this->counts( 'diagrams' );
		$out  = array();
		foreach ( $list as $t ) {
			$id       = (int) $t->id;
			$settings = self::parse_stored( $t->settings );
			$meta     = self::parse_stored( $t->meta );
			$kind     = self::kind( (string) $t->table_type, $settings );
			$notes    = array();
			$cols     = 0;
			$n        = isset( $rows[ $id ] ) ? $rows[ $id ] : 0;
			$importable = true;
			$reason     = '';
			if ( 'woo' === $kind['kind'] || 'pricing' === $kind['kind'] ) {
				$importable = false;
				$reason     = 'woo' === $kind['kind']
					? __( 'WooCommerce product tables are built from your products and cannot be moved.', 'nitida-tables' )
					: __( 'Pricing tables are layouts, not data tables, and cannot be moved.', 'nitida-tables' );
			} elseif ( $n < 1 ) {
				$importable = false;
				$reason     = __( 'The table has no rows.', 'nitida-tables' );
			} else {
				$first = $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM `' . $this->tbl( 'rows' ) . '` WHERE table_id = %d ORDER BY id LIMIT 1', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$cells = self::unpack_row( $first );
				$cols  = count( $cells );
				if ( $cols < 1 ) {
					$importable = false;
					$reason     = __( 'The data could not be read.', 'nitida-tables' );
				}
				$notes = $this->table_notes( $settings, $meta, $kind, isset( $cond[ $id ] ), isset( $diag[ $id ] ), $n );
			}
			$out[] = array(
				'id'         => (string) $id,
				'name'       => (string) $t->title,
				'rows'       => $n,
				'cols'       => $cols,
				'type'       => $kind['label'],
				'modified'   => (string) $t->created_at,
				'notes'      => $notes,
				'importable' => $importable,
				'reason'     => $reason,
			);
		}
		return $out;
	}

	/** Notes that can be known without reading the cells. */
	private function table_notes( $settings, $meta, $kind, $has_cond, $has_diag, $row_count ) {
		$notes = array();
		if ( is_array( $meta ) && ! empty( $meta['mergedCells'] ) ) {
			$notes[] = __( 'Merged cells are split; the value stays in the first cell.', 'nitida-tables' );
		}
		if ( $kind['snapshot'] ) {
			$notes[] = __( 'This table is fed from another source; its current rows are copied once and will not update.', 'nitida-tables' );
		}
		if ( is_array( $settings ) ) {
			if ( ! empty( $settings['elements']['head'] ) && isset( $settings['headerRowsCount'] ) && (int) $settings['headerRowsCount'] > 1 ) {
				$notes[] = __( 'Only the first header row becomes the header; the other header rows become normal rows.', 'nitida-tables' );
			}
			if ( ! empty( $settings['elements']['foot'] ) && ! empty( $settings['customFooter'] ) ) {
				$notes[] = __( 'Footer rows are kept as normal rows.', 'nitida-tables' );
			}
			if ( isset( $settings['designMode'] ) && 'custom' === $settings['designMode'] ) {
				$notes[] = __( 'Custom design and cell styles are not carried over.', 'nitida-tables' );
			}
		}
		if ( $has_cond ) {
			$notes[] = __( 'Conditional formatting is not carried over.', 'nitida-tables' );
		}
		if ( $has_diag ) {
			$notes[] = __( 'Charts are not carried over.', 'nitida-tables' );
		}
		if ( $row_count > \NitidaTables\Migrate::MAX_ROWS ) {
			/* translators: %d: row limit */
			$notes[] = sprintf( __( 'Only the first %d rows are copied.', 'nitida-tables' ), \NitidaTables\Migrate::MAX_ROWS );
		}
		return $notes;
	}

	/* ---------------------------------------------------------------------------------------------------------- */
	/* Reading                                                                                                    */
	/* ---------------------------------------------------------------------------------------------------------- */

	public function read( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id < 1 || ! $this->has_table( 'tables' ) || ! $this->has_table( 'rows' ) ) {
			return array( 'ok' => false, 'error' => __( 'The table could not be found.', 'nitida-tables' ) );
		}
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, table_type, settings, meta FROM `' . $this->tbl( 'tables' ) . '` WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $t ) {
			return array( 'ok' => false, 'error' => __( 'The table could not be found.', 'nitida-tables' ) );
		}
		$settings = self::parse_stored( $t->settings );
		$meta     = self::parse_stored( $t->meta );
		$kind     = self::kind( (string) $t->table_type, $settings );
		if ( 'woo' === $kind['kind'] || 'pricing' === $kind['kind'] ) {
			return array( 'ok' => false, 'error' => __( 'This kind of table cannot be moved.', 'nitida-tables' ) );
		}
		$max   = \NitidaTables\Migrate::MAX_ROWS;
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . $this->tbl( 'rows' ) . '` WHERE table_id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$raw   = $wpdb->get_col( $wpdb->prepare( 'SELECT data FROM `' . $this->tbl( 'rows' ) . '` WHERE table_id = %d ORDER BY id LIMIT %d', $id, $max ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$cells = array();
		foreach ( (array) $raw as $r ) { $cells[] = self::unpack_row( $r ); }
		$grid = self::grid( $cells );
		if ( ! $grid['data'] ) {
			return array( 'ok' => false, 'error' => __( 'The data could not be read.', 'nitida-tables' ) );
		}
		$cond  = $this->counts( 'conditions' );
		$diag  = $this->counts( 'diagrams' );
		$notes = $this->table_notes( $settings, $meta, $kind, isset( $cond[ $id ] ), isset( $diag[ $id ] ), $total );
		if ( $grid['formulas'] ) {
			$notes[] = __( 'Formulas are copied as their calculated values.', 'nitida-tables' );
		}
		if ( $grid['merged'] && ! in_array( __( 'Merged cells are split; the value stays in the first cell.', 'nitida-tables' ), $notes, true ) ) {
			$notes[] = __( 'Merged cells are split; the value stays in the first cell.', 'nitida-tables' );
		}
		if ( $grid['styled'] && ! in_array( __( 'Custom design and cell styles are not carried over.', 'nitida-tables' ), $notes, true ) ) {
			$notes[] = __( 'Custom design and cell styles are not carried over.', 'nitida-tables' );
		}
		if ( $grid['comments'] ) {
			$notes[] = __( 'Cell comments are not carried over.', 'nitida-tables' );
		}
		if ( $grid['hidden_cols'] ) {
			$notes[] = __( 'Hidden columns are left out.', 'nitida-tables' );
		}
		$head = self::has_head( $settings ) ? 1 : 0;
		return array(
			'ok'      => true,
			'name'    => (string) $t->title,
			'data'    => $grid['data'],
			'options' => array( 'table_head' => $head ),
			'notes'   => array_values( array_unique( $notes ) ),
		);
	}

	/* ---------------------------------------------------------------------------------------------------------- */
	/* Pure helpers (unit tested)                                                                                 */
	/* ---------------------------------------------------------------------------------------------------------- */

	/** Whether the table shows a header row. */
	public static function has_head( $settings ) {
		return is_array( $settings ) && isset( $settings['elements'] ) && is_array( $settings['elements'] ) && array_key_exists( 'head', $settings['elements'] );
	}

	/**
	 * Kind of a table from the table_type column and its settings.
	 *
	 * @return array{kind:string,label:string,snapshot:bool}
	 */
	public static function kind( $table_type, $settings ) {
		$type = is_array( $settings ) && ! empty( $settings['tableType'] ) ? (string) $settings['tableType'] : '';
		if ( 'woo_product_table' === $table_type || 'woo_product_table' === $type ) {
			return array( 'kind' => 'woo', 'label' => __( 'WooCommerce products', 'nitida-tables' ), 'snapshot' => false );
		}
		if ( 'pricing_table' === $table_type || 'pricing_table' === $type ) {
			return array( 'kind' => 'pricing', 'label' => __( 'Pricing table', 'nitida-tables' ), 'snapshot' => false );
		}
		$src = is_array( $settings ) && ! empty( $settings['sourceType'] ) ? (string) $settings['sourceType'] : 'manual';
		if ( is_array( $settings ) && isset( $settings['source']['database'] ) && 'on' === $settings['source']['database'] ) {
			$src = 'sql_query';
		}
		switch ( $src ) {
			case 'google_sheets':
				return array( 'kind' => 'data', 'label' => __( 'Google Sheets', 'nitida-tables' ), 'snapshot' => true );
			case 'sql_query':
				return array( 'kind' => 'data', 'label' => __( 'MySQL query', 'nitida-tables' ), 'snapshot' => true );
			case 'csv_excel':
				return array( 'kind' => 'data', 'label' => __( 'CSV/Excel file', 'nitida-tables' ), 'snapshot' => false );
		}
		return array( 'kind' => 'data', 'label' => __( 'Manual', 'nitida-tables' ), 'snapshot' => false );
	}

	/**
	 * Decodes a stored settings/meta/row string: entity-encoded or plain serialized PHP, never with classes.
	 *
	 * @return array|false
	 */
	public static function parse_stored( $raw ) {
		$s = (string) $raw;
		if ( '' === $s ) { return false; }
		$try = function ( $str ) {
			$v = @unserialize( $str, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			return $v;
		};
		foreach ( array( $s, htmlspecialchars_decode( $s, ENT_QUOTES ) ) as $cand ) {
			$v = $try( $cand );
			if ( is_array( $v ) ) { return $v; }
			if ( preg_match( '/^[aOs]:/', $cand ) ) {
				// Repair string lengths that went wrong after entity changes, as the plugin does.
				$fixed = preg_replace_callback( '/s:(\d+):"(.*?)";/s', function ( $m ) { return 's:' . strlen( $m[2] ) . ':"' . $m[2] . '";'; }, $cand );
				$v     = $try( (string) $fixed );
				if ( is_array( $v ) ) { return $v; }
			}
		}
		return false;
	}

	/**
	 * One stored row as a list of cells with long keys: data, calculatedValue, formattedValue, hidden, hiddenCell, type,
	 * formatType, meta, comment.
	 *
	 * @return array[]
	 */
	public static function unpack_row( $raw ) {
		$row = self::parse_stored( $raw );
		if ( ! is_array( $row ) || empty( $row['cells'] ) || ! is_array( $row['cells'] ) ) { return array(); }
		$short = array( 'd' => 'data', 'cv' => 'calculatedValue', 'fv' => 'formattedValue', 'h' => 'hidden', 'hc' => 'hiddenCell', 'ic' => 'invisibleCell', 't' => 'type', 'ft' => 'formatType', 'm' => 'meta', 'c' => 'comment' );
		$out   = array();
		foreach ( array_values( $row['cells'] ) as $cell ) {
			if ( ! is_array( $cell ) ) { $cell = array(); }
			$n = array();
			foreach ( $short as $k => $long ) {
				if ( array_key_exists( $k, $cell ) ) { $n[ $long ] = $cell[ $k ]; }
				elseif ( array_key_exists( $long, $cell ) ) { $n[ $long ] = $cell[ $long ]; }
			}
			$out[] = $n;
		}
		return $out;
	}

	/** Entity-decodes a stored cell string once and removes scripts and event handlers. */
	public static function decode( $v ) {
		if ( is_array( $v ) ) { $v = isset( $v['value'] ) ? $v['value'] : ''; }
		$s = (string) $v;
		if ( '' === $s ) { return ''; }
		if ( false !== strpos( $s, '%3C' ) ) { $s = urldecode( $s ); }
		$s = html_entity_decode( htmlspecialchars_decode( $s, ENT_QUOTES ), ENT_QUOTES, 'UTF-8' );
		return self::clean( $s );
	}

	/** Drops script-like elements, inline event handlers and javascript: links. */
	public static function clean( $html ) {
		$html = (string) $html;
		if ( false === strpos( $html, '<' ) ) { return $html; }
		$html = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$html = preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*/?>#i', '', (string) $html );
		$html = preg_replace( '#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', (string) $html );
		$html = preg_replace( '#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1=$2#$2', (string) $html );
		return (string) $html;
	}

	/**
	 * The text a cell shows: the calculated value of a formula, the formatted value of a number/date cell, else its data.
	 *
	 * @param array $cell A cell with long keys.
	 * @return array{0:string,1:bool} Text and whether it came from a formula.
	 */
	public static function cell_value( array $cell ) {
		$d = isset( $cell['data'] ) ? self::decode( $cell['data'] ) : '';
		if ( ! empty( $cell['hidden'] ) ) { return array( '', false ); }
		if ( '' !== $d && '=' === $d[0] ) {
			$cv = isset( $cell['calculatedValue'] ) ? self::decode( $cell['calculatedValue'] ) : '';
			if ( '' === $cv && isset( $cell['formattedValue'] ) ) { $cv = self::decode( $cell['formattedValue'] ); }
			return array( $cv, true );
		}
		if ( 0 === strpos( $d, '`=' ) ) { return array( substr( $d, 1 ), false ); }
		$type = isset( $cell['type'] ) ? (string) $cell['type'] : '';
		$ft   = isset( $cell['formatType'] ) ? (string) $cell['formatType'] : '';
		if ( false === strpos( $d, '<' ) && ( ( '' !== $type && 'text' !== $type ) || '' !== $ft ) && isset( $cell['formattedValue'] ) && '' !== (string) $cell['formattedValue'] ) {
			return array( self::decode( $cell['formattedValue'] ), false );
		}
		return array( $d, false );
	}

	/**
	 * Turns unpacked rows into a rectangular list of strings.
	 *
	 * @param array[] $rows Rows of cells (see unpack_row()).
	 * @return array{data:array,formulas:bool,merged:bool,styled:bool,comments:bool,hidden_cols:bool}
	 */
	public static function grid( array $rows ) {
		$res   = array( 'data' => array(), 'formulas' => false, 'merged' => false, 'styled' => false, 'comments' => false, 'hidden_cols' => false );
		$width = 0;
		foreach ( $rows as $r ) { $width = max( $width, count( $r ) ); }
		if ( $width < 1 ) { return $res; }
		$hidden_col = array_fill( 0, $width, true );
		foreach ( $rows as $r ) {
			$line = array();
			for ( $i = 0; $i < $width; $i++ ) {
				$cell = isset( $r[ $i ] ) ? $r[ $i ] : array();
				if ( empty( $cell['hiddenCell'] ) ) { $hidden_col[ $i ] = false; }
				if ( ! empty( $cell['hidden'] ) ) { $res['merged'] = true; }
				if ( ! empty( $cell['meta'] ) ) { $res['styled'] = true; }
				if ( ! empty( $cell['comment'] ) ) { $res['comments'] = true; }
				list( $text, $formula ) = self::cell_value( $cell );
				if ( $formula ) { $res['formulas'] = true; }
				$line[] = $text;
			}
			$res['data'][] = $line;
		}
		if ( in_array( true, $hidden_col, true ) && in_array( false, $hidden_col, true ) ) {
			$res['hidden_cols'] = true;
			foreach ( $res['data'] as &$line ) {
				foreach ( $hidden_col as $i => $h ) { if ( $h ) { unset( $line[ $i ] ); } }
				$line = array_values( $line );
			}
			unset( $line );
		}
		return $res;
	}
}
