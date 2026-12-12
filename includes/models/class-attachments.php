<?php
/**
 * Attachments model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Media attached to updates and tasks.
 */
final class Attachments extends Model {

	protected static $table      = 'attachments';
	protected static $log_type   = '';
	protected static $timestamps = false;

	protected static $casts = array(
		'update_id'               => 'int',
		'access_link_id'          => 'int',
		'task_id'                 => 'int',
		'attachment_id'           => 'int',
		'original_name'           => 'text',
		'mime'                    => 'text',
		'telegram_file_unique_id' => 'text',
		'created_at'              => 'datetime',
	);

	/**
	 * Attachments of an update.
	 *
	 * @param int $update_id Update id.
	 * @return array
	 */
	public static function for_update( $update_id ) {
		return self::all( array( 'update_id' => (int) $update_id ), 'id ASC' );
	}

	/**
	 * Attachments of a task.
	 *
	 * @param int $task_id Task id.
	 * @return array
	 */
	public static function for_task( $task_id ) {
		return self::all( array( 'task_id' => (int) $task_id ), 'id ASC' );
	}

	/**
	 * Uploads one link has made inside a window.
	 *
	 * @param int $link_id Link id.
	 * @param int $seconds Window in seconds.
	 * @return int
	 */
	public static function count_since( $link_id, $seconds ) {
		global $wpdb;

		$table = \Masar\DB::table( self::table_name() );
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) $seconds );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name built here, values prepared.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE access_link_id = %d AND created_at >= %s", (int) $link_id, $since ) );
	}

	/**
	 * Add an attachment row.
	 *
	 * @param array $data Values.
	 * @return int
	 */
	public static function add( array $data ) {
		$data['created_at'] = Helpers::now();
		return self::insert( $data );
	}

	/**
	 * Public download URL for a row.
	 *
	 * @param array $row Attachment row.
	 * @return string
	 */
	public static function url( array $row ) {
		$attachment_id = (int) $row['attachment_id'];
		if ( ! $attachment_id ) {
			return '';
		}
		$url = wp_get_attachment_url( $attachment_id );
		return $url ? $url : '';
	}

	/**
	 * Display name of a row.
	 *
	 * @param array $row Attachment row.
	 * @return string
	 */
	public static function name( array $row ) {
		if ( ! empty( $row['original_name'] ) ) {
			return $row['original_name'];
		}
		$title = get_the_title( (int) $row['attachment_id'] );
		return $title ? $title : __( 'Attachment', 'masar-client-portal' );
	}
}
