<?php
/**
 * Admin screens: table list, editor, import and settings.
 *
 * Menu: Tables (page=nitida-tables). The editor lives at page=nitida-tables&action=edit&id=N.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-kses.php';

/**
 * Admin UI. All methods are static; hooks are registered by Admin::init() at the bottom of this file.
 */
final class Admin {

	const SLUG = 'nitida-tables';

	/** @var string[] Screen hook suffixes of this plugin (filled by register_menu()). */
	private static $hooks = array();

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_title', array( __CLASS__, 'admin_title' ), 10, 2 );
		NewScreen::init();

		$post_actions = array( 'create', 'copy', 'trash', 'bulk', 'export', 'restore_revision', 'import', 'import_tablepress', 'save_settings', 'backup', 'restore_backup', 'reset_settings' );
		foreach ( $post_actions as $a ) {
			add_action( 'admin_post_nitida_tables_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_action( 'admin_post_nitida_tables_preview', array( __CLASS__, 'handle_preview' ) );
		foreach ( array( 'save', 'preview', 'parse', 'settings_preview' ) as $a ) {
			add_action( 'wp_ajax_nitida_tables_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function page_url( $slug, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	public static function post_url( $action, array $args = array(), $nonce_action = '' ) {
		$url = add_query_arg( array_merge( array( 'action' => $action ), $args ), admin_url( 'admin-post.php' ) );
		return $nonce_action ? wp_nonce_url( $url, $nonce_action ) : $url;
	}

	public static function json( $data ) {
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	public static function shortcode( $id ) {
		return '[nitida_table id="' . (int) $id . '"]';
	}

	/** Relative time, e.g. "5 minutes ago". */
	public static function ago( $ts ) {
		$ts = (int) $ts;
		if ( ! $ts ) { return '-'; }
		if ( time() - $ts < 60 ) { return __( 'Just now', 'nitida-tables' ); }
		if ( time() - $ts > 30 * DAY_IN_SECONDS ) { return wp_date( get_option( 'date_format' ), $ts ); }
		// WordPress core's own phrase, so the whole text comes from one locale.
		/* translators: %s: time span, for example "5 minutes" */
		return sprintf( __( '%s ago' ), human_time_diff( $ts, time() ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain, WordPress.WP.I18n.TextDomainMismatch -- Core string.
	}

	public static function full_date( $ts ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts );
	}

	private static function importer_has( $method ) {
		return class_exists( '\NitidaTables\Importer' ) && method_exists( '\NitidaTables\Importer', $method );
	}

	/** Guard for admin-post handlers: capability and nonce. */
	private static function guard( $nonce_action, $cap = '' ) {
		$cap = '' !== $cap ? $cap : Settings::capability();
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function ajax_guard() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_send_json_error( array( 'error' => __( 'You do not have permission to do this.', 'nitida-tables' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'nitida_tables_admin', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'error' => __( 'Your session has expired. Reload the page and try again.', 'nitida-tables' ) ), 403 );
		}
	}

	/** Decoded JSON payload of an ajax request. */
	private static function payload() {
		$raw = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in ajax_guard(); JSON is decoded and each value is sanitized by the Store.
		$p   = json_decode( (string) $raw, true );
		return is_array( $p ) ? $p : array();
	}

	/** Stores a one-time message for the next admin page view. */
	private static function flash( $type, $message ) {
		set_transient( 'nitida_tables_flash_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 120 );
	}

	private static function redirect( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Reads an uploaded file into a 2D array through the importer.
	 *
	 * @param string $key $_FILES key.
	 * @return array|\WP_Error|null Null when no file was uploaded.
	 */
	private static function read_upload( $key ) {
		if ( empty( $_FILES[ $key ] ) || ! is_array( $_FILES[ $key ] ) ) { return null; } // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.
		$f = $_FILES[ $key ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $f['error'] ) && UPLOAD_ERR_NO_FILE === (int) $f['error'] ) { return null; }
		if ( isset( $f['error'] ) && in_array( (int) $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			/* translators: %s: upload limit of this server, for example "2 MB" */
			return new \WP_Error( 'size', sprintf( __( 'The file is larger than the upload limit of this server (%s).', 'nitida-tables' ), size_format( min( Importer::MAX_BYTES, wp_max_upload_size() ) ) ) );
		}
		if ( empty( $f['tmp_name'] ) || ! isset( $f['error'] ) || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
			return new \WP_Error( 'upload', __( 'The file could not be uploaded.', 'nitida-tables' ) );
		}
		if ( ! empty( $f['size'] ) && (int) $f['size'] > Importer::MAX_BYTES ) {
			return new \WP_Error( 'size', __( 'The file is larger than 5 MB.', 'nitida-tables' ) );
		}
		$name = isset( $f['name'] ) ? sanitize_file_name( wp_unslash( $f['name'] ) ) : '';
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'tsv', 'txt', 'xlsx', 'html', 'htm', 'json' ), true ) ) {
			return new \WP_Error( 'type', __( 'Unsupported file type. Use CSV, TSV, XLSX, HTML or JSON.', 'nitida-tables' ) );
		}
		if ( ! self::importer_has( 'parse_upload' ) ) {
			return new \WP_Error( 'importer', __( 'The importer is not available.', 'nitida-tables' ) );
		}
		return Importer::parse_upload( $f['tmp_name'], $name );
	}

	/** A table pasted with its formatting (clipboard HTML captured by the paste box). Null when empty. */
	private static function read_html( $key ) {
		$html = isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; parsed by the importer (links, bold, italic, line breaks only) and sanitized by the Store.
		if ( '' === trim( $html ) || false === stripos( $html, '<table' ) ) { return null; }
		if ( ! self::importer_has( 'parse_html' ) ) {
			return new \WP_Error( 'importer', __( 'The importer is not available.', 'nitida-tables' ) );
		}
		return Importer::parse_html( $html );
	}

	/** The paste box: a textarea that keeps the clipboard HTML of a copied table in a hidden field. */
	private static function paste_box( $label ) {
		echo '<div class="tt-field tt-pastebox" data-tt-paste>';
		echo '<label for="tt-paste-text"><span>' . esc_html( $label ) . '</span></label>';
		echo '<textarea id="tt-paste-text" name="tt_text" class="tt-input tt-csvbox" rows="7" placeholder="' . esc_attr__( 'Copy a table from a web page, Excel, Google Sheets or Word and paste it here. CSV text, an HTML table or JSON also work.', 'nitida-tables' ) . '"></textarea>';
		echo '<input type="hidden" name="tt_html" value="">';
		echo '<p class="tt-muted tt-paste-status" role="status" aria-live="polite"></p></div>';
	}

	/** Pasted text through the importer. Null when empty. */
	private static function read_text( $key ) {
		$text = isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; parsed and sanitized by the importer and the Store.
		if ( '' === trim( $text ) ) { return null; }
		if ( ! self::importer_has( 'parse_text' ) ) {
			return new \WP_Error( 'importer', __( 'The importer is not available.', 'nitida-tables' ) );
		}
		return Importer::parse_text( $text );
	}

	/* ---------------------------------------------------------------------
	 * Menu and assets
	 * ------------------------------------------------------------------ */

	/** Browser tab title of the editor: the table name. */
	public static function admin_title( $admin_title, $title ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		if ( ! isset( $_GET['page'], $_GET['action'], $_GET['id'] ) || self::SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) || 'edit' !== sanitize_key( wp_unslash( $_GET['action'] ) ) || ! current_user_can( Settings::capability() ) ) {
			return $admin_title;
		}
		$t = Store::get( absint( $_GET['id'] ) );
		// phpcs:enable
		if ( ! $t ) { return $admin_title; }
		$name = '' !== $t['name'] ? $t['name'] : __( '(untitled)', 'nitida-tables' );
		$pos  = strpos( (string) $admin_title, ' &lsaquo; ' );
		$rest = false === $pos ? '' : substr( (string) $admin_title, $pos );
		return esc_html( $name . ' (#' . (int) $t['id'] . ')' ) . $rest;
	}

	public static function register_menu() {
		$cap = Settings::capability();
		/**
		 * Filters the Nitida Tables menu label (Nitida Tables Pro adds a "Pro" mark). May hold simple HTML.
		 *
		 * @param string $label Menu label.
		 */
		$label = wp_kses( (string) apply_filters( 'nitida_tables_menu_title', __( 'Nitida Tables', 'nitida-tables' ) ), array( 'span' => array( 'class' => true ) ) );
		$top   = add_menu_page( __( 'Nitida Tables', 'nitida-tables' ), $label, $cap, self::SLUG, array( __CLASS__, 'render_tables_page' ), 'dashicons-editor-table', 26 );
		$sub = array(
			add_submenu_page( self::SLUG, __( 'All tables', 'nitida-tables' ), __( 'All tables', 'nitida-tables' ), $cap, self::SLUG, array( __CLASS__, 'render_tables_page' ) ),
			add_submenu_page( self::SLUG, __( 'Add new table', 'nitida-tables' ), __( 'Add new', 'nitida-tables' ), $cap, 'nitida-tables-new', array( __CLASS__, 'render_new_page' ) ),
			add_submenu_page( self::SLUG, __( 'Import', 'nitida-tables' ), __( 'Import', 'nitida-tables' ), $cap, 'nitida-tables-import', array( __CLASS__, 'render_import_page' ) ),
			add_submenu_page( self::SLUG, __( 'Nitida Tables settings', 'nitida-tables' ), __( 'Settings', 'nitida-tables' ), 'manage_options', 'nitida-tables-settings', array( __CLASS__, 'render_settings_page' ) ),
		);
		self::$hooks = array_values( array_filter( array_merge( array( $top ), $sub ) ) );
	}

	private static function is_plugin_screen( $hook ) {
		if ( in_array( $hook, self::$hooks, true ) ) { return true; }
		return 'toplevel_page_' . self::SLUG === $hook || false !== strpos( (string) $hook, '_page_nitida-tables-' );
	}

	public static function enqueue( $hook ) {
		if ( ! self::is_plugin_screen( $hook ) ) { return; }
		wp_enqueue_style( 'nitida-tables-admin', NITIDA_TABLES_URL . 'assets/admin/admin.css', array(), NITIDA_TABLES_VERSION );
		wp_enqueue_script( 'nitida-tables-admin', NITIDA_TABLES_URL . 'assets/admin/editor.js', array( 'wp-i18n' ), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'nitida-tables-admin', 'nitida-tables', NITIDA_TABLES_DIR . 'languages' );
		if ( self::SLUG === ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) && 'edit' !== ( isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '' ) ) { self::enqueue_list(); } // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$cfg = array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'nitida_tables_admin' ),
			'globalLabel' => Settings::highlight_label(),
			'table'       => null,
			'media'       => false,
		);
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG === $page && 'edit' === $action && current_user_can( Settings::capability() ) ) {
			$t = Store::get( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $t ) {
				if ( current_user_can( 'upload_files' ) ) {
					wp_enqueue_media(); // The "Insert image" picker in the editor.
					$cfg['media'] = true;
				}
				$cfg['table'] = array(
					'id'          => $t['id'],
					'name'        => $t['name'],
					'description' => $t['description'],
					'data'        => $t['data'],
					'visibility'  => $t['visibility'],
					'options'     => $t['options'],
					'modified'    => $t['modified'],
				);
			}
		}
		wp_add_inline_script( 'nitida-tables-admin', 'window.nitidaTablesAdmin = ' . self::json( $cfg ) . ';', 'before' );
		if ( 'nitida-tables-new' === $page ) { NewScreen::enqueue(); }
		if ( 'nitida-tables-settings' === $page ) {
			wp_enqueue_script( 'nitida-tables-settings', NITIDA_TABLES_URL . 'assets/admin/settings.js', array( 'wp-i18n', 'nitida-tables-admin' ), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );
			wp_set_script_translations( 'nitida-tables-settings', 'nitida-tables', NITIDA_TABLES_DIR . 'languages' );
		}
	}

	/** Styles and script of the All tables screen. */
	private static function enqueue_list() {
		wp_enqueue_style( 'nitida-tables-list', NITIDA_TABLES_URL . 'assets/admin/list.css', array( 'nitida-tables-admin' ), NITIDA_TABLES_VERSION );
		wp_enqueue_style( 'nitida-tables-onboarding', NITIDA_TABLES_URL . 'assets/admin/onboarding.css', array( 'nitida-tables-list' ), NITIDA_TABLES_VERSION );
		wp_enqueue_script( 'nitida-tables-list', NITIDA_TABLES_URL . 'assets/admin/list.js', array( 'wp-i18n', 'nitida-tables-admin' ), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'nitida-tables-list', 'nitida-tables', NITIDA_TABLES_DIR . 'languages' );
	}

	/* ---------------------------------------------------------------------
	 * Page chrome
	 * ------------------------------------------------------------------ */

	private static function open( $class = '' ) {
		echo '<div class="wrap tt-wrap ' . esc_attr( $class ) . '">';
	}

	private static function close() {
		echo '</div>';
	}

	/** Page title row. $actions_html is built from escaped parts by the caller. */
	private static function head( $title, $actions_html = '', $after_title = '', $title_id = '' ) {
		$span = '' !== $title_id ? '<span id="' . esc_attr( $title_id ) . '">' . esc_html( $title ) . '</span>' : esc_html( $title );
		echo wp_kses( '<div class="tt-head"><h1>' . $span . $after_title . self::title_badges() . '</h1>' . $actions_html . '</div><hr class="wp-header-end">', Kses::allowed() );
		self::notices();
	}

	/**
	 * Badges shown after every Nitida Tables screen title (Nitida Tables Pro adds "Pro").
	 *
	 * @return string HTML.
	 */
	public static function title_badges() {
		/**
		 * Filters the badges after Nitida Tables screen titles. Return escaped HTML, for example
		 * '<span class="tt-titlebadge">Pro</span>'.
		 *
		 * @param string $html Badges.
		 */
		$html = (string) apply_filters( 'nitida_tables_title_badges', '' );
		return '' !== $html ? ' ' . wp_kses( $html, array( 'span' => array( 'class' => true, 'title' => true ) ) ) : '';
	}

	private static function button( $label, $url, $class = '' ) {
		return '<a class="tt-btn ' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	private static function notice( $type, $message, $extra_html = '' ) {
		echo wp_kses( '<div class="tt-notice tt-notice-' . esc_attr( $type ) . '" role="' . ( 'err' === $type ? 'alert' : 'status' ) . '"><div>' . esc_html( $message ) . '</div>' . $extra_html . '</div>', Kses::allowed() );
	}

	private static function notices() {
		$key = 'nitida_tables_flash_' . get_current_user_id();
		$f   = get_transient( $key );
		if ( is_array( $f ) && ! empty( $f['message'] ) ) {
			delete_transient( $key );
			self::notice( 'err' === $f['type'] ? 'err' : 'ok', (string) $f['message'] );
		}
	}

	private static function can_edit_check() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Tables page: list and editor
	 * ------------------------------------------------------------------ */

	public static function render_tables_page() {
		self::can_edit_check();
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::open( 'edit' === $action ? 'tt-wrap-edit' : '' );
		if ( 'edit' === $action ) {
			self::screen_edit( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} else {
			self::screen_list();
		}
		self::close();
	}

	private static function screen_list() {
		ListScreen::render( \Closure::fromCallable( array( __CLASS__, 'head' ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Add new
	 * ------------------------------------------------------------------ */

	public static function render_new_page() {
		self::can_edit_check();
		self::open( 'tt-new' );
		self::head( __( 'Add new table', 'nitida-tables' ), self::button( __( 'All tables', 'nitida-tables' ), self::url() ) );
		NewScreen::render();
		self::close();
	}

	public static function handle_create() {
		self::guard( 'nitida_tables_create' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in self::guard().
		$rows = isset( $_POST['rows'] ) ? max( 1, min( 500, absint( $_POST['rows'] ) ) ) : 5; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in self::guard().
		$cols = isset( $_POST['cols'] ) ? max( 1, min( 50, absint( $_POST['cols'] ) ) ) : 4; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in self::guard().
		$data = self::read_html( 'tt_html' );
		if ( null === $data ) { $data = self::read_text( 'tt_text' ); }
		if ( is_wp_error( $data ) ) {
			self::flash( 'err', $data->get_error_message() );
			self::redirect( self::page_url( 'nitida-tables-new' ) );
		}
		if ( null === $data ) {
			$data = array();
			for ( $r = 0; $r < $rows; $r++ ) {
				$row = array();
				for ( $c = 0; $c < $cols; $c++ ) {
					/* translators: %d: column number */
					$row[] = 0 === $r ? sprintf( __( 'Column %d', 'nitida-tables' ), $c + 1 ) : '';
				}
				$data[] = $row;
			}
		}
		if ( '' === $name ) { $name = __( 'New table', 'nitida-tables' ); }
		$id = Store::create( $name, $data );
		if ( ! $id ) {
			self::flash( 'err', __( 'The table could not be created.', 'nitida-tables' ) );
			self::redirect( self::page_url( 'nitida-tables-new' ) );
		}
		self::flash( 'ok', __( 'Table created.', 'nitida-tables' ) );
		self::redirect( self::url( array( 'action' => 'edit', 'id' => $id ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Copy, trash, export, restore revision
	 * ------------------------------------------------------------------ */

	public static function handle_copy() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		self::guard( 'nitida_tables_copy_' . $id );
		$new = Store::copy( $id );
		if ( $new ) {
			self::flash( 'ok', __( 'Table duplicated.', 'nitida-tables' ) );
			self::redirect( self::url( array( 'action' => 'edit', 'id' => $new ) ) );
		}
		self::flash( 'err', __( 'The table could not be duplicated.', 'nitida-tables' ) );
		self::redirect( self::url() );
	}

	public static function handle_trash() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		self::guard( 'nitida_tables_trash_' . $id );
		if ( Store::delete( $id ) ) {
			self::flash( 'ok', __( 'Table moved to the trash.', 'nitida-tables' ) );
		} else {
			self::flash( 'err', __( 'The table could not be moved to the trash.', 'nitida-tables' ) );
		}
		self::redirect( self::url() );
	}

	/** Bulk actions from the All tables screen: download a JSON backup of the selection, or move it to the trash. */
	public static function handle_bulk() {
		self::guard( 'nitida_tables_bulk' );
		$ids = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in guard(); each value is cast with absint().
		$op  = isset( $_POST['bulk_op'] ) ? sanitize_key( wp_unslash( $_POST['bulk_op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		if ( ! $ids ) {
			self::flash( 'err', __( 'Select at least one table first.', 'nitida-tables' ) );
			self::redirect( self::url() );
		}
		if ( 'download' === $op ) {
			ListScreen::bulk_download( $ids );
		}
		if ( 'trash' === $op ) {
			$n = ListScreen::bulk_trash( $ids );
			/* translators: %d: number of tables */
			self::flash( $n ? 'ok' : 'err', $n ? sprintf( _n( '%d table moved to the trash.', '%d tables moved to the trash.', $n, 'nitida-tables' ), $n ) : __( 'The tables could not be moved to the trash.', 'nitida-tables' ) );
		}
		self::redirect( self::url() );
	}

	public static function handle_export() {
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		$format = ( isset( $_GET['format'] ) && 'json' === sanitize_key( wp_unslash( $_GET['format'] ) ) ) ? 'json' : 'csv'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::guard( 'nitida_tables_export_' . $id );
		$t = Store::get( $id );
		if ( ! $t ) { wp_die( esc_html__( 'Table not found.', 'nitida-tables' ), '', array( 'response' => 404 ) ); }
		$method = 'json' === $format ? 'json_build' : 'csv_build';
		if ( ! self::importer_has( $method ) ) { wp_die( esc_html__( 'The exporter is not available.', 'nitida-tables' ), '', array( 'response' => 500 ) ); }
		nocache_headers();
		if ( 'json' === $format ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="table-' . (int) $id . '.json"' );
			echo Importer::json_build( $t['data'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- File download, not HTML.
		} else {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="table-' . (int) $id . '.csv"' );
			echo "\xEF\xBB\xBF" . Importer::csv_build( $t['data'], ',' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- File download, not HTML.
		}
		exit;
	}

	public static function handle_restore_revision() {
		$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		$rev = isset( $_GET['rev'] ) ? absint( $_GET['rev'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::guard( 'nitida_tables_restore_' . $id . '_' . $rev );
		$t = Store::get( $id );
		$r = $rev ? get_post( $rev ) : null;
		if ( ! $t || ! $r || 'revision' !== $r->post_type || (int) $r->post_parent !== (int) $t['post_id'] ) {
			wp_die( esc_html__( 'This revision does not belong to this table.', 'nitida-tables' ), '', array( 'response' => 400 ) );
		}
		$ok = Store::without_content_filters( function () use ( $rev ) { return wp_restore_post_revision( $rev ); } );
		if ( $ok ) {
			do_action( 'nitida_tables_saved', $id, Store::get( $id ) );
			self::flash( 'ok', __( 'Revision restored. The cell data was rolled back.', 'nitida-tables' ) );
		} else {
			self::flash( 'err', __( 'The revision could not be restored.', 'nitida-tables' ) );
		}
		self::redirect( self::url( array( 'action' => 'edit', 'id' => $id ) ) );
	}

	/* ---------------------------------------------------------------------
	 * AJAX: save, preview, parse
	 * ------------------------------------------------------------------ */

	public static function ajax_save() {
		self::ajax_guard();
		$p  = self::payload();
		$id = isset( $p['id'] ) ? absint( $p['id'] ) : 0;
		if ( ! $id || ! isset( $p['data'] ) || ! is_array( $p['data'] ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid request.', 'nitida-tables' ) ), 400 );
		}
		$patch = array( 'data' => $p['data'] );
		foreach ( array( 'name', 'description' ) as $k ) {
			if ( isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ) { $patch[ $k ] = (string) $p[ $k ]; }
		}
		foreach ( array( 'visibility', 'options' ) as $k ) {
			if ( isset( $p[ $k ] ) && is_array( $p[ $k ] ) ) { $patch[ $k ] = $p[ $k ]; }
		}
		$expected = isset( $p['expected_modified'] ) ? (int) $p['expected_modified'] : null;
		/**
		 * Short-circuits a save from the editor, for example to send the change for review (Nitida Tables Pro).
		 * Return null to save normally, or an array with 'message' to stop here without changing the table.
		 *
		 * @param null|array $pre      Result.
		 * @param int        $id       Table number.
		 * @param array      $patch    Changes (data, visibility, options, name, description).
		 * @param int|null   $expected Modified time the editor started from.
		 */
		$pre = apply_filters( 'nitida_tables_pre_save', null, $id, $patch, $expected );
		if ( is_array( $pre ) ) {
			$cur = Store::get( $id );
			wp_send_json_success( array( 'modified' => $cur ? (int) $cur['modified'] : 0, 'notice' => isset( $pre['message'] ) ? (string) $pre['message'] : '' ) );
		}
		$res      = Store::save( $id, $patch, $expected );
		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( array( 'modified' => (int) $res['modified'] ) );
		}
		wp_send_json_error( array(
			'error'    => (string) $res['error'],
			'conflict' => null !== $expected && (int) $res['modified'] && (int) $res['modified'] !== $expected,
			'modified' => (int) $res['modified'],
		) );
	}

	/** Lifetime of a stored preview (the frame may reload while the editor is open). */
	const PREVIEW_TTL = 600;

	/**
	 * Stores a rendered preview (table markup + extra CSS) under a random token and returns the URL of the preview
	 * document for the sandboxed iframe. The document itself is printed by handle_preview() with the script and style
	 * API; nothing is written into the page as a string.
	 *
	 * @param string $table_html Table markup from the renderer (already escaped).
	 * @param string $cap        Capability the viewer needs.
	 * @return string
	 */
	private static function preview_url( $table_html, $cap ) {
		$token = wp_generate_password( 32, false );
		// One stored preview per user: a new preview replaces the previous one instead of adding rows.
		set_transient( 'nitida_tables_pv_' . get_current_user_id(), array( 'token' => $token, 'html' => $table_html, 'css' => Renderer::settings_css(), 'cap' => $cap ), self::PREVIEW_TTL );
		return add_query_arg(
			array( 'action' => 'nitida_tables_preview', 'token' => $token, '_wpnonce' => wp_create_nonce( 'nitida_tables_admin' ) ),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Prints the preview document (admin-post): the front-end CSS and JS plus a small height reporter, registered as
	 * ordinary assets and printed with wp_print_styles()/wp_print_scripts(). No wp_head(), so no admin bar.
	 */
	public static function handle_preview() {
		$token = isset( $_GET['token'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked below; the token is reduced to alphanumerics.
		$pv    = get_current_user_id() ? get_transient( 'nitida_tables_pv_' . get_current_user_id() ) : false;
		if ( '' === $token || ! is_array( $pv ) || ! isset( $pv['html'], $pv['cap'], $pv['token'] ) || ! hash_equals( (string) $pv['token'], $token ) || ! current_user_can( (string) $pv['cap'] ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nitida_tables_admin' );

		wp_register_style( 'nitida-tables-preview-frame', NITIDA_TABLES_URL . 'assets/admin/preview-frame.css', array(), NITIDA_TABLES_VERSION );
		wp_register_style( 'nitida-tables-preview', NITIDA_TABLES_URL . 'assets/css/frontend.css', array( 'nitida-tables-preview-frame' ), NITIDA_TABLES_VERSION );
		if ( ! empty( $pv['css'] ) ) { wp_add_inline_style( 'nitida-tables-preview', (string) $pv['css'] ); }
		wp_register_script( 'nitida-tables-preview', NITIDA_TABLES_URL . 'assets/js/frontend.js', array(), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );
		wp_register_script( 'nitida-tables-preview-frame', NITIDA_TABLES_URL . 'assets/admin/preview-frame.js', array( 'nitida-tables-preview' ), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">';
		wp_print_styles( 'nitida-tables-preview' );
		echo '</head><body>';
		echo $pv['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Table markup escaped by the renderer.
		wp_print_scripts( 'nitida-tables-preview-frame' );
		echo '</body></html>';
		exit;
	}

	public static function ajax_preview() {
		self::ajax_guard();
		$p    = self::payload();
		$id   = isset( $p['id'] ) ? absint( $p['id'] ) : 0;
		$base = $id ? Store::get( $id ) : null;
		if ( ! $base || ! isset( $p['data'] ) || ! is_array( $p['data'] ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid request.', 'nitida-tables' ) ), 400 );
		}
		$data = Store::clean_cells( Store::normalize_data( $p['data'] ) );
		$t    = $base;
		$t['data']       = $data;
		$t['visibility'] = Store::normalize_visibility( isset( $p['visibility'] ) ? $p['visibility'] : null, count( $data ), count( $data[0] ) );
		$t['options']    = Store::normalize_options( isset( $p['options'] ) && is_array( $p['options'] ) ? array_merge( $base['options'], $p['options'] ) : $base['options'], count( $data[0] ) );
		if ( isset( $p['name'] ) && is_scalar( $p['name'] ) ) { $t['name'] = (string) $p['name']; }
		wp_send_json_success( array( 'url' => self::preview_url( Renderer::render_table( $t, array( 'context' => 'preview' ) ), Settings::capability() ) ) );
	}

	/** Parses an uploaded file or pasted text for the editor ("Replace data"). */
	public static function ajax_parse() {
		self::ajax_guard();
		$data = self::read_upload( 'file' );
		if ( null === $data ) { $data = self::read_text( 'text' ); }
		if ( null === $data ) {
			wp_send_json_error( array( 'error' => __( 'The file is empty or could not be read.', 'nitida-tables' ) ), 400 );
		}
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'error' => $data->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'data' => Store::clean_cells( Store::normalize_data( $data ) ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Import screen
	 * ------------------------------------------------------------------ */

	public static function render_import_page() {
		self::can_edit_check();
		self::open( 'tt-import' );
		self::head( __( 'Import', 'nitida-tables' ), self::button( __( 'All tables', 'nitida-tables' ), self::url() ) );

		$key = 'nitida_tables_import_result_' . get_current_user_id();
		if ( isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$res = get_transient( $key );
			delete_transient( $key );
			if ( is_array( $res ) ) { self::tablepress_result( $res ); }
		}

		echo '<form class="tt-card tt-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<h2>' . esc_html__( 'Create a table from a file or pasted data', 'nitida-tables' ) . '</h2>';
		echo '<input type="hidden" name="action" value="nitida_tables_import">';
		wp_nonce_field( 'nitida_tables_import' );
		echo '<label class="tt-field"><span>' . esc_html__( 'Table name', 'nitida-tables' ) . '</span><input type="text" name="name" class="tt-input" placeholder="' . esc_attr__( 'Defaults to the file name', 'nitida-tables' ) . '"></label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'File', 'nitida-tables' ) . '</span><input type="file" name="tt_file" accept=".csv,.tsv,.txt,.xlsx,.html,.htm,.json"></label>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'Supported: CSV, TSV, Excel (XLSX), HTML tables and JSON. The first row becomes the header row.', 'nitida-tables' ) . '</p>';
		self::paste_box( __( 'Or paste a table', 'nitida-tables' ) );
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'If you choose a file and paste data, the file is used.', 'nitida-tables' ) . '</p>';
		echo '<div class="tt-formfoot"><button type="submit" class="tt-btn tt-btn-primary">' . esc_html__( 'Create table', 'nitida-tables' ) . '</button></div>';
		echo '</form>';

		$tables = self::importer_has( 'tablepress_tables' ) ? (array) Importer::tablepress_tables() : array();
		if ( $tables ) {
			echo '<div class="tt-card"><div class="tt-cardhead"><h2>' . esc_html__( 'Import from TablePress', 'nitida-tables' ) . '</h2>';
			echo '<p class="tt-muted">' . esc_html__( 'Data is copied and TablePress is not touched. Table numbers stay the same, so existing [table id=N] shortcodes can keep working.', 'nitida-tables' ) . '</p></div>';
			echo '<div class="tt-tablewrap"><table class="tt-list"><thead><tr><th scope="col">' . esc_html__( 'ID', 'nitida-tables' ) . '</th><th scope="col">' . esc_html__( 'Name', 'nitida-tables' ) . '</th><th scope="col">' . esc_html__( 'Size', 'nitida-tables' ) . '</th><th scope="col">' . esc_html__( 'Status', 'nitida-tables' ) . '</th></tr></thead><tbody>';
			foreach ( $tables as $tp ) {
				/* translators: 1: number of rows, 2: number of columns */
				$size = sprintf( __( '%1$d rows, %2$d columns', 'nitida-tables' ), (int) $tp['rows'], (int) $tp['cols'] );
				echo '<tr><td class="tt-id">' . (int) $tp['id'] . '</td><td>' . esc_html( (string) $tp['name'] ) . '</td><td class="tt-nowrap">' . esc_html( $size ) . '</td><td>'
					. ( ! empty( $tp['imported'] ) ? '<span class="tt-pill tt-pill-ok">' . esc_html__( 'Imported', 'nitida-tables' ) . '</span>' : '<span class="tt-pill">' . esc_html__( 'Not imported', 'nitida-tables' ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<form class="tt-cardfoot" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="nitida_tables_import_tablepress">';
			wp_nonce_field( 'nitida_tables_import_tablepress' );
			echo '<label class="tt-check"><input type="checkbox" name="overwrite" value="1"> ' . esc_html__( 'Overwrite tables that were already imported', 'nitida-tables' ) . '</label>';
			echo '<button type="submit" class="tt-btn tt-btn-primary">' . esc_html__( 'Import TablePress tables', 'nitida-tables' ) . '</button>';
			echo '</form></div>';
		}
		self::close();
	}

	private static function tablepress_result( array $res ) {
		$imp = isset( $res['imported'] ) ? array_map( 'intval', (array) $res['imported'] ) : array();
		$skp = isset( $res['skipped'] ) ? array_map( 'intval', (array) $res['skipped'] ) : array();
		$err = isset( $res['errors'] ) ? (array) $res['errors'] : array();
		$extra = '';
		if ( $imp ) { /* translators: %s: list of table numbers */ $extra .= '<div class="tt-muted">' . esc_html( sprintf( __( 'Imported: %s', 'nitida-tables' ), implode( ', ', $imp ) ) ) . '</div>'; }
		if ( $skp ) { /* translators: %s: list of table numbers */ $extra .= '<div class="tt-muted">' . esc_html( sprintf( __( 'Skipped (already imported): %s', 'nitida-tables' ), implode( ', ', $skp ) ) ) . '</div>'; }
		if ( $err ) {
			$extra .= '<ul class="tt-errlist">';
			foreach ( $err as $e ) { $extra .= '<li>' . esc_html( (string) $e ) . '</li>'; }
			$extra .= '</ul>';
		}
		self::notice(
			$err ? 'err' : 'ok',
			/* translators: 1: number imported, 2: number skipped, 3: number of errors */
			sprintf( __( '%1$d imported, %2$d skipped, %3$d errors.', 'nitida-tables' ), count( $imp ), count( $skp ), count( $err ) ),
			$extra
		);
		if ( $imp && ! Settings::get( 'compat_shortcode' ) && current_user_can( 'manage_options' ) ) {
			self::notice(
				'info',
				__( 'Your posts may still use TablePress shortcodes such as [table id=1]. Turn on the compatibility setting so they display the imported tables.', 'nitida-tables' ),
				'<a href="' . esc_url( self::page_url( 'nitida-tables-settings' ) ) . '">' . esc_html__( 'Open settings', 'nitida-tables' ) . '</a>'
			);
		}
	}

	public static function handle_import() {
		self::guard( 'nitida_tables_import' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in self::guard().
		$data = self::read_upload( 'tt_file' );
		if ( null === $data ) {
			$data = self::read_html( 'tt_html' );
			if ( null === $data ) { $data = self::read_text( 'tt_text' ); }
		} elseif ( '' === $name && ! empty( $_FILES['tt_file']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$name = sanitize_text_field( pathinfo( sanitize_file_name( wp_unslash( $_FILES['tt_file']['name'] ) ), PATHINFO_FILENAME ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( null === $data ) {
			self::flash( 'err', __( 'Choose a file or paste some data first.', 'nitida-tables' ) );
			self::redirect( self::page_url( 'nitida-tables-import' ) );
		}
		if ( is_wp_error( $data ) ) {
			self::flash( 'err', $data->get_error_message() );
			self::redirect( self::page_url( 'nitida-tables-import' ) );
		}
		if ( '' === $name ) { $name = __( 'Imported table', 'nitida-tables' ); }
		$id = Store::create( $name, $data );
		if ( ! $id ) {
			self::flash( 'err', __( 'The table could not be created.', 'nitida-tables' ) );
			self::redirect( self::page_url( 'nitida-tables-import' ) );
		}
		do_action( 'nitida_tables_imported', $id, $data ); // After a file, HTML or pasted import created a table.
		self::flash( 'ok', __( 'Table imported. Check the header row and the columns below.', 'nitida-tables' ) );
		self::redirect( self::url( array( 'action' => 'edit', 'id' => $id ) ) );
	}

	public static function handle_import_tablepress() {
		self::guard( 'nitida_tables_import_tablepress' );
		$overwrite = ! empty( $_POST['overwrite'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		if ( self::importer_has( 'tablepress_import' ) ) {
			$res = Importer::tablepress_import( $overwrite );
		} else {
			$res = array( 'imported' => array(), 'skipped' => array(), 'errors' => array( __( 'The importer is not available.', 'nitida-tables' ) ) );
		}
		set_transient( 'nitida_tables_import_result_' . get_current_user_id(), $res, 300 );
		self::redirect( self::page_url( 'nitida-tables-import', array( 'done' => 1 ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings screen
	 * ------------------------------------------------------------------ */

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		$s   = Settings::all();
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'appearance'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			'appearance' => __( 'Appearance', 'nitida-tables' ),
			'display'    => __( 'Display', 'nitida-tables' ),
			'advanced'   => __( 'Advanced', 'nitida-tables' ),
			'tools'      => __( 'Tools', 'nitida-tables' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) { $tab = 'appearance'; }

		self::open( 'tt-wrap-settings' );
		self::head( __( 'Settings', 'nitida-tables' ), self::button( __( 'All tables', 'nitida-tables' ), self::url() ) );

		echo '<nav class="tt-tabs" aria-label="' . esc_attr__( 'Settings sections', 'nitida-tables' ) . '">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="tt-tab' . ( $k === $tab ? ' is-on' : '' ) . '" data-tab="' . esc_attr( $k ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::page_url( 'nitida-tables-settings', array( 'tab' => $k ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		echo '<div class="tt-settings-layout' . ( 'tools' === $tab ? ' is-tools' : '' ) . '">';
		echo '<form class="tt-settings" id="tt-settings-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( 'tools' === $tab ? ' hidden' : '' ) . '>';
		echo '<input type="hidden" name="action" value="nitida_tables_save_settings"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" id="tt-settings-tab">';
		wp_nonce_field( 'nitida_tables_save_settings' );

		/* Appearance */
		echo '<section class="tt-panel" data-panel="appearance"' . ( 'appearance' === $tab ? '' : ' hidden' ) . '>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Table style', 'nitida-tables' ) . '</h2>';
		echo '<div class="tt-choices" role="radiogroup" aria-label="' . esc_attr__( 'Table style', 'nitida-tables' ) . '">';
		$styles = array(
			'clean'    => array( __( 'Clean', 'nitida-tables' ), __( 'Light header, row lines', 'nitida-tables' ) ),
			'striped'  => array( __( 'Striped', 'nitida-tables' ), __( 'Every other row shaded', 'nitida-tables' ) ),
			'bordered' => array( __( 'Bordered', 'nitida-tables' ), __( 'Lines around every cell', 'nitida-tables' ) ),
			'minimal'  => array( __( 'Minimal', 'nitida-tables' ), __( 'No frame, blends into the page', 'nitida-tables' ) ),
		);
		foreach ( $styles as $k => $v ) {
			echo '<label class="tt-choice tt-choice-' . esc_attr( $k ) . '"><input type="radio" name="style" value="' . esc_attr( $k ) . '"' . checked( $s['style'], $k, false ) . '><span class="tt-choice-art" aria-hidden="true"><i></i><i></i><i></i><i></i></span><strong>' . esc_html( $v[0] ) . '</strong><span class="tt-muted">' . esc_html( $v[1] ) . '</span></label>';
		}
		echo '</div>';
		echo '<div class="tt-grid2">';
		echo '<fieldset class="tt-seg"><legend>' . esc_html__( 'Density', 'nitida-tables' ) . '</legend>';
		self::seg( 'density', array( 'comfortable' => __( 'Comfortable', 'nitida-tables' ), 'compact' => __( 'Compact', 'nitida-tables' ) ), $s['density'] );
		echo '</fieldset>';
		echo '<fieldset class="tt-seg"><legend>' . esc_html__( 'Header row', 'nitida-tables' ) . '</legend>';
		self::seg( 'header_style', array( 'subtle' => __( 'Subtle', 'nitida-tables' ), 'accent' => __( 'Accent color', 'nitida-tables' ) ), $s['header_style'] );
		echo '</fieldset></div>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Corner radius', 'nitida-tables' ) . ' <output id="tt-radius-out">' . (int) $s['radius'] . ' px</output></span><input type="range" name="radius" min="0" max="24" step="1" value="' . (int) $s['radius'] . '" class="tt-range" aria-describedby="tt-radius-out"></label>';
		echo '</div>';

		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Color', 'nitida-tables' ) . '</h2>';
		$use_theme = '' === $s['accent'];
		$is_var    = 0 === strpos( $s['accent'], 'var(' );
		echo '<label class="tt-check"><input type="checkbox" id="tt-accent-theme"' . checked( $use_theme, true, false ) . '> ' . esc_html__( 'Use my theme\'s primary color', 'nitida-tables' ) . '</label>';
		echo '<div class="tt-colorrow" id="tt-accent-row"' . ( $use_theme ? ' hidden' : '' ) . '>';
		echo '<input type="color" id="tt-accent-picker" value="' . esc_attr( ( ! $use_theme && ! $is_var && 7 === strlen( $s['accent'] ) ) ? $s['accent'] : '#2563eb' ) . '" aria-label="' . esc_attr__( 'Pick a color', 'nitida-tables' ) . '">';
		echo '<input type="text" name="accent" id="tt-accent" class="tt-input tt-w-md" value="' . esc_attr( $s['accent'] ) . '" placeholder="#2563eb" autocomplete="off" spellcheck="false">';
		echo '<div class="tt-swatches">';
		foreach ( array( '#2563eb', '#7c3aed', '#db2777', '#ea580c', '#16a34a', '#0891b2', '#334155' ) as $sw ) {
			echo '<button type="button" class="tt-swatch" data-color="' . esc_attr( $sw ) . '" style="--sw:' . esc_attr( $sw ) . '" aria-label="' . esc_attr( $sw ) . '"></button>';
		}
		echo '</div></div>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'Used for links, sorting arrows, the search focus ring and the accent header. A CSS variable such as var(--brand) also works.', 'nitida-tables' ) . '</p>';
		echo '<fieldset class="tt-radios"><legend>' . esc_html__( 'Dark mode', 'nitida-tables' ) . '</legend>';
		self::radio( 'dark_mode', 'off', $s['dark_mode'], __( 'Off', 'nitida-tables' ), '' );
		self::radio( 'dark_mode', 'auto', $s['dark_mode'], __( 'Follow the visitor\'s system', 'nitida-tables' ), __( 'Uses the prefers-color-scheme setting of the browser.', 'nitida-tables' ) );
		self::radio( 'dark_mode', 'selector', $s['dark_mode'], __( 'When a CSS selector matches', 'nitida-tables' ), __( 'For themes that add a class such as html.dark or body.dark-mode.', 'nitida-tables' ) );
		echo '<label class="tt-field tt-sub" id="tt-dark-selector-field"' . ( 'selector' === $s['dark_mode'] ? '' : ' hidden' ) . '><span>' . esc_html__( 'CSS selector', 'nitida-tables' ) . '</span><input type="text" name="dark_selector" class="tt-input tt-w-md" value="' . esc_attr( $s['dark_selector'] ) . '" placeholder="html.dark" autocomplete="off" spellcheck="false"></label>';
		echo '</fieldset></div>';
		echo '</section>';

		/* Display */
		echo '<section class="tt-panel" data-panel="display"' . ( 'display' === $tab ? '' : ' hidden' ) . '>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Phones and narrow columns', 'nitida-tables' ) . '</h2>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'Rows turn into cards when the table is narrower than this. On screens below 720 pixels cards are always used, unless you turn them off.', 'nitida-tables' ) . '</p>';
		echo '<fieldset class="tt-seg"><legend class="screen-reader-text">' . esc_html__( 'Card layout', 'nitida-tables' ) . '</legend>';
		self::seg( 'cards', array( '480' => __( 'Narrow (480 px)', 'nitida-tables' ), '600' => __( 'Default (600 px)', 'nitida-tables' ), '760' => __( 'Wide (760 px)', 'nitida-tables' ), 'off' => __( 'Never, scroll sideways', 'nitida-tables' ) ), $s['cards'] );
		echo '</fieldset></div>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Search and sorting', 'nitida-tables' ) . '</h2>';
		echo '<div class="tt-grid2"><label class="tt-field"><span>' . esc_html__( 'Show the search box from this many rows', 'nitida-tables' ) . '</span><input type="number" name="search_min" class="tt-input tt-w-sm" min="0" max="1000" value="' . (int) $s['search_min'] . '"><em class="tt-muted">' . esc_html__( '0 turns search off. Applies to new tables; each table can override it.', 'nitida-tables' ) . '</em></label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Search box text', 'nitida-tables' ) . '</span><input type="text" name="search_placeholder" class="tt-input" maxlength="60" value="' . esc_attr( $s['search_placeholder'] ) . '" placeholder="' . esc_attr__( 'Search this table', 'nitida-tables' ) . '"></label></div>';
		echo '<label class="tt-check"><input type="checkbox" name="show_count" value="1"' . checked( ! empty( $s['show_count'] ), true, false ) . '> ' . esc_html__( 'Show the row count next to the search box', 'nitida-tables' ) . '</label>';
		echo '<label class="tt-check"><input type="checkbox" name="sortable" value="1"' . checked( ! empty( $s['sortable'] ), true, false ) . '> ' . esc_html__( 'Let visitors sort by clicking a column header (new tables)', 'nitida-tables' ) . '</label>';
		echo '</div>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Highlight', 'nitida-tables' ) . '</h2>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Badge text on the first row', 'nitida-tables' ) . '</span><input type="text" name="highlight_label" class="tt-input tt-w-md" maxlength="40" value="' . esc_attr( $s['highlight_label'] ) . '" placeholder="' . esc_attr__( 'Latest', 'nitida-tables' ) . '"></label>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'Shown when a table has "Highlight the first row" turned on, for example for the newest release or the recommended plan. Each table can use its own text.', 'nitida-tables' ) . '</p></div>';
		echo '</section>';

		/* Advanced */
		echo '<section class="tt-panel" data-panel="advanced"' . ( 'advanced' === $tab ? '' : ' hidden' ) . '>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Access', 'nitida-tables' ) . '</h2>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Who can create and edit tables', 'nitida-tables' ) . '</span><select name="editor_role" class="tt-input tt-w-md">';
		foreach ( array( 'admin' => __( 'Administrators only', 'nitida-tables' ), 'editor' => __( 'Editors and administrators', 'nitida-tables' ), 'author' => __( 'Authors, editors and administrators', 'nitida-tables' ) ) as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['editor_role'], $k, false ) . '>' . esc_html( $v ) . '</option>';
		}
		echo '</select></label><p class="tt-muted tt-tight">' . esc_html__( 'Only administrators can change these settings.', 'nitida-tables' ) . '</p></div>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Performance', 'nitida-tables' ) . '</h2><fieldset class="tt-radios"><legend class="screen-reader-text">' . esc_html__( 'CSS loading', 'nitida-tables' ) . '</legend>';
		self::radio( 'css_mode', 'file', $s['css_mode'], __( 'Stylesheet file', 'nitida-tables' ), __( 'Recommended. The browser caches the file.', 'nitida-tables' ) );
		self::radio( 'css_mode', 'inline', $s['css_mode'], __( 'Inline', 'nitida-tables' ), __( 'Print the CSS and script in the page. Use this if an optimization plugin strips unused plugin CSS.', 'nitida-tables' ) );
		echo '</fieldset><p class="tt-muted tt-tight">' . esc_html__( 'Assets load only on pages that show a table.', 'nitida-tables' ) . '</p></div>';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Compatibility and cleanup', 'nitida-tables' ) . '</h2>';
		echo '<label class="tt-check"><input type="checkbox" name="compat_shortcode" value="1"' . checked( ! empty( $s['compat_shortcode'] ), true, false ) . '> ' . esc_html__( 'Also handle [table id=N] shortcodes (TablePress compatibility)', 'nitida-tables' ) . '</label>';
		echo '<label class="tt-check"><input type="checkbox" name="delete_on_uninstall" value="1"' . checked( ! empty( $s['delete_on_uninstall'] ), true, false ) . '> ' . esc_html__( 'Delete all tables and settings when the plugin is deleted', 'nitida-tables' ) . '</label>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'Off by default, so deleting the plugin never removes your tables.', 'nitida-tables' ) . '</p></div>';
		echo '</section>';

		echo '<div class="tt-formfoot" id="tt-settings-foot"' . ( 'tools' === $tab ? ' hidden' : '' ) . '><button type="submit" class="tt-btn tt-btn-primary">' . esc_html__( 'Save settings', 'nitida-tables' ) . '</button><span class="tt-muted" id="tt-settings-dirty" hidden>' . esc_html__( 'Unsaved changes', 'nitida-tables' ) . '</span></div>';
		echo '</form>';

		/* Tools (separate forms) */
		echo '<section class="tt-panel tt-tools" data-panel="tools"' . ( 'tools' === $tab ? '' : ' hidden' ) . '>';
		$ids   = Store::ids();
		$used  = 0;
		foreach ( Store::usage_map() as $list ) { $used += count( $list ); }
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Backup', 'nitida-tables' ) . '</h2><p class="tt-muted tt-tight">' . esc_html__( 'Download every table with its options as one JSON file. Restore it here on this or another site.', 'nitida-tables' ) . '</p>';
		echo wp_kses( '<p>' . self::button( __( 'Download backup', 'nitida-tables' ), self::post_url( 'nitida_tables_backup', array(), 'nitida_tables_backup' ), 'tt-btn-primary' ) . '</p>', Kses::allowed() );
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tt-inline-form"><input type="hidden" name="action" value="nitida_tables_restore_backup">';
		wp_nonce_field( 'nitida_tables_restore_backup' );
		echo '<label class="tt-field"><span>' . esc_html__( 'Restore from a backup file', 'nitida-tables' ) . '</span><input type="file" name="tt_backup" accept=".json,application/json" required></label>';
		echo '<label class="tt-check"><input type="checkbox" name="replace" value="1"> ' . esc_html__( 'Replace tables that have the same number (otherwise they get new numbers)', 'nitida-tables' ) . '</label>';
		echo '<button type="submit" class="tt-btn">' . esc_html__( 'Restore', 'nitida-tables' ) . '</button></form></div>';

		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Reset', 'nitida-tables' ) . '</h2><p class="tt-muted tt-tight">' . esc_html__( 'Put all settings back to their defaults. Your tables are not changed.', 'nitida-tables' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nitida_tables_reset_settings">';
		wp_nonce_field( 'nitida_tables_reset_settings' );
		echo '<button type="submit" class="tt-btn tt-btn-danger" data-tt-confirm="' . esc_attr__( 'Reset all Nitida Tables settings to their defaults?', 'nitida-tables' ) . '">' . esc_html__( 'Reset settings', 'nitida-tables' ) . '</button></form></div>';

		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'System status', 'nitida-tables' ) . '</h2><table class="tt-sysinfo"><tbody>';
		$rows = array(
			__( 'Version', 'nitida-tables' )            => NITIDA_TABLES_VERSION,
			__( 'Tables', 'nitida-tables' )             => (string) count( $ids ),
			__( 'Table embeds in posts', 'nitida-tables' ) => (string) $used,
			__( 'Excel import (PHP zip)', 'nitida-tables' ) => class_exists( 'ZipArchive' ) ? __( 'Available', 'nitida-tables' ) : __( 'Missing', 'nitida-tables' ),
			__( 'HTML import (PHP DOM)', 'nitida-tables' )  => class_exists( 'DOMDocument' ) ? __( 'Available', 'nitida-tables' ) : __( 'Missing', 'nitida-tables' ),
			__( 'TablePress tables found', 'nitida-tables' ) => ( class_exists( Importer::class ) && method_exists( Importer::class, 'tablepress_tables' ) ) ? (string) count( Importer::tablepress_tables() ) : '0',
		);
		foreach ( $rows as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '</section>';

		/* Live preview */
		echo '<aside class="tt-card tt-settings-preview" id="tt-settings-preview" aria-label="' . esc_attr__( 'Live preview', 'nitida-tables' ) . '"' . ( 'tools' === $tab ? ' hidden' : '' ) . '>';
		echo '<div class="tt-previewhead"><strong>' . esc_html__( 'Live preview', 'nitida-tables' ) . '</strong><span class="tt-devices"><button type="button" class="tt-btn tt-btn-sm is-on" data-device="desktop" aria-pressed="true">' . esc_html__( 'Desktop', 'nitida-tables' ) . '</button><button type="button" class="tt-btn tt-btn-sm" data-device="phone" aria-pressed="false">' . esc_html__( 'Phone', 'nitida-tables' ) . '</button></span></div>';
		echo '<div class="tt-previewstage"><div class="tt-previewframe" id="tt-settings-frame"><iframe id="tt-settings-iframe" title="' . esc_attr__( 'Table preview', 'nitida-tables' ) . '" sandbox="allow-scripts"></iframe></div></div>';
		echo '<p class="tt-muted tt-tight tt-pad-x">' . esc_html__( 'A sample table. Changes show here before you save.', 'nitida-tables' ) . '</p></aside>';
		echo '</div>';
		self::close();
	}

	/** Segmented radio buttons. */
	private static function seg( $name, array $options, $current ) {
		echo '<span class="tt-segbtns">';
		foreach ( $options as $value => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . checked( (string) $current, (string) $value, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</span>';
	}

	private static function radio( $name, $value, $current, $label, $help ) {
		echo '<label class="tt-radio"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '><span><strong>' . esc_html( $label ) . '</strong>';
		if ( '' !== $help ) { echo '<span class="tt-muted tt-help">' . esc_html( $help ) . '</span>'; }
		echo '</span></label>';
	}

	/** Settings from a submitted form (save and live preview share it). @return array<string,mixed> */
	private static function settings_from_request( array $src ) {
		$keys = array( 'accent', 'style', 'density', 'header_style', 'cards', 'search_placeholder', 'editor_role', 'css_mode', 'dark_mode', 'dark_selector', 'highlight_label' );
		$in   = array();
		foreach ( $keys as $k ) {
			if ( isset( $src[ $k ] ) && is_scalar( $src[ $k ] ) ) { $in[ $k ] = (string) wp_unslash( $src[ $k ] ); }
		}
		$in['radius']              = isset( $src['radius'] ) ? absint( $src['radius'] ) : 12;
		$in['search_min']          = isset( $src['search_min'] ) ? absint( $src['search_min'] ) : 8;
		$in['show_count']          = empty( $src['show_count'] ) ? 0 : 1;
		$in['sortable']            = empty( $src['sortable'] ) ? 0 : 1;
		$in['compat_shortcode']    = empty( $src['compat_shortcode'] ) ? 0 : 1;
		$in['delete_on_uninstall'] = empty( $src['delete_on_uninstall'] ) ? 0 : 1;
		return $in;
	}

	public static function handle_save_settings() {
		self::guard( 'nitida_tables_save_settings', 'manage_options' );
		$in  = self::settings_from_request( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard(); values are sanitized by Settings::sanitize().
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'appearance'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		Settings::update( $in );
		$saved = Settings::all();
		$msg   = __( 'Settings saved.', 'nitida-tables' );
		$warn  = false;
		if ( isset( $in['accent'] ) && '' !== trim( (string) $in['accent'] ) && '' === $saved['accent'] ) {
			$msg  .= ' ' . __( 'The accent color was not valid and was cleared. Use a hex color or var(--name).', 'nitida-tables' );
			$warn  = true;
		}
		if ( isset( $in['dark_selector'] ) && '' !== trim( (string) $in['dark_selector'] ) && '' === $saved['dark_selector'] ) {
			$msg  .= ' ' . __( 'The dark mode selector contains characters that are not allowed and was cleared.', 'nitida-tables' );
			$warn  = true;
		}
		self::flash( $warn ? 'err' : 'ok', $msg );
		self::redirect( self::page_url( 'nitida-tables-settings', array( 'tab' => $tab ) ) );
	}

	/** Live preview of unsaved settings with a sample table. */
	public static function ajax_settings_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => __( 'You do not have permission to do this.', 'nitida-tables' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'nitida_tables_admin', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'error' => __( 'Your session has expired. Reload the page and try again.', 'nitida-tables' ) ), 403 );
		}
		$in  = self::settings_from_request( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$url = Settings::with( $in, function () {
			$t = array(
				'id'         => 0,
				'data'       => array(
					array( __( 'Plan', 'nitida-tables' ), __( 'Price', 'nitida-tables' ), __( 'Storage', 'nitida-tables' ), __( 'Updated', 'nitida-tables' ), __( 'Details', 'nitida-tables' ) ),
					array( 'Studio', '$24', '2 TB', '2026-11-12', '<a href="#">' . esc_html__( 'Compare', 'nitida-tables' ) . '</a>' ),
					array( 'Team', '$12', '500 GB', '2026-10-03', '<a href="#">' . esc_html__( 'Compare', 'nitida-tables' ) . '</a>' ),
					array( 'Personal', '$6', '100 GB', '2026-09-21', '<a href="#">' . esc_html__( 'Compare', 'nitida-tables' ) . '</a>' ),
					array( 'Starter', '$0', '10 GB', '2026-08-14', '<a href="#">' . esc_html__( 'Compare', 'nitida-tables' ) . '</a>' ),
				),
				'visibility' => array(),
				'options'    => array( 'highlight' => 1, 'search_min' => 1, 'sortable' => (int) Settings::get( 'sortable' ), 'column_types' => array( 'auto', 'key', 'auto', 'auto', 'auto' ) ),
			);
			return self::preview_url( Renderer::render_table( $t, array( 'context' => 'preview' ) ), 'manage_options' );
		} );
		wp_send_json_success( array( 'url' => $url ) );
	}

	/* ---------------------------------------------------------------------
	 * Tools: backup, restore, reset
	 * ------------------------------------------------------------------ */

	public static function handle_backup() {
		self::guard( 'nitida_tables_backup', 'manage_options' );
		$out = array( 'plugin' => 'nitida-tables', 'version' => NITIDA_TABLES_VERSION, 'exported' => gmdate( 'c' ), 'tables' => array() );
		foreach ( Store::ids() as $id ) {
			$t = Store::get( $id );
			if ( ! $t ) { continue; }
			$out['tables'][] = array( 'id' => $t['id'], 'name' => $t['name'], 'description' => $t['description'], 'data' => $t['data'], 'visibility' => $t['visibility'], 'options' => $t['options'] );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nitida-tables-backup-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	public static function handle_restore_backup() {
		self::guard( 'nitida_tables_restore_backup', 'manage_options' );
		$back = self::page_url( 'nitida-tables-settings', array( 'tab' => 'tools' ) );
		if ( empty( $_FILES['tt_backup']['tmp_name'] ) || ! is_uploaded_file( $_FILES['tt_backup']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in guard(); only the temp path is used.
			self::flash( 'err', __( 'The file could not be uploaded.', 'nitida-tables' ) );
			self::redirect( $back );
		}
		$raw  = file_get_contents( $_FILES['tt_backup']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
		$json = json_decode( (string) $raw, true );
		if ( ! is_array( $json ) || ! isset( $json['tables'] ) || ! is_array( $json['tables'] ) ) {
			self::flash( 'err', __( 'This is not a Nitida Tables backup file.', 'nitida-tables' ) );
			self::redirect( $back );
		}
		$replace = ! empty( $_POST['replace'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		$n       = 0;
		foreach ( $json['tables'] as $t ) {
			if ( ! is_array( $t ) || ! isset( $t['data'] ) || ! is_array( $t['data'] ) ) { continue; }
			$id    = isset( $t['id'] ) ? absint( $t['id'] ) : 0;
			$name  = isset( $t['name'] ) ? (string) $t['name'] : __( 'Restored table', 'nitida-tables' );
			$desc  = isset( $t['description'] ) ? (string) $t['description'] : '';
			$vis   = isset( $t['visibility'] ) ? $t['visibility'] : null;
			$opt   = isset( $t['options'] ) ? $t['options'] : null;
			if ( $id && Store::exists( $id ) ) {
				if ( $replace ) {
					if ( Store::save( $id, array( 'name' => $name, 'description' => $desc, 'data' => $t['data'], 'visibility' => $vis, 'options' => is_array( $opt ) ? $opt : array() ) )['ok'] ) { $n++; }
					continue;
				}
				$id = 0;
			}
			if ( Store::create( $name, $t['data'], $id, $desc, $vis, $opt ) ) { $n++; }
		}
		/* translators: %d: number of tables */
		self::flash( 'ok', sprintf( _n( '%d table restored.', '%d tables restored.', $n, 'nitida-tables' ), $n ) );
		self::redirect( $back );
	}

	public static function handle_reset_settings() {
		self::guard( 'nitida_tables_reset_settings', 'manage_options' );
		delete_option( Settings::OPTION );
		self::flash( 'ok', __( 'Settings were reset to their defaults.', 'nitida-tables' ) );
		self::redirect( self::page_url( 'nitida-tables-settings', array( 'tab' => 'tools' ) ) );
	}


	/* ---------------------------------------------------------------------
	 * Editor screen (markup only; the grid is drawn by editor.js)
	 * ------------------------------------------------------------------ */

	private static function screen_edit( $id ) {
		$t = Store::get( $id );
		if ( ! $t ) {
			self::head( __( 'Table not found', 'nitida-tables' ), self::button( __( 'All tables', 'nitida-tables' ), self::url() ) );
			self::notice( 'err', __( 'There is no table with this number.', 'nitida-tables' ) );
			return;
		}
		$o     = $t['options'];
		$code  = self::shortcode( $id );
		$usage = Store::usage( $id );
		$csv   = self::post_url( 'nitida_tables_export', array( 'id' => $id, 'format' => 'csv' ), 'nitida_tables_export_' . $id );
		$jsn   = self::post_url( 'nitida_tables_export', array( 'id' => $id, 'format' => 'json' ), 'nitida_tables_export_' . $id );

		echo '<div id="tt-editor" data-id="' . (int) $id . '">';
		/* translators: %d: table number */
		$ttl = '' !== $t['name'] ? $t['name'] : __( '(untitled)', 'nitida-tables' );
		self::head( $ttl, self::button( __( 'All tables', 'nitida-tables' ), self::url() ), '<span class="tt-idbadge" title="' . esc_attr__( 'Table number', 'nitida-tables' ) . '">#' . (int) $id . '</span>', 'tt-title' );
		echo '<div id="tt-banner" class="tt-banner" role="alert" hidden></div>';
		do_action( 'nitida_tables_editor_top', $t ); // Prompts above the editor (escaped by the callback).

		echo '<div class="tt-toolbar" role="toolbar" aria-label="' . esc_attr__( 'Table editor', 'nitida-tables' ) . '">';
		echo '<button type="button" class="tt-btn tt-btn-primary" id="tt-save">' . esc_html__( 'Save', 'nitida-tables' ) . '</button>';
		echo '<span class="tt-status" id="tt-status" role="status" aria-live="polite">' . esc_html__( 'Saved', 'nitida-tables' ) . '</span>';
		echo '<span class="tt-sep"></span>';
		echo '<button type="button" class="tt-btn" id="tt-undo" title="' . esc_attr__( 'Undo (Ctrl+Z)', 'nitida-tables' ) . '">' . esc_html__( 'Undo', 'nitida-tables' ) . '</button>';
		echo '<button type="button" class="tt-btn" id="tt-redo" title="' . esc_attr__( 'Redo (Ctrl+Shift+Z)', 'nitida-tables' ) . '">' . esc_html__( 'Redo', 'nitida-tables' ) . '</button>';
		echo '<span class="tt-sep"></span>';
		echo '<button type="button" class="tt-btn" id="tt-link-btn" aria-expanded="false" aria-controls="tt-linkpop">' . esc_html__( 'Insert link', 'nitida-tables' ) . '</button>';
		if ( current_user_can( 'upload_files' ) ) {
			echo '<button type="button" class="tt-btn" id="tt-img-btn" title="' . esc_attr__( 'Insert an image from the Media Library into the selected cell.', 'nitida-tables' ) . '">' . esc_html__( 'Insert image', 'nitida-tables' ) . '</button>';
		}
		echo '<span class="tt-sep"></span>';
		echo '<button type="button" class="tt-btn" id="tt-merge-btn" disabled title="' . esc_attr__( 'Select two or more cells (drag, or Shift+click, or Alt+Shift+arrows), then merge them.', 'nitida-tables' ) . '">' . esc_html__( 'Merge cells', 'nitida-tables' ) . '</button>';
		echo '<button type="button" class="tt-btn" id="tt-unmerge-btn" disabled>' . esc_html__( 'Unmerge', 'nitida-tables' ) . '</button>';
		echo '<span class="tt-grow"></span>';
		echo '<button type="button" class="tt-btn" id="tt-export-btn" aria-haspopup="menu" aria-expanded="false" data-csv="' . esc_url( $csv ) . '" data-json="' . esc_url( $jsn ) . '">' . esc_html__( 'Export', 'nitida-tables' ) . ' &#9662;</button>';
		echo '<button type="button" class="tt-btn" id="tt-preview-btn" aria-pressed="false">' . esc_html__( 'Preview', 'nitida-tables' ) . '</button>';
		echo '</div>';

		echo '<div class="tt-linkpop" id="tt-linkpop" hidden role="dialog" aria-label="' . esc_attr__( 'Insert link', 'nitida-tables' ) . '">';
		echo '<p class="tt-linkmsg" id="tt-linkmsg" hidden>' . esc_html__( 'Click the cell where the link should go first.', 'nitida-tables' ) . '</p>';
		echo '<label class="tt-field"><span>' . esc_html__( 'URL', 'nitida-tables' ) . '</span><input type="url" id="tt-link-url" class="tt-input" placeholder="https://"></label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Link text', 'nitida-tables' ) . '</span><input type="text" id="tt-link-text" class="tt-input"></label>';
		echo '<label class="tt-check"><input type="checkbox" id="tt-link-new" checked> ' . esc_html__( 'Open in a new tab', 'nitida-tables' ) . '</label>';
		echo '<div class="tt-linkbtns"><button type="button" class="tt-btn tt-btn-primary" id="tt-link-ok">' . esc_html__( 'Insert', 'nitida-tables' ) . '</button><button type="button" class="tt-btn" id="tt-link-cancel">' . esc_html__( 'Cancel', 'nitida-tables' ) . '</button></div>';
		echo '</div>';

		echo '<div class="tt-layout"><div class="tt-main">';
		echo '<div class="tt-card tt-gridcard"><p class="tt-muted tt-helpline">' . esc_html__( 'Start a cell with = for a formula, such as =SUM(B2:B10). Select cells and choose Merge to join them.', 'nitida-tables' ) . '</p><div class="tt-gridscroll" id="tt-grid" role="region" aria-label="' . esc_attr__( 'Table cells', 'nitida-tables' ) . '"></div>';
		echo '<div class="tt-gridfoot"><button type="button" class="tt-btn tt-btn-sm" id="tt-add-row">' . esc_html__( '+ Add row', 'nitida-tables' ) . '</button><button type="button" class="tt-btn tt-btn-sm" id="tt-add-col">' . esc_html__( '+ Add column', 'nitida-tables' ) . '</button>';
		echo '<span class="tt-muted tt-hint">' . esc_html__( 'Tab: next cell. Enter: cell below. Shift+Enter: new line in a cell. Esc: leave the grid. Ctrl/Cmd+S: save.', 'nitida-tables' ) . '</span></div></div>';

		echo '<div class="tt-card tt-preview" id="tt-preview" hidden>';
		echo '<div class="tt-previewbar"><strong>' . esc_html__( 'Preview', 'nitida-tables' ) . '</strong><span class="tt-grow"></span>';
		echo '<button type="button" class="tt-btn tt-btn-sm is-on" data-device="desktop" aria-pressed="true">' . esc_html__( 'Desktop', 'nitida-tables' ) . '</button><button type="button" class="tt-btn tt-btn-sm" data-device="phone" aria-pressed="false">' . esc_html__( 'Phone', 'nitida-tables' ) . '</button></div>';
		echo '<div class="tt-previewstage"><div class="tt-previewframe" id="tt-previewframe"><iframe id="tt-previewiframe" title="' . esc_attr__( 'Table preview', 'nitida-tables' ) . '" sandbox="allow-scripts"></iframe></div></div></div>';
		echo '</div>';

		echo '<aside class="tt-side">';
		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Table', 'nitida-tables' ) . '</h2>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Name', 'nitida-tables' ) . '</span><input type="text" id="tt-name" class="tt-input" value="' . esc_attr( $t['name'] ) . '"></label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Description', 'nitida-tables' ) . '</span><textarea id="tt-desc" class="tt-input" rows="3">' . esc_textarea( $t['description'] ) . '</textarea></label></div>';

		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Options', 'nitida-tables' ) . '</h2>';
		echo '<label class="tt-check"><input type="checkbox" data-opt="table_head"' . checked( ! empty( $o['table_head'] ), true, false ) . '> ' . esc_html__( 'First row is the header', 'nitida-tables' ) . '</label>';
		echo '<label class="tt-check"><input type="checkbox" data-opt="highlight"' . checked( ! empty( $o['highlight'] ), true, false ) . '> ' . esc_html__( 'Highlight the first row', 'nitida-tables' ) . '</label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Highlight label', 'nitida-tables' ) . '</span><input type="text" data-opt="highlight_label" maxlength="40" class="tt-input" value="' . esc_attr( $o['highlight_label'] ) . '" placeholder="' . esc_attr( Settings::highlight_label() ) . '"></label>';
		echo '<label class="tt-check"><input type="checkbox" data-opt="sortable"' . checked( ! empty( $o['sortable'] ), true, false ) . '> ' . esc_html__( 'Sort by clicking a column header', 'nitida-tables' ) . '</label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Show the search box from this many rows (0 = off)', 'nitida-tables' ) . '</span><input type="number" min="0" max="1000" data-opt="search_min" class="tt-input" value="' . (int) $o['search_min'] . '"></label>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Extra CSS classes', 'nitida-tables' ) . '</span><input type="text" data-opt="extra_css_classes" class="tt-input" value="' . esc_attr( $o['extra_css_classes'] ) . '"></label></div>';

		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Use and info', 'nitida-tables' ) . '</h2>';
		echo '<div class="tt-field"><span>' . esc_html__( 'Shortcode', 'nitida-tables' ) . '</span><div class="tt-codebox"><code>' . esc_html( $code ) . '</code><button type="button" class="tt-btn tt-btn-sm" data-tt-copy="' . esc_attr( $code ) . '">' . esc_html__( 'Copy', 'nitida-tables' ) . '</button></div></div>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'You can also add this table with the Nitida Table block in the block editor.', 'nitida-tables' ) . '</p>';
		echo '<div class="tt-field"><span>' . esc_html__( 'Used in', 'nitida-tables' ) . '</span>';
		if ( $usage ) {
			echo '<ul class="tt-uselist">';
			foreach ( $usage as $u ) {
				$link = get_edit_post_link( $u['id'], 'raw' );
				echo '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $u['title'] ) . '</a>' : esc_html( $u['title'] ) ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<span class="tt-muted">' . esc_html__( 'Not used in any post yet.', 'nitida-tables' ) . '</span>';
		}
		echo '</div>';
		echo '<div class="tt-btnrow"><button type="button" class="tt-btn tt-btn-sm" id="tt-file-import">' . esc_html__( 'Replace data from a file', 'nitida-tables' ) . '</button>';
		echo '<input type="file" id="tt-file" accept=".csv,.tsv,.txt,.xlsx,.html,.htm,.json" hidden></div>';
		echo '<p class="tt-muted tt-tight">' . esc_html__( 'Replacing data changes the cells only. You can undo it until you save. Export always uses the last saved version.', 'nitida-tables' ) . '</p>';
		/* translators: %s: relative time, for example "5 minutes ago" */
		echo '<p class="tt-muted tt-tight">' . esc_html( sprintf( __( 'Last modified: %s', 'nitida-tables' ), self::ago( $t['modified'] ) ) ) . '</p></div>';

		/**
		 * Prints extra cards in the editor sidebar (escaped by the callback). Nitida Tables Pro adds its data source card here.
		 *
		 * @param array $t Table.
		 */
		do_action( 'nitida_tables_editor_sidebar', $t );

		echo '<div class="tt-card tt-pad"><h2>' . esc_html__( 'Revisions', 'nitida-tables' ) . '</h2>';
		$revs = $t['post_id'] ? array_values( wp_get_post_revisions( $t['post_id'] ) ) : array();
		if ( $revs ) {
			echo '<p class="tt-muted tt-tight">' . esc_html__( 'Restoring a revision only brings back the cell data. Hidden rows, columns and options stay as they are.', 'nitida-tables' ) . '</p><ul class="tt-revs">';
			foreach ( array_slice( $revs, 0, 15 ) as $rev ) {
				$ts     = (int) strtotime( $rev->post_modified_gmt . ' UTC' );
				$author = get_userdata( (int) $rev->post_author );
				$url    = self::post_url( 'nitida_tables_restore_revision', array( 'id' => $id, 'rev' => $rev->ID ), 'nitida_tables_restore_' . $id . '_' . $rev->ID );
				echo '<li><span>' . esc_html( self::full_date( $ts ) ) . '<br><span class="tt-muted">' . esc_html( $author ? $author->display_name : '-' ) . '</span></span>';
				echo '<a class="tt-btn tt-btn-sm" data-tt-confirm="' . esc_attr__( 'The cell data will be replaced with this revision. Unsaved changes will be lost. Continue?', 'nitida-tables' ) . '" href="' . esc_url( $url ) . '">' . esc_html__( 'Restore', 'nitida-tables' ) . '</a></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="tt-muted">' . esc_html__( 'No revisions yet.', 'nitida-tables' ) . '</p>';
		}
		echo '</div>';
		echo '</aside></div>';
		echo '<div class="tt-menu" id="tt-menu" role="menu" hidden></div>';
		echo '</div>';
	}
}

Admin::init();
