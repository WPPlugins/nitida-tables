<?php
/**
 * TablePress: tables are posts of type "tablepress_table" (JSON rows in post_content), listed in the
 * "tablepress_tables" option. Numbers are kept, so [table id=N] keeps working with Nitida Tables.
 *
 * @package NitidaTables
 */

namespace NitidaTables\Migrate;

use NitidaTables\Importer;
use NitidaTables\Store;

defined( 'ABSPATH' ) || exit;

/**
 * TablePress source.
 */
final class TablePress extends Source {

	public function key() {
		return 'tablepress';
	}

	public function label() {
		return 'TablePress';
	}

	public function plugin() {
		return 'tablepress/tablepress.php';
	}

	public function present() {
		return (bool) Importer::tablepress_map()['map'];
	}

	public function keep_ids() {
		return true;
	}

	public function shortcodes() {
		return array( 'table' );
	}

	public function blocks() {
		return array( 'tablepress/table' => 'id' );
	}

	public function advice() {
		return __( 'Tables keep their numbers, so [table id=N] shortcodes show the Nitida copies without editing posts. Afterwards deactivate TablePress but do not delete it: deleting TablePress also deletes its tables.', 'nitida-tables' );
	}

	public function tables() {
		$out = array();
		foreach ( Importer::tablepress_map()['map'] as $id => $pid ) {
			$p = get_post( $pid );
			if ( ! $p ) { continue; }
			$data  = Store::normalize_data( json_decode( (string) $p->post_content, true ) );
			$opt   = json_decode( (string) get_post_meta( $pid, '_tablepress_table_options', true ), true );
			$notes = array();
			if ( is_array( $opt ) && ! empty( $opt['print_name'] ) ) {
				$notes[] = __( 'The table name shown above the table is not carried over; add it as a heading in the post if you need it.', 'nitida-tables' );
			}
			// Merged cells (#colspan# / #rowspan#) are kept as they are: Nitida Tables reads the same placeholders.
			foreach ( $data as $row ) {
				foreach ( $row as $cell ) {
					if ( 0 === strpos( ltrim( (string) $cell ), '=' ) ) {
						$notes[] = __( 'Formulas are calculated by Nitida Tables; check the results in the preview.', 'nitida-tables' );
						break 2;
					}
				}
			}
			$importable = true;
			$reason     = '';
			$tid        = (int) $id;
			if ( Store::exists( $tid ) ) {
				$t = Store::get( $tid );
				if ( $t && $t['name'] !== (string) $p->post_title && ! isset( \NitidaTables\Migrate::mapped( 'tablepress' )[ (string) $id ] ) ) {
					$importable = false;
					/* translators: %d: table number */
					$reason = sprintf( __( 'Nitida table %d already uses this number for another table.', 'nitida-tables' ), $tid );
				}
			}
			$out[] = array(
				'id'         => (string) $id,
				'name'       => (string) $p->post_title,
				'rows'       => count( $data ),
				'cols'       => count( $data[0] ),
				'type'       => __( 'Manual', 'nitida-tables' ),
				'modified'   => (string) $p->post_modified,
				'notes'      => $notes,
				'importable' => $importable,
				'reason'     => $reason,
			);
		}
		return $out;
	}

	public function read( $id ) {
		$map = Importer::tablepress_map()['map'];
		$pid = isset( $map[ (int) $id ] ) ? (int) $map[ (int) $id ] : 0;
		$p   = $pid ? get_post( $pid ) : null;
		if ( ! $p ) {
			return array( 'ok' => false, 'error' => __( 'The TablePress table is missing.', 'nitida-tables' ) );
		}
		$data = json_decode( (string) $p->post_content, true );
		if ( ! is_array( $data ) || ! $data ) {
			return array( 'ok' => false, 'error' => __( 'The data could not be read.', 'nitida-tables' ) );
		}
		$data = Store::normalize_data( $data );
		foreach ( $data as &$row ) {
			$row = array_map( function ( $c ) { return in_array( $c, array( '#colspan#', '#rowspan#' ), true ) ? '' : $c; }, $row );
		}
		unset( $row );
		$hl  = array_map( 'intval', (array) apply_filters( 'nitida_tables_import_highlight_ids', array() ) );
		return array(
			'ok'          => true,
			'name'        => (string) $p->post_title,
			'description' => trim( (string) $p->post_excerpt ),
			'data'        => $data,
			'visibility'  => json_decode( (string) get_post_meta( $pid, '_tablepress_table_visibility', true ), true ),
			'options'     => Importer::tablepress_options( json_decode( (string) get_post_meta( $pid, '_tablepress_table_options', true ), true ), in_array( (int) $id, $hl, true ) ),
		);
	}
}
