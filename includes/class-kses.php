<?php
/**
 * Allowed HTML for the plugin's own admin markup (late escaping with wp_kses).
 *
 * @package NitidaTables
 */

namespace NitidaTables;

defined( 'ABSPATH' ) || exit;

/**
 * One allowed-tags list for the HTML fragments that admin screens build from escaped parts
 * (inline SVG icons, buttons, forms, badges, progress bars). Use `echo wp_kses( $html, Kses::allowed() )` right at the output.
 */
final class Kses {

	/** @var array<string,array<string,bool>>|null */
	private static $allowed = null;

	/**
	 * The allowed tags and attributes.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed() {
		if ( null !== self::$allowed ) {
			return self::$allowed;
		}
		$global = array(
			'class'            => true,
			'id'               => true,
			'title'            => true,
			'style'            => true,
			'role'             => true,
			'hidden'           => true,
			'data-*'           => true,
			'aria-label'       => true,
			'aria-hidden'      => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-pressed'     => true,
			'aria-checked'     => true,
			'aria-haspopup'    => true,
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'aria-live'        => true,
			'aria-current'     => true,
		);
		$svg    = array(
			'viewbox'           => true,
			'width'             => true,
			'height'            => true,
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'focusable'         => true,
			'xmlns'             => true,
			'd'                 => true,
			'x'                 => true,
			'y'                 => true,
			'cx'                => true,
			'cy'                => true,
			'r'                 => true,
			'rx'                => true,
			'ry'                => true,
			'x1'                => true,
			'y1'                => true,
			'x2'                => true,
			'y2'                => true,
			'points'            => true,
			'transform'         => true,
		);
		$tags   = array();
		foreach ( array( 'div', 'span', 'i', 'p', 'strong', 'em', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'section', 'details', 'summary', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'g', 'svg', 'path', 'rect', 'circle', 'line', 'polyline', 'polygon' ) as $t ) {
			$tags[ $t ] = $global;
		}
		foreach ( array( 'svg', 'g', 'path', 'rect', 'circle', 'line', 'polyline', 'polygon' ) as $t ) {
			$tags[ $t ] += $svg;
		}
		$tags['th']     += array( 'scope' => true, 'colspan' => true );
		$tags['td']     += array( 'colspan' => true );
		$tags['a']       = $global + array( 'href' => true, 'target' => true, 'rel' => true );
		$tags['button']  = $global + array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true );
		$tags['label']   = $global + array( 'for' => true );
		$tags['form']    = $global + array( 'action' => true, 'method' => true );
		$tags['input']   = $global + array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'min' => true, 'max' => true, 'inputmode' => true, 'placeholder' => true );
		$tags['select']  = $global + array( 'name' => true, 'disabled' => true );
		$tags['option']  = $global + array( 'value' => true, 'selected' => true );
		$tags['textarea'] = $global + array( 'name' => true, 'rows' => true, 'placeholder' => true );
		self::$allowed   = $tags;
		return $tags;
	}
}
