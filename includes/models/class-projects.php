<?php
/**
 * Projects model.
 *
 * @package Masar
 */

namespace Masar\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Client projects.
 */
final class Projects extends Model {

	protected static $table    = 'projects';
	protected static $log_type = 'project';

	protected static $casts = array(
		'client_id'  => 'int',
		'title'      => 'text',
		'type'       => 'key',
		'start_date' => 'date',
		'end_date'   => 'date',
		'status'     => 'key',
		'sort'       => 'int',
	);

	/**
	 * Projects of a client.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	public static function for_client( $client_id ) {
		return self::all( array( 'client_id' => (int) $client_id ), 'sort ASC, id ASC' );
	}

	/**
	 * Create a project with defaults.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['type']   = ! empty( $data['type'] ) ? $data['type'] : 'other';
		$data['status'] = ! empty( $data['status'] ) ? $data['status'] : 'active';
		if ( ! isset( $data['sort'] ) ) {
			$data['sort'] = self::next_sort( (int) ( $data['client_id'] ?? 0 ) );
		}
		return parent::create( $data, $source );
	}

	/**
	 * Next sort value for a client.
	 *
	 * @param int $client_id Client id.
	 * @return int
	 */
	public static function next_sort( $client_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort) FROM %i WHERE client_id = %d', \Masar\DB::table( 'projects' ), (int) $client_id ) );
		return (int) $max + 1;
	}

	/**
	 * Delete a project and everything under it.
	 *
	 * @param int $project_id Project id.
	 * @return void
	 */
	public static function delete_tree( $project_id ) {
		$project_id = (int) $project_id;
		foreach ( Phases::for_project( $project_id ) as $phase ) {
			Phases::delete( (int) $phase['id'] );
		}
		foreach ( Tasks::for_project( $project_id ) as $task ) {
			Tasks::delete( (int) $task['id'] );
		}
		self::delete( $project_id );
	}
}
