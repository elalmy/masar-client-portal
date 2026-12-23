<?php
/**
 * Snapshots model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;
use Masar\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable monthly reports.
 */
final class Snapshots extends Model {

	protected static $table    = 'snapshots';
	protected static $log_type = 'snapshot';

	protected static $casts = array(
		'client_id' => 'int',
		'period'    => 'period',
		'data'      => 'raw',
		'locked_at' => 'datetime',
		'locked_by' => 'int',
	);

	/**
	 * Snapshot row for a client month.
	 *
	 * @param int    $client_id Client id.
	 * @param string $period    YYYY-MM.
	 * @return array|null
	 */
	public static function for_period( $client_id, $period ) {
		$period = Helpers::sanitize_period( $period );
		if ( ! $period ) {
			return null;
		}
		return DB::get_row(
			'snapshots',
			array(
				'client_id' => (int) $client_id,
				'period'    => $period,
			)
		);
	}

	/**
	 * Locked months for a client, newest first.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	public static function for_client( $client_id ) {
		return self::all( array( 'client_id' => (int) $client_id ), 'period DESC' );
	}

	/**
	 * Build and lock the snapshot for a month.
	 *
	 * @param int    $client_id Client id.
	 * @param string $period    YYYY-MM.
	 * @param string $source    Source key.
	 * @return int|\WP_Error
	 */
	public static function build( $client_id, $period, $source = '' ) {
		$client_id = (int) $client_id;
		$period    = Helpers::sanitize_period( $period );
		if ( ! $client_id || ! $period ) {
			return new \WP_Error( 'masar_snapshot_args', __( 'A client and a month are required.', 'masar-client-portal' ) );
		}
		$existing = self::for_period( $client_id, $period );
		if ( $existing && ! empty( $existing['locked_at'] ) ) {
			return new \WP_Error( 'masar_snapshot_locked', __( 'That month is already locked.', 'masar-client-portal' ) );
		}

		$payload = \Masar\Portal\Data::snapshot_payload( $client_id, $period );
		$data    = array(
			'client_id' => $client_id,
			'period'    => $period,
			'data'      => wp_json_encode( $payload ),
			'locked_at' => Helpers::now(),
			'locked_by' => get_current_user_id(),
		);

		if ( $existing ) {
			self::save( (int) $existing['id'], $data, $source );
			$id = (int) $existing['id'];
		} else {
			$id = self::create( $data, $source );
		}

		Logger::record( 'snapshot.lock', 'snapshot', $id, null, self::get( $id ), $source );
		do_action( 'masar_snapshot_locked', $client_id, $period, $id, $source );
		return $id;
	}

	/**
	 * Decoded payload of a snapshot row.
	 *
	 * @param array $snapshot Snapshot row.
	 * @return array
	 */
	public static function payload( array $snapshot ) {
		return Helpers::json( isset( $snapshot['data'] ) ? $snapshot['data'] : '' );
	}

	/**
	 * Snapshots are immutable once locked: block updates to the data column.
	 *
	 * @param int   $id   Row id.
	 * @param array $data Values.
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		$existing = self::get( (int) $id );
		if ( $existing && ! empty( $existing['locked_at'] ) && isset( $data['data'] ) ) {
			unset( $data['data'] );
		}
		if ( empty( $data ) ) {
			return false;
		}
		return parent::update( $id, $data );
	}
}
