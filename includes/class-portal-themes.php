<?php
/**
 * Portal presentation themes and per-client branding.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Theme definitions, brand colours and contrast checks.
 *
 * Every theme is a set of CSS custom properties plus a body class. The portal
 * stylesheet reads the variables, so one palette drives every layout and a
 * client's brand colours flow through all of them.
 */
final class Portal_Themes {

	/**
	 * Theme definitions.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'cards'     => array(
				'label'       => __( 'Cards', 'masar-client-portal' ),
				'description' => __( 'Light cards on a soft background. The default, easiest to scan.', 'masar-client-portal' ),
				'dark'        => false,
				'bg'          => '#f6f7f9',
				'surface'     => '#ffffff',
				'text'        => '#0f172a',
				'muted'       => '#64748b',
				'border'      => '#e2e8f0',
				'accent'      => '#2563eb',
				'brand'       => '#2563eb',
				'radius'      => '14px',
				'good'        => '#15803d',
				'bad'         => '#dc2626',
				'warn'        => '#b45309',
			),
			'midnight'  => array(
				'label'       => __( 'Midnight', 'masar-client-portal' ),
				'description' => __( 'Dark dashboard with glowing accents. Always dark, no day mode.', 'masar-client-portal' ),
				'dark'        => true,
				'bg'          => '#0b1220',
				'surface'     => '#131c2e',
				'text'        => '#e6ecf5',
				'muted'       => '#94a3b8',
				'border'      => '#24314a',
				'accent'      => '#60a5fa',
				'brand'       => '#1d4ed8',
				'radius'      => '16px',
				'good'        => '#4ade80',
				'bad'         => '#f87171',
				'warn'        => '#fbbf24',
			),
			'editorial' => array(
				'label'       => __( 'Editorial', 'masar-client-portal' ),
				'description' => __( 'Paper background, serif headlines, hairline rules. Reads like a printed report.', 'masar-client-portal' ),
				'dark'        => false,
				'bg'          => '#fbf8f3',
				'surface'     => '#fffdf9',
				'text'        => '#191714',
				'muted'       => '#6b6257',
				'border'      => '#e3d9c9',
				'accent'      => '#8a3b12',
				'brand'       => '#8a3b12',
				'radius'      => '0',
				'good'        => '#2f6b3f',
				'bad'         => '#a32020',
				'warn'        => '#8a5a00',
			),
			'bold'      => array(
				'label'       => __( 'Bold blocks', 'masar-client-portal' ),
				'description' => __( 'Colour-block header, hard edges, oversized numbers. Loudest of the four.', 'masar-client-portal' ),
				'dark'        => false,
				'bg'          => '#f3f4f6',
				'surface'     => '#ffffff',
				'text'        => '#111827',
				'muted'       => '#4b5563',
				'border'      => '#111827',
				'accent'      => '#be123c',
				'brand'       => '#111827',
				'radius'      => '2px',
				'good'        => '#15803d',
				'bad'         => '#b91c1c',
				'warn'        => '#b45309',
			),
		);
	}

	/**
	 * Theme slugs.
	 *
	 * @return array
	 */
	public static function slugs() {
		return array_keys( self::all() );
	}

	/**
	 * Default theme for new clients.
	 *
	 * @return string
	 */
	public static function default_slug() {
		$slug = (string) Settings::get( 'default_portal_theme', 'cards' );

		return in_array( $slug, self::slugs(), true ) ? $slug : 'cards';
	}

	/**
	 * One theme, falling back to the default.
	 *
	 * @param string $slug Theme slug.
	 * @return array
	 */
	public static function get( $slug ) {
		$all = self::all();
		$slug = (string) $slug;

		if ( isset( $all[ $slug ] ) ) {
			return $all[ $slug ];
		}

		return $all[ self::default_slug() ];
	}

	/**
	 * Theme slug for a client row.
	 *
	 * @param array $client Client row.
	 * @return string
	 */
	public static function for_client( array $client ) {
		$slug = isset( $client['portal_theme'] ) ? (string) $client['portal_theme'] : '';

		return in_array( $slug, self::slugs(), true ) ? $slug : self::default_slug();
	}

	/**
	 * Labels for a select box.
	 *
	 * @return array
	 */
	public static function options() {
		$options = array();
		foreach ( self::all() as $slug => $theme ) {
			$options[ $slug ] = $theme['label'];
		}

		return $options;
	}

	/**
	 * Validate a hex colour.
	 *
	 * @param string $value    Candidate.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function hex( $value, $fallback = '' ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return $fallback;
		}
		if ( '#' !== substr( $value, 0, 1 ) ) {
			$value = '#' . $value;
		}
		if ( preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $value ) ) {
			return strtolower( $value );
		}

		return $fallback;
	}

	/**
	 * Brand colours for a client, with theme fallbacks.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	public static function brand( array $client ) {
		$theme   = self::get( self::for_client( $client ) );
		$primary = self::hex( isset( $client['brand_primary'] ) ? $client['brand_primary'] : '', $theme['brand'] );
		$default_accent = self::hex( (string) Settings::get( 'brand_accent_default', '' ), '' );
		$accent         = self::hex( isset( $client['brand_accent'] ) ? $client['brand_accent'] : '', '' );
		if ( '' === $accent ) {
			$accent = '' !== $default_accent ? $default_accent : $theme['accent'];
		}

		return array(
			'primary' => $primary,
			'accent'  => $accent,
		);
	}

	/**
	 * Text colour that stays readable on a background.
	 *
	 * @param string $background Hex colour.
	 * @return string
	 */
	public static function readable_on( $background ) {
		return self::contrast( $background, '#ffffff' ) >= self::contrast( $background, '#0b1220' ) ? '#ffffff' : '#0b1220';
	}

	/**
	 * Relative luminance of a hex colour.
	 *
	 * @param string $hex Hex colour.
	 * @return float
	 */
	public static function luminance( $hex ) {
		$hex = self::hex( $hex, '#000000' );
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$channels = array();
		foreach ( str_split( $hex, 2 ) as $pair ) {
			$value      = hexdec( $pair ) / 255;
			$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}

	/**
	 * WCAG contrast ratio between two colours.
	 *
	 * @param string $first  Hex colour.
	 * @param string $second Hex colour.
	 * @return float
	 */
	public static function contrast( $first, $second ) {
		$one = self::luminance( $first );
		$two = self::luminance( $second );
		$light = max( $one, $two );
		$dark  = min( $one, $two );

		return round( ( $light + 0.05 ) / ( $dark + 0.05 ), 2 );
	}

	/**
	 * Mix a colour towards another one.
	 *
	 * @param string $hex    Base colour.
	 * @param string $target Target colour.
	 * @param float  $amount 0 to 1.
	 * @return string
	 */
	public static function mix( $hex, $target, $amount ) {
		$from = ltrim( self::hex( $hex, '#000000' ), '#' );
		$to   = ltrim( self::hex( $target, '#ffffff' ), '#' );
		if ( 3 === strlen( $from ) ) {
			$from = $from[0] . $from[0] . $from[1] . $from[1] . $from[2] . $from[2];
		}
		if ( 3 === strlen( $to ) ) {
			$to = $to[0] . $to[0] . $to[1] . $to[1] . $to[2] . $to[2];
		}
		$amount = max( 0, min( 1, (float) $amount ) );
		$out    = '#';
		foreach ( str_split( $from, 2 ) as $index => $pair ) {
			$a     = hexdec( $pair );
			$b     = hexdec( substr( $to, $index * 2, 2 ) );
			$out  .= str_pad( dechex( (int) round( $a + ( ( $b - $a ) * $amount ) ) ), 2, '0', STR_PAD_LEFT );
		}

		return $out;
	}

	/**
	 * CSS custom properties for one client.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	public static function css_vars( array $client ) {
		$slug  = self::for_client( $client );
		$theme = self::get( $slug );
		$brand = self::brand( $client );

		$vars = array(
			'--masar-bg'         => $theme['bg'],
			'--masar-surface'    => $theme['surface'],
			'--masar-text'       => $theme['text'],
			'--masar-muted'      => $theme['muted'],
			'--masar-border'     => $theme['border'],
			'--masar-radius'     => $theme['radius'],
			'--masar-good'       => $theme['good'],
			'--masar-bad'        => $theme['bad'],
			'--masar-warn'       => $theme['warn'],
			'--masar-accent'     => $brand['accent'],
			'--masar-brand'      => $brand['primary'],
			'--masar-on-brand'   => self::readable_on( $brand['primary'] ),
			'--masar-brand-soft' => self::mix( $brand['primary'], $theme['surface'], 0.88 ),
			'--masar-accent-soft' => self::mix( $brand['accent'], $theme['surface'], 0.88 ),
		);

		return $vars;
	}

	/**
	 * Inline style attribute value for the portal root.
	 *
	 * @param array $client Client row.
	 * @return string
	 */
	public static function style_attr( array $client ) {
		$parts = array();
		foreach ( self::css_vars( $client ) as $name => $value ) {
			$parts[] = $name . ':' . $value;
		}

		return implode( ';', $parts );
	}

	/**
	 * Dark-mode custom properties for a light theme.
	 *
	 * The visitor's dark toggle sets data-theme="dark" on the root element. The
	 * brand block is printed after the stylesheet, so without this override the
	 * light theme colours would always win and the toggle would do nothing.
	 *
	 * @param array $client Client row.
	 * @return array Empty for themes that are dark already.
	 */
	public static function dark_vars( array $client ) {
		$theme = self::get( self::for_client( $client ) );
		if ( ! empty( $theme['dark'] ) ) {
			return array();
		}
		$brand   = self::brand( $client );
		$surface = '#131c2e';
		$accent  = $brand['accent'];
		for ( $step = 0; $step < 6 && self::contrast( $accent, $surface ) < 4.5; $step++ ) {
			$accent = self::mix( $accent, '#ffffff', 0.25 );
		}

		return array(
			'--masar-bg'          => '#0b1220',
			'--masar-surface'     => $surface,
			'--masar-text'        => '#e6ecf5',
			'--masar-muted'       => '#94a3b8',
			'--masar-border'      => '#24314a',
			'--masar-good'        => '#4ade80',
			'--masar-bad'         => '#f87171',
			'--masar-warn'        => '#fbbf24',
			'--masar-accent'      => $accent,
			'--masar-brand-soft'  => self::mix( $brand['primary'], $surface, 0.8 ),
			'--masar-accent-soft' => self::mix( $accent, $surface, 0.8 ),
			'--masar-shadow'      => 'none',
		);
	}

	/**
	 * The whole inline brand stylesheet for a client: light values plus the
	 * dark-mode override.
	 *
	 * @param array $client Client row.
	 * @return string CSS, safe to print inside a style element.
	 */
	public static function inline_css( array $client ) {
		$css  = ':root{' . self::style_attr( $client ) . '}';
		$dark = array();
		foreach ( self::dark_vars( $client ) as $name => $value ) {
			$dark[] = $name . ':' . $value;
		}
		if ( $dark ) {
			$css .= ':root[data-theme=dark]{color-scheme:dark;' . implode( ';', $dark ) . '}';
		}

		return $css;
	}

	/**
	 * Manifest colours for a client.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	public static function manifest_colors( array $client ) {
		$theme = self::get( self::for_client( $client ) );
		$brand = self::brand( $client );

		return array(
			'theme_color'      => $brand['primary'],
			'background_color' => $theme['bg'],
		);
	}

	/**
	 * Contrast checks the admin should see for a client.
	 *
	 * Each entry has a label, the two colours, the ratio and whether it passes
	 * WCAG AA for normal text.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	public static function contrast_checks( array $client ) {
		$theme = self::get( self::for_client( $client ) );
		$brand = self::brand( $client );

		$checks = array(
			array(
				'label'  => __( 'Accent on the page background', 'masar-client-portal' ),
				'first'  => $brand['accent'],
				'second' => $theme['bg'],
				'use'    => 'accent',
			),
			array(
				'label'  => __( 'Accent on cards', 'masar-client-portal' ),
				'first'  => $brand['accent'],
				'second' => $theme['surface'],
				'use'    => 'accent',
			),
			array(
				'label'  => __( 'Brand colour against the page background', 'masar-client-portal' ),
				'first'  => $brand['primary'],
				'second' => $theme['bg'],
				'use'    => 'primary',
			),
			array(
				'label'  => __( 'Text on the brand colour', 'masar-client-portal' ),
				'first'  => self::readable_on( $brand['primary'] ),
				'second' => $brand['primary'],
				'use'    => 'primary',
			),
			array(
				'label'  => __( 'Body text on the page background', 'masar-client-portal' ),
				'first'  => $theme['text'],
				'second' => $theme['bg'],
				'use'    => '',
			),
		);

		foreach ( $checks as $index => $check ) {
			$ratio                        = self::contrast( $check['first'], $check['second'] );
			$checks[ $index ]['ratio']    = $ratio;
			$checks[ $index ]['pass']     = $ratio >= 4.5;
		}

		return $checks;
	}

	/**
	 * Background a task row sits on in a theme.
	 *
	 * @param array  $theme   Theme definition.
	 * @param string $primary Brand colour in use.
	 * @return string Hex colour.
	 */
	public static function task_surface( $slug, array $theme, $primary ) {
		if ( 'midnight' === $slug ) {
			return self::mix( $primary, $theme['surface'], 0.88 );
		}

		return $theme['surface'];
	}

	/**
	 * Contrast checks for the component states that carry small text.
	 *
	 * One set per theme, because the same state colour sits on a different
	 * surface in each theme.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	public static function component_checks( array $client ) {
		$current = self::for_client( $client );
		$brand   = self::brand( $client );
		$rows    = array();

		foreach ( self::all() as $slug => $theme ) {
			$primary = ( $slug === $current ) ? $brand['primary'] : $theme['brand'];
			$surface = self::task_surface( $slug, $theme, $primary );

			$states = array(
				'done'     => $theme['good'],
				'progress' => $theme['accent'],
				'waiting'  => $theme['warn'],
				'late'     => $theme['bad'],
			);
			$worst       = $theme['good'];
			$worst_ratio = 100;
			foreach ( $states as $colour ) {
				$value = self::contrast( $colour, $theme['bg'] );
				if ( $value < $worst_ratio ) {
					$worst_ratio = $value;
					$worst       = $colour;
				}
			}

			$rows[] = array(
				'group'   => $theme['label'],
				'slug'    => $slug,
				'label'   => __( 'Done task title', 'masar-client-portal' ),
				'first'   => $theme['text'],
				'second'  => $surface,
				'use'     => '',
				'soft'    => ( 'midnight' === $slug ) ? 'primary' : '',
				'surface' => $theme['surface'],
			);
			$rows[] = array(
				'group'   => $theme['label'],
				'slug'    => $slug,
				'label'   => __( 'Done task meta line', 'masar-client-portal' ),
				'first'   => $theme['muted'],
				'second'  => $surface,
				'use'     => '',
				'soft'    => ( 'midnight' === $slug ) ? 'primary' : '',
				'surface' => $theme['surface'],
			);
			$rows[] = array(
				'group'   => $theme['label'],
				'slug'    => $slug,
				'label'   => __( 'Status badge text, worst of the four states', 'masar-client-portal' ),
				'first'   => $worst,
				'second'  => $theme['bg'],
				'use'     => '',
				'soft'    => '',
				'surface' => $theme['bg'],
			);
			$rows[] = array(
				'group'   => $theme['label'],
				'slug'    => $slug,
				'label'   => __( 'Secondary text such as dates and captions', 'masar-client-portal' ),
				'first'   => $theme['muted'],
				'second'  => $theme['surface'],
				'use'     => '',
				'soft'    => '',
				'surface' => $theme['surface'],
			);
		}

		foreach ( $rows as $index => $row ) {
			$ratio                    = self::contrast( $row['first'], $row['second'] );
			$rows[ $index ]['ratio']  = $ratio;
			$rows[ $index ]['pass']   = $ratio >= 4.5;
		}

		return $rows;
	}

	/**
	 * True when any contrast check fails.
	 *
	 * @param array $client Client row.
	 * @return bool
	 */
	public static function has_contrast_warning( array $client ) {
		foreach ( array_merge( self::contrast_checks( $client ), self::component_checks( $client ) ) as $check ) {
			if ( empty( $check['pass'] ) ) {
				return true;
			}
		}

		return false;
	}
}
