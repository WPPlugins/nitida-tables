<?php
/**
 * Migration source contract. One subclass per table plugin (TablePress, Ninja Tables, wpDataTables, ...).
 *
 * A source finds the tables another plugin stored on this site, reads one table as plain rows, and names the
 * shortcodes and blocks that show its tables, so Nitida Tables can render them after the move without editing posts.
 *
 * Data contract for read():
 * - 'data' is a list of rows, each a list of cell strings, all rows the same length. When the source has a header
 *   row it is the first row and 'options' => array( 'table_head' => 1 ).
 * - Cells may hold simple HTML (links, <strong>, <em>, <br>, <img>); Nitida Tables sanitizes on save.
 * - At most Migrate::MAX_ROWS rows; when cut, add a note.
 * - Never write to the source plugin's data.
 *
 * @package NitidaTables
 */

namespace NitidaTables\Migrate;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for a migration source.
 */
abstract class Source {

	/** Short key, a-z and dashes: 'tablepress', 'ninja-tables', 'wpdatatables', 'supsystic', 'core'. */
	abstract public function key();

	/** Name shown to people, for example "Ninja Tables". */
	abstract public function label();

	/** Plugin basename ('ninja-tables/ninja-tables.php'), or '' when the tables do not come from a plugin. */
	public function plugin() {
		return '';
	}

	/** Whether that plugin is active right now. */
	public function is_active() {
		$p = $this->plugin();
		if ( '' === $p ) { return false; }
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( $p, $active, true ) ) { return true; }
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$net = (array) get_site_option( 'active_sitewide_plugins', array() );
			return isset( $net[ $p ] );
		}
		return false;
	}

	/** Whether this source has any table on the site (cheap check; the plugin may be inactive). */
	abstract public function present();

	/**
	 * Tables of this source, cheap enough for an admin screen (no full data load for huge tables if avoidable).
	 *
	 * @return array<int,array{id:string,name:string,rows:int,cols:int,type:string,modified:string,notes:string[],importable:bool,reason:string}>
	 *   id: the source's own id as a string. type: a short label of the source kind ('Manual', 'Google Sheets', 'CSV
	 *   file', 'MySQL query', ...). modified: 'Y-m-d H:i:s' or ''. notes: what will not carry over or needs a look.
	 *   importable: false with a reason when it cannot be moved (for example the plugin must be active to read it).
	 */
	abstract public function tables();

	/**
	 * Reads one table.
	 *
	 * @param string $id Source id.
	 * @return array{ok:bool,error?:string,name?:string,description?:string,data?:array,options?:array,visibility?:array,notes?:string[]}
	 */
	abstract public function read( $id );

	/** Shortcode tags that show this source's tables, for example array( 'ninja_tables' ). */
	public function shortcodes() {
		return array();
	}

	/** The source table id in a shortcode's attributes ('' when none). */
	public function shortcode_id( $atts ) {
		return ( is_array( $atts ) && isset( $atts['id'] ) ) ? trim( (string) $atts['id'] ) : '';
	}

	/** Blocks that show this source's tables: block name => attribute holding the table id. */
	public function blocks() {
		return array();
	}

	/** Imported tables keep the source's numbers (only when numbers cannot collide, as with TablePress). */
	public function keep_ids() {
		return false;
	}

	/** One-line advice for this source, shown above its list (may be ''). */
	public function advice() {
		return '';
	}
}
