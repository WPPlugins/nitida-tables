<?php
/**
 * Upgrade path from Nitida Tables to Nitida Tables Pro: an "Upgrade to Pro" page, one editor card and a few
 * contextual prompts. Everything here is a description with a link. There is no Pro code, no locked feature,
 * no tracking and no request to another site.
 *
 * Rules: shown only on Nitida Tables screens (and the Plugins list link), only to users who can manage options,
 * every prompt can be dismissed (stored per user), never more than one prompt per screen, and nothing shows
 * when Nitida Tables Pro is active, except in the admin-only preview (add &tt_preview_free=1 to an admin URL).
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Upsell logic and prompts.
 */
final class Upsell {

	const PAGE      = 'nitida-tables-upgrade';
	const DISMISSED = 'nitida_tables_upsell_dismissed';
	const JUST      = 'nitida_tables_upsell_import_';
	const IMPORTED  = '_nitida_tables_imported';
	const ACTION    = 'nitida_tables_upsell_dismiss';
	const KEYS      = array( 'editor_card', 'import', 'big_table', 'list', 'migrate' );

	/** @var string Key of the prompt already printed on this screen ('' = none). */
	private static $claimed = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'preview_banner' ) );
		add_filter( 'plugin_action_links', array( __CLASS__, 'action_links' ), 10, 2 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_dismiss' ) );
		add_action( 'nitida_tables_imported', array( __CLASS__, 'on_imported' ), 10, 2 );
		add_action( 'nitida_tables_editor_top', array( __CLASS__, 'editor_top' ) );
		add_action( 'nitida_tables_editor_sidebar', array( __CLASS__, 'editor_card' ) );
		add_action( 'nitida_tables_list_after_toolbar', array( __CLASS__, 'list_prompt' ) );
		add_action( 'nitida_tables_migrate_top', array( __CLASS__, 'migrate_prompt' ) );
	}

	/* ---------------------------------------------------------------------
	 * Pure helpers (unit tested)
	 * ------------------------------------------------------------------ */

	/**
	 * Whether the admin-only preview is on: Pro is active, the user manages options and the URL asks for it.
	 *
	 * @param bool   $pro_active Whether Nitida Tables Pro is active.
	 * @param bool   $can_manage Whether the user has manage_options.
	 * @param string $param      Value of tt_preview_free.
	 * @return bool
	 */
	public static function preview_flag( $pro_active, $can_manage, $param ) {
		return (bool) $pro_active && (bool) $can_manage && '1' === (string) $param;
	}

	/**
	 * Which Pro features to mention for a table, most relevant first, at most four.
	 *
	 * @param array $data     Table cells (rows of strings, first row is the header).
	 * @param bool  $imported Whether the table was created by an import.
	 * @return string[] Feature keys: pagination, sync, compare, downloads, charts, seo.
	 */
	public static function suggest( array $data, $imported ) {
		$out = array();
		if ( count( $data ) >= 200 ) { $out[] = 'pagination'; }
		if ( $imported ) { $out[] = 'sync'; }
		$kinds = self::column_kinds( $data );
		if ( $kinds['links'] || $kinds['yesno'] ) { $out[] = 'compare'; }
		foreach ( array( 'downloads', 'charts', 'seo' ) as $k ) { $out[] = $k; }
		return array_slice( array_values( array_unique( $out ) ), 0, 4 );
	}

	/**
	 * Whether some column mostly holds links or yes/no values (at least three filled cells, 60 percent or more).
	 *
	 * @param array $data Table cells.
	 * @return array{links:bool,yesno:bool}
	 */
	public static function column_kinds( array $data ) {
		$res = array( 'links' => false, 'yesno' => false );
		if ( count( $data ) < 4 ) { return $res; }
		$body = array_slice( $data, 1 );
		$cols = 0;
		foreach ( $body as $row ) { $cols = max( $cols, is_array( $row ) ? count( $row ) : 0 ); }
		$yn = array( 'yes', 'no', 'true', 'false', 'y', 'n', 'evet', 'hayir', 'hayır', 'ja', 'nein', 'oui', 'non', 'si', 'sí', '✓', '✔', '✗', '✘', '✕', '✖' );
		for ( $c = 0; $c < $cols; $c++ ) {
			$filled = 0; $links = 0; $yesno = 0;
			foreach ( $body as $row ) {
				$v = isset( $row[ $c ] ) ? trim( (string) $row[ $c ] ) : '';
				if ( '' === $v ) { continue; }
				$filled++;
				if ( preg_match( '#<a\s|https?://#i', $v ) ) { $links++; }
				if ( in_array( strtolower( trim( wp_strip_all_tags( $v ) ) ), $yn, true ) ) { $yesno++; }
			}
			if ( $filled >= 3 ) {
				if ( $links / $filled >= 0.6 ) { $res['links'] = true; }
				if ( $yesno / $filled >= 0.6 ) { $res['yesno'] = true; }
			}
		}
		return $res;
	}

	/**
	 * Validates the pricing array (also what a filter returns). Bad rows are dropped; an empty result falls back to defaults.
	 *
	 * @param mixed $in Raw value.
	 * @return array{currency:string,tiers:array<int,array{sites:int,price:float,featured:bool}>,lifetime:?array{sites:int,price:float,limit:int}}
	 */
	public static function normalize_pricing( $in ) {
		$def = self::default_pricing();
		if ( ! is_array( $in ) ) { return $def; }
		$cur = isset( $in['currency'] ) && is_string( $in['currency'] ) ? trim( preg_replace( '/[^\p{L}\p{Sc}\$]/u', '', $in['currency'] ) ) : '';
		$out = array( 'currency' => '' !== $cur ? mb_substr( $cur, 0, 4 ) : $def['currency'], 'tiers' => array(), 'lifetime' => null );
		foreach ( isset( $in['tiers'] ) && is_array( $in['tiers'] ) ? $in['tiers'] : array() as $t ) {
			if ( ! is_array( $t ) || ! isset( $t['sites'], $t['price'] ) || ! is_numeric( $t['sites'] ) || ! is_numeric( $t['price'] ) ) { continue; }
			if ( (int) $t['sites'] < 1 || (float) $t['price'] < 0 ) { continue; }
			$out['tiers'][] = array( 'sites' => (int) $t['sites'], 'price' => (float) $t['price'], 'featured' => ! empty( $t['featured'] ) );
			if ( count( $out['tiers'] ) >= 6 ) { break; }
		}
		if ( ! $out['tiers'] ) { $out['tiers'] = $def['tiers']; }
		if ( isset( $in['lifetime'] ) && is_array( $in['lifetime'] ) && isset( $in['lifetime']['price'] ) && is_numeric( $in['lifetime']['price'] ) && (float) $in['lifetime']['price'] > 0 ) {
			$l = $in['lifetime'];
			$out['lifetime'] = array(
				'sites' => isset( $l['sites'] ) && (int) $l['sites'] > 0 ? (int) $l['sites'] : 1,
				'price' => (float) $l['price'],
				'limit' => isset( $l['limit'] ) && (int) $l['limit'] > 0 ? (int) $l['limit'] : 0,
			);
		} elseif ( ! array_key_exists( 'lifetime', $in ) ) {
			$out['lifetime'] = $def['lifetime'];
		}
		return $out;
	}

	public static function default_pricing() {
		return array(
			'currency' => '$',
			'tiers'    => array(
				array( 'sites' => 1, 'price' => 39.0, 'featured' => false ),
				array( 'sites' => 5, 'price' => 69.0, 'featured' => true ),
				array( 'sites' => 25, 'price' => 129.0, 'featured' => false ),
			),
			'lifetime' => array( 'sites' => 1, 'price' => 99.0, 'limit' => 100 ),
		);
	}

	/**
	 * Prices shown on the Upgrade page.
	 *
	 * @return array See normalize_pricing().
	 */
	public static function pricing() {
		/**
		 * Filters the Nitida Tables Pro prices shown in the plugin. Shape: array( 'currency' => '$', 'tiers' => array( array( 'sites' => 1, 'price' => 39, 'featured' => false ), ... ), 'lifetime' => array( 'sites' => 1, 'price' => 99, 'limit' => 100 ) or null ). Yearly prices.
		 *
		 * @param array $pricing Pricing.
		 */
		return self::normalize_pricing( apply_filters( 'nitida_tables_pro_pricing', self::default_pricing() ) );
	}

	/** Price without trailing zeros: 49, 49.5. */
	public static function money( $currency, $amount ) {
		$s = rtrim( rtrim( number_format( (float) $amount, 2, '.', '' ), '0' ), '.' );
		return $currency . $s;
	}

	/**
	 * One line per Pro feature suggestion.
	 *
	 * @return array<string,array{icon:string,text:string}>
	 */
	public static function feature_lines() {
		return array(
			'pagination' => array( 'icon' => 'list-view', 'text' => __( 'Pagination and server-side loading keep a long table fast.', 'nitida-tables' ) ),
			'sync'       => array( 'icon' => 'update', 'text' => __( 'Keep this table in sync with Google Sheets, a CSV file or a web page.', 'nitida-tables' ) ),
			'compare'    => array( 'icon' => 'columns', 'text' => __( 'Comparison layout: yes/no cells as icons, links as buttons.', 'nitida-tables' ) ),
			'downloads'  => array( 'icon' => 'download', 'text' => __( 'Let visitors download this table as CSV or Excel.', 'nitida-tables' ) ),
			'charts'     => array( 'icon' => 'chart-bar', 'text' => __( 'Show the numbers as a bar, line or pie chart.', 'nitida-tables' ) ),
			'seo'        => array( 'icon' => 'search', 'text' => __( 'Structured data and a link for every row, for search engines and AI.', 'nitida-tables' ) ),
		);
	}

	/**
	 * Whether a Migrate scan has tables fed from Google Sheets, CSV or JSON addresses.
	 *
	 * @param array    $scan   Migrate::scan() result.
	 * @param string[] $labels Type labels that count.
	 * @return bool
	 */
	public static function scan_has_synced( array $scan, array $labels ) {
		foreach ( $scan as $src ) {
			foreach ( isset( $src['tables'] ) && is_array( $src['tables'] ) ? $src['tables'] : array() as $t ) {
				if ( isset( $t['type'] ) && in_array( (string) $t['type'], $labels, true ) ) { return true; }
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------------
	 * State
	 * ------------------------------------------------------------------ */

	public static function is_preview() {
		if ( ! is_admin() ) { return false; }
		$p = isset( $_GET['tt_preview_free'] ) ? sanitize_text_field( wp_unslash( $_GET['tt_preview_free'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display switch for administrators.
		return self::preview_flag( defined( 'NITIDA_TABLES_PRO_VERSION' ), current_user_can( 'manage_options' ), $p );
	}

	/** Whether the upsell UI is allowed for the current user and state. */
	public static function can_see() {
		if ( ! current_user_can( 'manage_options' ) ) { return false; }
		return ! defined( 'NITIDA_TABLES_PRO_VERSION' ) || self::is_preview();
	}

	private static function preview_ctx() {
		if ( ! self::is_preview() ) { return ''; }
		$c = isset( $_GET['tt_preview_ctx'] ) ? sanitize_key( wp_unslash( $_GET['tt_preview_ctx'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $c, array( 'import', 'big_table' ), true ) ? $c : '';
	}

	public static function is_dismissed( $key ) {
		if ( self::is_preview() ) { return false; }
		$d = get_user_meta( get_current_user_id(), self::DISMISSED, true );
		return is_array( $d ) && in_array( $key, $d, true );
	}

	/** Address of the Upgrade page (keeps the preview switch). */
	public static function upgrade_url() {
		$args = array( 'page' => self::PAGE );
		if ( self::is_preview() ) { $args['tt_preview_free'] = 1; }
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** Whether a Nitida Tables screen is open. */
	private static function on_plugin_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 0 === strpos( $page, 'nitida-tables' );
	}

	/* ---------------------------------------------------------------------
	 * Menu, assets, Plugins list
	 * ------------------------------------------------------------------ */

	public static function register_menu() {
		if ( ! self::can_see() ) { return; }
		add_submenu_page( 'nitida-tables', __( 'Upgrade to Nitida Tables Pro', 'nitida-tables' ), __( 'Upgrade to Pro', 'nitida-tables' ), 'manage_options', self::PAGE, array( __NAMESPACE__ . '\\UpgradeScreen', 'render' ) );
	}

	public static function enqueue() {
		if ( ! self::on_plugin_screen() || ! self::can_see() ) { return; }
		wp_enqueue_style( 'nitida-tables-upsell', NITIDA_TABLES_URL . 'assets/admin/upsell.css', array( 'nitida-tables-admin' ), NITIDA_TABLES_VERSION );
		wp_enqueue_script( 'nitida-tables-upsell', NITIDA_TABLES_URL . 'assets/admin/upsell.js', array(), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );
		$url = admin_url( 'admin-ajax.php' );
		if ( self::is_preview() ) { $url = add_query_arg( 'tt_preview_free', 1, $url ); }
		wp_add_inline_script( 'nitida-tables-upsell', 'window.nitidaTablesUpsell = ' . wp_json_encode( array( 'ajaxUrl' => $url, 'nonce' => wp_create_nonce( self::ACTION ), 'action' => self::ACTION ) ) . ';', 'before' );
	}

	public static function preview_banner() {
		if ( ! self::is_preview() || ! self::on_plugin_screen() ) { return; }
		$exit = remove_query_arg( array( 'tt_preview_free', 'tt_preview_ctx' ) );
		echo '<div class="notice notice-info tt-preview-banner"><p><strong>' . esc_html__( 'Preview: what free users see', 'nitida-tables' ) . '</strong> ' . esc_html__( 'Nitida Tables Pro is active on this site, so this is only a preview. Nothing is saved.', 'nitida-tables' ) . ' <a href="' . esc_url( $exit ) . '">' . esc_html__( 'Leave the preview', 'nitida-tables' ) . '</a></p></div>';
	}

	/**
	 * Adds "Upgrade to Pro" next to Deactivate on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @param string   $file  Plugin file.
	 * @return string[]
	 */
	public static function action_links( $links, $file ) {
		if ( plugin_basename( NITIDA_TABLES_FILE ) !== $file || ! self::can_see() ) { return $links; }
		$links['tt_upgrade'] = '<a class="tt-plugin-upgrade" href="' . esc_url( self::upgrade_url() ) . '" style="font-weight:600;color:#6d28d9">' . esc_html__( 'Upgrade to Pro', 'nitida-tables' ) . '</a>';
		return $links;
	}

	/* ---------------------------------------------------------------------
	 * Dismissing
	 * ------------------------------------------------------------------ */

	public static function ajax_dismiss() {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( null, 403 ); }
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		if ( ! in_array( $key, self::KEYS, true ) ) { wp_send_json_error( null, 400 ); }
		if ( ! self::is_preview() ) {
			$d = get_user_meta( get_current_user_id(), self::DISMISSED, true );
			$d = is_array( $d ) ? $d : array();
			if ( ! in_array( $key, $d, true ) ) { $d[] = $key; }
			update_user_meta( get_current_user_id(), self::DISMISSED, $d );
		}
		wp_send_json_success();
	}

	/* ---------------------------------------------------------------------
	 * Prompts
	 * ------------------------------------------------------------------ */

	/** Takes the single prompt slot of this screen. */
	private static function claim( $key ) {
		if ( ! self::can_see() || self::is_dismissed( $key ) || '' !== self::$claimed ) { return false; }
		self::$claimed = $key;
		return true;
	}

	private static function prompt( $key, $title, $text ) {
		echo '<div class="tt-notice tt-notice-info tt-upsell" role="region" aria-label="' . esc_attr( $title ) . '" data-tt-upsell="' . esc_attr( $key ) . '">';
		echo '<span class="dashicons dashicons-star-filled tt-upsell-ic" aria-hidden="true"></span>';
		echo '<div class="tt-upsell-body"><strong>' . esc_html( $title ) . '</strong><br>' . esc_html( $text ) . '</div>';
		echo '<div class="tt-upsell-actions"><a class="tt-btn tt-btn-primary" href="' . esc_url( self::upgrade_url() ) . '">' . esc_html__( 'See Pro', 'nitida-tables' ) . '</a>';
		echo '<button type="button" class="tt-btn tt-upsell-dismiss" data-key="' . esc_attr( $key ) . '">' . esc_html__( 'Dismiss', 'nitida-tables' ) . '</button></div></div>';
	}

	/** Records an import so the editor can show the sync prompt once. */
	public static function on_imported( $id, $data ) {
		if ( ! self::can_see() ) { return; }
		$pid = Store::post_id( (int) $id );
		if ( $pid ) { update_post_meta( $pid, self::IMPORTED, 1 ); }
		set_transient( self::JUST . get_current_user_id(), array( 'id' => (int) $id, 'rows' => is_array( $data ) ? count( $data ) : 0 ), HOUR_IN_SECONDS );
	}

	/** Top of the editor: the import prompt (right after an import of 50+ rows) or the big table prompt (200+ rows). */
	public static function editor_top( $t ) {
		if ( ! self::can_see() || ! is_array( $t ) ) { return; }
		$rows = isset( $t['data'] ) && is_array( $t['data'] ) ? count( $t['data'] ) : 0;
		$ctx  = self::preview_ctx();
		$just = get_transient( self::JUST . get_current_user_id() );
		$show_import = 'import' === $ctx;
		if ( is_array( $just ) && (int) $just['id'] === (int) $t['id'] ) {
			if ( ! self::is_preview() ) { delete_transient( self::JUST . get_current_user_id() ); }
			if ( (int) $just['rows'] >= 50 ) { $show_import = true; }
		}
		if ( $show_import && self::claim( 'import' ) ) {
			/* translators: %d: number of rows */
			self::prompt( 'import', __( 'Keep this table up to date automatically', 'nitida-tables' ), sprintf( _n( 'You just brought in %d row. With Pro, this table can refresh itself from Google Sheets, a CSV or JSON address, or a web page, and wait for your approval before changes go live.', 'You just brought in %d rows. With Pro, this table can refresh itself from Google Sheets, a CSV or JSON address, or a web page, and wait for your approval before changes go live.', max( 1, $rows ), 'nitida-tables' ), max( 1, $rows ) ) );
			return;
		}
		if ( ( $rows >= 200 || 'big_table' === $ctx ) && self::claim( 'big_table' ) ) {
			/* translators: %d: number of rows */
			self::prompt( 'big_table', __( 'A big table deserves pages and filters', 'nitida-tables' ), sprintf( _n( 'This table has %d row. Pro adds pagination and filters, and can load rows from the server so long tables stay fast.', 'This table has %d rows. Pro adds pagination and filters, and can load rows from the server so long tables stay fast.', max( 1, $rows ), 'nitida-tables' ), max( 1, $rows ) ) );
		}
	}

	/** Sidebar card of the editor (only when no other prompt is on the screen). */
	public static function editor_card( $t ) {
		if ( ! is_array( $t ) || ! self::claim( 'editor_card' ) ) { return; }
		$imported = ! empty( $t['post_id'] ) && (bool) get_post_meta( (int) $t['post_id'], self::IMPORTED, true );
		$lines    = self::feature_lines();
		echo '<div class="tt-card tt-pad tt-upsell-card" data-tt-upsell="editor_card"><h2>' . esc_html__( 'Do more with this table', 'nitida-tables' ) . '</h2><ul class="tt-upsell-list">';
		foreach ( self::suggest( isset( $t['data'] ) && is_array( $t['data'] ) ? $t['data'] : array(), $imported ) as $k ) {
			if ( isset( $lines[ $k ] ) ) {
				echo '<li><span class="dashicons dashicons-' . esc_attr( $lines[ $k ]['icon'] ) . '" aria-hidden="true"></span><span>' . esc_html( $lines[ $k ]['text'] ) . '</span></li>';
			}
		}
		echo '</ul><div class="tt-upsell-row"><a class="tt-btn tt-btn-sm tt-btn-primary" href="' . esc_url( self::upgrade_url() ) . '">' . esc_html__( 'See Pro', 'nitida-tables' ) . '</a>';
		echo '<button type="button" class="tt-btn tt-btn-sm tt-upsell-dismiss" data-key="editor_card">' . esc_html__( 'Dismiss', 'nitida-tables' ) . '</button></div></div>';
	}

	/** All tables screen, under the toolbar. */
	public static function list_prompt() {
		if ( class_exists( __NAMESPACE__ . '\\CoreNotice' ) && CoreNotice::visible() && CoreNotice::stats()['tables'] > 0 ) { return; }
		if ( ! self::claim( 'list' ) ) { return; }
		self::prompt( 'list', __( 'Tables that update themselves', 'nitida-tables' ), __( 'Pro can connect a table to Google Sheets, a CSV or JSON address, or a web page, fetch it on a schedule and ask you before publishing changes.', 'nitida-tables' ) );
	}

	/** Migrate screen: tables fed by Google Sheets, CSV or JSON addresses are copied once. */
	public static function migrate_prompt( $scan = array() ) {
		$labels = array( __( 'Google Sheets', 'nitida-tables' ), __( 'CSV file', 'nitida-tables' ), __( 'CSV/Excel file', 'nitida-tables' ), __( 'JSON', 'nitida-tables' ), __( 'JSON (nested)', 'nitida-tables' ) );
		if ( ! is_array( $scan ) || ! self::scan_has_synced( $scan, $labels ) || ! self::claim( 'migrate' ) ) { return; }
		self::prompt( 'migrate', __( 'Pro keeps these in sync', 'nitida-tables' ), __( 'Some of these tables read from Google Sheets, CSV files or JSON addresses. Nitida Tables copies them once, as they are now. Pro can keep the copy in sync and ask you before changes go live.', 'nitida-tables' ) );
	}
}

require_once NITIDA_TABLES_DIR . 'includes/admin/class-upgrade-screen.php';
Upsell::init();
