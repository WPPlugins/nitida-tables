<?php
/**
 * Getting started guide for new users.
 *
 * - A card at the top of the All tables screen with four steps (create, bring your tables, add to a page, see it on a phone).
 * - A one-time notice on the Plugins screen after activation.
 * - A "Get started" link in the plugin row while the guide is still wanted.
 *
 * Nothing runs on activation except setting one option, nothing is shown on other screens, and everything can be hidden.
 *
 * "See it on a phone" is done once the user has opened the preview of a table in the editor (the preview request is the
 * only server-side signal; the Phone toggle itself is a browser-only switch).
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Guide state, rendering and the small actions behind it.
 */
final class Onboarding {

	/** User meta: the guide was hidden. */
	const HIDDEN = 'nitida_tables_guide_hidden';
	/** User meta: the "You're all set" line was shown once. */
	const DONE_SEEN = 'nitida_tables_guide_done';
	/** User meta: the user opened a table preview in the editor. */
	const PREVIEWED = 'nitida_tables_guide_phone';
	/** Option set on activation, deleted when the welcome notice is printed. */
	const WELCOME = 'nitida_tables_welcome';
	/** Option set on activation: this site installed the plugin with the guide, so the guide is offered. */
	const GUIDE_ON = 'nitida_tables_guide_on';
	/** admin-post action that hides the guide. */
	const ACTION_HIDE = 'nitida_tables_guide_hide';
	/** Documentation address. */
	const DOCS_URL = 'https://getnitida.com/tables/docs/';

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'welcome_notice' ) );
		add_action( 'admin_post_' . self::ACTION_HIDE, array( __CLASS__, 'handle_hide' ) );
		// Runs before Admin::ajax_preview(), which ends the request.
		add_action( 'wp_ajax_nitida_tables_preview', array( __CLASS__, 'mark_previewed' ), 5 );
	}

	/* ---------------------------------------------------------------------
	 * State (pure functions, unit tested)
	 * ------------------------------------------------------------------ */

	/**
	 * Which steps are done.
	 *
	 * @param array $f Facts: tables (int), pending (int, tables waiting in other plugins), used (int, tables used in content), previewed (bool).
	 * @return array<string,bool> Step key => done, in order.
	 */
	public static function steps( array $f ) {
		return array(
			'create'  => (int) ( isset( $f['tables'] ) ? $f['tables'] : 0 ) > 0,
			'bring'   => (int) ( isset( $f['pending'] ) ? $f['pending'] : 0 ) < 1,
			'page'    => (int) ( isset( $f['used'] ) ? $f['used'] : 0 ) > 0,
			'preview' => ! empty( $f['previewed'] ),
		);
	}

	/**
	 * Counts.
	 *
	 * @param array<string,bool> $steps From steps().
	 * @return array{done:int,total:int,current:string} current is the first open step ('' when all are done).
	 */
	public static function progress( array $steps ) {
		$cur = '';
		foreach ( $steps as $k => $d ) {
			if ( ! $d ) { $cur = (string) $k; break; }
		}
		return array( 'done' => count( array_filter( $steps ) ), 'total' => count( $steps ), 'current' => $cur );
	}

	/**
	 * What the list screen shows.
	 *
	 * @param bool $hidden    The user hid the guide.
	 * @param bool $all_done  Every step is done.
	 * @param bool $done_seen The "all set" line was shown before.
	 * @param bool $force     ?guide=1 was used.
	 * @param bool $eligible  The guide is offered here (see eligible()).
	 * @return string 'steps', 'done' (the short all set line) or 'none'.
	 */
	public static function mode( $hidden, $all_done, $done_seen, $force = false, $eligible = true ) {
		if ( $force ) { return $all_done ? 'done' : 'steps'; }
		if ( $hidden || ! $eligible ) { return 'none'; }
		if ( $all_done ) { return $done_seen ? 'none' : 'done'; }
		return 'steps';
	}

	/**
	 * The guide is offered on sites that activated the plugin since the guide exists, and on sites with no tables yet.
	 * Sites that only updated keep their screen as it was (the guide is still one click away with ?guide=1).
	 *
	 * @param bool|null $has_tables Whether tables exist (null: look it up).
	 */
	public static function eligible( $has_tables = null ) {
		if ( get_option( self::GUIDE_ON ) ) { return true; }
		if ( null === $has_tables ) { $has_tables = (bool) Store::ids(); }
		return ! $has_tables;
	}

	/** Is the guide wanted by this user (used for the plugin row link; cheap, no scans). */
	public static function wanted( $user_id = 0 ) {
		$uid = $user_id ? (int) $user_id : get_current_user_id();
		return self::eligible() && ! get_user_meta( $uid, self::HIDDEN, true ) && ! get_user_meta( $uid, self::DONE_SEEN, true );
	}

	/** Address of the guide on the All tables screen. */
	public static function guide_url() {
		return Admin::url( array( 'guide' => 1 ) );
	}

	/** Reads what the steps need. */
	private static function facts() {
		$ids = Store::ids();
		$map = $ids ? Store::usage_map() : array();
		$f   = array(
			'tables'    => count( $ids ),
			'pending'   => (int) Migrate::pending()['tables'],
			'used'      => count( array_intersect_key( $map, array_flip( $ids ) ) ),
			'previewed' => (bool) get_user_meta( get_current_user_id(), self::PREVIEWED, true ),
			'newest'    => $ids ? (int) max( $ids ) : 0,
			'blocks'    => 0,
			'posts'     => 0,
		);
		if ( method_exists( '\NitidaTables\CoreConvert', 'stats' ) ) {
			$s = \NitidaTables\CoreConvert::stats();
			if ( is_array( $s ) ) {
				$f['blocks'] = isset( $s['tables'] ) ? (int) $s['tables'] : 0;
				$f['posts']  = isset( $s['posts'] ) ? (int) $s['posts'] : 0;
			}
		}
		return $f;
	}

	/* ---------------------------------------------------------------------
	 * The card on the All tables screen
	 * ------------------------------------------------------------------ */

	/**
	 * Prints the guide when it applies.
	 *
	 * @param bool $empty No tables yet (the guide then replaces the empty state).
	 * @return bool Whether something was printed.
	 */
	public static function render( $empty = false ) {
		if ( ! current_user_can( Settings::capability() ) ) { return false; }
		$uid   = get_current_user_id();
		$force = isset( $_GET['guide'] ) && '1' === sanitize_key( wp_unslash( $_GET['guide'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reveals the guide; changes nothing but the user's own "hidden" flag.
		if ( $force ) { delete_user_meta( $uid, self::HIDDEN ); }

		$f     = self::facts();
		$steps = self::steps( $f );
		$prog  = self::progress( $steps );
		$mode  = self::mode( (bool) get_user_meta( $uid, self::HIDDEN, true ), $prog['done'] === $prog['total'], (bool) get_user_meta( $uid, self::DONE_SEEN, true ), $force, self::eligible( $f['tables'] > 0 ) );
		if ( 'none' === $mode ) { return false; }

		if ( 'done' === $mode ) {
			update_user_meta( $uid, self::DONE_SEEN, 1 );
			echo '<div class="tt-card tt-guide tt-guide-done"><p><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <strong>' . esc_html__( "You're all set.", 'nitida-tables' ) . '</strong> ';
			echo esc_html__( 'Want to do more with your tables?', 'nitida-tables' ) . ' <a href="' . esc_url( self::DOCS_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the docs', 'nitida-tables' ) . '</a></p>';
			echo '<a class="tt-guide-hide" href="' . esc_url( self::hide_url() ) . '">' . esc_html__( 'Hide guide', 'nitida-tables' ) . '</a></div>';
			return true;
		}

		echo '<section class="tt-card tt-guide" aria-labelledby="tt-guide-title">';
		echo '<div class="tt-guide-head"><h2 id="tt-guide-title">' . esc_html__( 'Get started with Nitida Tables', 'nitida-tables' ) . '</h2>';
		/* translators: 1: number of steps done, 2: number of steps */
		echo '<span class="tt-guide-prog">' . esc_html( sprintf( __( '%1$d of %2$d done', 'nitida-tables' ), $prog['done'], $prog['total'] ) ) . '</span>';
		echo '<a class="tt-guide-hide" href="' . esc_url( self::hide_url() ) . '">' . esc_html__( 'Hide guide', 'nitida-tables' ) . '</a></div>';
		echo '<ol class="tt-steps tt-guide-steps">';
		foreach ( $steps as $key => $done ) {
			$current = $key === $prog['current'];
			echo '<li class="tt-step' . ( $done ? ' is-done' : '' ) . ( $current ? ' is-current' : '' ) . '"' . ( $current ? ' aria-current="step"' : '' ) . '>';
			echo '<div class="tt-step-title">' . esc_html( self::title( $key ) );
			if ( $done ) {
				echo ' <span class="screen-reader-text">' . esc_html__( '(done)', 'nitida-tables' ) . '</span>';
			}
			echo '</div>';
			if ( $current ) {
				echo '<div class="tt-step-body">';
				self::body( $key, $f );
				echo '</div>';
			} else {
				$sum = self::summary( $key, $f, $done );
				if ( '' !== $sum ) { echo '<div class="tt-step-body"><p class="tt-muted tt-step-sum">' . $sum . '</p></div>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_html()/esc_url() in summary().
			}
			echo '</li>';
		}
		echo '</ol></section>';
		return true;
	}

	private static function hide_url() {
		return Admin::post_url( self::ACTION_HIDE, array(), self::ACTION_HIDE );
	}

	private static function title( $key ) {
		$t = array(
			'create'  => __( 'Create your first table', 'nitida-tables' ),
			'bring'   => __( 'Bring the tables you already have', 'nitida-tables' ),
			'page'    => __( 'Add it to a page', 'nitida-tables' ),
			'preview' => __( 'See it on a phone', 'nitida-tables' ),
		);
		return isset( $t[ $key ] ) ? $t[ $key ] : '';
	}

	/** Labels of the other plugins that have tables waiting, like "TablePress: 3, Ninja Tables: 1". */
	private static function pending_labels() {
		$p     = Migrate::pending();
		$scan  = Migrate::scan();
		$parts = array();
		foreach ( $p['sources'] as $key => $n ) {
			if ( isset( $scan[ $key ] ) ) { $parts[] = $scan[ $key ]['label'] . ': ' . (int) $n; }
		}
		return implode( ', ', $parts );
	}

	/** Labels of the plugins the migration assistant can copy from. */
	private static function source_labels() {
		$out = array();
		foreach ( Migrate::sources() as $key => $src ) {
			if ( 'core' === $key ) { continue; }
			$out[] = $src->label();
		}
		return $out;
	}

	/** One line for a step that is not the current one (escaped HTML). */
	private static function summary( $key, array $f, $done ) {
		if ( 'create' === $key && $done ) {
			/* translators: %d: number of tables */
			return esc_html( sprintf( _n( 'You have %d table.', 'You have %d tables.', $f['tables'], 'nitida-tables' ), $f['tables'] ) );
		}
		if ( 'bring' === $key ) {
			if ( ! $done ) {
				/* translators: %d: number of tables */
				return esc_html( sprintf( _n( '%d table is waiting in another plugin.', '%d tables are waiting in other plugins.', $f['pending'], 'nitida-tables' ), $f['pending'] ) );
			}
			if ( $f['blocks'] > 0 && self::has_convert( 'list_url' ) ) {
				/* translators: %d: number of WordPress table blocks */
				return esc_html( sprintf( _n( '%d WordPress table block in your posts can be converted.', '%d WordPress table blocks in your posts can be converted.', $f['blocks'], 'nitida-tables' ), $f['blocks'] ) ) . ' <a href="' . esc_url( \NitidaTables\CoreConvert::list_url() ) . '">' . esc_html__( 'See where they are', 'nitida-tables' ) . '</a>';
			}
			return esc_html__( 'Nothing to move.', 'nitida-tables' );
		}
		if ( 'page' === $key && $done ) {
			return esc_html__( 'A table is on a page.', 'nitida-tables' );
		}
		if ( 'preview' === $key && $done ) {
			return esc_html__( 'You have seen the phone preview.', 'nitida-tables' );
		}
		return '';
	}

	private static function has_convert( $method ) {
		return method_exists( '\NitidaTables\CoreConvert', $method );
	}

	/** Body of the current step. */
	private static function body( $key, array $f ) {
		if ( 'create' === $key ) {
			$n = class_exists( '\NitidaTables\Templates' ) ? count( Templates::all() ) : 0;
			if ( $n > 0 ) {
				/* translators: %d: number of templates */
				$start = sprintf( _n( 'Start from one of %d templates, paste cells from Excel or Google Sheets, or import a CSV or Excel file.', 'Start from one of %d templates, paste cells from Excel or Google Sheets, or import a CSV or Excel file.', $n, 'nitida-tables' ), $n );
			} else {
				$start = __( 'Start from scratch, paste cells from Excel or Google Sheets, or import a CSV or Excel file.', 'nitida-tables' );
			}
			echo '<p class="tt-muted tt-step-note">' . esc_html( $start ) . '</p>';
			echo '<div class="tt-step-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( Admin::page_url( 'nitida-tables-new' ) . '#templates' ) . '">' . esc_html__( 'Choose a template', 'nitida-tables' ) . '</a><a class="tt-btn" href="' . esc_url( Admin::page_url( 'nitida-tables-import' ) ) . '">' . esc_html__( 'Import', 'nitida-tables' ) . '</a></div>';
			return;
		}
		if ( 'bring' === $key ) {
			if ( $f['pending'] > 0 ) {
				/* translators: 1: number of tables, 2: list of plugins with counts, for example "TablePress: 3" */
				echo '<p class="tt-muted tt-step-note">' . esc_html( sprintf( _n( 'We found %1$d table made with another plugin (%2$s).', 'We found %1$d tables made with other plugins (%2$s).', $f['pending'], 'nitida-tables' ), $f['pending'], self::pending_labels() ) ) . ' ' . esc_html__( 'The migration assistant copies them without changing your posts.', 'nitida-tables' ) . '</p>';
				echo '<div class="tt-step-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( MigrateAdmin::url() ) . '">' . esc_html__( 'Open the migration assistant', 'nitida-tables' ) . '</a></div>';
			}
			if ( $f['blocks'] > 0 && self::has_convert( 'list_url' ) ) {
				/* translators: %d: number of WordPress table blocks */
				echo '<p class="tt-muted tt-step-note">' . esc_html( sprintf( _n( 'Your posts and pages have %d WordPress table block.', 'Your posts and pages have %d WordPress table blocks.', $f['blocks'], 'nitida-tables' ), $f['blocks'] ) ) . ' ' . esc_html__( 'Open a post, select the table and click Convert to Nitida Table in the block toolbar.', 'nitida-tables' );
				if ( defined( 'NITIDA_TABLES_PRO_VERSION' ) ) {
					echo ' ' . esc_html__( 'Nitida Tables Pro already shows them as cards on phones.', 'nitida-tables' );
				}
				echo '</p><div class="tt-step-actions"><a class="tt-btn" href="' . esc_url( \NitidaTables\CoreConvert::list_url() ) . '">' . esc_html__( 'See where they are', 'nitida-tables' ) . '</a></div>';
			}
			if ( $f['pending'] < 1 && $f['blocks'] < 1 ) {
				$labels = self::source_labels();
				echo '<p class="tt-muted tt-step-note"><strong>' . esc_html__( 'Nothing to move.', 'nitida-tables' ) . '</strong> ';
				if ( $labels ) {
					/* translators: %s: list of plugin names */
					echo esc_html( sprintf( __( 'The migration assistant copies tables from %s.', 'nitida-tables' ), wp_sprintf_l( '%l', $labels ) ) ) . ' ';
				}
				echo esc_html__( 'WordPress table blocks convert with one click.', 'nitida-tables' ) . '</p>';
			}
			return;
		}
		if ( 'page' === $key ) {
			$code = $f['newest'] ? Admin::shortcode( $f['newest'] ) : '[nitida_table id="1"]';
			echo '<p class="tt-muted tt-step-note">' . esc_html__( 'Add the Nitida Table block and pick your table, or paste the shortcode:', 'nitida-tables' ) . ' <code>' . esc_html( $code ) . '</code>';
			if ( did_action( 'elementor/loaded' ) ) {
				echo ' ' . esc_html__( 'In Elementor, use the Nitida Table widget.', 'nitida-tables' );
			}
			echo '</p><div class="tt-step-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">' . esc_html__( 'Add to a new page', 'nitida-tables' ) . '</a></div>';
			return;
		}
		if ( 'preview' === $key ) {
			echo '<p class="tt-muted tt-step-note">' . esc_html__( 'Open a table, click Preview and choose Phone: each row becomes a card. In a column\'s menu, "Show on" sets whether the column appears in the table, in the phone cards or in both.', 'nitida-tables' ) . '</p>';
			if ( $f['newest'] ) {
				echo '<div class="tt-step-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( Admin::url( array( 'action' => 'edit', 'id' => $f['newest'] ) ) ) . '">' . esc_html__( 'Open a table', 'nitida-tables' ) . '</a></div>';
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------------ */

	/** Hides the guide for the current user. */
	public static function handle_hide() {
		check_admin_referer( self::ACTION_HIDE );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		update_user_meta( get_current_user_id(), self::HIDDEN, 1 );
		wp_safe_redirect( Admin::url() );
		exit;
	}

	/** Remembers that this user opened a preview (runs before the preview request is answered). */
	public static function mark_previewed() {
		if ( current_user_can( Settings::capability() ) && check_ajax_referer( 'nitida_tables_admin', '_wpnonce', false ) && ! get_user_meta( get_current_user_id(), self::PREVIEWED, true ) ) {
			update_user_meta( get_current_user_id(), self::PREVIEWED, 1 );
		}
	}

	/* ---------------------------------------------------------------------
	 * After activation
	 * ------------------------------------------------------------------ */

	/** Prints the welcome notice once, on the Plugins screen only. */
	public static function welcome_notice() {
		global $pagenow;
		if ( 'plugins.php' !== $pagenow || ! current_user_can( Settings::capability() ) || ! get_option( self::WELCOME ) ) { return; }
		delete_option( self::WELCOME );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Nitida Tables is ready. A short guide helps you create your first table and bring the ones you already have.', 'nitida-tables' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::guide_url() ) . '">' . esc_html__( 'Get started', 'nitida-tables' ) . '</a></p></div>';
	}
}

Onboarding::init();
