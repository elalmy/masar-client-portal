<?php
/**
 * Styles and scripts for the standalone portal pages.
 *
 * The portal, the password gate, the locked report and the before/after page
 * are full documents that do not call wp_head(), so the theme and other
 * plugins never load there. Masar registers its own files with the normal
 * WordPress APIs and prints only those handles.
 *
 * @package Masar
 */

namespace Masar\Portal;

defined( 'ABSPATH' ) || exit;

/**
 * Portal asset loader.
 */
class Assets {

	/**
	 * Register every portal handle once.
	 *
	 * @return void
	 */
	public static function register() {
		if ( wp_style_is( 'masar-portal', 'registered' ) ) {
			return;
		}
		wp_register_style( 'masar-portal', MASAR_URL . 'assets/portal.css', array(), MASAR_VERSION );
		wp_register_style( 'masar-portal-themes', MASAR_URL . 'assets/themes.css', array( 'masar-portal' ), MASAR_VERSION );
		wp_register_script( 'masar-chartjs', MASAR_URL . 'assets/vendor/chart.umd.js', array(), '4.4.1', true );
		wp_register_script( 'masar-chartjs-annotation', MASAR_URL . 'assets/vendor/chartjs-plugin-annotation.min.js', array( 'masar-chartjs' ), '3.0.1', true );
		wp_register_script( 'masar-portal', MASAR_URL . 'assets/portal.js', array(), MASAR_VERSION, true );
	}

	/**
	 * Print the portal stylesheets and the client's brand colours.
	 *
	 * Call inside <head>.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function print_styles( array $client ) {
		self::register();
		wp_add_inline_style( 'masar-portal-themes', \Masar\Portal_Themes::inline_css( $client ) );
		wp_print_styles( array( 'masar-portal-themes' ) );
	}

	/**
	 * Print the portal scripts before </body>.
	 *
	 * @param array $chart_data Chart payloads. Chart.js loads only when there is a chart.
	 * @return void
	 */
	public static function print_scripts( array $chart_data = array() ) {
		self::register();
		wp_print_inline_script_tag(
			wp_json_encode( $chart_data, JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type' => 'application/json',
				'id'   => 'masar-chart-data',
			)
		);
		if ( ! empty( $chart_data ) ) {
			wp_print_scripts( array( 'masar-chartjs-annotation' ) );
		}
		wp_print_scripts( array( 'masar-portal' ) );
	}

	/**
	 * Print the small print-button handler used on the locked report.
	 *
	 * @return void
	 */
	public static function print_report_script() {
		wp_print_inline_script_tag(
			"document.addEventListener('click',function(e){if(e.target.closest('[data-masar-print]')){window.print();}});"
		);
	}

	/**
	 * HTML allowed in markup that Masar builds itself: the normal post tags
	 * plus the SVG elements used by the charts and icons.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}

		$common = array(
			'class'             => true,
			'id'                => true,
			'style'             => true,
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-dasharray'  => true,
			'stroke-dashoffset' => true,
			'transform'         => true,
			'vector-effect'     => true,
			'opacity'           => true,
			'aria-hidden'       => true,
			'aria-label'        => true,
			'role'              => true,
		);

		$svg = array(
			'svg'            => $common + array(
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'xmlns'               => true,
				'focusable'           => true,
				'preserveaspectratio' => true,
			),
			'g'              => $common,
			'defs'           => $common,
			'path'           => $common + array( 'd' => true ),
			'polyline'       => $common + array( 'points' => true ),
			'line'           => $common + array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'circle'         => $common + array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'           => $common + array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
			'text'           => $common + array(
				'x'                 => true,
				'y'                 => true,
				'text-anchor'       => true,
				'dominant-baseline' => true,
			),
			'lineargradient' => $common + array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'stop'           => $common + array(
				'offset'       => true,
				'stop-color'   => true,
				'stop-opacity' => true,
			),
		);

		$post = wp_kses_allowed_html( 'post' );
		foreach ( array( 'span', 'div', 'ul', 'li', 'p', 'strong', 'small', 'table', 'tr', 'td', 'th', 'thead', 'tbody', 'dl', 'dt', 'dd', 'section', 'h3', 'h4' ) as $tag ) {
			if ( isset( $post[ $tag ] ) ) {
				$post[ $tag ] = array_merge( $post[ $tag ], array( 'data-masar-tone' => true, 'dir' => true, 'aria-hidden' => true, 'aria-label' => true, 'role' => true ) );
			}
		}
		$allowed = array_merge( $post, $svg );

		return $allowed;
	}

	/**
	 * Echo trusted markup built by Masar through wp_kses().
	 *
	 * @param string $html Markup.
	 * @return void
	 */
	public static function the_markup( $html ) {
		echo wp_kses( (string) $html, self::allowed_html() );
	}
}
