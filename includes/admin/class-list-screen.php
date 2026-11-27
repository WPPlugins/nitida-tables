<?php
/**
 * The "All tables" screen: header, toolbar, filter chips, rows, bulk actions.
 *
 * Search, filter and sort run in the browser (assets/admin/list.js) over rows that are all
 * rendered by the server, so the list stays fast with hundreds of tables and still works
 * as plain links without JavaScript.
 *
 * Hooks for other code:
 * - do_action( 'nitida_tables_list_after_toolbar' ) right after the toolbar.
 * - do_action( 'nitida_tables_list_row_badges', $id, $table ) next to the table name (print escaped HTML).
 * - do_action( 'nitida_tables_list_name_after', $id, $table ) under the name (older hook, kept).
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-kses.php';

/**
 * List screen renderer and bulk helpers. All methods are static.
 */
final class ListScreen {

	/** Tables edited within this many days count as "Recently edited". */
	const RECENT_DAYS = 7;

	/**
	 * Small inline icons (decorative, aria-hidden). Paths are fixed strings.
	 *
	 * @param string $name copy, check or more.
	 * @return string SVG markup.
	 */
	private static function icon( $name ) {
		$paths = array(
			'copy'  => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
			'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'more'  => '<circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/>',
		);
		$p = isset( $paths[ $name ] ) ? $paths[ $name ] : '';
		return '<svg class="tt-ico tt-ico-' . esc_attr( $name ) . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
	}

	/**
	 * Prints the whole screen.
	 *
	 * @param callable $head Admin page head printer (title, actions, flash notices).
	 */
	public static function render( $head ) {
		$ids = Store::ids();
		$new = Admin::page_url( 'nitida-tables-new' );
		$imp = Admin::page_url( 'nitida-tables-import' );

		$actions = '<a class="tt-btn" href="' . esc_url( $imp ) . '">' . esc_html__( 'Import', 'nitida-tables' ) . '</a>'
			. '<a class="tt-btn tt-btn-primary" href="' . esc_url( $new ) . '">' . esc_html__( 'Add new', 'nitida-tables' ) . '</a>';
		call_user_func( $head, __( 'Tables', 'nitida-tables' ), $actions );

		// The guide covers the migration hint and replaces the empty state; either one comes back when the guide is hidden.
		$guide = Onboarding::render( ! $ids );
		if ( $ids && ! $guide ) {
			MigrateAdmin::notice();
		}
		CoreNotice::render();

		if ( ! $ids ) {
			if ( ! $guide ) {
				self::render_empty( $new, $imp, Migrate::pending()['tables'] );
			}
			return;
		}

		// Collect rows once; counts for the summary and chips come from the same pass.
		$rows   = array();
		$recent = time() - self::RECENT_DAYS * DAY_IN_SECONDS;
		$n_used = 0;
		$n_rec  = 0;
		foreach ( $ids as $id ) {
			$t = Store::get( $id );
			if ( ! $t ) { continue; }
			$usage = Store::usage( $id );
			if ( $usage ) { $n_used++; }
			if ( (int) $t['modified'] >= $recent ) { $n_rec++; }
			$rows[] = array( 'id' => (int) $id, 't' => $t, 'usage' => $usage );
		}
		// Newest first, matching the default sort of the toolbar.
		usort( $rows, function ( $a, $b ) { return (int) $b['t']['modified'] <=> (int) $a['t']['modified']; } );
		$total = count( $rows );

		/* translators: 1: number of tables, 2: number of tables used in posts, 3: number of tables not used */
		$summary = sprintf( __( '%1$s, %2$s used in posts, %3$s not used', 'nitida-tables' ), sprintf( _n( '%d table', '%d tables', $total, 'nitida-tables' ), $total ), (int) $n_used, (int) ( $total - $n_used ) );
		echo '<p class="tt-summary">' . esc_html( $summary ) . '</p>';

		echo '<div class="tt-card tt-listcard" id="tt-list" data-total="' . (int) $total . '">';
		self::render_toolbar( $total, $n_used, $n_rec );
		/**
		 * Fires right after the list toolbar. Print escaped HTML (notes, helpers, upgrade hints).
		 */
		do_action( 'nitida_tables_list_after_toolbar' );

		echo '<form id="tt-bulk" class="tt-bulk" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nitida_tables_bulk">';
		wp_nonce_field( 'nitida_tables_bulk' );
		self::render_bulkbar();

		echo '<table class="tt-list tt-rows"><thead><tr>';
		echo '<th scope="col" class="tt-c-chk"><label class="tt-chkwrap"><input type="checkbox" id="tt-all"><span class="tt-allhint">' . esc_html__( 'Select all', 'nitida-tables' ) . '</span><span class="screen-reader-text tt-allsr">' . esc_html__( 'Select all shown tables', 'nitida-tables' ) . '</span></label></th>';
		echo '<th scope="col" class="tt-c-name">' . esc_html__( 'Name', 'nitida-tables' ) . '</th>';
		echo '<th scope="col" class="tt-c-size">' . esc_html__( 'Size', 'nitida-tables' ) . '</th>';
		echo '<th scope="col" class="tt-c-used">' . esc_html__( 'Used in', 'nitida-tables' ) . '</th>';
		echo '<th scope="col" class="tt-c-mod">' . esc_html__( 'Last modified', 'nitida-tables' ) . '</th>';
		echo '<th scope="col" class="tt-c-act"><span class="screen-reader-text">' . esc_html__( 'Actions', 'nitida-tables' ) . '</span></th>';
		echo '</tr></thead><tbody id="tt-rows">';
		foreach ( $rows as $r ) {
			self::render_row( $r['id'], $r['t'], $r['usage'], $recent );
		}
		echo '</tbody></table>';
		echo '</form>';

		echo '<div class="tt-noresults" id="tt-none" hidden><p>' . esc_html__( 'No tables match your search or filter.', 'nitida-tables' ) . '</p><button type="button" class="tt-btn" id="tt-clear">' . esc_html__( 'Clear search and filters', 'nitida-tables' ) . '</button></div>';
		echo '<p class="screen-reader-text" id="tt-live" role="status" aria-live="polite"></p>';
		echo '</div>';
	}

	/** First-run state. */
	private static function render_empty( $new, $imp, $pending ) {
		echo '<div class="tt-card tt-empty-state"><div class="tt-empty-icon dashicons dashicons-editor-table" aria-hidden="true"></div>';
		echo '<h2>' . esc_html__( 'Create your first table', 'nitida-tables' ) . '</h2>';
		echo '<p class="tt-muted">' . esc_html__( 'Tables are edited like a spreadsheet and turn into readable cards on phones. Start from scratch or bring your data from a file or TablePress.', 'nitida-tables' ) . '</p>';
		echo '<div class="tt-empty-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( $new ) . '">' . esc_html__( 'Create your first table', 'nitida-tables' ) . '</a><a class="tt-btn" href="' . esc_url( $imp ) . '">' . esc_html__( 'Import', 'nitida-tables' ) . '</a></div>';
		if ( $pending ) {
			/* translators: %d: number of tables */
			echo '<p class="tt-muted">' . esc_html( sprintf( _n( 'We found %d table made with another plugin.', 'We found %d tables made with other plugins.', $pending, 'nitida-tables' ), $pending ) ) . ' <a href="' . esc_url( MigrateAdmin::url() ) . '">' . esc_html__( 'Open the migration assistant', 'nitida-tables' ) . '</a></p>';
		}
		echo '</div>';
	}

	/** Search, filter chips and sort. */
	private static function render_toolbar( $total, $n_used, $n_rec ) {
		$chips = array(
			'all'    => array( __( 'All', 'nitida-tables' ), $total ),
			'used'   => array( __( 'Used in posts', 'nitida-tables' ), $n_used ),
			'unused' => array( __( 'Not used', 'nitida-tables' ), $total - $n_used ),
			'recent' => array( __( 'Recently edited', 'nitida-tables' ), $n_rec ),
		);
		echo '<div class="tt-ltoolbar">';
		echo '<div class="tt-searchbox"><label class="screen-reader-text" for="tt-list-search">' . esc_html__( 'Search tables', 'nitida-tables' ) . '</label><input type="search" id="tt-list-search" class="tt-input" autocomplete="off" placeholder="' . esc_attr__( 'Search by name or number', 'nitida-tables' ) . '"></div>';
		echo '<div class="tt-fchips" role="group" aria-label="' . esc_attr__( 'Filter tables', 'nitida-tables' ) . '">';
		foreach ( $chips as $key => $c ) {
			echo '<button type="button" class="tt-fchip' . ( 'all' === $key ? ' is-on' : '' ) . '" data-filter="' . esc_attr( $key ) . '" aria-pressed="' . ( 'all' === $key ? 'true' : 'false' ) . '">' . esc_html( $c[0] ) . ' <span class="tt-fchipn">' . (int) $c[1] . '</span></button>';
		}
		echo '</div>';
		echo '<div class="tt-sortbox"><label for="tt-sort">' . esc_html__( 'Sort by', 'nitida-tables' ) . '</label><select id="tt-sort" class="tt-select">';
		echo '<option value="modified">' . esc_html__( 'Last modified', 'nitida-tables' ) . '</option>';
		echo '<option value="name">' . esc_html__( 'Name', 'nitida-tables' ) . '</option>';
		echo '<option value="size">' . esc_html__( 'Size', 'nitida-tables' ) . '</option>';
		echo '<option value="number">' . esc_html__( 'Number', 'nitida-tables' ) . '</option>';
		echo '</select></div>';
		/* translators: %d: number of tables */
		echo '<span class="tt-count" id="tt-list-count" aria-live="polite">' . esc_html( sprintf( _n( '%d table', '%d tables', $total, 'nitida-tables' ), $total ) ) . '</span>';
		echo '</div>';
	}

	/** Appears when rows are selected. */
	private static function render_bulkbar() {
		echo '<div class="tt-bulkbar" id="tt-bulkbar" hidden>';
		echo '<span class="tt-bulkcount" id="tt-bulkcount" aria-live="polite"></span>';
		echo '<span class="tt-bulkbtns" id="tt-bulkbtns">';
		echo '<button type="submit" class="tt-btn tt-btn-sm" name="bulk_op" value="download">' . esc_html__( 'Download JSON backup', 'nitida-tables' ) . '</button>';
		echo '<button type="button" class="tt-btn tt-btn-sm tt-btn-danger" id="tt-bulk-trash">' . esc_html__( 'Move to trash', 'nitida-tables' ) . '</button>';
		echo '<button type="button" class="tt-btn tt-btn-sm tt-btn-quiet" id="tt-bulk-clear">' . esc_html__( 'Clear selection', 'nitida-tables' ) . '</button>';
		echo '</span>';
		echo '<span class="tt-bulkconfirm" id="tt-bulkconfirm" role="alertdialog" aria-labelledby="tt-bulkask" hidden><span id="tt-bulkask"></span> ';
		echo '<button type="submit" class="tt-btn tt-btn-sm tt-btn-danger" name="bulk_op" value="trash">' . esc_html__( 'Move to trash', 'nitida-tables' ) . '</button>';
		echo '<button type="button" class="tt-btn tt-btn-sm" id="tt-bulk-cancel">' . esc_html__( 'Cancel', 'nitida-tables' ) . '</button>';
		echo '</span>';
		echo '</div>';
	}

	/**
	 * One table row.
	 *
	 * @param int   $id     Table number.
	 * @param array $t      Table from Store::get().
	 * @param array $usage  Posts using the table.
	 * @param int   $recent Timestamp; edits after it are "recent".
	 */
	private static function render_row( $id, array $t, array $usage, $recent ) {
		$code   = Admin::shortcode( $id );
		$edit   = Admin::url( array( 'action' => 'edit', 'id' => $id ) );
		$name   = '' !== $t['name'] ? $t['name'] : __( '(untitled)', 'nitida-tables' );
		$rows_n = count( $t['data'] );
		$cols_n = $rows_n ? count( $t['data'][0] ) : 0;
		$n_use  = count( $usage );
		$mid    = 'tt-menu-' . $id;
		$uid    = 'tt-use-' . $id;
		$mod    = (int) $t['modified'];

		echo '<tr data-id="' . (int) $id . '" data-search="' . esc_attr( strtolower( $id . ' ' . $t['name'] ) ) . '" data-name="' . esc_attr( strtolower( $t['name'] ) ) . '" data-size="' . (int) ( $rows_n * $cols_n ) . '" data-mod="' . (int) $mod . '" data-used="' . (int) $n_use . '" data-recent="' . ( $mod >= $recent ? '1' : '0' ) . '">';

		/* translators: %s: table name */
		echo '<td class="tt-c-chk"><label class="tt-chkwrap"><input type="checkbox" name="ids[]" value="' . (int) $id . '" class="tt-rowchk"><span class="screen-reader-text">' . esc_html( sprintf( __( 'Select %s', 'nitida-tables' ), $name ) ) . '</span></label></td>';

		echo '<td class="tt-c-name"><div class="tt-nameline"><a class="tt-name" href="' . esc_url( $edit ) . '">' . esc_html( $name ) . '</a><span class="tt-num">#' . (int) $id . '</span><span class="tt-badges">';
		/**
		 * Prints badges next to the table name (escaped HTML, for example a "Synced" pill).
		 *
		 * @param int   $id Table number.
		 * @param array $t  Table.
		 */
		do_action( 'nitida_tables_list_row_badges', (int) $id, $t );
		echo '</span></div>';
		if ( '' !== $t['description'] ) {
			echo '<div class="tt-desc">' . esc_html( wp_trim_words( $t['description'], 14 ) ) . '</div>';
		}
		/**
		 * Prints extra content under the table name (older hook, kept for compatibility).
		 *
		 * @param int   $id Table number.
		 * @param array $t  Table.
		 */
		do_action( 'nitida_tables_list_name_after', (int) $id, $t );
		echo '</td>';

		/* translators: 1: number of rows, 2: number of columns */
		$size_label = sprintf( __( '%1$d rows, %2$d columns', 'nitida-tables' ), $rows_n, $cols_n );
		echo '<td class="tt-c-size" data-label="' . esc_attr__( 'Size', 'nitida-tables' ) . '"><span class="tt-size" title="' . esc_attr( $size_label ) . '"><span aria-hidden="true">' . (int) $rows_n . ' &times; ' . (int) $cols_n . '</span><span class="screen-reader-text">' . esc_html( $size_label ) . '</span></span></td>';

		echo '<td class="tt-c-used" data-label="' . esc_attr__( 'Used in', 'nitida-tables' ) . '">';
		if ( $n_use ) {
			/* translators: %d: number of posts */
			$use_label = sprintf( _n( '%d post', '%d posts', $n_use, 'nitida-tables' ), $n_use );
			echo '<button type="button" class="tt-usebtn" data-tt-pop="' . esc_attr( $uid ) . '" aria-expanded="false" aria-controls="' . esc_attr( $uid ) . '">' . esc_html( $use_label ) . '</button>';
			echo '<div class="tt-pop tt-usepop" id="' . esc_attr( $uid ) . '" hidden><ul>';
			foreach ( $usage as $u ) {
				$link = get_edit_post_link( $u['id'], 'raw' );
				$ttl  = '' !== $u['title'] ? $u['title'] : __( '(untitled)', 'nitida-tables' );
				echo '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $ttl ) . '</a>' : esc_html( $ttl ) ) . '</li>';
			}
			echo '</ul></div>';
		} else {
			echo '<span class="tt-unused">' . esc_html__( 'Not used', 'nitida-tables' ) . '</span>';
		}
		echo '</td>';

		echo '<td class="tt-c-mod" data-label="' . esc_attr__( 'Last modified', 'nitida-tables' ) . '" title="' . esc_attr( Admin::full_date( $mod ) ) . '">' . esc_html( Admin::ago( $mod ) ) . '</td>';

		/* translators: %s: table name */
		$copy_label = sprintf( __( 'Copy shortcode of %s', 'nitida-tables' ), $name );
		/* translators: %s: table name */
		$more_label = sprintf( __( 'More actions for %s', 'nitida-tables' ), $name );
		echo '<td class="tt-c-act"><div class="tt-actions">';
		echo '<a class="tt-btn tt-btn-edit" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'nitida-tables' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></a>';
		echo wp_kses( '<button type="button" class="tt-iconbtn tt-copybtn" data-tt-copycode="' . esc_attr( $code ) . '" title="' . esc_attr( $code ) . '" aria-label="' . esc_attr( $copy_label ) . '">' . self::icon( 'copy' ) . self::icon( 'check' ) . '<span class="tt-tip" aria-hidden="true">' . esc_html__( 'Copied', 'nitida-tables' ) . '</span></button>', Kses::allowed() );
		echo wp_kses( '<button type="button" class="tt-iconbtn tt-morebtn" data-tt-pop="' . esc_attr( $mid ) . '" aria-haspopup="menu" aria-expanded="false" aria-controls="' . esc_attr( $mid ) . '" aria-label="' . esc_attr( $more_label ) . '">' . self::icon( 'more' ) . '</button>', Kses::allowed() );
		echo '<div class="tt-pop tt-menu" id="' . esc_attr( $mid ) . '" role="menu" hidden>';
		echo '<a role="menuitem" tabindex="-1" href="' . esc_url( Admin::post_url( 'nitida_tables_copy', array( 'id' => $id ), 'nitida_tables_copy_' . $id ) ) . '">' . esc_html__( 'Duplicate', 'nitida-tables' ) . '</a>';
		echo '<a role="menuitem" tabindex="-1" href="' . esc_url( Admin::post_url( 'nitida_tables_export', array( 'id' => $id, 'format' => 'csv' ), 'nitida_tables_export_' . $id ) ) . '">' . esc_html__( 'Download CSV', 'nitida-tables' ) . '</a>';
		echo '<a role="menuitem" tabindex="-1" href="' . esc_url( Admin::post_url( 'nitida_tables_export', array( 'id' => $id, 'format' => 'json' ), 'nitida_tables_export_' . $id ) ) . '">' . esc_html__( 'Download JSON', 'nitida-tables' ) . '</a>';
		$confirm = $n_use
			/* translators: %d: number of posts that use the table */
			? sprintf( _n( 'This table is used in %d post. Move it to the trash anyway?', 'This table is used in %d posts. Move it to the trash anyway?', $n_use, 'nitida-tables' ), $n_use )
			: __( 'Move this table to the trash?', 'nitida-tables' );
		echo '<a role="menuitem" tabindex="-1" class="tt-danger" data-tt-confirm="' . esc_attr( $confirm ) . '" href="' . esc_url( Admin::post_url( 'nitida_tables_trash', array( 'id' => $id ), 'nitida_tables_trash_' . $id ) ) . '">' . esc_html__( 'Move to trash', 'nitida-tables' ) . '</a>';
		echo '</div>';
		echo '</div></td></tr>';
	}

	/**
	 * Moves several tables to the trash.
	 *
	 * @param int[] $ids Table numbers.
	 * @return int Number of tables moved.
	 */
	public static function bulk_trash( array $ids ) {
		$n = 0;
		foreach ( $ids as $id ) {
			if ( Store::delete( (int) $id ) ) { $n++; }
		}
		return $n;
	}

	/**
	 * Sends a JSON backup of the chosen tables (same format as Settings > Tools > Backup, so it can be restored there) and exits.
	 *
	 * @param int[] $ids Table numbers.
	 */
	public static function bulk_download( array $ids ) {
		$out = array( 'plugin' => 'nitida-tables', 'version' => NITIDA_TABLES_VERSION, 'exported' => gmdate( 'c' ), 'tables' => array() );
		foreach ( $ids as $id ) {
			$t = Store::get( (int) $id );
			if ( ! $t ) { continue; }
			$out['tables'][] = array( 'id' => $t['id'], 'name' => $t['name'], 'description' => $t['description'], 'data' => $t['data'], 'visibility' => $t['visibility'], 'options' => $t['options'] );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nitida-tables-selection-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sent as a file download (application/json attachment), never rendered as HTML; HTML escaping would corrupt the backup.
		exit;
	}
}
