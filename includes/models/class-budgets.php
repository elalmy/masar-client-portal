<?php
/**
 * Budgets model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Monthly planned vs spent per project.
 */
final class Budgets extends Model {

	protected static $table    = 'budgets';
	protected static $log_type = 'budget';

	protected static $casts = array(
		'project_id'        => 'int',
		'period'            => 'period',
		'planned'           => 'float',
		'spent'             => 'float',
		'remaining_balance' => 'float',
		'currency'          => 'text',
		'updated_by'        => 'int',
	);

	/**
	 * Row for a project and month, creating it when missing.
	 *
	 * @param int    $project_id Project id.
	 * @param string $period     YYYY-MM.
	 * @return array|null
	 */
	public static function for_period( $project_id, $period ) {
		$period = Helpers::sanitize_period( $period );
		if ( ! $period ) {
			return null;
		}
		return DB::get_row(
			'budgets',
			array(
				'project_id' => (int) $project_id,
				'period'     => $period,
			)
		);
	}

	/**
	 * Save planned/spent for a project month.
	 *
	 * @param int    $project_id Project id.
	 * @param string $period     YYYY-MM.
	 * @param float  $planned    Planned amount.
	 * @param float  $spent      Spent amount.
	 * @param string $currency   Currency code.
	 * @param string $source     Source.
	 * @return int
	 */
	public static function save_month( $project_id, $period, $planned, $spent, $currency = '', $source = '' ) {
		$period = Helpers::sanitize_period( $period );
		if ( ! $period ) {
			return 0;
		}
		$planned = (float) $planned;
		$spent   = (float) $spent;

		$data = array(
			'project_id'        => (int) $project_id,
			'period'            => $period,
			'planned'           => $planned,
			'spent'             => $spent,
			'remaining_balance' => $planned - $spent,
			'currency'          => $currency ? substr( $currency, 0, 3 ) : 'EGP',
			'updated_by'        => get_current_user_id(),
		);

		$existing = self::for_period( $project_id, $period );
		if ( $existing ) {
			self::save( (int) $existing['id'], $data, $source );
			return (int) $existing['id'];
		}
		return self::create( $data, $source );
	}

	/**
	 * Budget rows for every project of a client in one month.
	 *
	 * @param int    $client_id Client id.
	 * @param string $period    YYYY-MM.
	 * @return array
	 */
	public static function for_client( $client_id, $period ) {
		$period   = Helpers::sanitize_period( $period );
		$projects = Projects::for_client( $client_id );
		$rows     = array();
		foreach ( $projects as $project ) {
			$row = self::for_period( (int) $project['id'], $period );
			if ( $row ) {
				$row['project_title'] = $project['title'];
				$rows[]               = $row;
			}
		}
		return $rows;
	}

	/**
	 * Totals for a client month.
	 *
	 * @param int    $client_id Client id.
	 * @param string $period    YYYY-MM.
	 * @return array
	 */
	public static function totals( $client_id, $period ) {
		$rows = self::for_client( $client_id, $period );
		$out  = array(
			'planned'   => 0.0,
			'spent'     => 0.0,
			'remaining' => 0.0,
			'currency'  => '',
			'rows'      => $rows,
		);
		foreach ( $rows as $row ) {
			$out['planned']   += (float) $row['planned'];
			$out['spent']     += (float) $row['spent'];
			$out['remaining'] += (float) $row['remaining_balance'];
			if ( ! $out['currency'] ) {
				$out['currency'] = $row['currency'];
			}
		}
		return $out;
	}
}
