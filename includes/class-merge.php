<?php
/**
 * Merged cells. Storage is TablePress compatible and needs no schema change: the content of a merged block is in
 * its top-left "anchor" cell; the cells the block covers hold a placeholder.
 *
 * - #colspan# covered, merged with the cell to the left
 * - #rowspan# covered, merged with the cell above
 * - #span#    covered by both (the lower-right part of a block); accepted when reading
 *
 * Our writers put #colspan# in the covered cells of the anchor's row and #rowspan# in every covered cell of the lower
 * rows. A block never crosses from the header row into the body.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Reads merged-cell placeholders.
 */
final class Merge {

	const COL  = '#colspan#';
	const ROW  = '#rowspan#';
	const BOTH = '#span#';

	/** Is the cell one of the three placeholders? */
	public static function is_placeholder( $cell ) {
		if ( ! is_string( $cell ) ) { return false; }
		$c = trim( $cell );
		return self::COL === $c || self::ROW === $c || self::BOTH === $c;
	}

	/** Does the data hold any placeholder at all? */
	public static function has_any( array $data ) {
		foreach ( $data as $row ) {
			foreach ( (array) $row as $cell ) {
				if ( self::is_placeholder( $cell ) ) { return true; }
			}
		}
		return false;
	}

	private static function kind( $cell ) {
		return is_string( $cell ) ? trim( $cell ) : '';
	}

	/**
	 * Spans of the visible grid. $rows and $cols are the visible data indexes in display order; $head_split means the
	 * first entry of $rows is the header row and no block crosses from it into the body.
	 *
	 * Only merged blocks are listed as anchors. A placeholder without a visible anchor is an ordinary (empty) cell.
	 * Hidden rows and columns are skipped: they neither count nor break a span.
	 *
	 * @param array $data       Data (rows of cells).
	 * @param int[] $rows       Visible data row indexes.
	 * @param int[] $cols       Visible data column indexes.
	 * @param bool  $head_split First row is the header.
	 * @return array{anchors:array,covered:array} anchors[r][c] = [rs, cs]; covered[r][c] = [anchor row, anchor col].
	 */
	public static function spans( array $data, array $rows, array $cols, $head_split = false ) {
		$rows    = array_values( $rows );
		$cols    = array_values( $cols );
		$anchors = array();
		$covered = array();
		$nr      = count( $rows );
		$nc      = count( $cols );
		$cell    = function ( $r, $c ) use ( $data ) { return isset( $data[ $r ][ $c ] ) ? self::kind( $data[ $r ][ $c ] ) : ''; };
		foreach ( $rows as $ri => $r ) {
			foreach ( $cols as $ci => $c ) {
				if ( isset( $covered[ $r ][ $c ] ) ) { continue; }
				$k = $cell( $r, $c );
				if ( self::COL === $k || self::ROW === $k || self::BOTH === $k ) { continue; } // Orphan: an ordinary empty cell.
				$cs = 1;
				while ( $ci + $cs < $nc ) {
					$kk = $cell( $r, $cols[ $ci + $cs ] );
					if ( self::COL !== $kk && self::BOTH !== $kk ) { break; }
					$cs++;
				}
				$rs = 1;
				if ( ! ( $head_split && 0 === $ri ) ) {
					while ( $ri + $rs < $nr ) {
						$rr = $rows[ $ri + $rs ];
						$k0 = $cell( $rr, $c );
						if ( self::ROW !== $k0 && self::BOTH !== $k0 ) { break; }
						$ok = true;
						for ( $j = 1; $j < $cs; $j++ ) {
							if ( ! self::is_placeholder( $cell( $rr, $cols[ $ci + $j ] ) ) ) { $ok = false; break; }
						}
						if ( ! $ok ) { break; }
						$rs++;
					}
				}
				if ( 1 === $rs && 1 === $cs ) { continue; }
				$anchors[ $r ][ $c ] = array( 'rs' => $rs, 'cs' => $cs );
				for ( $dr = 0; $dr < $rs; $dr++ ) {
					for ( $dc = 0; $dc < $cs; $dc++ ) {
						if ( 0 === $dr && 0 === $dc ) { continue; }
						$covered[ $rows[ $ri + $dr ] ][ $cols[ $ci + $dc ] ] = array( $r, $c );
					}
				}
			}
		}
		return array( 'anchors' => $anchors, 'covered' => $covered );
	}

	/**
	 * Data with the placeholders replaced, using the whole grid: 'copy' gives a covered cell its anchor's value,
	 * 'empty' gives it ''. A placeholder without an anchor becomes ''.
	 */
	public static function flatten( array $data, $mode = 'copy' ) {
		$copy = 'copy' === $mode;
		$out  = array();
		foreach ( $data as $r => $row ) {
			foreach ( (array) $row as $c => $cell ) {
				if ( ! self::is_placeholder( $cell ) ) { $out[ $r ][ $c ] = $cell; continue; }
				$v = '';
				if ( $copy ) {
					$rr = $r;
					$cc = $c;
					for ( $guard = 0; $guard < 100000; $guard++ ) {
						$k = isset( $data[ $rr ][ $cc ] ) ? self::kind( $data[ $rr ][ $cc ] ) : null;
						if ( null === $k ) { break; }
						if ( self::COL === $k ) { $cc--; continue; }
						if ( self::ROW === $k || self::BOTH === $k ) { $rr--; continue; }
						$v = (string) $data[ $rr ][ $cc ];
						break;
					}
				}
				$out[ $r ][ $c ] = $v;
			}
		}
		return $out;
	}

	/** Is any body row (after the header row when $head) covered by a vertical span? */
	public static function has_body_rowspan( array $data, $head = true ) {
		$start = $head ? 1 : 0;
		foreach ( $data as $r => $row ) {
			if ( $r <= $start - 1 || $r === $start ) { continue; } // The first body row has nothing above it inside the body.
			foreach ( (array) $row as $cell ) {
				$k = self::kind( $cell );
				if ( self::ROW === $k || self::BOTH === $k ) { return true; }
			}
		}
		return false;
	}
}
