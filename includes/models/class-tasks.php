<?php
/**
 * Tasks model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;
use Masar\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Tasks with lanes, status transitions and recurrence.
 */
final class Tasks extends Model {

	protected static $table    = 'tasks';
	protected static $log_type = 'task';

	protected static $casts = array(
		'workspace' => 'json',
		'project_id'         => 'int',
		'phase_id'           => 'int',
		'title'              => 'text',
		'description'        => 'textarea',
		'status'             => 'key',
		'lane'               => 'key',
		'is_current'         => 'bool',
		'visibility'         => 'key',
		'scope_type'         => 'key',
		'due_date'           => 'date',
		'started_at'         => 'datetime',
		'completed_at'       => 'datetime',
		'waiting_since'      => 'datetime',
		'assignee_user_id'   => 'int',
		'recurrence'         => 'key',
		'recurrence_day'     => 'int',
		'parent_recurring_id' => 'int',
		'sort'               => 'int',
		'created_by'         => 'int',
		'source'             => 'key',
	);

	/**
	 * Tasks of a project.
	 *
	 * @param int  $project_id  Project id.
	 * @param bool $public_only Only public tasks.
	 * @return array
	 */
	public static function for_project( $project_id, $public_only = false ) {
		$where = array( 'project_id' => (int) $project_id );
		if ( $public_only ) {
			$where['visibility'] = 'public';
		}
		return self::all( $where, 'sort ASC, id ASC' );
	}

	/**
	 * Tasks of a phase.
	 *
	 * @param int  $phase_id    Phase id.
	 * @param bool $public_only Only public tasks.
	 * @return array
	 */
	public static function for_phase( $phase_id, $public_only = false ) {
		$where = array( 'phase_id' => (int) $phase_id );
		if ( $public_only ) {
			$where['visibility'] = 'public';
		}
		return self::all( $where, 'sort ASC, id ASC' );
	}

	/**
	 * Group tasks by lane.
	 *
	 * @param array $tasks Task rows.
	 * @return array
	 */
	public static function by_lane( array $tasks ) {
		$lanes = array(
			'now'   => array(),
			'next'  => array(),
			'later' => array(),
		);
		foreach ( $tasks as $task ) {
			$lane = isset( $lanes[ $task['lane'] ] ) ? $task['lane'] : 'next';
			$lanes[ $lane ][] = $task;
		}
		return $lanes;
	}

	/**
	 * The task marked "working on now" for a project.
	 *
	 * @param int $project_id Project id.
	 * @return array|null
	 */
	public static function current_task( $project_id ) {
		$rows = self::all(
			array(
				'project_id' => (int) $project_id,
				'is_current' => 1,
			),
			'sort ASC, id ASC',
			1
		);
		return $rows ? $rows[0] : null;
	}

	/**
	 * Next task in the pipeline for a project.
	 *
	 * @param int $project_id Project id.
	 * @return array|null
	 */
	public static function next_task( $project_id ) {
		$order = array(
			'now'   => 0,
			'next'  => 1,
			'later' => 2,
		);
		$best     = null;
		$best_key = null;
		foreach ( self::for_project( $project_id ) as $task ) {
			if ( 'done' === $task['status'] || (int) $task['is_current'] ) {
				continue;
			}
			$lane = isset( $order[ $task['lane'] ] ) ? $order[ $task['lane'] ] : 1;
			$key  = ( $lane * 100000 ) + (int) $task['sort'];
			if ( null === $best_key || $key < $best_key ) {
				$best_key = $key;
				$best     = $task;
			}
		}
		return $best;
	}

	/**
	 * Create a task with defaults.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['status']     = ! empty( $data['status'] ) ? $data['status'] : 'planned';
		$data['lane']       = ! empty( $data['lane'] ) ? $data['lane'] : 'next';
		$data['visibility'] = ! empty( $data['visibility'] ) ? $data['visibility'] : 'public';
		$data['scope_type'] = ! empty( $data['scope_type'] ) ? $data['scope_type'] : 'in_scope';
		$data['recurrence'] = ! empty( $data['recurrence'] ) ? $data['recurrence'] : 'none';
		$data['source']     = $source ? $source : 'web';
		$data['created_by'] = ! empty( $data['created_by'] ) ? $data['created_by'] : get_current_user_id();
		if ( ! isset( $data['sort'] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
			$data['sort'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort) FROM %i WHERE project_id = %d', DB::table( 'tasks' ), (int) ( $data['project_id'] ?? 0 ) ) ) + 1;
		}
		return parent::create( $data, $source );
	}

	/**
	 * Move a task to a lane and position.
	 *
	 * @param int    $task_id Task id.
	 * @param string $lane    Lane key.
	 * @param int    $sort    Sort value.
	 * @param string $source  Source.
	 * @return bool
	 */
	public static function move( $task_id, $lane, $sort, $source = '' ) {
		if ( ! in_array( $lane, array( 'now', 'next', 'later' ), true ) ) {
			return false;
		}
		$before = self::get( $task_id );
		if ( ! $before ) {
			return false;
		}
		self::update(
			(int) $task_id,
			array(
				'lane' => $lane,
				'sort' => (int) $sort,
			)
		);
		Logger::record( 'task.move', 'task', (int) $task_id, $before, self::get( (int) $task_id ), $source );
		return true;
	}

	/**
	 * Change the status of a task.
	 *
	 * @param int    $task_id Task id.
	 * @param string $status  Status key.
	 * @param string $source  Source.
	 * @return array|null The updated task.
	 */
	public static function set_status( $task_id, $status, $source = '' ) {
		$statuses = array_keys( Helpers::task_statuses() );
		if ( ! in_array( $status, $statuses, true ) ) {
			return null;
		}
		$before = self::get( $task_id );
		if ( ! $before ) {
			return null;
		}
		$now   = Helpers::now();
		$data  = array( 'status' => $status );
		$today = Helpers::today();

		if ( 'done' === $status ) {
			$data['completed_at']  = $now;
			$data['waiting_since'] = '';
			$data['is_current']    = 0;
			if ( empty( $before['started_at'] ) ) {
				$data['started_at'] = $now;
			}
		} elseif ( 'in_progress' === $status ) {
			$data['completed_at'] = '';
			if ( empty( $before['started_at'] ) ) {
				$data['started_at'] = $now;
			}
		} elseif ( 'waiting_client' === $status ) {
			$data['waiting_since'] = $now;
			$data['completed_at']  = '';
		} else {
			$data['completed_at'] = '';
			$data['waiting_since'] = '';
		}

		$data['due_date'] = ! empty( $before['due_date'] ) ? $before['due_date'] : '';

		self::update( (int) $task_id, $data );
		$after = self::get( (int) $task_id );
		Logger::record( 'task.status', 'task', (int) $task_id, $before, $after, $source );

		if ( 'done' === $status ) {
			self::maybe_create_next( $after, $source );
			do_action( 'masar_task_done', $after, $before );
		}
		if ( 'waiting_client' === $status && $today ) {
			do_action( 'masar_task_waiting', $after );
		}

		return $after;
	}

	/**
	 * Mark one task as the current focus of its project.
	 *
	 * @param int    $task_id Task id.
	 * @param string $source  Source.
	 * @return bool
	 */
	public static function set_current( $task_id, $source = '' ) {
		$task = self::get( $task_id );
		if ( ! $task ) {
			return false;
		}
		$project_tasks = self::for_project( (int) $task['project_id'] );
		foreach ( $project_tasks as $row ) {
			if ( (int) $row['is_current'] ) {
				self::update( (int) $row['id'], array( 'is_current' => 0 ) );
			}
		}
		self::update( (int) $task_id, array( 'is_current' => 1 ) );
		if ( 'planned' === $task['status'] ) {
			self::update( (int) $task_id, array( 'status' => 'in_progress', 'started_at' => Helpers::now() ) );
		}
		Logger::record( 'task.current', 'task', (int) $task_id, $task, self::get( (int) $task_id ), $source );
		return true;
	}

	/**
	 * Create the next instance of a recurring task.
	 *
	 * @param array|null $task   Task row.
	 * @param string     $source Source.
	 * @return int New task id, 0 when not recurring.
	 */
	public static function maybe_create_next( $task, $source = '' ) {
		if ( ! $task || empty( $task['recurrence'] ) || 'none' === $task['recurrence'] ) {
			return 0;
		}
		$due = ! empty( $task['due_date'] ) ? $task['due_date'] : Helpers::today();
		$ts  = strtotime( $due );

		if ( 'weekly' === $task['recurrence'] ) {
			$next_due = gmdate( 'Y-m-d', strtotime( '+7 days', $ts ) );
		} else {
			$day      = (int) $task['recurrence_day'] > 0 ? (int) $task['recurrence_day'] : (int) gmdate( 'j', $ts );
			$next_due = gmdate( 'Y-m-', strtotime( '+1 month', $ts ) ) . str_pad( (string) min( 28, $day ), 2, '0', STR_PAD_LEFT );
		}

		$existing = DB::get_row(
			'tasks',
			array(
				'parent_recurring_id' => (int) $task['id'],
				'due_date'            => $next_due,
			)
		);
		if ( $existing ) {
			return (int) $existing['id'];
		}

		$parent_id = ! empty( $task['parent_recurring_id'] ) ? (int) $task['parent_recurring_id'] : (int) $task['id'];

		$new_id = self::create(
			array(
				'project_id'          => (int) $task['project_id'],
				'phase_id'            => (int) $task['phase_id'],
				'title'               => $task['title'],
				'description'         => $task['description'],
				'status'              => 'planned',
				'lane'                => 'next',
				'visibility'          => $task['visibility'],
				'scope_type'          => $task['scope_type'],
				'due_date'            => $next_due,
				'recurrence'          => $task['recurrence'],
				'recurrence_day'      => (int) $task['recurrence_day'],
				'parent_recurring_id' => $parent_id,
				'assignee_user_id'    => (int) $task['assignee_user_id'],
				'created_by'          => get_current_user_id(),
			),
			$source
		);

		Logger::record( 'task.recur', 'task', $new_id, null, self::get( $new_id ), $source ? $source : 'cron' );
		return $new_id;
	}

	/**
	 * Open tasks across a set of clients.
	 *
	 * @param int[]|null $client_ids Client ids or null for all.
	 * @return array
	 */
	public static function open_tasks( $client_ids = null ) {
		$projects = Projects::all();
		$allowed  = array();
		foreach ( $projects as $project ) {
			if ( null === $client_ids || in_array( (int) $project['client_id'], array_map( 'intval', $client_ids ), true ) ) {
				$allowed[] = (int) $project['id'];
			}
		}
		if ( empty( $allowed ) ) {
			return array();
		}
		global $wpdb;
		$holders = implode( ', ', array_fill( 0, count( $allowed ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The interpolated part is a list of placeholders, one per value.
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE project_id IN ({$holders}) AND status <> %s ORDER BY due_date ASC, sort ASC, id ASC", array_merge( array( DB::table( 'tasks' ) ), $allowed, array( 'done' ) ) ), ARRAY_A );
	}

	/**
	 * Tasks due on a date.
	 *
	 * @param string     $date       Date.
	 * @param int[]|null $client_ids Client scope.
	 * @return array
	 */
	public static function due_on( $date, $client_ids = null ) {
		$rows = self::open_tasks( $client_ids );
		$out  = array();
		foreach ( $rows as $row ) {
			if ( $row['due_date'] === $date ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Overdue open tasks.
	 *
	 * @param int[]|null $client_ids Client scope.
	 * @return array
	 */
	public static function overdue( $client_ids = null ) {
		$today = Helpers::today();
		$rows  = self::open_tasks( $client_ids );
		$out   = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['due_date'] ) && $row['due_date'] < $today ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Tasks waiting on the client.
	 *
	 * @param int[]|null $client_ids Client scope.
	 * @return array
	 */
	public static function waiting( $client_ids = null ) {
		$rows = self::open_tasks( $client_ids );
		$out  = array();
		foreach ( $rows as $row ) {
			if ( 'waiting_client' === $row['status'] ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Client id for a task.
	 *
	 * @param int $task_id Task id.
	 * @return int
	 */
	public static function client_id( $task_id ) {
		$task = self::get( $task_id );
		if ( ! $task ) {
			return 0;
		}
		$project = Projects::get( (int) $task['project_id'] );
		return $project ? (int) $project['client_id'] : 0;
	}

	/**
	 * Search tasks for a client.
	 *
	 * @param int    $client_id Client id.
	 * @param string $term      Search term.
	 * @return array
	 */
	public static function search( $client_id, $term ) {
		$projects = Projects::for_client( $client_id );
		$ids      = array();
		foreach ( $projects as $project ) {
			$ids[] = (int) $project['id'];
		}
		if ( empty( $ids ) ) {
			return array();
		}
		global $wpdb;
		$holders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$like    = '%' . $wpdb->esc_like( $term ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The interpolated part is a list of placeholders, one per value.
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE project_id IN ({$holders}) AND title LIKE %s ORDER BY id DESC LIMIT 25", array_merge( array( DB::table( 'tasks' ) ), $ids, array( $like ) ) ), ARRAY_A );
	}
}
