<?php
/**
 * Telegram Bot API client.
 *
 * @package Masar
 */

namespace Masar\Telegram;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper over the Bot API.
 */
final class Api {

	/**
	 * Call a Bot API method.
	 *
	 * @param string $method Method name.
	 * @param array  $params Parameters.
	 * @param string $token  Optional token override.
	 * @return mixed|WP_Error
	 */
	public static function request( $method, array $params = array(), $token = '' ) {
		$token = $token ? $token : Setup::token();
		if ( '' === $token ) {
			return new WP_Error( 'masar_tg_no_token', __( 'No bot token is saved.', 'masar-client-portal' ) );
		}

		$url      = 'https://api.telegram.org/bot' . $token . '/' . $method;
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $params ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new WP_Error( 'masar_tg_bad_response', __( 'Telegram returned an unreadable response.', 'masar-client-portal' ), array( 'status' => $code ) );
		}
		if ( empty( $body['ok'] ) ) {
			$message = isset( $body['description'] ) ? $body['description'] : __( 'Telegram rejected the request.', 'masar-client-portal' );
			return new WP_Error( 'masar_tg_api', $message, $body );
		}

		return isset( $body['result'] ) ? $body['result'] : array();
	}

	/**
	 * getMe.
	 *
	 * @param string $token Optional token.
	 * @return mixed|WP_Error
	 */
	public static function get_me( $token = '' ) {
		return self::request( 'getMe', array(), $token );
	}

	/**
	 * Send a message.
	 *
	 * @param int|string $chat_id  Chat id.
	 * @param string     $text     HTML text.
	 * @param array|null $keyboard Inline keyboard.
	 * @param int        $reply_to Message to reply to.
	 * @return mixed|WP_Error
	 */
	public static function send_message( $chat_id, $text, $keyboard = null, $reply_to = 0 ) {
		$params = array(
			'chat_id'                  => $chat_id,
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);
		if ( $keyboard ) {
			$params['reply_markup'] = array( 'inline_keyboard' => $keyboard );
		}
		if ( $reply_to ) {
			$params['reply_to_message_id'] = (int) $reply_to;
		}
		return self::request( 'sendMessage', $params );
	}

	/**
	 * Edit a message.
	 *
	 * @param int|string $chat_id    Chat id.
	 * @param int        $message_id Message id.
	 * @param string     $text       HTML text.
	 * @param array|null $keyboard   Inline keyboard.
	 * @return mixed|WP_Error
	 */
	public static function edit_message( $chat_id, $message_id, $text, $keyboard = null ) {
		$params = array(
			'chat_id'    => $chat_id,
			'message_id' => (int) $message_id,
			'text'       => $text,
			'parse_mode' => 'HTML',
		);
		if ( $keyboard ) {
			$params['reply_markup'] = array( 'inline_keyboard' => $keyboard );
		}
		return self::request( 'editMessageText', $params );
	}

	/**
	 * Answer a callback query.
	 *
	 * @param string $callback_id Callback id.
	 * @param string $text        Toast text.
	 * @return mixed|WP_Error
	 */
	public static function answer_callback( $callback_id, $text = '' ) {
		$params = array( 'callback_query_id' => $callback_id );
		if ( '' !== $text ) {
			$params['text'] = $text;
		}
		return self::request( 'answerCallbackQuery', $params );
	}

	/**
	 * getFile.
	 *
	 * @param string $file_id File id.
	 * @return mixed|WP_Error
	 */
	public static function get_file( $file_id ) {
		return self::request( 'getFile', array( 'file_id' => $file_id ) );
	}

	/**
	 * Download a file to a temporary path.
	 *
	 * @param string $file_path Telegram file path.
	 * @return string|WP_Error Local path.
	 */
	public static function download( $file_path ) {
		$token = Setup::token();
		if ( '' === $token ) {
			return new WP_Error( 'masar_tg_no_token', __( 'No bot token is saved.', 'masar-client-portal' ) );
		}
		$url      = 'https://api.telegram.org/file/bot' . $token . '/' . $file_path;

		// Only this download, up to 20 MB, can outlast the default limit.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- one file download.
		}

		$response = wp_remote_get( $url, array( 'timeout' => 60 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'masar_tg_download', __( 'The file could not be downloaded.', 'masar-client-portal' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = wp_tempnam( 'masar-tg' );
		if ( ! $tmp ) {
			return new WP_Error( 'masar_tg_tmp', __( 'A temporary file could not be created.', 'masar-client-portal' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary file made by wp_tempnam().
		if ( false === file_put_contents( $tmp, wp_remote_retrieve_body( $response ) ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'masar_tg_tmp', __( 'A temporary file could not be created.', 'masar-client-portal' ) );
		}
		return $tmp;
	}

	/**
	 * setWebhook.
	 *
	 * @param string $url    Webhook URL.
	 * @param string $secret Secret token.
	 * @return mixed|WP_Error
	 */
	public static function set_webhook( $url, $secret ) {
		return self::request(
			'setWebhook',
			array(
				'url'                  => $url,
				'secret_token'         => $secret,
				'allowed_updates'      => array( 'message', 'callback_query' ),
				'drop_pending_updates' => true,
				'max_connections'      => 40,
			)
		);
	}

	/**
	 * deleteWebhook.
	 *
	 * @return mixed|WP_Error
	 */
	public static function delete_webhook() {
		return self::request( 'deleteWebhook', array( 'drop_pending_updates' => false ) );
	}

	/**
	 * getWebhookInfo.
	 *
	 * @return mixed|WP_Error
	 */
	public static function get_webhook_info() {
		return self::request( 'getWebhookInfo' );
	}

	/**
	 * setMyCommands.
	 *
	 * @param array  $commands Command list.
	 * @param string $language Language code or empty.
	 * @return mixed|WP_Error
	 */
	public static function set_my_commands( array $commands, $language = '' ) {
		$params = array( 'commands' => $commands );
		if ( '' !== $language ) {
			$params['language_code'] = $language;
		}
		return self::request( 'setMyCommands', $params );
	}

	/**
	 * getUpdates.
	 *
	 * @param int $offset Offset.
	 * @return mixed|WP_Error
	 */
	public static function get_updates( $offset = 0 ) {
		return self::request(
			'getUpdates',
			array(
				'offset'          => (int) $offset,
				'timeout'         => 0,
				'allowed_updates' => array( 'message', 'callback_query' ),
			)
		);
	}
}
