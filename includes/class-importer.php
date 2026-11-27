<?php
/**
 * Importers and exporters: CSV, HTML, XLSX, JSON, pasted text and TablePress.
 *
 * Every parser returns a rectangular 2D array of strings (see Store::normalize_data()) or a WP_Error.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-merge.php';

/**
 * Parsers and builders. All methods are static.
 */
final class Importer {

	const MAX_BYTES = 5242880; // 5 MB.
	const MAX_ROWS  = 5000;
	const MAX_COLS  = 200;

	const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/** Truncates to the row and column limits and normalizes. */
	private static function finish( array $rows ) {
		$rows = array_slice( $rows, 0, self::MAX_ROWS );
		foreach ( $rows as $k => $r ) {
			$rows[ $k ] = array_slice( array_values( (array) $r ), 0, self::MAX_COLS );
		}
		return Store::normalize_data( $rows );
	}

	private static function error( $code, $message ) {
		return new \WP_Error( 'nitida_tables_' . $code, $message );
	}

	/* ---------------------------------------------------------------------
	 * CSV / TSV
	 * ------------------------------------------------------------------ */

	/** Picks tab, semicolon or comma from the first line (delimiters inside quotes are ignored). */
	public static function detect_delimiter( $text ) {
		$cnt = array( "\t" => 0, ';' => 0, ',' => 0 );
		$q   = false;
		$len = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( '"' === $ch ) {
				$q = ! $q;
			} elseif ( ! $q && ( "\n" === $ch || "\r" === $ch ) ) {
				break;
			} elseif ( ! $q && isset( $cnt[ $ch ] ) ) {
				$cnt[ $ch ]++;
			}
		}
		$best = ',';
		$max  = 0;
		foreach ( array( "\t", ';', ',' ) as $d ) { // Priority on ties: tab, semicolon, comma.
			if ( $cnt[ $d ] > $max ) { $max = $cnt[ $d ]; $best = $d; }
		}
		return $best;
	}

	/**
	 * Parses CSV (RFC 4180 quoting, CRLF, BOM, multiline cells).
	 *
	 * @param string      $text  CSV text.
	 * @param string|null $delim Delimiter, or null to detect it.
	 * @return array
	 */
	public static function parse_csv( $text, $delim = null ) {
		$text = (string) $text;
		if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) { $text = substr( $text, 3 ); }
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		if ( null === $delim || '' === $delim ) { $delim = self::detect_delimiter( $text ); }
		$rows = array();
		$row  = array();
		$cell = '';
		$q    = false;
		$len  = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( $q ) {
				if ( '"' === $ch ) {
					if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) { $cell .= '"'; $i++; } else { $q = false; }
				} else {
					$cell .= $ch;
				}
			} elseif ( '"' === $ch && '' === $cell ) {
				$q = true;
			} elseif ( $ch === $delim ) {
				$row[] = $cell;
				$cell  = '';
			} elseif ( "\n" === $ch ) {
				$row[]  = $cell;
				$rows[] = $row;
				$row    = array();
				$cell   = '';
			} else {
				$cell .= $ch;
			}
			if ( count( $rows ) > self::MAX_ROWS + 1 ) { break; }
		}
		if ( '' !== $cell || $row ) { $row[] = $cell; $rows[] = $row; }
		// Drop trailing empty lines.
		while ( $rows ) {
			$last = end( $rows );
			if ( 1 === count( $last ) && '' === $last[0] ) { array_pop( $rows ); } else { break; }
		}
		return self::finish( $rows );
	}

	/** CSV text for a table (quotes cells when needed, CRLF line ends). */
	public static function csv_build( array $data, $delim = ',' ) {
		$out = '';
		foreach ( $data as $row ) {
			$cells = array();
			foreach ( (array) $row as $c ) {
				$c       = (string) $c;
				$cells[] = ( false !== strpbrk( $c, $delim . "\"\n\r" ) ) ? '"' . str_replace( '"', '""', $c ) . '"' : $c;
			}
			$out .= implode( $delim, $cells ) . "\r\n";
		}
		return $out;
	}

	/** Pretty JSON 2D array. */
	public static function json_build( array $data ) {
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		$json  = json_encode( array_values( $data ), $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return false === $json ? '[]' : $json;
	}

	/* ---------------------------------------------------------------------
	 * HTML
	 * ------------------------------------------------------------------ */

	/** Loads HTML into a DOMDocument as UTF-8 without warnings. */
	private static function load_dom( $html ) {
		if ( ! class_exists( '\DOMDocument' ) ) { return null; }
		$prev = libxml_use_internal_errors( true );
		$doc  = new \DOMDocument();
		$ok   = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $ok ? $doc : null;
	}

	/** Only http(s), mailto, tel, relative and fragment links survive. */
	private static function safe_url( $url ) {
		$url = trim( preg_replace( '/[\x00-\x20\x7F]+/', '', (string) $url ) );
		if ( '' === $url ) { return ''; }
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $url, $m ) && ! in_array( strtolower( $m[1] ), array( 'http', 'https', 'mailto', 'tel' ), true ) ) { return ''; }
		return $url;
	}

	/** Cell inner HTML reduced to links, strong, em, br and code. */
	private static function clean_node( \DOMNode $node ) {
		$out = '';
		foreach ( $node->childNodes as $ch ) {
			if ( XML_TEXT_NODE === $ch->nodeType || XML_CDATA_SECTION_NODE === $ch->nodeType ) {
				$out .= htmlspecialchars( $ch->nodeValue, ENT_NOQUOTES, 'UTF-8' );
			} elseif ( XML_ELEMENT_NODE === $ch->nodeType ) {
				$name = strtolower( $ch->nodeName );
				if ( in_array( $name, array( 'script', 'style', 'template' ), true ) ) { continue; }
				$inner = self::clean_node( $ch );
				if ( 'br' === $name ) {
					$out .= '<br>';
				} elseif ( 'a' === $name ) {
					$href = self::safe_url( $ch->getAttribute( 'href' ) );
					$out .= '' !== $href ? '<a href="' . htmlspecialchars( $href, ENT_QUOTES, 'UTF-8' ) . '">' . $inner . '</a>' : $inner;
				} elseif ( in_array( $name, array( 'strong', 'b' ), true ) ) {
					$out .= '' !== trim( $inner ) ? '<strong>' . $inner . '</strong>' : $inner;
				} elseif ( in_array( $name, array( 'em', 'i' ), true ) ) {
					$out .= '' !== trim( $inner ) ? '<em>' . $inner . '</em>' : $inner;
				} elseif ( 'code' === $name ) {
					$out .= '' !== trim( $inner ) ? '<code>' . $inner . '</code>' : $inner;
				} else {
					$out .= self::styled( $ch, $inner );
				}
			}
		}
		return $out;
	}

	/** Bold and italic set with inline styles (Google Sheets, some web pages) become <strong> and <em>. */
	private static function styled( \DOMNode $el, $inner ) {
		if ( '' === trim( (string) preg_replace( '/<[^>]*>/', '', $inner ) ) || ! ( $el instanceof \DOMElement ) ) { return $inner; }
		$st = strtolower( (string) $el->getAttribute( 'style' ) );
		if ( '' === $st ) { return $inner; }
		if ( preg_match( '/font-style\s*:\s*italic/', $st ) && false === strpos( $inner, '<em>' ) ) { $inner = '<em>' . $inner . '</em>'; }
		if ( preg_match( '/font-weight\s*:\s*(bold|[6-9]00)/', $st ) && false === strpos( $inner, '<strong>' ) ) { $inner = '<strong>' . $inner . '</strong>'; }
		return $inner;
	}

	private static function clean_cell( \DOMNode $cell ) {
		$s = self::styled( $cell, self::clean_node( $cell ) );
		$s = preg_replace( '/\s+/u', ' ', $s );
		$s = preg_replace( '/\s*<br>\s*/', '<br>', (string) $s );
		return trim( (string) $s );
	}

	/** Matrix for one <table> element (colspan expanded, rowspan filled with empty cells). */
	private static function table_matrix( \DOMElement $table ) {
		$grid = array();
		$r    = 0;
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$anc = $tr->parentNode;
			while ( $anc && ( XML_ELEMENT_NODE !== $anc->nodeType || 'table' !== strtolower( $anc->nodeName ) ) ) { $anc = $anc->parentNode; }
			if ( $anc !== $table ) { continue; } // Row of a nested table.
			if ( $r >= self::MAX_ROWS ) { break; }
			if ( ! isset( $grid[ $r ] ) ) { $grid[ $r ] = array(); }
			$c = 0;
			foreach ( $tr->childNodes as $cell ) {
				if ( XML_ELEMENT_NODE !== $cell->nodeType || ! in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) { continue; }
				while ( isset( $grid[ $r ][ $c ] ) ) { $c++; }
				$cs = max( 1, min( self::MAX_COLS, (int) $cell->getAttribute( 'colspan' ) ) );
				$rs = max( 1, min( self::MAX_ROWS, (int) $cell->getAttribute( 'rowspan' ) ) );
				$tx = self::clean_cell( $cell );
				for ( $dr = 0; $dr < $rs && $r + $dr < self::MAX_ROWS; $dr++ ) {
					for ( $dc = 0; $dc < $cs; $dc++ ) {
						if ( 0 === $dr && 0 === $dc ) { $v = $tx; }
						else { $v = 0 === $dr ? Merge::COL : Merge::ROW; } // Merged cells keep placeholders (see Merge).
						$grid[ $r + $dr ][ $c + $dc ] = $v;
					}
				}
				$c += $cs;
			}
			$r++;
		}
		if ( ! $grid ) { return array(); }
		ksort( $grid );
		$out = array();
		foreach ( $grid as $row ) {
			$max = $row ? max( array_keys( $row ) ) : -1;
			$o   = array();
			for ( $i = 0; $i <= $max; $i++ ) { $o[] = isset( $row[ $i ] ) ? $row[ $i ] : ''; }
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * All tables found in an HTML string.
	 *
	 * @return array[] List of 2D arrays (tables without rows are skipped).
	 */
	public static function html_tables( $html ) {
		$doc = self::load_dom( (string) $html );
		if ( ! $doc ) { return array(); }
		$out = array();
		foreach ( $doc->getElementsByTagName( 'table' ) as $t ) {
			$m = self::table_matrix( $t );
			if ( $m ) { $out[] = self::plain_header( self::finish( $m ) ); }
		}
		return $out;
	}

	/**
	 * Spreadsheets copy the header row as bold text. The header row is bold on the site anyway, so a header row whose
	 * filled cells are all fully bold loses the extra <strong>.
	 */
	public static function plain_header( array $rows ) {
		if ( ! $rows ) { return $rows; }
		$filled = 0;
		foreach ( $rows[0] as $c ) {
			if ( '' === $c || Merge::is_placeholder( $c ) ) { continue; }
			if ( ! preg_match( '#^<strong>(.*)</strong>$#s', $c ) ) { return $rows; }
			$filled++;
		}
		if ( ! $filled ) { return $rows; }
		foreach ( $rows[0] as $i => $c ) {
			if ( '' !== $c && ! Merge::is_placeholder( $c ) ) { $rows[0][ $i ] = preg_replace( '#^<strong>(.*)</strong>$#s', '$1', $c ); }
		}
		return $rows;
	}

	/** The Nth table of an HTML string. */
	public static function parse_html( $html, $index = 0 ) {
		if ( ! class_exists( '\DOMDocument' ) ) { return self::error( 'no_dom', __( 'The PHP DOM extension is required to import HTML.', 'nitida-tables' ) ); }
		$all = self::html_tables( $html );
		$i   = (int) $index;
		if ( ! isset( $all[ $i ] ) ) { return self::error( 'no_table', __( 'No table was found in the HTML.', 'nitida-tables' ) ); }
		return $all[ $i ];
	}

	/* ---------------------------------------------------------------------
	 * JSON
	 * ------------------------------------------------------------------ */

	private static function is_list( array $a ) {
		return array_keys( $a ) === range( 0, count( $a ) - 1 ) || ! $a;
	}

	private static function json_cell( $v ) {
		if ( null === $v ) { return ''; }
		if ( is_bool( $v ) ) { return $v ? 'true' : 'false'; }
		if ( is_scalar( $v ) ) { return (string) $v; }
		$j = json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return false === $j ? '' : $j;
	}

	/** A 2D array, an array of objects, or {"data":[...]}. */
	public static function parse_json( $text ) {
		$text = (string) $text;
		if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) { $text = substr( $text, 3 ); }
		$dec = json_decode( $text, true );
		if ( null === $dec || ! is_array( $dec ) ) { return self::error( 'bad_json', __( 'The JSON could not be read.', 'nitida-tables' ) ); }
		if ( ! self::is_list( $dec ) && isset( $dec['data'] ) && is_array( $dec['data'] ) ) { $dec = $dec['data']; }
		if ( ! self::is_list( $dec ) ) { $dec = array( $dec ); } // A single object is one record.
		if ( ! $dec ) { return self::error( 'empty', __( 'The JSON contains no rows.', 'nitida-tables' ) ); }
		$objects = false;
		foreach ( $dec as $row ) {
			if ( is_array( $row ) && ! self::is_list( $row ) ) { $objects = true; break; }
		}
		$rows = array();
		if ( $objects ) {
			$keys = array();
			foreach ( $dec as $row ) {
				if ( is_array( $row ) ) {
					foreach ( array_keys( $row ) as $k ) {
						if ( ! in_array( (string) $k, $keys, true ) ) { $keys[] = (string) $k; }
					}
				}
			}
			$rows[] = $keys;
			foreach ( $dec as $row ) {
				$line = array();
				foreach ( $keys as $k ) { $line[] = ( is_array( $row ) && array_key_exists( $k, $row ) ) ? self::json_cell( $row[ $k ] ) : ''; }
				$rows[] = $line;
			}
		} else {
			foreach ( $dec as $row ) {
				$rows[] = is_array( $row ) ? array_map( array( __CLASS__, 'json_cell' ), $row ) : array( self::json_cell( $row ) );
			}
		}
		return self::finish( $rows );
	}

	/* ---------------------------------------------------------------------
	 * Pasted text
	 * ------------------------------------------------------------------ */

	/** Detects HTML, JSON or CSV/TSV. */
	public static function parse_text( $text ) {
		$text = (string) $text;
		if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) { $text = substr( $text, 3 ); }
		$trim = ltrim( $text );
		if ( '' === trim( $text ) ) { return self::error( 'empty', __( 'There is nothing to import.', 'nitida-tables' ) ); }
		if ( '<' === $trim[0] && false !== stripos( $trim, '<table' ) ) {
			return self::parse_html( $trim, 0 );
		}
		if ( '[' === $trim[0] || '{' === $trim[0] ) {
			$j = json_decode( $trim, true );
			if ( is_array( $j ) ) {
				$r = self::parse_json( $trim );
				if ( ! is_wp_error( $r ) ) { return $r; }
			}
		}
		return self::parse_csv( $text );
	}

	/* ---------------------------------------------------------------------
	 * Upload
	 * ------------------------------------------------------------------ */

	/** Converts file bytes to UTF-8. */
	public static function to_utf8( $s ) {
		$s = (string) $s;
		if ( 0 === strpos( $s, "\xFF\xFE" ) ) { return mb_convert_encoding( substr( $s, 2 ), 'UTF-8', 'UTF-16LE' ); }
		if ( 0 === strpos( $s, "\xFE\xFF" ) ) { return mb_convert_encoding( substr( $s, 2 ), 'UTF-8', 'UTF-16BE' ); }
		if ( mb_check_encoding( $s, 'UTF-8' ) ) { return $s; }
		// Turkish letters (G, I, S with marks) sit where Windows-1252 has rare Icelandic letters, so prefer Turkish when they appear.
		if ( preg_match( '/[\xD0\xDD\xDE\xF0\xFD\xFE]/', $s ) ) { return mb_convert_encoding( $s, 'UTF-8', 'ISO-8859-9' ); }
		$enc = mb_detect_encoding( $s, array( 'UTF-8', 'Windows-1252', 'ISO-8859-9' ), true );
		return mb_convert_encoding( $s, 'UTF-8', $enc ? $enc : 'ISO-8859-1' );
	}

	/** Parses an uploaded file by its extension. */
	public static function parse_upload( $tmp_path, $original_filename ) {
		if ( ! is_readable( $tmp_path ) ) { return self::error( 'unreadable', __( 'The uploaded file could not be read.', 'nitida-tables' ) ); }
		clearstatcache( true, $tmp_path );
		if ( filesize( $tmp_path ) > self::MAX_BYTES ) { return self::error( 'too_big', __( 'The file is larger than 5 MB.', 'nitida-tables' ) ); }
		$ext = strtolower( pathinfo( (string) $original_filename, PATHINFO_EXTENSION ) );
		if ( 'xlsx' === $ext ) { return self::parse_xlsx( $tmp_path ); }
		if ( ! in_array( $ext, array( 'csv', 'tsv', 'txt', 'html', 'htm', 'json' ), true ) ) {
			return self::error( 'bad_type', __( 'Unsupported file type. Use CSV, TSV, XLSX, HTML or JSON.', 'nitida-tables' ) );
		}
		$raw = file_get_contents( $tmp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw || '' === trim( $raw ) ) { return self::error( 'empty', __( 'The file is empty.', 'nitida-tables' ) ); }
		$raw = self::to_utf8( $raw );
		switch ( $ext ) {
			case 'html':
			case 'htm':
				return self::parse_html( $raw, 0 );
			case 'json':
				return self::parse_json( $raw );
			case 'tsv':
				return self::parse_csv( $raw, "\t" );
			default:
				return self::parse_csv( $raw );
		}
	}

	/* ---------------------------------------------------------------------
	 * XLSX
	 * ------------------------------------------------------------------ */

	private static function load_xml_part( \ZipArchive $zip, $name ) {
		$st = $zip->statName( $name );
		if ( ! $st || $st['size'] > 50 * 1024 * 1024 ) { return null; }
		$xml = $zip->getFromName( $name );
		if ( false === $xml || '' === $xml ) { return null; }
		$prev = libxml_use_internal_errors( true );
		$doc  = new \DOMDocument();
		$ok   = $doc->loadXML( $xml, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $ok ? $doc : null;
	}

	/** Concatenated text of an <si> or <is> element (plain and rich text runs, no phonetic runs). */
	private static function si_text( \DOMElement $si ) {
		$s = '';
		foreach ( $si->childNodes as $n ) {
			if ( XML_ELEMENT_NODE !== $n->nodeType ) { continue; }
			if ( 't' === $n->localName ) {
				$s .= $n->textContent;
			} elseif ( 'r' === $n->localName ) {
				foreach ( $n->childNodes as $t ) {
					if ( XML_ELEMENT_NODE === $t->nodeType && 't' === $t->localName ) { $s .= $t->textContent; }
				}
			}
		}
		return $s;
	}

	/** Which cell style indexes are dates. */
	private static function xlsx_date_styles( ?\DOMDocument $doc ) {
		$out = array();
		if ( ! $doc ) { return $out; }
		$custom = array();
		foreach ( $doc->getElementsByTagNameNS( '*', 'numFmt' ) as $nf ) {
			$custom[ (int) $nf->getAttribute( 'numFmtId' ) ] = (string) $nf->getAttribute( 'formatCode' );
		}
		$xfs = null;
		foreach ( $doc->getElementsByTagNameNS( '*', 'cellXfs' ) as $x ) { $xfs = $x; break; }
		if ( ! $xfs ) { return $out; }
		$i = 0;
		foreach ( $xfs->childNodes as $xf ) {
			if ( XML_ELEMENT_NODE !== $xf->nodeType || 'xf' !== $xf->localName ) { continue; }
			$id   = (int) $xf->getAttribute( 'numFmtId' );
			$date = ( $id >= 14 && $id <= 22 ) || ( $id >= 45 && $id <= 47 );
			if ( ! $date && isset( $custom[ $id ] ) ) {
				$f = preg_replace( '/"[^"]*"|\[[^\]]*\]|\\\\.|_.|\*./', '', $custom[ $id ] );
				if ( 'general' !== strtolower( trim( (string) $f ) ) ) { $date = (bool) preg_match( '/[dmy]/i', (string) $f ); }
			}
			if ( $date ) { $out[ $i ] = true; }
			$i++;
		}
		return $out;
	}

	private static function col_index( $letters ) {
		$n = 0;
		$l = strlen( $letters );
		for ( $i = 0; $i < $l; $i++ ) { $n = $n * 26 + ( ord( $letters[ $i ] ) - 64 ); }
		return $n - 1;
	}

	/** First worksheet of an .xlsx file. */
	public static function parse_xlsx( $path ) {
		if ( ! class_exists( '\ZipArchive' ) ) { return self::error( 'no_zip', __( 'The PHP zip extension is required to import XLSX files.', 'nitida-tables' ) ); }
		if ( ! is_readable( $path ) ) { return self::error( 'unreadable', __( 'The uploaded file could not be read.', 'nitida-tables' ) ); }
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path ) ) { return self::error( 'bad_xlsx', __( 'This is not a valid XLSX file.', 'nitida-tables' ) ); }
		$wb = self::load_xml_part( $zip, 'xl/workbook.xml' );
		if ( ! $wb ) { $zip->close(); return self::error( 'bad_xlsx', __( 'This is not a valid XLSX file.', 'nitida-tables' ) ); }

		// Resolve the first sheet.
		$sheet_path = '';
		$first      = null;
		foreach ( $wb->getElementsByTagNameNS( '*', 'sheet' ) as $s ) { $first = $s; break; }
		if ( $first ) {
			$rid  = $first->getAttributeNS( self::NS_REL, 'id' );
			$rels = self::load_xml_part( $zip, 'xl/_rels/workbook.xml.rels' );
			if ( $rels && '' !== $rid ) {
				foreach ( $rels->getElementsByTagNameNS( '*', 'Relationship' ) as $rel ) {
					if ( $rel->getAttribute( 'Id' ) === $rid ) {
						$t          = (string) $rel->getAttribute( 'Target' );
						$sheet_path = ( '/' === substr( $t, 0, 1 ) ) ? ltrim( $t, '/' ) : 'xl/' . $t;
						break;
					}
				}
			}
		}
		if ( '' === $sheet_path || false === $zip->locateName( $sheet_path ) ) { $sheet_path = 'xl/worksheets/sheet1.xml'; }
		$sheet = self::load_xml_part( $zip, $sheet_path );
		if ( ! $sheet ) { $zip->close(); return self::error( 'bad_xlsx', __( 'This is not a valid XLSX file.', 'nitida-tables' ) ); }

		// Shared strings.
		$shared = array();
		$ss     = self::load_xml_part( $zip, 'xl/sharedStrings.xml' );
		if ( $ss ) {
			foreach ( $ss->getElementsByTagNameNS( '*', 'si' ) as $si ) { $shared[] = self::si_text( $si ); }
		}
		$dates = self::xlsx_date_styles( self::load_xml_part( $zip, 'xl/styles.xml' ) );
		$zip->close();

		$rows = array();
		$next = 0;
		foreach ( $sheet->getElementsByTagNameNS( '*', 'row' ) as $row ) {
			$ri = $row->hasAttribute( 'r' ) ? (int) $row->getAttribute( 'r' ) - 1 : $next;
			if ( $ri < 0 ) { $ri = $next; }
			$next = $ri + 1;
			if ( $ri >= self::MAX_ROWS ) { break; }
			$line = array();
			$ci   = 0;
			foreach ( $row->childNodes as $c ) {
				if ( XML_ELEMENT_NODE !== $c->nodeType || 'c' !== $c->localName ) { continue; }
				$ref = $c->getAttribute( 'r' );
				if ( '' !== $ref && preg_match( '/^([A-Za-z]+)\d*$/', $ref, $m ) ) { $ci = self::col_index( strtoupper( $m[1] ) ); }
				if ( $ci >= self::MAX_COLS ) { break; }
				$type = $c->getAttribute( 't' );
				$v    = '';
				$vn   = null;
				$isn  = null;
				foreach ( $c->childNodes as $k ) {
					if ( XML_ELEMENT_NODE !== $k->nodeType ) { continue; }
					if ( 'v' === $k->localName ) { $vn = $k->textContent; } elseif ( 'is' === $k->localName ) { $isn = $k; }
				}
				if ( 'inlineStr' === $type && $isn ) {
					$v = self::si_text( $isn );
				} elseif ( null === $vn ) {
					$v = '';
				} elseif ( 's' === $type ) {
					$v = isset( $shared[ (int) $vn ] ) ? $shared[ (int) $vn ] : '';
				} elseif ( 'b' === $type ) {
					$v = '1' === trim( $vn ) ? 'TRUE' : 'FALSE';
				} elseif ( 'str' === $type || 'e' === $type || 'd' === $type ) {
					$v = $vn;
				} else {
					$v = trim( $vn );
					$st = (int) $c->getAttribute( 's' );
					if ( isset( $dates[ $st ] ) && is_numeric( $v ) && (float) $v >= 1 ) {
						$v = gmdate( 'Y-m-d', (int) round( ( (float) $v - 25569 ) * 86400 ) );
					}
				}
				$line[ $ci ] = $v;
				$ci++;
			}
			if ( $line ) {
				$out = array();
				for ( $i = 0, $max = max( array_keys( $line ) ); $i <= $max; $i++ ) { $out[] = isset( $line[ $i ] ) ? $line[ $i ] : ''; }
				$rows[ $ri ] = $out;
			}
		}
		if ( ! $rows ) { return self::error( 'empty', __( 'The first worksheet is empty.', 'nitida-tables' ) ); }
		$max   = max( array_keys( $rows ) );
		$final = array();
		for ( $i = 0; $i <= $max; $i++ ) { $final[] = isset( $rows[ $i ] ) ? $rows[ $i ] : array(); }
		// Drop trailing rows without content.
		while ( $final && '' === trim( implode( '', end( $final ) ) ) ) { array_pop( $final ); }
		if ( ! $final ) { return self::error( 'empty', __( 'The first worksheet is empty.', 'nitida-tables' ) ); }
		return self::finish( $final );
	}

	/* ---------------------------------------------------------------------
	 * TablePress
	 * ------------------------------------------------------------------ */

	/** @return array{map:array<int,int>,last_id:int} TablePress table number => post ID. */
	public static function tablepress_map() {
		$raw = get_option( 'tablepress_tables' );
		$dec = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		$out = array();
		if ( is_array( $dec ) && isset( $dec['table_post'] ) && is_array( $dec['table_post'] ) ) {
			foreach ( $dec['table_post'] as $id => $pid ) { $out[ (int) $id ] = (int) $pid; }
		}
		ksort( $out );
		return array(
			'map'     => $out,
			'last_id' => ( is_array( $dec ) && isset( $dec['last_id'] ) ) ? (int) $dec['last_id'] : 0,
		);
	}

	/** TablePress options to ours. */
	public static function tablepress_options( $tp, $highlight ) {
		$tp = is_array( $tp ) ? $tp : array();
		$dt = ! empty( $tp['use_datatables'] );
		return array(
			'table_head'        => isset( $tp['table_head'] ) ? ( (int) $tp['table_head'] > 0 ? 1 : 0 ) : 1,
			'highlight'         => $highlight ? 1 : 0,
			'search_min'        => ( $dt && ( ! isset( $tp['datatables_filter'] ) || ! empty( $tp['datatables_filter'] ) ) ) ? 8 : 0,
			'sortable'          => ( $dt && ( ! isset( $tp['datatables_sort'] ) || ! empty( $tp['datatables_sort'] ) ) ) ? 1 : 0,
			'extra_css_classes' => isset( $tp['extra_css_classes'] ) ? (string) $tp['extra_css_classes'] : '',
		);
	}

	/** @return array<int,array{id:int,name:string,rows:int,cols:int,imported:bool}> */
	public static function tablepress_tables() {
		$out = array();
		foreach ( self::tablepress_map()['map'] as $id => $pid ) {
			$p = get_post( $pid );
			if ( ! $p ) { continue; }
			$data  = Store::normalize_data( json_decode( (string) $p->post_content, true ) );
			$out[] = array(
				'id'       => $id,
				'name'     => (string) $p->post_title,
				'rows'     => count( $data ),
				'cols'     => count( $data[0] ),
				'imported' => Store::post_id( $id ) > 0,
			);
		}
		return $out;
	}

	/**
	 * Copies every TablePress table, keeping its number. TablePress data is not touched.
	 *
	 * @param bool $overwrite Replace tables that already exist here.
	 * @return array{imported:int[],skipped:int[],errors:string[]}
	 */
	public static function tablepress_import( $overwrite = false ) {
		$res = array( 'imported' => array(), 'skipped' => array(), 'errors' => array() );
		$tp  = self::tablepress_map();
		$hl  = array_map( 'intval', (array) apply_filters( 'nitida_tables_import_highlight_ids', array() ) );
		foreach ( $tp['map'] as $id => $pid ) {
			$p = get_post( $pid );
			if ( ! $p ) {
				/* translators: %d: table number */
				$res['errors'][] = sprintf( __( 'Table %d: the TablePress post is missing.', 'nitida-tables' ), $id );
				continue;
			}
			$data = json_decode( (string) $p->post_content, true );
			if ( ! is_array( $data ) || ! $data ) {
				/* translators: %d: table number */
				$res['errors'][] = sprintf( __( 'Table %d: the data could not be read.', 'nitida-tables' ), $id );
				continue;
			}
			$data = Store::normalize_data( $data );
			$vis  = json_decode( (string) get_post_meta( $pid, '_tablepress_table_visibility', true ), true );
			$opt  = self::tablepress_options( json_decode( (string) get_post_meta( $pid, '_tablepress_table_options', true ), true ), in_array( $id, $hl, true ) );
			$desc = trim( (string) $p->post_excerpt );
			if ( Store::post_id( $id ) ) {
				if ( ! $overwrite ) { $res['skipped'][] = $id; continue; }
				$r = Store::save( $id, array( 'name' => $p->post_title, 'description' => $desc, 'data' => $data, 'visibility' => $vis, 'options' => $opt ) );
				if ( $r['ok'] ) {
					$res['imported'][] = $id;
				} else {
					/* translators: 1: table number, 2: error message */
					$res['errors'][] = sprintf( __( 'Table %1$d: %2$s', 'nitida-tables' ), $id, $r['error'] );
				}
				continue;
			}
			$new = Store::create( $p->post_title, $data, $id, $desc, $vis, $opt );
			if ( $new === $id ) {
				$res['imported'][] = $id;
			} else {
				/* translators: %d: table number */
				$res['errors'][] = sprintf( __( 'Table %d: it could not be created.', 'nitida-tables' ), $id );
			}
		}
		// New tables must not collide with TablePress numbers.
		$i = Store::index();
		if ( $tp['last_id'] > $i['last_id'] ) {
			$i['last_id'] = $tp['last_id'];
			Store::save_index( $i );
		}
		return $res;
	}
}
