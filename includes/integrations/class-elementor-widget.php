<?php
/**
 * The "Nitida Table" Elementor widget. Loaded only inside the Elementor hook.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Lets Elementor users pick a table instead of pasting a shortcode.
 */
class Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() { return 'nitida_table'; }

	public function get_title() { return __( 'Nitida Table', 'nitida-tables' ); }

	public function get_icon() { return 'eicon-table'; }

	public function get_categories() { return array( 'general' ); }

	public function get_keywords() { return array( 'table', 'nitida', 'tablepress' ); }

	public function get_style_depends() { return array( 'nitida-tables' ); }

	public function get_script_depends() { return array( 'nitida-tables', 'nitida-tables-elementor' ); }

	protected function register_controls() {
		$options = Elementor::options( Store::ids(), 'nitida_tables_get' );

		$this->start_controls_section( 'section_table', array( 'label' => __( 'Table', 'nitida-tables' ) ) );
		$this->add_control(
			'table_id',
			array(
				'label'   => __( 'Table', 'nitida-tables' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $options,
				'default' => $options ? (string) key( $options ) : '',
			)
		);
		$this->add_control(
			'create_link',
			array(
				'type' => \Elementor\Controls_Manager::RAW_HTML,
				'raw'  => '<a href="' . esc_url( admin_url( 'admin.php?page=nitida-tables-new' ) ) . '" target="_blank" rel="noopener">'
					. ( $options ? esc_html__( 'Create a table', 'nitida-tables' ) : esc_html__( 'No tables yet. Create a table', 'nitida-tables' ) ) . '</a>',
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();
	}

	/** The table can change at any time: Elementor must not cache this widget's HTML. */
	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function render() {
		$id = (int) $this->get_settings_for_display( 'table_id' );
		if ( $id <= 0 ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="nitida-table-missing">' . esc_html__( 'Choose a table in the widget settings.', 'nitida-tables' ) . '</p>';
			}
			return;
		}
		echo Renderer::output( (string) $id, 'block' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer::output() is a finished fragment: it escapes every cell with wp_kses_post() and every attribute with esc_attr(), and it also carries a <style> block and JSON-LD that a generic wp_kses() list would strip.
	}
}
