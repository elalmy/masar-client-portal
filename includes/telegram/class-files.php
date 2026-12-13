<?php
/**
 * Telegram media handling.
 *
 * @package Masar
 */

namespace Masar\Telegram;

use Masar\Models\Attachments;
use Masar\Models\Clients;
use Masar\Models\Tasks;
use Masar\Models\Tg_Users;

defined( 'ABSPATH' ) || exit;

/**
 * Saves photos, documents and voice notes to the media library and attaches
 * them to a task as a deliverable.
 */
final class Files {

	const MAX_BYTES = 20971520;

	/**
	 * Pick the file from a message.
	 *
	 * @param array $message Message.
	 * @return array|null
	 */
	private static function pick( array $message ) {
		if ( ! empty( $message['photo'] ) && is_array( $message['photo'] ) ) {
			$last = end( $message['photo'] );
			return array(
				'file_id' => isset( $last['file_id'] ) ? $last['file_id'] : '',
				'name'    => 'telegram-photo-' . gmdate( 'Ymd-His' ) . '.jpg',
				'mime'    => 'image/jpeg',
				'size'    => isset( $last['file_size'] ) ? (int) $last['file_size'] : 0,
			);
		}
		if ( ! empty( $message['document'] ) ) {
			$doc = $message['document'];
			return array(
				'file_id' => isset( $doc['file_id'] ) ? $doc['file_id'] : '',
				'name'    => isset( $doc['file_name'] ) ? sanitize_file_name( $doc['file_name'] ) : 'telegram-file',
				'mime'    => isset( $doc['mime_type'] ) ? (string) $doc['mime_type'] : 'application/octet-stream',
				'size'    => isset( $doc['file_size'] ) ? (int) $doc['file_size'] : 0,
			);
		}
		if ( ! empty( $message['voice'] ) ) {
			$voice = $message['voice'];
			return array(
				'file_id' => isset( $voice['file_id'] ) ? $voice['file_id'] : '',
				'name'    => 'telegram-voice-' . gmdate( 'Ymd-His' ) . '.ogg',
				'mime'    => isset( $voice['mime_type'] ) ? (string) $voice['mime_type'] : 'audio/ogg',
				'size'    => isset( $voice['file_size'] ) ? (int) $voice['file_size'] : 0,
			);
		}
		return null;
	}

	/**
	 * Handle a media message.
	 *
	 * @param array $ctx     Context.
	 * @param array $message Message.
	 * @return bool Whether the message was media.
	 */
	public static function handle( array $ctx, array $message ) {
		$file = self::pick( $message );
		if ( ! $file || '' === $file['file_id'] ) {
			return false;
		}

		if ( $file['size'] > self::MAX_BYTES ) {
			Api::send_message( $ctx['chat_id'], Bot::escape( __( 'That file is larger than the 20 MB bot limit.', 'masar-client-portal' ) ) );
			return true;
		}

		$attachment_id = self::save( $file, isset( $message['caption'] ) ? (string) $message['caption'] : '' );
		if ( is_wp_error( $attachment_id ) ) {
			Api::send_message( $ctx['chat_id'], Bot::escape( $attachment_id->get_error_message() ) );
			return true;
		}

		$task = null;
		if ( $ctx['client_id'] ) {
			$task = Tasks::current_task( (int) $ctx['project_id'] );
		}

		if ( $task ) {
			self::attach( (int) $task['id'], (int) $attachment_id, $file );
			Api::send_message(
				$ctx['chat_id'],
				Bot::escape(
					sprintf(
						/* translators: %s: task title. */
						__( 'Saved and attached to "%s".', 'masar-client-portal' ),
						$task['title']
					)
				)
			);
			return true;
		}

		Tg_Users::set_state(
			$ctx['chat_id'],
			array(
				'step' => 'attach_file',
				'data' => array(
					'attachment_id' => (int) $attachment_id,
					'name'          => $file['name'],
					'mime'          => $file['mime'],
				),
			)
		);

		$keyboard = array();
		if ( $ctx['client_id'] ) {
			$project = Clients::primary_project( (int) $ctx['client_id'] );
			if ( $project ) {
				foreach ( array_slice( Tasks::for_project( (int) $project['id'] ), 0, 8 ) as $open ) {
					if ( 'done' === $open['status'] ) {
						continue;
					}
					$keyboard[] = array(
						array(
							'text'          => mb_substr( $open['title'], 0, 45 ),
							'callback_data' => 'm:a:' . (int) $open['id'],
						),
					);
				}
			}
		}

		Api::send_message( $ctx['chat_id'], Bot::escape( __( 'Saved to the media library. Which task should it go to?', 'masar-client-portal' ) ), $keyboard );
		return true;
	}

	/**
	 * Attach a stored media item to a task.
	 *
	 * @param int   $task_id       Task id.
	 * @param int   $attachment_id Attachment id.
	 * @param array $file          File details.
	 * @return void
	 */
	public static function attach( $task_id, $attachment_id, array $file = array() ) {
		Attachments::add(
			array(
				'task_id'       => (int) $task_id,
				'attachment_id' => (int) $attachment_id,
				'original_name' => isset( $file['name'] ) ? $file['name'] : get_the_title( (int) $attachment_id ),
				'mime'          => isset( $file['mime'] ) ? $file['mime'] : get_post_mime_type( (int) $attachment_id ),
			)
		);
	}

	/**
	 * Download a Telegram file into the media library.
	 *
	 * @param array  $file    File details.
	 * @param string $caption Caption.
	 * @return int|\WP_Error
	 */
	private static function save( array $file, $caption = '' ) {
		$info = Api::get_file( $file['file_id'] );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		if ( empty( $info['file_path'] ) ) {
			return new \WP_Error( 'masar_tg_file', __( 'Telegram did not return the file.', 'masar-client-portal' ) );
		}

		$tmp = Api::download( $info['file_path'] );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$name = sanitize_file_name( $file['name'] );
		$sideload = array(
			'name'     => $name,
			'tmp_name' => $tmp,
		);

		// media_handle_sideload() lives in media.php and calls into the other two.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_handle_sideload( $sideload, 0, $caption );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return $attachment_id;
		}

		return (int) $attachment_id;
	}
}
