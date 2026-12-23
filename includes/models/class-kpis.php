<?php
/**
 * KPIs model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * KPI definitions.
 */
final class Kpis extends Model {

	protected static $table    = 'kpis';
	protected static $log_type = 'kpi';

	protected static $casts = array(
		'client_id'         => 'int',
		'project_id'        => 'int',
		'name'              => 'text',
		'unit'              => 'key',
		'direction'         => 'key',
		'baseline_value'    => 'float_null',
		'baseline_date'     => 'date',
		'target_value'      => 'float_null',
		'target_date'       => 'date',
		'decimals'          => 'int',
		'data_source_label' => 'text',
		'visible_to_client' => 'bool',
		'sort'              => 'int',
	);

	/**
	 * KPIs of a client.
	 *
	 * @param int  $client_id   Client id.
	 * @param bool $public_only Only client-visible KPIs.
	 * @return array
	 */
	public static function for_client( $client_id, $public_only = false ) {
		$where = array( 'client_id' => (int) $client_id );
		if ( $public_only ) {
			$where['visible_to_client'] = 1;
		}
		return self::all( $where, 'sort ASC, id ASC' );
	}

	/**
	 * Create a KPI with defaults.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['unit']              = ! empty( $data['unit'] ) ? $data['unit'] : 'number';
		$data['direction']         = ! empty( $data['direction'] ) ? $data['direction'] : 'higher_better';
		$data['data_source_label'] = ! empty( $data['data_source_label'] ) ? $data['data_source_label'] : 'manual';
		if ( ! isset( $data['sort'] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
			$data['sort'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort) FROM %i WHERE client_id = %d', DB::table( 'kpis' ), (int) ( $data['client_id'] ?? 0 ) ) ) + 1;
		}
		return parent::create( $data, $source );
	}

	/**
	 * Latest reading row for a KPI.
	 *
	 * @param int $kpi_id KPI id.
	 * @return array|null
	 */
	public static function latest_reading( $kpi_id ) {
		return DB::get_row( 'kpi_readings', array( 'kpi_id' => (int) $kpi_id ), 'recorded_on DESC, id DESC' );
	}

	/**
	 * Full summary of a KPI for display.
	 *
	 * @param array $kpi KPI row.
	 * @return array
	 */
	public static function summary( array $kpi ) {
		$readings = Kpi_Readings::for_kpi( (int) $kpi['id'] );
		$latest = $readings ? end( $readings ) : null;
		$months = array();
		foreach ( $readings as $reading ) {
			$months[ substr( $reading['recorded_on'], 0, 7 ) ] = (float) $reading['value'];
		}
		$month = Helpers::current_period();
		$previous = gmdate( 'Y-m', strtotime( $month . '-01 -1 month' ) );
		$current = $latest ? (float) $latest['value'] : null;
		$change  = Helpers::change_pct( $kpi['baseline_value'], $current );

		return array(
			'kpi'          => $kpi,
			'latest'       => $latest,
			'latest_value' => $current,
			'change'       => $change,
			'trend'        => Helpers::trend( $change, $kpi['direction'] ),
			'readings' => $readings,
			'monthly' => isset( $months[ $previous ], $months[ $month ] ) ? Helpers::change_pct( $months[ $previous ], $months[ $month ] ) : null,
		);
	}

	/**
	 * Value formatted for display.
	 *
	 * @param array      $kpi   KPI row.
	 * @param float|null $value Value.
	 * @return string
	 */
	public static function format_value( array $kpi, $value ) {
		if ( null === $value ) {
			return '—';
		}
		$decimals = (int) $kpi['decimals'];
		if ( 'percent' === $kpi['unit'] ) {
			return Helpers::number( $value, $decimals ) . '%';
		}
		if ( 'currency' === $kpi['unit'] ) {
			return Helpers::money( $value, '' );
		}
		return Helpers::number( $value, $decimals );
	}

	/**
	 * Delete a KPI and its readings.
	 *
	 * @param int $kpi_id KPI id.
	 * @return void
	 */
	public static function delete_tree( $kpi_id ) {
		DB::delete( 'kpi_readings', array( 'kpi_id' => (int) $kpi_id ) );
		self::delete( (int) $kpi_id );
	}
}
