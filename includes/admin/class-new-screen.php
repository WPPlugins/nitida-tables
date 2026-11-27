<?php
/**
 * The "Add new table" start screen: several ways to begin, including templates.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-kses.php';

final class NewScreen {

	/** Handler registration (called from Admin::init()). */
	public static function init() {
		add_action( 'admin_post_nitida_tables_create_template', array( __CLASS__, 'handle_template' ) );
	}

	public static function enqueue() {
		wp_enqueue_style( 'nitida-tables-new', NITIDA_TABLES_URL . 'assets/admin/new.css', array( 'nitida-tables-admin' ), NITIDA_TABLES_VERSION );
		wp_enqueue_script( 'nitida-tables-new', NITIDA_TABLES_URL . 'assets/admin/new.js', array( 'wp-i18n', 'nitida-tables-admin' ), NITIDA_TABLES_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'nitida-tables-new', 'nitida-tables', NITIDA_TABLES_DIR . 'languages' );
	}

	/* ---------------------------------------------------------------------
	 * Create from template
	 * ------------------------------------------------------------------ */

	public static function handle_template() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nitida_tables_create_template' );
		$back = Admin::page_url( 'nitida-tables-new' ) . '#templates';
		$key  = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$tpl  = Templates::get( $key );
		if ( ! $tpl ) { self::fail( __( 'That template was not found.', 'nitida-tables' ), $back ); }
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		if ( '' === $name ) { $name = $tpl['title']; }
		$id = Store::create( $name, $tpl['rows'], 0, $tpl['description'], null, $tpl['options'] );
		if ( ! $id ) { self::fail( __( 'The table could not be created.', 'nitida-tables' ), $back ); }
		/**
		 * Fires after a table was created from a template.
		 *
		 * @param int   $id       New table number.
		 * @param array $template The template (including `pro` and `features`).
		 */
		do_action( 'nitida_tables_created_from_template', $id, $tpl );
		set_transient( 'nitida_tables_flash_' . get_current_user_id(), array( 'type' => 'ok', 'message' => __( 'Table created. Replace the sample content with your own.', 'nitida-tables' ) ), 120 );
		wp_safe_redirect( Admin::url( array( 'action' => 'edit', 'id' => $id ) ) );
		exit;
	}

	private static function fail( $message, $url ) {
		set_transient( 'nitida_tables_flash_' . get_current_user_id(), array( 'type' => 'err', 'message' => $message ), 120 );
		wp_safe_redirect( $url );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------ */

	private static function icon( $name ) {
		$paths = array(
			'blank'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
			'paste'     => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 11h6M9 15h6"/>',
			'import'    => '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>',
			'templates' => '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="5" rx="1.5"/><rect x="3" y="13" width="8" height="5" rx="1.5"/><rect x="13" y="10" width="8" height="8" rx="1.5"/>',
			'connect'   => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
			'move'      => '<path d="M4 8h13M13 4l4 4-4 4M20 16H7M11 12l-4 4 4 4"/>',
		);
		return '<svg class="tt-opt-icon" viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	private static function pro_badge() {
		return '<span class="tt-titlebadge tt-probadge">' . esc_html__( 'Pro', 'nitida-tables' ) . '</span>';
	}

	/** One option card. $kind 'panel' is a button that opens a panel, 'link' is a link. */
	private static function option( $id, $icon, $title, $text, $kind, $target = '', $extra = '' ) {
		$inner = self::icon( $icon ) . '<span class="tt-opt-text"><span class="tt-opt-title">' . esc_html( $title ) . $extra . '</span><span class="tt-opt-desc">' . esc_html( $text ) . '</span></span>';
		if ( 'link' === $kind ) {
			echo wp_kses( '<li><a class="tt-opt" id="tt-opt-' . esc_attr( $id ) . '" href="' . esc_url( $target ) . '">' . $inner . '</a></li>', Kses::allowed() );
			return;
		}
		echo wp_kses( '<li><button type="button" class="tt-opt" id="tt-opt-' . esc_attr( $id ) . '" data-tt-open="' . esc_attr( $id ) . '" aria-expanded="false" aria-controls="tt-panel-' . esc_attr( $id ) . '">' . $inner . '</button></li>', Kses::allowed() );
	}

	private static function stepper( $name, $label, $value, $min, $max ) {
		$id = 'tt-new-' . $name;
		echo '<div class="tt-field tt-stepfield"><label for="' . esc_attr( $id ) . '"><span>' . esc_html( $label ) . '</span></label><div class="tt-stepper" data-tt-stepper>';
		echo '<button type="button" class="tt-btn tt-step-btn" data-step="-1" aria-label="' . esc_attr( sprintf( /* translators: %s: Rows or Columns */ __( 'Fewer: %s', 'nitida-tables' ), $label ) ) . '" hidden>&minus;</button>';
		echo '<input type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="tt-input" value="' . (int) $value . '" min="' . (int) $min . '" max="' . (int) $max . '" inputmode="numeric">';
		echo '<button type="button" class="tt-btn tt-step-btn" data-step="1" aria-label="' . esc_attr( sprintf( /* translators: %s: Rows or Columns */ __( 'More: %s', 'nitida-tables' ), $label ) ) . '" hidden>+</button>';
		echo '</div></div>';
	}

	/** A tiny static table (first rows and columns) for a template card. */
	private static function mini_table( array $rows ) {
		$rows = array_slice( $rows, 0, 4 );
		echo '<div class="tt-mini" aria-hidden="true"><table>';
		foreach ( $rows as $i => $row ) {
			echo '<tr>';
			foreach ( array_slice( $row, 0, 4 ) as $cell ) {
				$text = wp_strip_all_tags( $cell );
				if ( 0 === $i ) {
					echo '<th>' . esc_html( $text ) . '</th>';
				} else {
					echo '<td>' . esc_html( $text ) . '</td>';
				}
			}
			echo '</tr>';
		}
		echo '</table></div>';
	}

	private static function pro_note( $text, $example = '' ) {
		echo '<div class="tt-pronote" role="note"><p>' . esc_html( $text ) . '</p>';
		if ( '' !== $example ) {
			echo '<a class="tt-btn tt-btn-sm" href="' . esc_url( $example ) . '" target="_blank" rel="noopener">' . esc_html__( 'See it live', 'nitida-tables' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'nitida-tables' ) . '</span></a> ';
		}
		echo '<a class="tt-btn tt-btn-sm" href="' . esc_url( CoreNotice::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn about Pro', 'nitida-tables' ) . '</a></div>';
	}

	/**
	 * Address of a template's live example on getnitida.com.
	 *
	 * @param string $key Template key.
	 * @return string
	 */
	public static function example_url( $key ) {
		/**
		 * Filters the live example address of a template ('' hides the link).
		 *
		 * @param string $url Address.
		 * @param string $key Template key.
		 */
		return (string) apply_filters( 'nitida_tables_template_example_url', 'https://getnitida.com/tables/templates/#nt-tpl-' . sanitize_html_class( $key ), $key );
	}

	public static function render() {
		$pro     = defined( 'NITIDA_TABLES_PRO_VERSION' );
		$pending = 0;
		if ( class_exists( '\NitidaTables\Migrate' ) && method_exists( '\NitidaTables\Migrate', 'pending' ) ) {
			$p       = Migrate::pending();
			$pending = isset( $p['tables'] ) ? (int) $p['tables'] : 0;
		}

		echo '<p class="tt-new-lead">' . esc_html__( 'How would you like to start? You can change everything in the editor afterwards.', 'nitida-tables' ) . '</p>';
		echo '<ul class="tt-opts" role="list">';
		self::option( 'blank', 'blank', __( 'Blank table', 'nitida-tables' ), __( 'Pick the size and fill it in yourself.', 'nitida-tables' ), 'panel' );
		self::option( 'paste', 'paste', __( 'Paste a table', 'nitida-tables' ), __( 'Copy from a web page, Excel or Google Sheets.', 'nitida-tables' ), 'panel' );
		self::option( 'import', 'import', __( 'Import a file', 'nitida-tables' ), __( 'Bring in a CSV, Excel or JSON file.', 'nitida-tables' ), 'link', Admin::page_url( 'nitida-tables-import' ) );
		self::option( 'templates', 'templates', __( 'Start from a template', 'nitida-tables' ), __( 'Pricing, schedules, contacts and more.', 'nitida-tables' ), 'panel' );
		if ( $pro ) {
			self::option( 'connect', 'connect', __( 'Connect Google Sheets or a URL', 'nitida-tables' ), __( 'Keep a table in sync with live data.', 'nitida-tables' ), 'link', Admin::page_url( 'nitida-tables-sources' ) );
		}
		$extra = $pending ? '<span class="tt-pill tt-opt-count">' . esc_html( sprintf( /* translators: %d: number of tables */ _n( '%d table found', '%d tables found', $pending, 'nitida-tables' ), $pending ) ) . '</span>' : '';
		self::option( 'move', 'move', __( 'Move from another plugin', 'nitida-tables' ), __( 'Copy your existing tables over in a few clicks.', 'nitida-tables' ), 'link', Admin::page_url( 'nitida-tables-migrate' ), $extra );
		echo '</ul>';

		echo '<div class="tt-panels" data-tt-panels>';
		self::panel_blank();
		self::panel_paste();
		self::panel_templates( $pro );
		echo '</div>';
	}

	private static function panel_head( $title ) {
		echo '<h2>' . esc_html( $title ) . '</h2>';
	}

	private static function panel_blank() {
		echo '<section class="tt-card tt-panel" id="tt-panel-blank" data-panel="blank" aria-labelledby="tt-opt-blank">';
		self::panel_head( __( 'Blank table', 'nitida-tables' ) );
		echo '<form class="tt-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nitida_tables_create">';
		wp_nonce_field( 'nitida_tables_create' );
		echo '<label class="tt-field"><span>' . esc_html__( 'Table name', 'nitida-tables' ) . '</span><input type="text" name="name" class="tt-input" placeholder="' . esc_attr__( 'For example: Pricing plans', 'nitida-tables' ) . '"></label>';
		echo '<div class="tt-inline">';
		self::stepper( 'rows', __( 'Rows', 'nitida-tables' ), 5, 1, 500 );
		self::stepper( 'cols', __( 'Columns', 'nitida-tables' ), 4, 1, 50 );
		echo '</div>';
		echo '<p class="tt-muted">' . esc_html__( 'The first row is the header row. You can add, move and remove rows and columns in the editor.', 'nitida-tables' ) . '</p>';
		echo '<div class="tt-formfoot"><button type="submit" class="tt-btn tt-btn-primary">' . esc_html__( 'Create table', 'nitida-tables' ) . '</button></div>';
		echo '</form></section>';
	}

	private static function panel_paste() {
		echo '<section class="tt-card tt-panel" id="tt-panel-paste" data-panel="paste" aria-labelledby="tt-opt-paste">';
		self::panel_head( __( 'Paste a table', 'nitida-tables' ) );
		echo '<form class="tt-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-tt-pasteform>';
		echo '<input type="hidden" name="action" value="nitida_tables_create">';
		wp_nonce_field( 'nitida_tables_create' );
		echo '<div class="tt-field tt-pastebox" data-tt-paste>';
		echo '<label for="tt-paste-text"><span>' . esc_html__( 'Paste here', 'nitida-tables' ) . '</span></label>';
		echo '<textarea id="tt-paste-text" name="tt_text" class="tt-input tt-csvbox" rows="6" placeholder="' . esc_attr__( 'Copy a table from a web page, Excel, Google Sheets or Word and paste it here. CSV text, an HTML table or JSON also work.', 'nitida-tables' ) . '"></textarea>';
		echo '<input type="hidden" name="tt_html" value="">';
		echo '<p class="tt-muted tt-paste-status" role="status" aria-live="polite"></p></div>';
		echo '<div class="tt-prev" data-tt-preview hidden><div class="tt-prev-scroll"></div></div>';
		echo '<div data-tt-pastefoot hidden>';
		echo '<label class="tt-field"><span>' . esc_html__( 'Table name', 'nitida-tables' ) . '</span><input type="text" name="name" class="tt-input" placeholder="' . esc_attr__( 'For example: Pricing plans', 'nitida-tables' ) . '"></label>';
		echo '<div class="tt-formfoot"><button type="submit" class="tt-btn tt-btn-primary">' . esc_html__( 'Create table', 'nitida-tables' ) . '</button></div></div>';
		echo '</form></section>';
	}

	private static function panel_templates( $pro ) {
		$cats = Templates::categories();
		$list = Templates::all();
		$used = array_flip( wp_list_pluck( $list, 'category' ) );
		echo '<section class="tt-card tt-panel" id="tt-panel-templates" data-panel="templates" aria-labelledby="tt-opt-templates">';
		self::panel_head( __( 'Start from a template', 'nitida-tables' ) );
		echo '<div class="tt-filters" role="group" aria-label="' . esc_attr__( 'Filter templates', 'nitida-tables' ) . '" data-tt-filters hidden>';
		echo '<button type="button" class="tt-btn tt-btn-sm is-on" data-cat="" aria-pressed="true">' . esc_html__( 'All', 'nitida-tables' ) . '</button>';
		foreach ( $cats as $slug => $label ) {
			if ( ! isset( $used[ $slug ] ) ) { continue; }
			echo '<button type="button" class="tt-btn tt-btn-sm" data-cat="' . esc_attr( $slug ) . '" aria-pressed="false">' . esc_html( $label ) . '</button>';
		}
		echo '</div>';
		echo '<ul class="tt-tpls" role="list">';
		foreach ( $list as $t ) {
			$fid = 'tt-tpl-' . $t['key'];
			echo '<li class="tt-tpl" data-cat="' . esc_attr( $t['category'] ) . '">';
			self::mini_table( $t['rows'] );
			echo wp_kses( '<h3 class="tt-tpl-title">' . esc_html( $t['title'] ) . ( $t['pro'] ? self::pro_badge() : '' ) . '</h3>', Kses::allowed() );
			echo '<p class="tt-muted tt-tpl-desc">' . esc_html( $t['description'] ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tt-tpl-form">';
			echo '<input type="hidden" name="action" value="nitida_tables_create_template"><input type="hidden" name="template" value="' . esc_attr( $t['key'] ) . '">';
			wp_nonce_field( 'nitida_tables_create_template' );
			echo '<label class="tt-field" for="' . esc_attr( $fid ) . '-name"><span>' . esc_html__( 'Table name', 'nitida-tables' ) . '</span></label>';
			echo '<input type="text" id="' . esc_attr( $fid ) . '-name" name="name" class="tt-input" value="' . esc_attr( $t['title'] ) . '">';
			/* translators: %s: template name */
			echo '<button type="submit" class="tt-btn tt-btn-primary tt-btn-sm" aria-label="' . esc_attr( sprintf( __( 'Use template: %s', 'nitida-tables' ), $t['title'] ) ) . '">' . esc_html__( 'Use template', 'nitida-tables' ) . '</button>';
			echo '</form>';
			echo '</li>';
		}
		echo '</ul>';
		if ( ! $pro ) {
			self::pro_note( __( 'More templates, such as a product catalog with filters or a KPI table with a chart, come with Nitida Tables Pro, a separate plugin.', 'nitida-tables' ) );
		}
		echo '</section>';
	}
}
