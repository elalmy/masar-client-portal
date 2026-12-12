<?php
/**
 * Portal theme colour tests.
 *
 * @package Masar
 */

/**
 * The visitor's dark-mode toggle must be able to override the brand block.
 */
class Test_Masar_Themes extends WP_UnitTestCase {

	/**
	 * Light themes print a dark override with a readable accent.
	 */
	public function test_light_theme_has_dark_override() {
		$client = array(
			'name'         => 'Test',
			'portal_theme' => 'cards',
		);
		$css = Masar\Portal_Themes::inline_css( $client );

		$this->assertStringContainsString( ':root{', $css );
		$this->assertStringContainsString( ':root[data-theme=dark]{', $css );
		$this->assertStringNotContainsString( '"', $css, 'Quotes would be broken by esc_html().' );

		$dark = Masar\Portal_Themes::dark_vars( $client );
		$this->assertGreaterThanOrEqual( 4.5, Masar\Portal_Themes::contrast( $dark['--masar-accent'], $dark['--masar-surface'] ) );
	}

	/**
	 * Themes that are dark already get no second dark block.
	 */
	public function test_dark_theme_has_no_override() {
		$client = array(
			'name'         => 'Test',
			'portal_theme' => 'midnight',
		);
		$this->assertSame( array(), Masar\Portal_Themes::dark_vars( $client ) );
		$this->assertStringNotContainsString( 'data-theme', Masar\Portal_Themes::inline_css( $client ) );
	}

	/**
	 * Built charts survive the output escaping, injected script does not.
	 */
	public function test_markup_escaping_keeps_svg_and_drops_script() {
		$ring = Masar\Portal\Graphics::ring( 40, 'Progress' );
		ob_start();
		Masar\Portal\Assets::the_markup( $ring . '<script>alert(1)</script>' );
		$out = ob_get_clean();

		$this->assertStringContainsString( '<svg', $out );
		$this->assertStringContainsString( '<circle', $out );
		$this->assertStringContainsString( 'stroke-dasharray', $out );
		$this->assertStringNotContainsString( '<script', $out );
	}
}
