<?php
/**
 * A dismissible note on the All tables screen: how many WordPress table blocks on the site
 * are wide enough to be hard to read on phones. Nitida Tables Pro shows those as cards on small screens.
 *
 * Shown only on this plugin's own list screen, only to administrators, never when Pro is active,
 * and gone for good once dismissed or when no such table exists.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Counts wide core tables and prints the note.
 */
final class CoreNotice {

	const MIN_COLS  = 5;
	const CACHE     = 'nitida_tables_core_wide';
	const DISMISSED = 'nitida_tables_core_notice_dismissed';
	const ACTION    = 'nitida_tables_dismiss_core_notice';

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_dismiss' ) );
		// A saved post can add or remove a wide table: count again next time.
		add_action( 'save_post', array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/**
	 * Number of wide tables in a piece of post HTML: <figure class="wp-block-table"> blocks whose first row has
	 * at least $min_cols cells.
	 *
	 * @param string $html     Post content.
	 * @param int    $min_cols Columns from which a table counts as wide.
	 * @return int
	 */
	public static function count_in( $html, $min_cols = self::MIN_COLS ) {
		$html = (string) $html;
		if ( false === stripos( $html, 'wp-block-table' ) ) { return 0; }
		preg_match_all( '#<figure\b[^>]*class="[^"]*\bwp-block-table\b[^"]*"[^>]*>(.*?)</figure>#is', $html, $figs );
		$n = 0;
		foreach ( $figs[1] as $fig ) {
			if ( preg_match( '#<tr\b[^>]*>(.*?)</tr\s*>#is', $fig, $row ) && preg_match_all( '#<t[hd][\s>]#i', $row[1] ) >= (int) $min_cols ) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Wide tables and the posts that hold them, across published posts and pages. Cached for 12 hours.
	 *
	 * @return array{tables:int,posts:int}
	 */
	public static function stats() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['tables'], $cached['posts'] ) ) { return $cached; }
		global $wpdb;
		$out  = array( 'tables' => 0, 'posts' => 0 );
		$last = 0;
		// In batches so a large site never loads every post at once.
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One batched read; the result is cached in a transient.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ('post','page') AND post_content LIKE %s ORDER BY ID ASC LIMIT 200",
				$last,
				'%' . $wpdb->esc_like( 'wp-block-table' ) . '%'
			) );
			foreach ( (array) $rows as $r ) {
				$last = (int) $r->ID;
				$c    = self::count_in( $r->post_content );
				if ( $c ) { $out['tables'] += $c; $out['posts']++; }
			}
		} while ( is_array( $rows ) && 200 === count( $rows ) );
		set_transient( self::CACHE, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/** Whether the note should show for the current user. */
	public static function visible() {
		if ( defined( 'NITIDA_TABLES_PRO_VERSION' ) || ! current_user_can( 'manage_options' ) ) { return false; }
		if ( get_user_meta( get_current_user_id(), self::DISMISSED, true ) ) { return false; }
		/**
		 * Filters whether Nitida Tables shows the note about wide WordPress tables.
		 *
		 * @param bool $show Default true.
		 */
		return (bool) apply_filters( 'nitida_tables_show_core_notice', true );
	}

	/** Where "Learn more" leads. */
	public static function pro_url() {
		/**
		 * Filters the Nitida Tables Pro page address used in the admin.
		 *
		 * @param string $url Address.
		 */
		return (string) apply_filters( 'nitida_tables_pro_url', 'https://getnitida.com/tables/pro/' );
	}

	/** Prints the note (called on the All tables screen). */
	public static function render() {
		if ( ! self::visible() ) { return; }
		$s = self::stats();
		if ( $s['tables'] < 1 ) { return; }
		$dismiss = wp_nonce_url( add_query_arg( array( 'action' => self::ACTION ), admin_url( 'admin-post.php' ) ), self::ACTION );
		$msg     = sprintf(
			/* translators: 1: number of tables, 2: number of posts and pages, 3: number of columns */
			_n(
				'%1$d table block in %2$d of your posts and pages has %3$d or more columns. On phones its columns get squeezed and the text breaks letter by letter.',
				'%1$d table blocks in %2$d of your posts and pages have %3$d or more columns. On phones their columns get squeezed and the text breaks letter by letter.',
				$s['tables'],
				'nitida-tables'
			),
			$s['tables'],
			$s['posts'],
			self::MIN_COLS
		);
		echo '<div class="tt-notice tt-notice-info tt-core-notice" role="status"><div><strong>' . esc_html__( 'Make your WordPress table blocks readable on phones', 'nitida-tables' ) . '</strong><br>';
		echo esc_html( $msg ) . ' ';
		echo esc_html__( 'Nitida Tables Pro shows them as cards on small screens and adds search and sorting, without changing your content.', 'nitida-tables' ) . '</div>';
		echo '<div class="tt-core-notice-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( self::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to Pro', 'nitida-tables' ) . '</a> ';
		echo '<a class="tt-btn" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'nitida-tables' ) . '</a></div></div>';
	}

	public static function handle_dismiss() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		update_user_meta( get_current_user_id(), self::DISMISSED, 1 );
		wp_safe_redirect( Admin::url() );
		exit;
	}
}

CoreNotice::init();
