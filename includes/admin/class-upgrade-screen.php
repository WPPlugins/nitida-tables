<?php
/**
 * The "Upgrade to Pro" page: what Pro adds, free versus Pro, prices and answers. Static content with links.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-kses.php';

/**
 * Renders the Upgrade page.
 */
final class UpgradeScreen {

	/** @return array<int,array{icon:string,title:string,text:string}> */
	public static function outcomes() {
		return array(
			array( 'icon' => 'update', 'title' => __( 'Always current', 'nitida-tables' ), 'text' => __( 'Tables refresh themselves from Google Sheets, a CSV or JSON address, or a web page.', 'nitida-tables' ) ),
			array( 'icon' => 'smartphone', 'title' => __( 'Readable everywhere', 'nitida-tables' ), 'text' => __( 'Comparison tables and your existing WordPress table blocks turn into cards on phones.', 'nitida-tables' ) ),
			array( 'icon' => 'search', 'title' => __( 'Easy to find and reuse', 'nitida-tables' ), 'text' => __( 'Structured data for search engines and AI, filters, charts and downloads for your visitors.', 'nitida-tables' ) ),
		);
	}

	/** @return array<int,array{id:string,icon:string,title:string,text:string}> */
	public static function sections() {
		return array(
			array( 'id' => 'sync', 'icon' => 'update', 'title' => __( 'Self-updating tables', 'nitida-tables' ), 'text' => __( 'Connect a table to Google Sheets, a CSV or JSON address, or a table on a web page. Match columns, pick a key column, and review every change before it goes live. Schedules and e-mail alerts included.', 'nitida-tables' ) ),
			array( 'id' => 'compare', 'icon' => 'columns', 'title' => __( 'Comparison tables', 'nitida-tables' ), 'text' => __( 'Products as columns with a highlighted pick and a badge. Yes/no cells become accessible icons, the last row becomes link buttons, and on phones visitors switch between products one at a time.', 'nitida-tables' ) ),
			array( 'id' => 'core', 'icon' => 'smartphone', 'title' => __( 'WordPress table blocks as cards', 'nitida-tables' ), 'text' => __( 'Wide table blocks already in your posts become readable cards on phones, with search and sorting, without editing a post. Convert them into Nitida tables in bulk when you are ready; every post can be undone.', 'nitida-tables' ) ),
			array( 'id' => 'seo', 'icon' => 'search', 'title' => __( 'SEO and AI pack', 'nitida-tables' ), 'text' => __( 'A link for every row, Dataset structured data, public Markdown, JSON and CSV versions of a table, and a "Last updated" line.', 'nitida-tables' ) ),
			array( 'id' => 'big', 'icon' => 'filter', 'title' => __( 'Filters, pages and huge tables', 'nitida-tables' ), 'text' => __( 'List, number range and date filters, sticky header and first column, pagination, and rows loaded from the server so very large tables stay fast.', 'nitida-tables' ) ),
			array( 'id' => 'charts', 'icon' => 'chart-bar', 'title' => __( 'Charts and visitor downloads', 'nitida-tables' ), 'text' => __( 'Bar, line and pie charts drawn on the server, and buttons that let visitors download CSV or Excel, print or copy a table.', 'nitida-tables' ) ),
			array( 'id' => 'cells', 'icon' => 'star-filled', 'title' => __( 'Ratings, badges and totals', 'nitida-tables' ), 'text' => __( 'Star ratings, colored status badges, yes and no icons, and a totals row that follows the search and the filters.', 'nitida-tables' ) ),
			array( 'id' => 'groups', 'icon' => 'list-view', 'title' => __( 'Row groups and directory search', 'nitida-tables' ), 'text' => __( 'Collapsible row groups, an A-Z index, tables that show rows only after a search, and links that share a search.', 'nitida-tables' ) ),
			array( 'id' => 'templates', 'icon' => 'layout', 'title' => __( 'Ready-made Pro templates', 'nitida-tables' ), 'text' => __( 'Start from a product catalog with filters, a release history with status colors, a KPI table with a chart, or a comparison and pricing table.', 'nitida-tables' ) ),
			array( 'id' => 'team', 'icon' => 'groups', 'title' => __( 'Team approval and scheduled versions', 'nitida-tables' ), 'text' => __( 'Edits can wait for approval, versions can be scheduled, and you can compare versions and read an activity log.', 'nitida-tables' ) ),
		);
	}

	/** @return array<int,array{0:string,1:bool}> Feature, included in free. Everything is in Pro. */
	public static function comparison() {
		return array(
			array( __( 'Cards on phones, instant search and sorting', 'nitida-tables' ), true ),
			array( __( 'Spreadsheet-style editor, live preview and revisions', 'nitida-tables' ), true ),
			array( __( 'Import from CSV, Excel, HTML and TablePress, migration assistant', 'nitida-tables' ), true ),
			array( __( 'Block, Elementor widget and shortcode', 'nitida-tables' ), true ),
			array( __( 'Self-updating tables from Google Sheets, CSV, JSON or a web page', 'nitida-tables' ), false ),
			array( __( 'Review changes before they are published', 'nitida-tables' ), false ),
			array( __( 'Comparison table layout', 'nitida-tables' ), false ),
			array( __( 'WordPress table blocks as cards, bulk conversion', 'nitida-tables' ), false ),
			array( __( 'SEO and AI pack', 'nitida-tables' ), false ),
			array( __( 'Filters, pagination, server-side loading', 'nitida-tables' ), false ),
			array( __( 'Charts, visitor downloads, print and copy', 'nitida-tables' ), false ),
			array( __( 'Star ratings, badges, yes and no icons, totals row', 'nitida-tables' ), false ),
			array( __( 'Row groups, A-Z index, directory mode, shareable search links', 'nitida-tables' ), false ),
			array( __( 'Team approval, scheduled versions, activity log', 'nitida-tables' ), false ),
		);
	}

	/** @return array<int,array{q:string,a:string}> */
	public static function faq() {
		return array(
			array( 'q' => __( 'Can I get my money back?', 'nitida-tables' ), 'a' => __( 'Yes. Every purchase has a 14-day money-back guarantee. If Pro is not right for you, ask within 14 days and you get a full refund.', 'nitida-tables' ) ),
			array( 'q' => __( 'How do renewals work?', 'nitida-tables' ), 'a' => __( 'Yearly licenses renew once a year. Updates and support need an active license. A lifetime license does not renew.', 'nitida-tables' ) ),
			array( 'q' => __( 'What happens to my tables if Pro expires?', 'nitida-tables' ), 'a' => __( 'Your tables stay exactly where they are and keep working with the free plugin. Pro features such as automatic updates, filters and charts stop until you renew.', 'nitida-tables' ) ),
			array( 'q' => __( 'Do I still need the free plugin?', 'nitida-tables' ), 'a' => __( 'Yes. Nitida Tables Pro adds features to Nitida Tables, so keep both active.', 'nitida-tables' ) ),
		);
	}

	private static function icon( $name ) {
		return '<span class="dashicons dashicons-' . esc_attr( $name ) . '" aria-hidden="true"></span>';
	}

	private static function cta( $label, $class = 'tt-btn-primary' ) {
		return '<a class="tt-btn ' . esc_attr( $class ) . ' tt-up-cta" href="' . esc_url( CoreNotice::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'nitida-tables' ) . '</span></a>';
	}

	public static function render() {
		if ( ! Upsell::can_see() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nitida-tables' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap tt-wrap tt-upgrade">';
		echo '<div class="tt-head"><h1>' . esc_html__( 'Upgrade to Pro', 'nitida-tables' ) . ' <span class="tt-titlebadge">Pro</span></h1></div><hr class="wp-header-end">';

		// Hero.
		echo '<section class="tt-up-hero" aria-labelledby="tt-up-h"><div class="tt-up-herotext">';
		echo '<p class="tt-up-kicker">' . esc_html__( 'Nitida Tables Pro', 'nitida-tables' ) . '</p>';
		echo '<h2 id="tt-up-h" class="tt-up-title">' . esc_html__( 'Tables that keep themselves up to date', 'nitida-tables' ) . '</h2>';
		echo '<p class="tt-up-lead">' . esc_html__( 'Connect a table to a spreadsheet once. Pro fetches the new data, shows you what changed and publishes it when you approve. Your tables stay readable on phones, easy for search engines and AI to read, and useful for your visitors.', 'nitida-tables' ) . '</p>';
		echo wp_kses( '<div class="tt-up-heroact">' . self::cta( __( 'Get Nitida Tables Pro', 'nitida-tables' ) ) . '<a class="tt-btn" href="#tt-up-pricing">' . esc_html__( 'See prices', 'nitida-tables' ) . '</a></div>', Kses::allowed() );
		echo '<p class="tt-up-fine">' . esc_html__( '14-day money-back guarantee.', 'nitida-tables' ) . '</p></div></section>';

		// Outcomes.
		echo '<ul class="tt-up-outcomes">';
		foreach ( self::outcomes() as $o ) {
			echo wp_kses( '<li class="tt-card">' . self::icon( $o['icon'] ) . '<h3>' . esc_html( $o['title'] ) . '</h3><p>' . esc_html( $o['text'] ) . '</p></li>', Kses::allowed() );
		}
		echo '</ul>';

		// Features.
		echo '<h2 class="tt-up-h2">' . esc_html__( 'What you get', 'nitida-tables' ) . '</h2><div class="tt-up-features">';
		foreach ( self::sections() as $s ) {
			echo wp_kses( '<section class="tt-card tt-up-feature" id="tt-up-' . esc_attr( $s['id'] ) . '">' . self::icon( $s['icon'] ) . '<h3>' . esc_html( $s['title'] ) . '</h3><p>' . esc_html( $s['text'] ) . '</p></section>', Kses::allowed() );
		}
		echo '</div>';

		// Free versus Pro.
		echo '<h2 class="tt-up-h2">' . esc_html__( 'Free and Pro', 'nitida-tables' ) . '</h2>';
		echo '<div class="tt-card tt-up-compare"><div class="tt-tablewrap"><table class="tt-up-table"><caption class="screen-reader-text">' . esc_html__( 'Features in Nitida Tables and Nitida Tables Pro', 'nitida-tables' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Feature', 'nitida-tables' ) . '</th><th scope="col">' . esc_html__( 'Free', 'nitida-tables' ) . '</th><th scope="col">' . esc_html__( 'Pro', 'nitida-tables' ) . '</th></tr></thead><tbody>';
		$yes = '<span class="dashicons dashicons-yes-alt tt-up-yes" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Included', 'nitida-tables' ) . '</span>';
		$no  = '<span class="tt-up-no" aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html__( 'Not included', 'nitida-tables' ) . '</span>';
		foreach ( self::comparison() as $r ) {
			echo wp_kses( '<tr><th scope="row">' . esc_html( $r[0] ) . '</th><td>' . ( $r[1] ? $yes : $no ) . '</td><td>' . $yes . '</td></tr>', Kses::allowed() );
		}
		echo '</tbody></table></div></div>';

		// Pricing.
		$p = Upsell::pricing();
		echo '<h2 class="tt-up-h2" id="tt-up-pricing">' . esc_html__( 'Pricing', 'nitida-tables' ) . '</h2>';
		echo '<p class="tt-muted tt-up-sub">' . esc_html__( 'Yearly licenses include updates and support. Every purchase has a 14-day money-back guarantee.', 'nitida-tables' ) . '</p>';
		echo '<ul class="tt-up-tiers">';
		foreach ( $p['tiers'] as $t ) {
			/* translators: %d: number of sites */
			$sites = sprintf( _n( '%d site', '%d sites', $t['sites'], 'nitida-tables' ), $t['sites'] );
			echo '<li class="tt-card tt-up-tier' . ( $t['featured'] ? ' is-featured' : '' ) . '"><h3>' . esc_html( $sites ) . '</h3>';
			echo '<p class="tt-up-price"><strong>' . esc_html( Upsell::money( $p['currency'], $t['price'] ) ) . '</strong> <span>' . esc_html__( 'per year', 'nitida-tables' ) . '</span></p>';
			/* translators: %s: for example "5 sites" */
			echo wp_kses( self::cta( sprintf( __( 'Choose %s', 'nitida-tables' ), $sites ), $t['featured'] ? 'tt-btn-primary' : '' ) . '</li>', Kses::allowed() );
		}
		echo '</ul>';
		if ( $p['lifetime'] ) {
			$l = $p['lifetime'];
			/* translators: %d: number of sites */
			$lsites = sprintf( _n( '%d site', '%d sites', $l['sites'], 'nitida-tables' ), $l['sites'] );
			echo '<div class="tt-card tt-up-lifetime"><span class="tt-up-ribbon">' . esc_html__( 'Lifetime', 'nitida-tables' ) . '</span><div><strong>' . esc_html( $lsites ) . ', ' . esc_html( Upsell::money( $p['currency'], $l['price'] ) ) . ' ' . esc_html__( 'one time', 'nitida-tables' ) . '</strong>';
			if ( $l['limit'] ) {
				/* translators: %d: number of buyers */
				echo '<br><span class="tt-muted">' . esc_html( sprintf( __( 'For the first %d buyers. No renewals.', 'nitida-tables' ), $l['limit'] ) ) . '</span>';
			}
			echo wp_kses( '</div>' . self::cta( __( 'Get the lifetime license', 'nitida-tables' ), '' ) . '</div>', Kses::allowed() );
		}

		// FAQ.
		echo '<h2 class="tt-up-h2">' . esc_html__( 'Questions', 'nitida-tables' ) . '</h2><div class="tt-card tt-up-faq">';
		foreach ( self::faq() as $f ) {
			echo '<details><summary>' . esc_html( $f['q'] ) . '</summary><p>' . esc_html( $f['a'] ) . '</p></details>';
		}
		echo '</div>';

		// Closing.
		echo wp_kses( '<div class="tt-up-closing"><h2>' . esc_html__( 'Ready when you are', 'nitida-tables' ) . '</h2><p>' . esc_html__( 'Your tables and settings stay as they are. Pro adds features to the plugin you already use.', 'nitida-tables' ) . '</p>' . self::cta( __( 'Get Nitida Tables Pro', 'nitida-tables' ) ) . '</div>', Kses::allowed() );
		echo '</div>';
	}
}
