<?php
/**
 * Plugin Name:       Nitida Tables
 * Plugin URI:        https://getnitida.com/tables/
 * Description:       Lightweight, mobile-first tables. Rows turn into readable cards on phones, with instant search, sorting, revisions and a fast spreadsheet-style editor. Imports from TablePress, CSV, Excel and HTML.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Nitida
 * Author URI:        https://getnitida.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nitida-tables
 * Domain Path:       /languages
 *
 * @package NitidaTables
 */

defined( 'ABSPATH' ) || exit;

define( 'NITIDA_TABLES_VERSION', '1.2.0' );
define( 'NITIDA_TABLES_FILE', __FILE__ );
define( 'NITIDA_TABLES_DIR', plugin_dir_path( __FILE__ ) );
define( 'NITIDA_TABLES_URL', plugin_dir_url( __FILE__ ) );

require_once NITIDA_TABLES_DIR . 'includes/class-settings.php';
require_once NITIDA_TABLES_DIR . 'includes/class-store.php';
require_once NITIDA_TABLES_DIR . 'includes/class-renderer.php';
require_once NITIDA_TABLES_DIR . 'includes/class-importer.php';
require_once NITIDA_TABLES_DIR . 'includes/class-rest.php';
require_once NITIDA_TABLES_DIR . 'includes/class-block.php';
require_once NITIDA_TABLES_DIR . 'includes/functions.php';
require_once NITIDA_TABLES_DIR . 'includes/class-plugin.php';
require_once NITIDA_TABLES_DIR . 'includes/class-migrate.php';
require_once NITIDA_TABLES_DIR . 'includes/class-core-convert.php';
if ( is_admin() ) {
	require_once NITIDA_TABLES_DIR . 'includes/class-templates.php';
	require_once NITIDA_TABLES_DIR . 'includes/admin/class-new-screen.php';
	require_once NITIDA_TABLES_DIR . 'includes/admin/class-list-screen.php';
	require_once NITIDA_TABLES_DIR . 'includes/class-admin.php';
	require_once NITIDA_TABLES_DIR . 'includes/class-core-notice.php';
	require_once NITIDA_TABLES_DIR . 'includes/class-migrate-admin.php';
	require_once NITIDA_TABLES_DIR . 'includes/class-upsell.php';
	require_once NITIDA_TABLES_DIR . 'includes/class-onboarding.php';
}

// Elementor widget: nothing is loaded unless Elementor is active.
$nitida_tables_elementor = function () {
	require_once NITIDA_TABLES_DIR . 'includes/integrations/class-elementor.php';
	\NitidaTables\Elementor::boot();
};
if ( did_action( 'elementor/loaded' ) ) { $nitida_tables_elementor(); } else { add_action( 'elementor/loaded', $nitida_tables_elementor ); }

register_activation_hook( __FILE__, array( '\\NitidaTables\\Plugin', 'activate' ) );
\NitidaTables\Plugin::boot();
