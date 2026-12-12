<?php
/**
 * Events model.
 *
 * @package Masar
 */

namespace Masar\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Chart annotations.
 */
final class Events extends Model {

	protected static $table    = 'events';
	protected static $log_type = 'event';

	protected static $casts = array(
		'client_id'  => 'int',
		'project_id' => 'int',
		'event_date' => 'date',
		'label'      => 'text',
		'description' => 'textarea',
		'visibility' => 'key',
	);

	/**
	 * Events of a client ordered by date.
	 *
	 * @param int  $client_id   Client id.
	 * @param bool $public_only Only public events.
	 * @return array
	 */
	public static function for_client( $client_id, $public_only = false ) {
		$where = array( 'client_id' => (int) $client_id );
		if ( $public_only ) {
			$where['visibility'] = 'public';
		}
		return self::all( $where, 'event_date ASC, id ASC' );
	}

	/**
	 * Create an event with defaults.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['visibility'] = ! empty( $data['visibility'] ) ? $data['visibility'] : 'public';
		return parent::create( $data, $source );
	}
}
