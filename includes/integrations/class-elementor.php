<?php
/**
 * Elementor integration: bootstrap. Only does anything when Elementor is loaded.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Nitida Table widget with Elementor.
 */
final class Elementor {

	public static function boot() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'register_script' ) );
		add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'register_script' ) );
	}

	/** Registers the small script that starts the table inside the Elementor editor preview. */
	public static function register_script() {
		Renderer::register_assets();
		wp_register_script( 'nitida-tables-elementor', NITIDA_TABLES_URL . 'assets/js/elementor.js', array( 'nitida-tables' ), NITIDA_TABLES_VERSION, true );
	}

	/** @param \Elementor\Widgets_Manager $manager Elementor widgets manager. */
	public static function register_widget( $manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) { return; }
		require_once NITIDA_TABLES_DIR . 'includes/integrations/class-elementor-widget.php';
		$manager->register( new Elementor_Widget() );
	}

	/**
	 * Select options for the widget: table number => "#id name".
	 *
	 * @param int[]    $ids   Table numbers.
	 * @param callable $names Returns the table (array with "name") for a number.
	 * @return array<int,string>
	 */
	public static function options( array $ids, $names ) {
		$out = array();
		foreach ( $ids as $id ) {
			$t         = call_user_func( $names, $id );
			$name      = ( is_array( $t ) && isset( $t['name'] ) ) ? trim( (string) $t['name'] ) : '';
			$out[ (int) $id ] = '#' . (int) $id . ( '' !== $name ? ' ' . $name : '' );
		}
		return $out;
	}
}
