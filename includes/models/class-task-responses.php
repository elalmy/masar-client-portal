<?php
/**
 * Client responses on waiting tasks.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Responses a client sends from the portal about an item waiting on them.
 *
 * This is the only write the portal accepts, so every row records the access
 * link it came through and the client it belongs to.
 */
final class Task_Responses extends Model {

	protected static $table    = 'task_responses';
	protected static $log_type = 'task_response';

	protected static $casts = array(
		'client_id'      => 'int',
		'task_id'        => 'int',
		'access_link_id' => 'int',
		'kind'           => 'key',
		'comment'        => 'text',
		'created_at'     => 'datetime',
	);

	/**
	 * Responses for one task, newest first.
	 *
	 * @param int $task_id Task id.
	 * @param int $limit   Limit.
	 * @return array
	 */
	public static function for_task( $task_id, $limit = 20 ) {
		return self::all( array( 'task_id' => (int) $task_id ), 'id DESC', $limit );
	}

	/**
	 * Responses for a client, newest first.
	 *
	 * @param int $client_id Client id.
	 * @param int $limit     Limit.
	 * @return array
	 */
	public static function for_client( $client_id, $limit = 20 ) {
		return self::all( array( 'client_id' => (int) $client_id ), 'id DESC', $limit );
	}

	/**
	 * How many responses a link sent in the last while.
	 *
	 * @param int $link_id  Link id.
	 * @param int $seconds  Window in seconds.
	 * @return int
	 */
	public static function count_since( $link_id, $seconds = 3600 ) {
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 60, (int) $seconds ) );

		return self::count_window( (int) $link_id, $since );
	}

	/**
	 * Count responses for a link since a moment.
	 *
	 * @param int    $link_id Link id.
	 * @param string $since   Datetime in UTC.
	 * @return int
	 */
	private static function count_window( $link_id, $since ) {
		global $wpdb;

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- rate limit must read the live table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE access_link_id = %d AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built here.
				$link_id,
				$since
			)
		);
	}

	/**
	 * Store one response.
	 *
	 * @param array  $client Client row.
	 * @param array  $task   Task row.
	 * @param array  $link   Link row.
	 * @param string $kind   done or question.
	 * @param string $note   Client note, already sanitized.
	 * @return int
	 */
	public static function record( array $client, array $task, array $link, $kind, $note ) {
		return self::create(
			array(
				'client_id'      => (int) $client['id'],
				'task_id'        => (int) $task['id'],
				'access_link_id' => (int) $link['id'],
				'kind'           => 'question' === $kind ? 'question' : 'done',
				'comment'        => (string) $note,
				'created_at'     => Helpers::now(),
			),
			'portal'
		);
	}

	/**
	 * Human label for a response kind.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	public static function label( $kind ) {
		return 'question' === $kind
			? __( 'Client asked for clarification', 'masar-client-portal' )
			: __( 'Client marked it done', 'masar-client-portal' );
	}
}
