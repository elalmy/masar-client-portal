<?php
/**
 * Monthly wins built from stored data by rules only.
 *
 * @package Masar
 */

namespace Masar;

use Masar\Models\Kpis;

defined( 'ABSPATH' ) || exit;

/**
 * Counts what moved this month and compares KPI baselines with the latest reading.
 */
final class Monthly_Wins {

	/**
	 * Wins for one client in one month.
	 *
	 * @param int    $client_id Client id.
	 * @param string $month     Any date inside the month, defaults to today.
	 * @return array
	 */
	public static function for_client( $client_id, $month = '' ) {
		$client_id = (int) $client_id;
		$month     = self::normalize_month( $month );
		$first     = $month . '-01';
		$last      = gmdate( 'Y-m-t', strtotime( $first ) );

		$projects = DB::table( 'projects' );
		$tasks    = DB::table( 'tasks' );
		$phases   = DB::table( 'phases' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names built here, values prepared.
		$tasks_done = (int) DB::get_var(
			"SELECT COUNT(*) FROM {$tasks} t INNER JOIN {$projects} p ON p.id = t.project_id WHERE p.client_id = %d AND t.status = 'done' AND t.completed_at >= %s AND t.completed_at <= %s",
			array( $client_id, $first . ' 00:00:00', $last . ' 23:59:59' )
		);

		$phases_done = (int) DB::get_var(
			"SELECT COUNT(*) FROM {$phases} ph INNER JOIN {$projects} p ON p.id = ph.project_id WHERE p.client_id = %d AND ph.status = 'done' AND ph.updated_at >= %s AND ph.updated_at <= %s",
			array( $client_id, $first . ' 00:00:00', $last . ' 23:59:59' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$readings_table = DB::table( 'kpi_readings' );
		$kpi_rows       = array();

		foreach ( Kpis::all( array( 'client_id' => $client_id, 'visible_to_client' => 1 ), 'sort ASC', 200 ) as $kpi ) {
			$kpi_id = (int) $kpi['id'];

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built here, values prepared.
			$latest = DB::get_row_sql(
				"SELECT value, recorded_on FROM {$readings_table} WHERE kpi_id = %d AND recorded_on >= %s AND recorded_on <= %s ORDER BY recorded_on DESC, id DESC LIMIT 1",
				array( $kpi_id, $first, $last )
			);

			if ( ! $latest ) {
				continue;
			}

			$baseline = DB::get_row_sql(
				"SELECT value, recorded_on FROM {$readings_table} WHERE kpi_id = %d AND recorded_on < %s ORDER BY recorded_on DESC, id DESC LIMIT 1",
				array( $kpi_id, $first )
			);

			if ( ! $baseline ) {
				$baseline = DB::get_row_sql(
					"SELECT value, recorded_on FROM {$readings_table} WHERE kpi_id = %d AND recorded_on >= %s AND recorded_on <= %s ORDER BY recorded_on ASC, id ASC LIMIT 1",
					array( $kpi_id, $first, $last )
				);
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( ! $baseline ) {
				continue;
			}

			$from   = (float) $baseline['value'];
			$to     = (float) $latest['value'];
			$change = Helpers::change_pct( $from, $to );

			$kpi_rows[] = array(
				'id'            => $kpi_id,
				'kpi'           => $kpi,
				'baseline'      => $from,
				'baseline_date' => (string) $baseline['recorded_on'],
				'latest'        => $to,
				'latest_date'   => (string) $latest['recorded_on'],
				'percent'       => $change,
				'trend'         => Helpers::trend( $change, $kpi['direction'] ),
			);
		}

		$improved = 0;
		foreach ( $kpi_rows as $row ) {
			if ( 'up' === $row['trend'] ) {
				++$improved;
			}
		}

		return array(
			'month'     => $month,
			'label'     => self::month_label( $month ),
			'tasks'     => $tasks_done,
			'phases'    => $phases_done,
			'kpis'      => $kpi_rows,
			'improved'  => $improved,
			'has_wins'  => ( $tasks_done + $phases_done + $improved ) > 0,
		);
	}

	/**
	 * Render the wins card.
	 *
	 * @param array $wins          Result of for_client().
	 * @param bool  $show_absolute Show absolute values next to percentages.
	 * @return string
	 */
	public static function card( array $wins, $show_absolute = true ) {
		$html = '<div class="masar-wins">';

		$html .= '<p class="masar-wins-period">' . esc_html( $wins['label'] ) . '</p>';

		$html .= '<div class="masar-wins-numbers">';
		$html .= '<div class="masar-wins-stat"><span class="masar-wins-value">' . esc_html( Helpers::number( $wins['tasks'] ) ) . '</span>';
		$html .= '<span class="masar-wins-label">' . esc_html__( 'Tasks completed', 'masar-client-portal' ) . '</span></div>';
		$html .= '<div class="masar-wins-stat"><span class="masar-wins-value">' . esc_html( Helpers::number( $wins['phases'] ) ) . '</span>';
		$html .= '<span class="masar-wins-label">' . esc_html__( 'Phases finished', 'masar-client-portal' ) . '</span></div>';
		$html .= '<div class="masar-wins-stat"><span class="masar-wins-value">' . esc_html( Helpers::number( $wins['improved'] ) ) . '</span>';
		$html .= '<span class="masar-wins-label">' . esc_html__( 'KPIs moved in the right direction', 'masar-client-portal' ) . '</span></div>';
		$html .= '</div>';

		if ( empty( $wins['kpis'] ) ) {
			$html .= '<p class="masar-wins-empty">' . esc_html__( 'No KPI readings this month yet.', 'masar-client-portal' ) . '</p>';
		} else {
			$html .= '<table class="masar-wins-table"><caption class="masar-wins-caption">' . esc_html__( 'Before and after', 'masar-client-portal' ) . '</caption><tbody>';
			foreach ( $wins['kpis'] as $row ) {
				$html .= '<tr>';
				$html .= '<th scope="row">' . esc_html( $row['kpi']['name'] ) . '</th>';
				$html .= '<td class="masar-wins-from">';
				if ( $show_absolute ) {
					$html .= '<span class="masar-wins-abs">' . esc_html( Kpis::format_value( $row['kpi'], $row['baseline'] ) ) . '</span>';
				}
				$html .= '<span class="description">' . esc_html( Helpers::date( $row['baseline_date'] ) ) . '</span></td>';
				$html .= '<td class="masar-wins-arrow" aria-hidden="true">←</td>';
				$html .= '<td class="masar-wins-to">';
				if ( $show_absolute ) {
					$html .= '<span class="masar-wins-abs">' . esc_html( Kpis::format_value( $row['kpi'], $row['latest'] ) ) . '</span>';
				}
				$html .= '<span class="description">' . esc_html( Helpers::date( $row['latest_date'] ) ) . '</span></td>';
				$html .= '<td class="masar-wins-change is-' . esc_attr( $row['trend'] ) . '">' . esc_html( Helpers::pct_label( $row['percent'] ) ) . '</td>';
				$html .= '</tr>';
			}
			$html .= '</tbody></table>';
		}

		$html .= '<p class="masar-wins-note description">' . esc_html__( 'Built from the recorded tasks, phases and KPI readings for this month.', 'masar-client-portal' ) . '</p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Normalise a month to YYYY-MM.
	 *
	 * @param string $month Value.
	 * @return string
	 */
	private static function normalize_month( $month ) {
		$month = trim( (string) $month );
		if ( preg_match( '/^(\d{4})-(\d{2})/', $month, $m ) ) {
			$year  = (int) $m[1];
			$mon   = (int) $m[2];
			if ( $mon >= 1 && $mon <= 12 ) {
				return sprintf( '%04d-%02d', $year, $mon );
			}
		}

		return gmdate( 'Y-m', strtotime( Helpers::today() ) );
	}

	/**
	 * Localised month label.
	 *
	 * @param string $month YYYY-MM.
	 * @return string
	 */
	private static function month_label( $month ) {
		$parts = explode( '-', (string) $month );
		if ( 2 !== count( $parts ) ) {
			return (string) $month;
		}

		return sprintf( '%1$s %2$s', Helpers::month_name( (int) $parts[1] ), $parts[0] );
	}
}
