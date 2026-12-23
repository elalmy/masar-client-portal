<?php
/**
 * Portal data builder.
 *
 * Only public rows ever enter this payload. Internal tasks, internal notes,
 * hidden KPIs and budgets the link may not see are filtered out here, before
 * any HTML is produced.
 *
 * @package Masar
 */

namespace Masar\Portal;

use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Attachments;
use Masar\Models\Budgets;
use Masar\Models\Clients;
use Masar\Models\Events;
use Masar\Models\Kpis;
use Masar\Models\Nps;
use Masar\Models\Phases;
use Masar\Models\Projects;
use Masar\Models\Snapshots;
use Masar\Models\Tasks;
use Masar\Models\Updates;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the read-only view model for the portal and for snapshots.
 */
final class Data {

	/**
	 * Everything the portal needs for one link.
	 *
	 * @param array $client     Client row.
	 * @param array $link       Access link row.
	 * @param int   $project_id Selected project, 0 for the primary one.
	 * @return array
	 */
	public static function payload( array $client, array $link, $project_id = 0 ) {
		$client_id = (int) $client['id'];
		$projects  = Projects::for_client( $client_id );

		$project = null;
		$project_id = (int) $project_id;
		foreach ( $projects as $row ) {
			if ( $project_id && (int) $row['id'] === $project_id ) {
				$project = $row;
				break;
			}
		}
		if ( ! $project ) {
			$project = Clients::primary_project( $client_id );
		}

		$phase    = $project ? Clients::current_phase( (int) $project['id'] ) : null;
		$tasks    = $project ? Tasks::for_project( (int) $project['id'], true ) : array();
		$lanes    = Tasks::by_lane( $tasks );
		$progress = $phase ? Phases::progress( (int) $phase['id'], true ) : array(
			'total'   => 0,
			'done'    => 0,
			'percent' => 0,
		);

		$phase_tasks   = $phase ? Tasks::for_phase( (int) $phase['id'], true ) : $tasks;
		$status_counts = array(
			'done'           => 0,
			'in_progress'    => 0,
			'waiting_client' => 0,
			'planned'        => 0,
		);
		foreach ( $phase_tasks as $phase_task ) {
			$status = isset( $phase_task['status'] ) ? (string) $phase_task['status'] : 'planned';
			if ( ! isset( $status_counts[ $status ] ) ) {
				$status = 'planned';
			}
			++$status_counts[ $status ];
		}

		$current_task = null;
		$next_task    = null;
		$waiting      = array();
		$changes      = array();

		foreach ( $tasks as $task ) {
			if ( 'waiting_client' === $task['status'] ) {
				$waiting[] = $task;
			}
			if ( 'change_request' === $task['scope_type'] ) {
				$changes[] = $task;
			}
			if ( ! empty( $task['is_current'] ) && 'done' !== $task['status'] && null === $current_task ) {
				$current_task = $task;
			}
		}
		if ( null === $current_task ) {
			foreach ( $tasks as $task ) {
				if ( 'in_progress' === $task['status'] ) {
					$current_task = $task;
					break;
				}
			}
		}
		foreach ( $lanes['now'] as $task ) {
			if ( 'done' !== $task['status'] && ( null === $current_task || (int) $task['id'] !== (int) $current_task['id'] ) ) {
				$next_task = $task;
				break;
			}
		}
		if ( null === $next_task ) {
			foreach ( $lanes['next'] as $task ) {
				if ( 'done' !== $task['status'] ) {
					$next_task = $task;
					break;
				}
			}
		}

		$updates = array();
		foreach ( Updates::for_client( $client_id, true, 40 ) as $update ) {
			if ( 'internal_note' === $update['type'] ) {
				continue;
			}
			$update['attachments'] = Attachments::for_update( (int) $update['id'] );
			$update['meta_data']   = Helpers::json( $update['meta'] );
			$update['author']      = self::author_name( (int) $update['created_by'] );
			$updates[]             = $update;
		}

		$kpis = array();
		if ( ! empty( $link['can_see_kpis'] ) ) {
			foreach ( Kpis::for_client( $client_id, true ) as $kpi ) {
				$kpis[] = Kpis::summary( $kpi );
			}
		}

		$hero = null;
		foreach ( $kpis as $summary ) {
			if ( empty( $summary['readings'] ) ) {
				continue;
			}
			if ( null === $hero || abs( (float) $summary['change'] ) > abs( (float) $hero['change'] ) ) {
				$hero = $summary;
			}
		}

		$events = Events::for_client( $client_id, true );

		$budget = null;
		if ( ! empty( $link['can_see_budget'] ) ) {
			$budget = Budgets::totals( $client_id, Helpers::current_period() );
		}

		$snapshots = array();
		foreach ( Snapshots::for_client( $client_id ) as $snapshot ) {
			if ( ! empty( $snapshot['locked_at'] ) ) {
				$snapshots[] = $snapshot;
			}
		}

		return array(
			'client'         => $client,
			'link'           => $link,
			'projects'       => $projects,
			'project'        => $project,
			'phase'          => $phase,
			'progress'       => $progress,
			'status_counts'  => $status_counts,
			'lanes'          => $lanes,
			'current_task'   => $current_task,
			'next_task'      => $next_task,
			'waiting'        => $waiting,
			'change_requests' => $changes,
			'updates'        => $updates,
			'kpis'           => $kpis,
			'hero'           => $hero,
			'events'         => $events,
			'budget'         => $budget,
			'snapshots'      => $snapshots,
			'nps'            => Nps::for_link_period( (int) $link['id'], Helpers::current_period() ),
			'summary'        => self::summary_lines( $client_id, $progress, $kpis, $waiting ),
			'last_updated'   => self::last_updated( $client_id, $tasks, $updates ),
			'language'       => ( 'en' === $client['portal_language'] ) ? 'en' : 'ar',
		);
	}

	/**
	 * Rule based summary lines, no AI.
	 *
	 * @param int   $client_id Client id.
	 * @param array $progress  Phase progress.
	 * @param array $kpis      KPI summaries.
	 * @param array $waiting   Waiting tasks.
	 * @return array
	 */
	public static function summary_lines( $client_id, array $progress, array $kpis, array $waiting ) {
		$lines = array();

		if ( $progress['total'] > 0 ) {
			/* translators: 1: done tasks, 2: total tasks. */
			$lines[] = sprintf( __( '%1$s of %2$s tasks done this phase', 'masar-client-portal' ), Helpers::number( $progress['done'] ), Helpers::number( $progress['total'] ) );
		}

		foreach ( $kpis as $summary ) {
			if ( null !== $summary['change'] ) {
				/* translators: 1: KPI name, 2: percent change. */
				$lines[] = sprintf( __( '%1$s %2$s vs baseline', 'masar-client-portal' ), $summary['kpi']['name'], Helpers::pct_label( $summary['change'] ) );
				break;
			}
		}

		if ( ! empty( $waiting ) ) {
			/* translators: %s: number of items. */
			$lines[] = sprintf( _n( '%s item waiting on you', '%s items waiting on you', count( $waiting ), 'masar-client-portal' ), Helpers::number( count( $waiting ) ) );
		}

		return $lines;
	}

	/**
	 * Most recent change across the client's public data.
	 *
	 * @param int   $client_id Client id.
	 * @param array $tasks     Public tasks.
	 * @param array $updates   Public updates.
	 * @return string
	 */
	public static function last_updated( $client_id, array $tasks, array $updates ) {
		$times = array();
		$client = Clients::get( $client_id );
		if ( $client && ! empty( $client['updated_at'] ) ) {
			$times[] = $client['updated_at'];
		}
		foreach ( $tasks as $task ) {
			if ( ! empty( $task['updated_at'] ) ) {
				$times[] = $task['updated_at'];
			}
		}
		foreach ( $updates as $update ) {
			if ( ! empty( $update['created_at'] ) ) {
				$times[] = $update['created_at'];
			}
		}
		if ( empty( $times ) ) {
			return '';
		}
		rsort( $times );
		return $times[0];
	}

	/**
	 * Display name for a user id.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public static function author_name( $user_id ) {
		if ( ! $user_id ) {
			return '';
		}
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : '';
	}

	/**
	 * Public payload stored inside a locked snapshot.
	 *
	 * @param int    $client_id Client id.
	 * @param string $period    YYYY-MM.
	 * @return array
	 */
	public static function snapshot_payload( $client_id, $period ) {
		$client = Clients::get( $client_id );
		$end = gmdate( 'Y-m-t', strtotime( $period . '-01' ) );
		$previous = gmdate( 'Y-m', strtotime( $period . '-01 -1 month' ) );
		$project = null;
		$phase = null;
		$tasks = array();
		$done = 0;
		foreach ( Projects::for_client( $client_id ) as $candidate ) {
			if ( ! empty( $candidate['start_date'] ) && $candidate['start_date'] > $end ) {
				continue;
			}
			foreach ( Tasks::for_project( $candidate['id'], true ) as $task ) {
				$completed = substr( (string) $task['completed_at'], 0, 10 );
				if ( $period !== substr( (string) $task['due_date'], 0, 7 ) && $period !== substr( $completed, 0, 7 ) && ( ! empty( $task['due_date'] ) || $period !== substr( (string) $task['created_at'], 0, 7 ) ) ) {
					continue;
				}
				if ( $completed && $completed <= $end && 'done' === $task['status'] ) {
					++$done;
				} elseif ( $period < Helpers::current_period() ) {
					$task['status'] = 'planned';
				}
				$tasks[] = $task;
			}
		}
		$total = count( $tasks );
		$progress = array( 'total' => $total, 'done' => $done, 'percent' => $total ? round( 100 * $done / $total ) : 0 );

		$lanes = Tasks::by_lane( $tasks );

		$kpis = array();
		foreach ( Kpis::for_client( $client_id, true ) as $kpi ) {
			$summary   = Kpis::summary( $kpi );
			$readings  = array();
			$monthly = array();
			foreach ( $summary['readings'] as $reading ) {
				if ( $reading['recorded_on'] <= gmdate( 'Y-m-t', strtotime( $period . '-01' ) ) ) {
					$monthly[ substr( $reading['recorded_on'], 0, 7 ) ] = (float) $reading['value'];
					$readings[] = array(
						'date'  => $reading['recorded_on'],
						'value' => (float) $reading['value'],
					);
				}
			}
			$kpis[] = array(
				'id'             => (int) $kpi['id'],
				'name'           => $kpi['name'],
				'unit'           => $kpi['unit'],
				'direction'      => $kpi['direction'],
				'decimals'       => (int) $kpi['decimals'],
				'baseline_value' => null === $kpi['baseline_value'] ? null : (float) $kpi['baseline_value'],
				'target_value'   => null === $kpi['target_value'] ? null : (float) $kpi['target_value'],
				'data_source'    => $kpi['data_source_label'],
				'readings'       => $readings,
				'latest' => $monthly[ $period ] ?? null,
				'previous' => $monthly[ $previous ] ?? null,
				'month_change' => isset( $monthly[ $period ], $monthly[ $previous ] ) ? Helpers::change_pct( $monthly[ $previous ], $monthly[ $period ] ) : null,
				'change' => isset( $monthly[ $period ] ) ? Helpers::change_pct( $kpi['baseline_value'], $monthly[ $period ] ) : null,
			);
		}

		$updates = array();
		foreach ( Updates::for_client( $client_id, true, 0 ) as $update ) {
			if ( 'internal_note' === $update['type'] || substr( $update['created_at'], 0, 7 ) !== $period ) {
				continue;
			}
			$updates[] = array(
				'type'    => $update['type'],
				'title'   => $update['title'],
				'body'    => $update['body'],
				'meta'    => Helpers::json( $update['meta'] ),
				'date'    => $update['created_at'],
				'author'  => self::author_name( (int) $update['created_by'] ),
			);
		}

		$budget = Budgets::totals( $client_id, $period );
		$events = array();
		foreach ( Events::for_client( $client_id, true ) as $event ) {
			if ( substr( $event['event_date'], 0, 7 ) !== $period ) {
				continue;
			}
			$events[] = array(
				'date'  => $event['event_date'],
				'label' => $event['label'],
			);
		}

		$nps = null;
		$rows = Nps::all( array( 'client_id' => (int) $client_id, 'period' => $period ), 'id DESC', 1 );
		if ( $rows ) {
			$nps = array(
				'score'   => (int) $rows[0]['score'],
				'comment' => $rows[0]['comment'],
			);
		}

		return array(
			'version' => 2,
			'metrics' => \Masar\Workspace::metrics( $client_id, $period ),
			'period'       => $period,
			'generated_at' => Helpers::now(),
			'client'       => array(
				'name'      => $client ? $client['name'] : '',
				'currency'  => $client ? $client['currency'] : '',
				'health'    => $client ? $client['health'] : '',
				'reason'    => $client ? $client['health_reason'] : '',
				'scope'     => $client ? $client['scope_text'] : '',
			),
			'project'      => $project ? array(
				'title'      => $project['title'],
				'type'       => $project['type'],
				'start_date' => $project['start_date'],
				'end_date'   => $project['end_date'],
			) : null,
			'phase'        => $phase ? array(
				'title'      => $phase['title'],
				'start_date' => $phase['start_date'],
				'end_date'   => $phase['end_date'],
				'status'     => $phase['status'],
			) : null,
			'progress'     => $progress,
			'tasks'        => array_map(
				static function ( $task ) {
					return array(
						'title'      => $task['title'],
						'status'     => $task['status'],
						'lane'       => $task['lane'],
						'due_date'   => $task['due_date'],
						'scope_type' => $task['scope_type'],
					);
				},
				$tasks
			),
			'lanes'        => array(
				'now'   => self::titles( $lanes['now'] ),
				'next'  => self::titles( $lanes['next'] ),
				'later' => self::titles( $lanes['later'] ),
			),
			'kpis'         => $kpis,
			'updates'      => $updates,
			'events'       => $events,
			'budget'       => $budget,
			'nps'          => $nps,
		);
	}

	/**
	 * Titles of a task list.
	 *
	 * @param array $tasks Tasks.
	 * @return array
	 */
	private static function titles( array $tasks ) {
		$out = array();
		foreach ( $tasks as $task ) {
			$out[] = array(
				'title'  => $task['title'],
				'status' => $task['status'],
			);
		}
		return $out;
	}
}
