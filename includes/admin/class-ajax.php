<?php
/**
 * Admin AJAX endpoints.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Tasks;

defined( 'ABSPATH' ) || exit;

/**
 * Board interactions.
 */
final class Ajax {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_masar_reorder', array( __CLASS__, 'reorder' ) );
		add_action( 'wp_ajax_masar_task_status', array( __CLASS__, 'task_status' ) );
		add_action( 'wp_ajax_masar_task_current', array( __CLASS__, 'task_current' ) );
	}

	/**
	 * Shared guard.
	 *
	 * @return void
	 */
	private static function guard() {
		check_ajax_referer( 'masar_ajax', 'nonce' );
		if ( ! Helpers::can_work() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'masar-client-portal' ) ), 403 );
		}
	}

	/**
	 * Task id from the request, after an access check.
	 *
	 * @return int
	 */
	private static function task_id() {
		$task_id = isset( $_POST['task_id'] ) ? absint( wp_unslash( $_POST['task_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() verified the nonce, cast to int.
		if ( ! $task_id || ! Helpers::can_access_client( Tasks::client_id( $task_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Task not found.', 'masar-client-portal' ) ), 404 );
		}
		return $task_id;
	}

	/**
	 * Reorder a lane after a drag and drop.
	 *
	 * @return void
	 */
	public static function reorder() {
		self::guard();

		$lane = isset( $_POST['lane'] ) ? sanitize_key( wp_unslash( $_POST['lane'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() verified the nonce.
		if ( ! array_key_exists( $lane, Helpers::lanes() ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown lane.', 'masar-client-portal' ) ), 400 );
		}

		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() verified the nonce.
		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to move.', 'masar-client-portal' ) ), 400 );
		}

		$position = 1;
		foreach ( $ids as $task_id ) {
			if ( ! $task_id || ! Helpers::can_access_client( Tasks::client_id( $task_id ) ) ) {
				continue;
			}
			Tasks::move( $task_id, $lane, $position );
			++$position;
		}

		wp_send_json_success( array( 'lane' => $lane, 'count' => $position - 1 ) );
	}

	/**
	 * Change a task status from the board.
	 *
	 * @return void
	 */
	public static function task_status() {
		self::guard();
		$task_id = self::task_id();
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() verified the nonce.
		$task    = Tasks::set_status( $task_id, $status );

		if ( ! $task ) {
			wp_send_json_error( array( 'message' => __( 'Unknown status.', 'masar-client-portal' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'status' => $task['status'],
				'label'  => Helpers::label( Helpers::task_statuses(), $task['status'] ),
			)
		);
	}

	/**
	 * Toggle the "working on now" flag.
	 *
	 * @return void
	 */
	public static function task_current() {
		self::guard();
		$task_id = self::task_id();
		$task    = Tasks::get( $task_id );
		if ( ! $task ) {
			wp_send_json_error( array( 'message' => __( 'Task not found.', 'masar-client-portal' ) ), 404 );
		}
		if ( ! empty( $task['is_current'] ) ) {
			Tasks::update( $task_id, array( 'is_current' => 0 ) );
			wp_send_json_success( array( 'current' => 0 ) );
		}
		Tasks::set_current( $task_id );
		wp_send_json_success( array( 'current' => 1 ) );
	}
}
