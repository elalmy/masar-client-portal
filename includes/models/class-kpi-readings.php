<?php
/**
 * KPI readings model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;
use Masar\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Dated KPI values, one per KPI per day.
 */
final class Kpi_Readings extends Model {

	protected static $table    = 'kpi_readings';
	protected static $log_type = 'reading';

	protected static $casts = array(
		'kpi_id'      => 'int',
		'value'       => 'float',
		'recorded_on' => 'date',
		'source'      => 'key',
		'note'        => 'text',
		'created_by'  => 'int',
	);

	/**
	 * Readings of a KPI, oldest first.
	 *
	 * @param int $kpi_id KPI id.
	 * @param int $limit  Limit, 0 for all.
	 * @return array
	 */
	public static function for_kpi( $kpi_id, $limit = 0 ) {
		$rows = self::all( array( 'kpi_id' => (int) $kpi_id ), 'recorded_on ASC, id ASC', $limit );
		return $rows;
	}

	/**
	 * Insert or update the reading for a date.
	 *
	 * @param int    $kpi_id KPI id.
	 * @param string $date   Date Y-m-d.
	 * @param float  $value  Value.
	 * @param string $source Source key.
	 * @param string $note   Note.
	 * @return int|\WP_Error
	 */
	public static function upsert( $kpi_id, $date, $value, $source = 'web', $note = '' ) {
		$kpi_id = (int) $kpi_id;
		$kpi    = Kpis::get( $kpi_id );
		if ( ! $kpi ) {
			return new \WP_Error( 'masar_kpi_missing', __( 'That KPI does not exist.', 'masar-client-portal' ) );
		}
		$date = Helpers::sanitize_date( $date );
		if ( ! $date ) {
			return new \WP_Error( 'masar_reading_date', __( 'Please provide a valid date.', 'masar-client-portal' ) );
		}
		if ( ! is_numeric( $value ) ) {
			return new \WP_Error( 'masar_reading_value', __( 'Please provide a numeric value.', 'masar-client-portal' ) );
		}
		$source = $source ? $source : 'web';
		$note   = is_scalar( $note ) ? (string) $note : '';

		$existing = DB::get_row(
			'kpi_readings',
			array(
				'kpi_id'      => $kpi_id,
				'recorded_on' => $date,
			)
		);

		$data = array(
			'kpi_id'      => $kpi_id,
			'value'       => (float) $value,
			'recorded_on' => $date,
			'source'      => $source,
			'note'        => $note,
			'created_by'  => get_current_user_id(),
		);

		if ( $existing ) {
			self::update( (int) $existing['id'], $data );
			Logger::record( 'reading.update', 'reading', (int) $existing['id'], $existing, self::get( (int) $existing['id'] ), $source );
			return (int) $existing['id'];
		}

		$id = self::create( $data, $source );
		return $id;
	}

	/**
	 * Last recorded date for a KPI.
	 *
	 * @param int $kpi_id KPI id.
	 * @return string
	 */
	public static function last_date( $kpi_id ) {
		$latest = Kpis::latest_reading( $kpi_id );
		return $latest ? $latest['recorded_on'] : '';
	}
}
