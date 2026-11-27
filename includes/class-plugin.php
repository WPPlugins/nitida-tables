<?php
/**
 * Bootstrap: hooks.
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the components together.
 */
final class Plugin {

	public static function boot() {
		add_action( 'init', array( Store::class, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
		add_action( 'init', array( __CLASS__, 'register_compat_shortcode' ), 1000 );
		add_action( 'init', array( Block::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest::class, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( Renderer::class, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( Renderer::class, 'maybe_enqueue_early' ), 20 );
		add_action( 'nitida_tables_saved', array( Store::class, 'flush_usage_caches' ) );
		add_action( 'nitida_tables_deleted', array( Renderer::class, 'flush_cache' ) );
		add_action( 'update_option_' . Settings::OPTION, function () { Renderer::flush_cache(); } );
		add_action( 'save_post', array( Store::class, 'flush_usage_map' ) );
		add_action( 'deleted_post', array( Store::class, 'flush_usage_map' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NITIDA_TABLES_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Activation: remember to greet the user once on the Plugins screen. Nothing else happens (no redirect).
	 *
	 * @param bool $network_wide Activated for the whole network.
	 */
	public static function activate( $network_wide = false ) {
		if ( $network_wide ) { return; }
		update_option( 'nitida_tables_welcome', 1, false );
		update_option( 'nitida_tables_guide_on', 1, false );
	}

	public static function register_shortcodes() {
		add_shortcode( 'nitida_table', array( Renderer::class, 'shortcode' ) );
	}

	/**
	 * Optional [table id=N] support for sites that come from TablePress. Runs late so it wins over a still-active
	 * TablePress; tables that were not imported fall back to the previous handler.
	 */
	public static function register_compat_shortcode() {
		if ( ! Settings::get( 'compat_shortcode' ) ) { return; }
		global $shortcode_tags;
		$prev = isset( $shortcode_tags['table'] ) ? $shortcode_tags['table'] : null;
		add_shortcode( 'table', function ( $atts, $content = '', $tag = 'table' ) use ( $prev ) {
			$id = ( is_array( $atts ) && isset( $atts['id'] ) ) ? trim( (string) $atts['id'] ) : '';
			if ( ctype_digit( $id ) && Store::exists( (int) $id ) ) {
				return Renderer::output( $id, 'compat' );
			}
			return ( $prev && is_callable( $prev ) ) ? call_user_func( $prev, $atts, $content, $tag ) : '';
		} );
	}

	public static function action_links( $links ) {
		if ( current_user_can( Settings::capability() ) ) {
			if ( class_exists( '\\NitidaTables\\Onboarding' ) && Onboarding::wanted() ) {
				array_unshift( $links, '<a href="' . esc_url( Onboarding::guide_url() ) . '">' . esc_html__( 'Get started', 'nitida-tables' ) . '</a>' );
			}
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=nitida-tables' ) ) . '">' . esc_html__( 'Tables', 'nitida-tables' ) . '</a>' );
		}
		return $links;
	}
}
