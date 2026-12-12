<?php
/**
 * Chart data builder.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Turns KPI readings into Chart.js datasets with baseline, target,
 * event annotations and a linear projection to the end of the month.
 */
final class Charts {

	/**
	 * Build chart data for one KPI.
	 *
	 * @param array $kpi      KPI row.
	 * @param array $readings Reading rows.
	 * @param array $events   Event rows.
	 * @return array
	 */
	public static function kpi( array $kpi, array $readings, array $events = array() ) {
		$points = array();
		foreach ( $readings as $reading ) {
			$points[ $reading['recorded_on'] ] = (float) $reading['value'];
		}

		$dates = array_keys( $points );
		foreach ( $events as $event ) {
			if ( ! empty( $event['event_date'] ) ) {
				$dates[] = $event['event_date'];
			}
		}

		$projection_end = gmdate( 'Y-m-t' );
		$dates[]        = $projection_end;

		$dates = array_values( array_unique( $dates ) );
		sort( $dates );

		$values = array();
		foreach ( $dates as $date ) {
			$values[] = array_key_exists( $date, $points ) ? $points[ $date ] : null;
		}

		$count    = count( $dates );
		$baseline = null === $kpi['baseline_value'] ? null : (float) $kpi['baseline_value'];
		$target   = null === $kpi['target_value'] ? null : (float) $kpi['target_value'];

		$projection = array_fill( 0, $count, null );
		$last_index = null;
		for ( $i = $count - 1; $i >= 0; $i-- ) {
			if ( null !== $values[ $i ] ) {
				$last_index = $i;
				break;
			}
		}
		$projected = null;
		if ( null !== $last_index && $last_index < $count - 1 ) {
			$projected = self::project( $dates, $values, $dates[ $count - 1 ] );
			$projection[ $last_index ] = $values[ $last_index ];
			$projection[ $count - 1 ]  = $projected;
		}

		$annotations = array();
		$index       = 0;
		foreach ( $events as $event ) {
			if ( empty( $event['event_date'] ) ) {
				continue;
			}
			++$index;
			$annotations[ 'event' . $index ] = array(
				'type'        => 'line',
				'mode'        => 'vertical',
				'scaleID'     => 'x',
				'value'       => $event['event_date'],
				'borderColor' => 'rgba(148, 163, 184, 0.9)',
				'borderWidth' => 1,
				'borderDash'  => array( 4, 4 ),
				'label'       => array(
					'display'         => true,
					'content'         => (string) $event['label'],
					'position'        => 'start',
					'backgroundColor' => 'rgba(71, 85, 105, 0.9)',
					'color'           => '#ffffff',
					'font'            => array( 'size' => 9 ),
					'padding'         => 3,
				),
			);
		}

		$datasets = array(
			array(
				'label'       => $kpi['name'],
				'data'        => $values,
				'borderColor' => '#2563eb',
				'backgroundColor' => 'rgba(37, 99, 235, 0.12)',
				'borderWidth' => 2,
				'pointRadius' => 2.5,
				'pointHoverRadius' => 4,
				'tension'     => 0.25,
				'spanGaps'    => true,
				'fill'        => true,
			),
		);

		if ( null !== $baseline ) {
			$datasets[] = array(
				'label'       => __( 'Baseline', 'masar-client-portal' ),
				'data'        => array_fill( 0, $count, $baseline ),
				'borderColor' => '#94a3b8',
				'borderWidth' => 1.5,
				'borderDash'  => array( 6, 4 ),
				'pointRadius' => 0,
				'fill'        => false,
			);
		}

		if ( null !== $target ) {
			$datasets[] = array(
				'label'       => __( 'Target', 'masar-client-portal' ),
				'data'        => array_fill( 0, $count, $target ),
				'borderColor' => '#16a34a',
				'borderWidth' => 1.5,
				'borderDash'  => array( 2, 3 ),
				'pointRadius' => 0,
				'fill'        => false,
			);
		}

		if ( null !== $projected ) {
			$datasets[] = array(
				'label'       => __( 'Projection', 'masar-client-portal' ),
				'data'        => $projection,
				'borderColor' => '#f59e0b',
				'borderWidth' => 2,
				'borderDash'  => array( 5, 5 ),
				'pointRadius' => 0,
				'spanGaps'    => true,
				'fill'        => false,
			);
		}

		return array(
			'labels'      => $dates,
			'datasets'    => $datasets,
			'annotations' => $annotations,
			'projection'  => $projected,
			'decimals'    => (int) $kpi['decimals'],
			'unit'        => $kpi['unit'],
		);
	}

	/**
	 * Linear regression projection of a value on a date.
	 *
	 * @param array  $dates  Label dates.
	 * @param array  $values Values aligned to dates, nulls allowed.
	 * @param string $target Target date.
	 * @return float|null
	 */
	public static function project( array $dates, array $values, $target ) {
		$points = array();
		foreach ( $dates as $index => $date ) {
			if ( null === $values[ $index ] ) {
				continue;
			}
			$points[] = array(
				'x' => (int) strtotime( $date ),
				'y' => (float) $values[ $index ],
			);
		}
		$n = count( $points );
		if ( $n < 2 ) {
			return null;
		}

		$sum_x  = 0.0;
		$sum_y  = 0.0;
		$sum_xy = 0.0;
		$sum_xx = 0.0;
		$base   = $points[0]['x'];
		foreach ( $points as $point ) {
			$x       = ( $point['x'] - $base ) / DAY_IN_SECONDS;
			$y       = $point['y'];
			$sum_x  += $x;
			$sum_y  += $y;
			$sum_xy += $x * $y;
			$sum_xx += $x * $x;
		}
		$denominator = ( $n * $sum_xx ) - ( $sum_x * $sum_x );
		if ( 0.0 === $denominator ) {
			return null;
		}
		$slope     = ( ( $n * $sum_xy ) - ( $sum_x * $sum_y ) ) / $denominator;
		$intercept = ( $sum_y - ( $slope * $sum_x ) ) / $n;

		$target_x = ( strtotime( $target ) - $base ) / DAY_IN_SECONDS;
		return round( $intercept + ( $slope * $target_x ), 4 );
	}
}
