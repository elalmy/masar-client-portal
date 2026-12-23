<?php
/**
 * NPS model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Client satisfaction scores.
 */
final class Nps extends Model {

	protected static $table    = 'nps';
	protected static $log_type = '';

	protected static $casts = array(
		'client_id'            => 'int',
		'access_link_id'       => 'int',
		'period'               => 'period',
		'score'                => 'int',
		'comment'              => 'textarea',
		'allow_as_testimonial' => 'bool',
	);

	/**
	 * Scores for a client, newest first.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	public static function for_client( $client_id ) {
		return self::all( array( 'client_id' => (int) $client_id ), 'period DESC, id DESC' );
	}

	/**
	 * The score a link left for a month.
	 *
	 * @param int    $link_id Link id.
	 * @param string $period  YYYY-MM.
	 * @return array|null
	 */
	public static function for_link_period( $link_id, $period ) {
		return DB::get_row(
			'nps',
			array(
				'access_link_id' => (int) $link_id,
				'period'         => Helpers::sanitize_period( $period ),
			)
		);
	}

	/**
	 * Store a score.
	 *
	 * @param int    $client_id Client id.
	 * @param int    $link_id   Link id.
	 * @param string $period    YYYY-MM.
	 * @param int    $score     Score 0-10.
	 * @param string $comment   Comment.
	 * @param bool   $testimonial Allow as testimonial.
	 * @return int|\WP_Error
	 */
	public static function submit( $client_id, $link_id, $period, $score, $comment, $testimonial ) {
		$period = Helpers::sanitize_period( $period );
		$score  = (int) $score;
		if ( ! $period ) {
			return new \WP_Error( 'masar_nps_period', __( 'Invalid month.', 'masar-client-portal' ) );
		}
		if ( $score < 0 || $score > 10 ) {
			return new \WP_Error( 'masar_nps_score', __( 'The score must be between 0 and 10.', 'masar-client-portal' ) );
		}

		$data = array(
			'client_id'            => (int) $client_id,
			'access_link_id'       => (int) $link_id,
			'period'               => $period,
			'score'                => $score,
			'comment'              => is_scalar( $comment ) ? (string) $comment : '',
			'allow_as_testimonial' => $testimonial ? 1 : 0,
		);

		$existing = self::for_link_period( $link_id, $period );
		if ( $existing ) {
			self::update( (int) $existing['id'], $data );
			return (int) $existing['id'];
		}

		$id = self::insert( $data );
		do_action( 'masar_nps_submitted', $client_id, $score, $comment, $id );
		return $id;
	}

	/**
	 * Average score for a client.
	 *
	 * @param int $client_id Client id.
	 * @return float|null
	 */
	public static function average( $client_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
		$avg = $wpdb->get_var( $wpdb->prepare( 'SELECT AVG(score) FROM %i WHERE client_id = %d', DB::table( 'nps' ), (int) $client_id ) );
		return null === $avg ? null : (float) $avg;
	}

	/**
	 * Latest testimonial that allows being used.
	 *
	 * @param int $client_id Client id.
	 * @return array|null
	 */
	public static function testimonial( $client_id ) {
		$rows = self::all(
			array(
				'client_id'            => (int) $client_id,
				'allow_as_testimonial' => 1,
			),
			'period DESC, id DESC',
			1
		);
		return $rows ? $rows[0] : null;
	}
}
