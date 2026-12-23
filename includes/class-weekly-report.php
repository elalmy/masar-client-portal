<?php
/**
 * Automatic weekly client report.
 *
 * @package Masar
 */

namespace Masar;

use Masar\Models\Clients;
use Masar\Models\Kpis;
use Masar\Notifications\Notifier;
use Masar\Portal\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one email per client per week from the same data the portal shows.
 */
final class Weekly_Report {

	/**
	 * Option that stops a second run in the same hour.
	 */
	const LAST_SENT = 'masar_weekly_last_sent';

	/**
	 * Hourly tick: send when the configured day and hour match.
	 *
	 * @return void
	 */
	public static function tick() {
		$day  = (int) Settings::get( 'weekly_report_day', 1 );
		$hour = (int) Settings::get( 'weekly_report_hour', 9 );
		$now  = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared against a local weekday and hour.

		if ( (int) gmdate( 'w', $now ) !== $day || (int) gmdate( 'G', $now ) !== $hour ) {
			return;
		}

		$stamp = gmdate( 'Y-m-d H', $now );
		if ( get_option( self::LAST_SENT ) === $stamp ) {
			return;
		}

		update_option( self::LAST_SENT, $stamp, false );
		self::run();
	}

	/**
	 * Send the report to every client that has it switched on.
	 *
	 * @param int|null $client_id Limit to one client.
	 * @return int Number of emails sent.
	 */
	public static function run( $client_id = null ) {
		$where = array( 'weekly_report' => 1 );
		if ( $client_id ) {
			$where['id'] = (int) $client_id;
		}

		$sent = 0;
		foreach ( Clients::all( $where, 'name ASC', 200 ) as $client ) {
			if ( 'archived' === $client['status'] || empty( $client['notify_client_email'] ) || empty( $client['contact_email'] ) ) {
				continue;
			}

			$lang = ( 'en' === $client['portal_language'] ) ? 'en' : 'ar';
			\Masar\Plugin::load_locale( $lang );

			$lines = self::lines( $client );
			Notifier::to_client(
				$client,
				sprintf(
					/* translators: %s: date. */
					__( 'Your weekly report — %s', 'masar-client-portal' ),
					Helpers::long_date( Helpers::today() )
				),
				$lines
			);
			++$sent;

			restore_previous_locale();
		}

		return $sent;
	}

	/**
	 * Body lines for one client, built from the portal data layer.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	public static function lines( array $client ) {
		$client_id = (int) $client['id'];
		$link      = array(
			'id'               => 0,
			'client_id'        => $client_id,
			'token'            => '',
			'can_see_kpis'     => 1,
			'can_see_budget'   => 0,
			'can_see_internal' => 0,
		);

		$data  = Data::payload( $client, $link );
		$since = gmdate( 'Y-m-d', strtotime( Helpers::today() . ' -6 days' ) );

		$tasks = array();
		foreach ( $data['lanes'] as $lane_tasks ) {
			foreach ( $lane_tasks as $task ) {
				$tasks[ (int) $task['id'] ] = $task;
			}
		}

		$done     = array();
		$progress = array();
		$waiting  = array();

		foreach ( $tasks as $task ) {
			$title = (string) $task['title'];
			if ( 'done' === $task['status'] && ! empty( $task['completed_at'] ) && substr( (string) $task['completed_at'], 0, 10 ) >= $since ) {
				$done[] = $title;
			}
			if ( 'in_progress' === $task['status'] ) {
				$progress[] = $title;
			}
			if ( 'waiting_client' === $task['status'] ) {
				$waiting[] = $title;
			}
		}

		$lines = array();

		if ( $done ) {
			$lines[] = sprintf(
				/* translators: %s: number of tasks. */
				_n( 'Done this week: %s task', 'Done this week: %s tasks', count( $done ), 'masar-client-portal' ),
				Helpers::number( count( $done ) )
			);
			foreach ( array_slice( $done, 0, 5 ) as $title ) {
				$lines[] = '✅ ' . $title;
			}
		}

		if ( $progress ) {
			$lines[] = sprintf(
				/* translators: %s: number of tasks. */
				_n( 'In progress: %s task', 'In progress: %s tasks', count( $progress ), 'masar-client-portal' ),
				Helpers::number( count( $progress ) )
			);
			foreach ( array_slice( $progress, 0, 3 ) as $title ) {
				$lines[] = '• ' . $title;
			}
		}

		if ( $waiting ) {
			$lines[] = sprintf(
				/* translators: %s: number of tasks. */
				_n( 'Waiting on you: %s item', 'Waiting on you: %s items', count( $waiting ), 'masar-client-portal' ),
				Helpers::number( count( $waiting ) )
			);
			foreach ( array_slice( $waiting, 0, 3 ) as $title ) {
				$lines[] = '⏳ ' . $title;
			}
		}

		$kpi_lines = self::kpi_lines( $client_id, $since );
		if ( $kpi_lines ) {
			$lines[] = __( 'KPI movement:', 'masar-client-portal' );
			$lines   = array_merge( $lines, $kpi_lines );
		}

		if ( empty( $lines ) ) {
			$lines[] = __( 'No updates this week.', 'masar-client-portal' );
		}

		return $lines;
	}

	/**
	 * KPI lines for the last seven days.
	 *
	 * @param int    $client_id Client id.
	 * @param string $since     First day, Y-m-d.
	 * @return array
	 */
	private static function kpi_lines( $client_id, $since ) {
		global $wpdb;
		$today = Helpers::today();
		$lines = array();

		foreach ( Kpis::all( array( 'client_id' => (int) $client_id, 'visible_to_client' => 1 ), 'sort ASC', 200 ) as $kpi ) {
			$kpi_id = (int) $kpi['id'];

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live reads of plugin tables, values prepared.
			$latest = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT value, recorded_on FROM %i WHERE kpi_id = %d AND recorded_on >= %s AND recorded_on <= %s ORDER BY recorded_on DESC, id DESC LIMIT 1',
					DB::table( 'kpi_readings' ),
					$kpi_id,
					$since,
					$today,
				),
				ARRAY_A
			);
			if ( ! $latest ) {
				continue;
			}
			$before = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT value, recorded_on FROM %i WHERE kpi_id = %d AND recorded_on < %s ORDER BY recorded_on DESC, id DESC LIMIT 1',
					DB::table( 'kpi_readings' ),
					$kpi_id,
					$since,
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			if ( ! $before ) {
				continue;
			}

			$percent = Helpers::change_pct( $before['value'], $latest['value'] );
			$lines[] = sprintf(
				/* translators: 1: KPI name, 2: percent change, 3: baseline, 4: latest. */
				__( '%1$s: %2$s (%3$s → %4$s)', 'masar-client-portal' ),
				$kpi['name'],
				Helpers::pct_label( $percent ),
				Kpis::format_value( $kpi, (float) $before['value'] ),
				Kpis::format_value( $kpi, (float) $latest['value'] )
			);
		}

		return $lines;
	}
}
