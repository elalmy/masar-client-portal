<?php
/**
 * Views model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Portal view log. Stores a salted hash of the IP, never the IP itself.
 */
final class Views extends Model {

	protected static $table    = 'views';
	protected static $log_type = '';

	protected static $casts = array(
		'access_link_id' => 'int',
		'viewed_at'      => 'datetime',
		'ip_hash'        => 'text',
		'user_agent'     => 'text',
	);

	/**
	 * Log a view.
	 *
	 * @param int $link_id Link id.
	 * @return int
	 */
	public static function log( $link_id ) {
		return self::insert(
			array(
				'access_link_id' => (int) $link_id,
				'viewed_at'      => Helpers::now(),
				'ip_hash'        => Helpers::ip_hash(),
				'user_agent'     => Helpers::user_agent(),
			)
		);
	}

	/**
	 * Views of a link, newest first.
	 *
	 * @param int $link_id Link id.
	 * @param int $limit   Limit.
	 * @return array
	 */
	public static function for_link( $link_id, $limit = 20 ) {
		return self::all( array( 'access_link_id' => (int) $link_id ), 'id DESC', $limit );
	}

	/**
	 * Recent views across every link of a client.
	 *
	 * @param int $client_id Client id.
	 * @param int $limit     Limit.
	 * @return array
	 */
	public static function for_client( $client_id, $limit = 10 ) {
		$links = Access_Links::for_client( $client_id );
		$ids   = array();
		foreach ( $links as $link ) {
			$ids[] = (int) $link['id'];
		}
		if ( empty( $ids ) ) {
			return array();
		}
		return self::all( array( 'access_link_id' => $ids ), 'id DESC', $limit );
	}

	/**
	 * Last portal view across every link of a client.
	 *
	 * @param int $client_id Client id.
	 * @return string Datetime, or an empty string when never opened.
	 */
	public static function last_for_client( $client_id ) {
		global $wpdb;

		$table = \Masar\DB::table( self::table_name() );
		$links = \Masar\DB::table( 'access_links' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names built here, value prepared.
		$last = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(v.viewed_at) FROM {$table} v INNER JOIN {$links} l ON l.id = v.access_link_id WHERE l.client_id = %d", (int) $client_id ) );

		return $last ? (string) $last : '';
	}

	/**
	 * Views per day for the last N days, oldest first.
	 *
	 * @param int $client_id Client id.
	 * @param int $days      Number of days.
	 * @return array Date => count.
	 */
	public static function daily_counts( $client_id, $days = 30 ) {
		$days   = max( 1, min( 120, (int) $days ) );
		$counts = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$counts[ gmdate( 'Y-m-d', strtotime( Helpers::today() . ' -' . $i . ' days' ) ) ] = 0;
		}

		global $wpdb;

		$table = \Masar\DB::table( self::table_name() );
		$links = \Masar\DB::table( 'access_links' );
		$keys  = array_keys( $counts );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names built here, values prepared.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT v.viewed_at FROM {$table} v INNER JOIN {$links} l ON l.id = v.access_link_id WHERE l.client_id = %d AND v.viewed_at >= %s", (int) $client_id, $keys[0] . ' 00:00:00' ) );

		foreach ( $rows as $row ) {
			$day = substr( (string) $row, 0, 10 );
			if ( isset( $counts[ $day ] ) ) {
				++$counts[ $day ];
			}
		}

		return $counts;
	}

	/**
	 * Most recent views across all clients.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function recent( $limit = 10 ) {
		return self::all( array(), 'id DESC', $limit );
	}
}
