<?php
/**
 * Updates model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;

defined( 'ABSPATH' ) || exit;

/**
 * Public updates, internal notes, decisions, experiments and deliverables.
 */
final class Updates extends Model {

	protected static $table    = 'updates';
	protected static $log_type = 'update';

	protected static $casts = array(
		'client_id'  => 'int',
		'project_id' => 'int',
		'task_id'    => 'int',
		'type'       => 'key',
		'visibility' => 'key',
		'title'      => 'text',
		'body'       => 'textarea',
		'meta'       => 'json',
		'created_by' => 'int',
		'source'     => 'key',
	);

	/**
	 * Updates of a client, newest first.
	 *
	 * @param int  $client_id   Client id.
	 * @param bool $public_only Only public rows.
	 * @param int  $limit       Limit, 0 for all.
	 * @return array
	 */
	public static function for_client( $client_id, $public_only = false, $limit = 0 ) {
		$where = array( 'client_id' => (int) $client_id );
		if ( $public_only ) {
			$where['visibility'] = 'public';
		}
		return self::all( $where, 'created_at DESC, id DESC', $limit );
	}

	/**
	 * Updates attached to one task.
	 *
	 * @param int $task_id Task id.
	 * @return array
	 */
	public static function for_task( $task_id ) {
		return self::all( array( 'task_id' => (int) $task_id ), 'id DESC' );
	}

	/**
	 * Create an update with defaults.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['type']       = ! empty( $data['type'] ) ? $data['type'] : 'update';
		$data['visibility'] = ! empty( $data['visibility'] ) ? $data['visibility'] : ( 'internal_note' === $data['type'] ? 'internal' : 'public' );
		// An internal note can never be shown to the client, whatever the form sent.
		if ( 'internal_note' === $data['type'] ) {
			$data['visibility'] = 'internal';
		}
		$data['source']     = $source ? $source : 'web';
		$data['created_by'] = ! empty( $data['created_by'] ) ? $data['created_by'] : get_current_user_id();
		return parent::create( $data, $source );
	}

	/**
	 * Save an update, keeping internal notes internal.
	 *
	 * @param int    $id     Row id.
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return bool
	 */
	public static function save( $id, array $data, $source = '' ) {
		$type = isset( $data['type'] ) ? $data['type'] : '';
		if ( '' === $type ) {
			$existing = self::get( (int) $id );
			$type     = $existing ? $existing['type'] : '';
		}
		if ( 'internal_note' === $type ) {
			$data['visibility'] = 'internal';
		}
		return parent::save( $id, $data, $source );
	}

	/**
	 * Search updates for a client.
	 *
	 * @param int    $client_id Client id.
	 * @param string $term      Term.
	 * @return array
	 */
	public static function search( $client_id, $term ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $term ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE client_id = %d AND (title LIKE %s OR body LIKE %s) ORDER BY id DESC LIMIT 25', DB::table( 'updates' ), (int) $client_id, $like, $like ), ARRAY_A );
	}
}
