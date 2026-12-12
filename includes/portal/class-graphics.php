<?php
/**
 * Inline SVG graphics for the portal.
 *
 * Everything here is server rendered so the portal still shows its charts
 * without JavaScript, prints on white paper and scales on a phone. The
 * interactive KPI charts stay on Chart.js; these are the shapes that have to
 * survive a printout.
 *
 * @package Masar
 */

namespace Masar\Portal;

defined( 'ABSPATH' ) || exit;

/**
 * SVG builders: icons, sparklines, the hero chart, the status doughnut and the
 * progress ring.
 */
final class Graphics {

	/**
	 * Counter for unique gradient ids.
	 *
	 * @var int
	 */
	private static $gradient_id = 0;

	/**
	 * Paths for the section icons.
	 *
	 * @return array
	 */
	private static function icon_paths() {
		return array(
			'summary'  => 'M4 5h16M4 12h10M4 19h7',
			'now'      => 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z',
			'next'     => 'M5 12h13M13 6l6 6-6 6',
			'waiting'  => 'M12 8v4M12 16h.01M10.3 4.3 2.6 17.4A1.8 1.8 0 0 0 4.2 20h15.6a1.8 1.8 0 0 0 1.6-2.6L13.7 4.3a1.8 1.8 0 0 0-3.4 0z',
			'phase'    => 'M12 3a9 9 0 1 0 9 9h-9V3z',
			'plan'     => 'M4 6h16M4 12h16M4 18h10',
			'timeline' => 'M6 4v16M6 8h9M6 14h13M6 20h6',
			'results'  => 'M4 19V5M4 19h16M8 15l4-5 3 3 4-6',
			'budget'   => 'M3 7h18v10H3zM3 11h18M7 15h3',
			'scope'    => 'M5 4h9l5 5v11H5zM14 4v5h5',
			'reports'  => 'M6 3h9l4 4v14H6zM9 12h6M9 16h4',
			'feedback' => 'M12 4l2.4 5 5.6.8-4 3.9 1 5.5-5-2.7-5 2.7 1-5.5-4-3.9 5.6-.8z',
			'chart'    => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
		);
	}

	/**
	 * One inline icon.
	 *
	 * @param string $name Icon name.
	 * @param int    $size Pixel size.
	 * @return string SVG markup, already escaped.
	 */
	public static function icon( $name, $size = 20 ) {
		$paths = self::icon_paths();
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return sprintf(
			'<svg class="masar-icon" viewBox="0 0 24 24" width="%1$d" height="%1$d" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="%2$s"/></svg>',
			(int) $size,
			esc_attr( $paths[ $name ] )
		);
	}

	/**
	 * Turn values into a 0 to 1 scale.
	 *
	 * @param array $values Numbers.
	 * @return array
	 */
	private static function scale( array $values ) {
		$values = array_values( array_map( 'floatval', $values ) );
		if ( empty( $values ) ) {
			return array( 0.0, 1.0 );
		}
		$min = min( $values );
		$max = max( $values );
		if ( $max === $min ) {
			$max = $min + 1;
		}
		$pad = ( $max - $min ) * 0.12;

		return array( $min - $pad, $max + $pad );
	}

	/**
	 * Points for a polyline inside a box.
	 *
	 * @param array $values Numbers.
	 * @param float $width  Box width.
	 * @param float $height Box height.
	 * @param float $top    Top padding.
	 * @param float $bottom Bottom padding.
	 * @return array
	 */
	private static function points( array $values, $width, $height, $top = 4, $bottom = 4 ) {
		$values = array_values( array_map( 'floatval', $values ) );
		$count  = count( $values );
		if ( 0 === $count ) {
			return array();
		}
		list( $low, $high ) = self::scale( $values );
		$span               = $high - $low;
		$usable             = max( 1, $height - $top - $bottom );
		$step               = $count > 1 ? $width / ( $count - 1 ) : 0;
		$points             = array();

		foreach ( $values as $index => $value ) {
			$x        = $count > 1 ? round( $index * $step, 2 ) : round( $width / 2, 2 );
			$ratio    = ( $value - $low ) / $span;
			$y        = round( $top + ( $usable - ( $ratio * $usable ) ), 2 );
			$points[] = array( $x, $y );
		}

		return $points;
	}

	/**
	 * Small sparkline for a KPI card.
	 *
	 * @param array  $values  Readings, oldest first.
	 * @param string $aria    Accessible label.
	 * @param int    $width   Width in pixels.
	 * @param int    $height  Height in pixels.
	 * @return string
	 */
	public static function sparkline( array $values, $aria = '', $width = 168, $height = 46 ) {
		$points = self::points( $values, $width, $height, 5, 5 );
		if ( count( $points ) < 2 ) {
			return '';
		}

		$line = array();
		foreach ( $points as $point ) {
			$line[] = $point[0] . ',' . $point[1];
		}
		$area = 'M' . $points[0][0] . ',' . $height . ' L' . implode( ' L', $line ) . ' L' . end( $points )[0] . ',' . $height . ' Z';
		$last = end( $points );

		return sprintf(
			'<svg class="masar-spark" viewBox="0 0 %1$d %2$d" width="%1$d" height="%2$d" role="img" aria-label="%3$s" preserveAspectRatio="none" focusable="false"><path class="masar-spark-area" d="%4$s"/><polyline class="masar-spark-line" points="%5$s"/><circle class="masar-spark-dot" cx="%6$s" cy="%7$s" r="3"/></svg>',
			(int) $width,
			(int) $height,
			esc_attr( $aria ),
			esc_attr( $area ),
			esc_attr( implode( ' ', $line ) ),
			esc_attr( $last[0] ),
			esc_attr( $last[1] )
		);
	}

	/**
	 * Large area chart for the hero card.
	 *
	 * Shapes only, so the drawing can stretch to any width without distorting
	 * type: the dates and the target value sit in the HTML around it.
	 *
	 * @param array      $values Readings, oldest first.
	 * @param string     $aria   Accessible label.
	 * @param float|null $target Target value for the dashed line.
	 * @param int        $height Height of the view box.
	 * @return string
	 */
	public static function hero_chart( array $values, $aria = '', $target = null, $height = 300 ) {
		$width  = 760;
		$points = self::points( $values, $width, $height, 22, 22 );
		if ( count( $points ) < 2 ) {
			return '';
		}

		++self::$gradient_id;
		$gradient = 'masar-hero-fill-' . (int) self::$gradient_id;

		$line = array();
		foreach ( $points as $point ) {
			$line[] = $point[0] . ',' . $point[1];
		}

		$area    = 'M' . $points[0][0] . ',' . $height . ' L' . implode( ' L', $line ) . ' L' . end( $points )[0] . ',' . $height . ' Z';
		$last_p  = end( $points );
		$grid    = '';
		for ( $i = 0; $i <= 3; $i++ ) {
			$y     = 22 + ( ( $height - 44 ) / 3 ) * $i;
			$grid .= '<line class="masar-hero-grid" x1="0" y1="' . round( $y, 2 ) . '" x2="' . $width . '" y2="' . round( $y, 2 ) . '" vector-effect="non-scaling-stroke"/>';
		}

		$target_line = '';
		if ( null !== $target && '' !== $target ) {
			$numbers            = array_map( 'floatval', $values );
			$numbers[]          = (float) $target;
			list( $low, $high ) = self::scale( $numbers );
			$ratio              = ( (float) $target - $low ) / ( $high - $low );
			$usable             = $height - 44;
			$y                  = 22 + ( $usable - ( $ratio * $usable ) );
			$target_line        = sprintf(
				'<line class="masar-hero-target" x1="0" y1="%1$s" x2="%2$d" y2="%1$s" vector-effect="non-scaling-stroke"/>',
				esc_attr( round( $y, 2 ) ),
				(int) $width
			);
		}

		return sprintf(
			'<svg class="masar-hero-chart" viewBox="0 0 %1$d %2$d" role="img" aria-label="%3$s" preserveAspectRatio="none" focusable="false"><defs><linearGradient id="%4$s" x1="0" y1="0" x2="0" y2="1"><stop offset="0%%" stop-color="currentColor" stop-opacity="0.32"/><stop offset="100%%" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>%5$s%6$s<path class="masar-hero-area" fill="url(#%4$s)" d="%7$s"/><polyline class="masar-hero-line" points="%8$s" vector-effect="non-scaling-stroke"/><line class="masar-hero-now" x1="%9$s" y1="22" x2="%9$s" y2="%10$d" vector-effect="non-scaling-stroke"/></svg>',
			(int) $width,
			(int) $height,
			esc_attr( $aria ),
			esc_attr( $gradient ),
			$grid,
			$target_line,
			esc_attr( $area ),
			esc_attr( implode( ' ', $line ) ),
			esc_attr( $last_p[0] ),
			(int) ( $height - 22 )
		);
	}

	/**
	 * Progress ring with the percentage inside it.
	 *
	 * @param int    $percent Percent done.
	 * @param string $aria    Accessible label.
	 * @param int    $size    Pixel size.
	 * @return string
	 */
	public static function ring( $percent, $aria = '', $size = 132 ) {
		$percent = max( 0, min( 100, (int) $percent ) );
		$stroke  = 11;
		$radius  = ( $size / 2 ) - ( $stroke / 2 );
		$length  = 2 * M_PI * $radius;
		$offset  = $length * ( 1 - ( $percent / 100 ) );

		return sprintf(
			'<svg class="masar-ring" viewBox="0 0 %1$d %1$d" width="%1$d" height="%1$d" role="img" aria-label="%2$s" focusable="false"><circle class="masar-ring-track" cx="%3$s" cy="%3$s" r="%4$s" fill="none" stroke-width="%5$d"/><circle class="masar-ring-arc" cx="%3$s" cy="%3$s" r="%4$s" fill="none" stroke-width="%5$d" stroke-linecap="round" stroke-dasharray="%6$s" stroke-dashoffset="%7$s" transform="rotate(-90 %3$s %3$s)"/><text class="masar-ring-value" x="%3$s" y="%3$s" text-anchor="middle" dominant-baseline="central">%8$s%%</text></svg>',
			(int) $size,
			esc_attr( $aria ),
			esc_attr( $size / 2 ),
			esc_attr( round( $radius, 2 ) ),
			(int) $stroke,
			esc_attr( round( $length, 2 ) ),
			esc_attr( round( $offset, 2 ) ),
			esc_html( \Masar\Helpers::number( $percent ) )
		);
	}

	/**
	 * Doughnut of task statuses.
	 *
	 * @param array  $segments List of label, value and class.
	 * @param string $aria     Accessible label.
	 * @param int    $size     Pixel size.
	 * @return string
	 */
	public static function doughnut( array $segments, $aria = '', $size = 168 ) {
		$total = 0;
		foreach ( $segments as $segment ) {
			$total += (int) $segment['value'];
		}
		if ( $total < 1 ) {
			return '';
		}

		$stroke = 18;
		$radius = ( $size / 2 ) - ( $stroke / 2 );
		$length = 2 * M_PI * $radius;
		$offset = 0;
		$rings  = '';

		foreach ( $segments as $segment ) {
			$value = (int) $segment['value'];
			if ( $value < 1 ) {
				continue;
			}
			$share = $length * ( $value / $total );
			$rings .= sprintf(
				'<circle class="masar-donut-%1$s" cx="%2$s" cy="%2$s" r="%3$s" fill="none" stroke-width="%4$d" stroke-dasharray="%5$s %6$s" stroke-dashoffset="%7$s" transform="rotate(-90 %2$s %2$s)"/>',
				esc_attr( $segment['class'] ),
				esc_attr( $size / 2 ),
				esc_attr( round( $radius, 2 ) ),
				(int) $stroke,
				esc_attr( round( $share, 2 ) ),
				esc_attr( round( $length - $share, 2 ) ),
				esc_attr( round( -$offset, 2 ) )
			);
			$offset += $share;
		}

		return sprintf(
			'<svg class="masar-donut" viewBox="0 0 %1$d %1$d" width="%1$d" height="%1$d" role="img" aria-label="%2$s" focusable="false">%3$s<text class="masar-donut-total" x="%4$s" y="%4$s" text-anchor="middle" dominant-baseline="central">%5$s</text></svg>',
			(int) $size,
			esc_attr( $aria ),
			$rings,
			esc_attr( $size / 2 ),
			esc_html( \Masar\Helpers::number( $total ) )
		);
	}

	/**
	 * Horizontal planned versus spent bars.
	 *
	 * @param array $rows  Rows with label, planned, spent and currency.
	 * @param float $scale Largest planned value, for the bar widths.
	 * @return string
	 */
	public static function bars( array $rows, $scale = 0 ) {
		if ( empty( $rows ) ) {
			return '';
		}

		$max = (float) $scale;
		foreach ( $rows as $row ) {
			$max = max( $max, (float) $row['planned'], (float) $row['spent'] );
		}
		if ( $max <= 0 ) {
			return '';
		}

		$html = '';
		foreach ( $rows as $row ) {
			$planned = (float) $row['planned'];
			$spent   = (float) $row['spent'];
			$width   = $planned > 0 ? min( 100, ( $spent / $planned ) * 100 ) : 0;

			$html .= sprintf(
				'<li class="masar-bar-row"><span class="masar-bar-label">%1$s</span><span class="masar-bar-track" role="img" aria-label="%2$s"><span class="masar-bar-fill" style="width:%3$s%%"></span></span><span class="masar-bar-value">%4$s <span class="masar-muted">/ %5$s</span></span></li>',
				esc_html( $row['project_title'] ),
				esc_attr(
					sprintf(
						/* translators: 1: spent, 2: planned, 3: percent spent. */
						__( '%1$s spent of %2$s, %3$s percent', 'masar-client-portal' ),
						\Masar\Helpers::money( $spent, $row['currency'] ),
						\Masar\Helpers::money( $planned, $row['currency'] ),
						\Masar\Helpers::number( round( $width ) )
					)
				),
				esc_attr( round( $width, 1 ) ),
				esc_html( \Masar\Helpers::money( $spent, $row['currency'] ) ),
				esc_html( \Masar\Helpers::money( $planned, $row['currency'] ) )
			);
		}

		return '<ul class="masar-bars">' . $html . '</ul>';
	}
}
