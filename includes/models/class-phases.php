<?php
/**
 * Phases model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;

defined( 'ABSPATH' ) || exit;

/**
 * Phases (sprints) inside a project.
 */
final class Phases extends Model {

	protected static $table    = 'phases';
	protected static $log_type = 'phase';

	protected static $casts = array(
		'project_id' => 'int',
		'title'      => 'text',
		'start_date' => 'date',
		'end_date'   => 'date',
		'status'     => 'key',
		'sort'       => 'int',
	);

	/**
	 * Phases of a project.
	 *
	 * @param int $project_id Project id.
	 * @return array
	 */
	public static function for_project( $project_id ) {
		return self::all( array( 'project_id' => (int) $project_id ), 'sort ASC, id ASC' );
	}

	/**
	 * Create a phase with defaults.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['status'] = ! empty( $data['status'] ) ? $data['status'] : 'planned';
		if ( ! isset( $data['sort'] ) ) {
			$table        = DB::table( 'phases' );
			$data['sort'] = (int) DB::get_var( "SELECT MAX(sort) FROM {$table} WHERE project_id = %d", array( (int) ( $data['project_id'] ?? 0 ) ) ) + 1;
		}
		return parent::create( $data, $source );
	}

	/**
	 * Progress of a phase.
	 *
	 * @param int  $phase_id    Phase id.
	 * @param bool $public_only Count public tasks only.
	 * @return array
	 */
	public static function progress( $phase_id, $public_only = false ) {
		$tasks = Tasks::for_phase( (int) $phase_id, $public_only );
		$total = count( $tasks );
		$done  = 0;
		foreach ( $tasks as $task ) {
			if ( 'done' === $task['status'] ) {
				++$done;
			}
		}
		return array(
			'total'   => $total,
			'done'    => $done,
			'percent' => $total ? (int) round( ( $done / $total ) * 100 ) : 0,
		);
	}
}
