<?php
/**
 * Telegram bot routing.
 *
 * @package Masar
 */

namespace Masar\Telegram;

use Masar\Helpers;
use Masar\Models\Tg_Users;

defined( 'ABSPATH' ) || exit;

/**
 * Turns Telegram updates into command calls.
 */
final class Bot {

	/**
	 * Handle one update.
	 *
	 * @param array $update Telegram update.
	 * @return void
	 */
	public static function handle_update( array $update ) {
		do_action( 'masar_telegram_action' );

		if ( ! empty( $update['callback_query'] ) ) {
			self::handle_callback( $update['callback_query'] );
			return;
		}
		if ( ! empty( $update['message'] ) ) {
			self::handle_message( $update['message'] );
		}
	}

	/**
	 * Escape text for Telegram HTML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function escape( $text ) {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), (string) $text );
	}

	/**
	 * Switch translations to the user's language.
	 *
	 * @param string $locale Locale code.
	 * @return void
	 */
	private static function use_language( $locale ) {
		if ( ! function_exists( 'switch_to_locale' ) ) {
			return;
		}
		$is_arabic = ( 0 === strpos( (string) $locale, 'ar' ) );
		\Masar\Plugin::load_locale( $is_arabic ? 'ar' : 'en_US' );
	}

	/**
	 * Chat id from a message or callback.
	 *
	 * @param array $payload Message or callback query.
	 * @return int
	 */
	private static function chat_id( array $payload ) {
		if ( isset( $payload['chat']['id'] ) ) {
			return (int) $payload['chat']['id'];
		}
		if ( isset( $payload['message']['chat']['id'] ) ) {
			return (int) $payload['message']['chat']['id'];
		}
		return 0;
	}

	/**
	 * Only private chats are served, so a linked account can never be driven
	 * from a group the bot was added to.
	 *
	 * @param array $message Message payload.
	 * @return bool
	 */
	private static function is_private( array $message ) {
		return isset( $message['chat']['type'] ) && 'private' === $message['chat']['type'];
	}

	/**
	 * Send one neutral refusal, once per chat.
	 *
	 * @param int $chat_id Chat id.
	 * @return void
	 */
	private static function refuse( $chat_id ) {
		$key = 'masar_tg_denied_' . (int) $chat_id;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 30 * DAY_IN_SECONDS );
		Api::send_message( $chat_id, self::escape( __( 'This bot is private. Ask your account manager for an invite code.', 'masar-client-portal' ) ) );
	}

	/**
	 * Handle an incoming message.
	 *
	 * @param array $message Message.
	 * @return void
	 */
	private static function handle_message( array $message ) {
		$chat_id = self::chat_id( $message );
		if ( ! $chat_id || ! self::is_private( $message ) ) {
			return;
		}
		$text     = isset( $message['text'] ) ? (string) $message['text'] : '';
		$username = isset( $message['from']['username'] ) ? sanitize_text_field( $message['from']['username'] ) : '';
		$lang     = isset( $message['from']['language_code'] ) ? (string) $message['from']['language_code'] : 'en';

		self::use_language( $lang );

		$row = Tg_Users::by_chat( $chat_id );

		if ( ! $row || empty( $row['wp_user_id'] ) ) {
			if ( preg_match( '#^/start\s+(\S+)#', $text, $matches ) ) {
				$tries_key = 'masar_tg_tries_' . (int) $chat_id;
				$tries     = (int) get_transient( $tries_key );
				if ( $tries >= 5 ) {
					Api::send_message( $chat_id, self::escape( __( 'Too many attempts. Please wait 15 minutes and try again.', 'masar-client-portal' ) ) );
					return;
				}
				$user_id = Setup::redeem_code( $matches[1], $chat_id, $username );
				if ( is_wp_error( $user_id ) ) {
					set_transient( $tries_key, $tries + 1, 15 * MINUTE_IN_SECONDS );
				}
				if ( is_wp_error( $user_id ) ) {
					Api::send_message( $chat_id, self::escape( $user_id->get_error_message() ) );
					return;
				}
				$row = Tg_Users::by_chat( $chat_id );
				self::use_language( get_user_locale( $user_id ) );
				Api::send_message(
					$chat_id,
					self::escape( __( 'Linked. Send /help to see what I can do.', 'masar-client-portal' ) )
				);
			} else {
				self::refuse( $chat_id );
				return;
			}
		}

		$user_id = (int) $row['wp_user_id'];
		$user    = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, \Masar\Roles::CAP_WORK ) ) {
			self::refuse( $chat_id );
			return;
		}

		wp_set_current_user( $user_id );
		self::use_language( get_user_locale( $user_id ) );

		$ctx = array(
			'chat_id'    => $chat_id,
			'user_id'    => $user_id,
			'row'        => $row,
			'message_id' => isset( $message['message_id'] ) ? (int) $message['message_id'] : 0,
			'client_id'  => (int) $row['active_client_id'],
			'project_id' => (int) $row['active_project_id'],
		);

		if ( Files::handle( $ctx, $message ) ) {
			return;
		}

		$command = '';
		if ( '' !== $text && '/' === $text[0] ) {
			$parts   = preg_split( '/\s+/', trim( $text ) );
			$command = strtolower( ltrim( array_shift( $parts ), '/' ) );
			$command = preg_replace( '/@.*$/', '', $command );
			$args    = implode( ' ', $parts );
		} else {
			$args = $text;
		}

		if ( 'cancel' === $command ) {
			Tg_Users::clear_state( $chat_id );
			Api::send_message( $chat_id, self::escape( __( 'Cancelled.', 'masar-client-portal' ) ) );
			return;
		}
		if ( 'logout' === $command ) {
			Tg_Users::unlink_chat( $chat_id );
			Api::send_message( $chat_id, self::escape( __( 'Unlinked. Send a new code from your profile to connect again.', 'masar-client-portal' ) ) );
			return;
		}

		$state = Tg_Users::get_state( $chat_id );
		if ( $state && '' === $command ) {
			if ( Commands::handle_state( $ctx, $state, $args ) ) {
				return;
			}
		}

		if ( '' !== $command ) {
			Commands::run( $ctx, $command, $args );
			return;
		}

		if ( '' === trim( $args ) ) {
			Commands::run( $ctx, 'help', '' );
			return;
		}

		// Free text: offer the three things it can become.
		Tg_Users::set_state(
			$chat_id,
			array(
				'step' => 'free_text',
				'data' => array( 'text' => $args ),
			)
		);
		Api::send_message(
			$chat_id,
			self::escape( __( 'What should I do with this?', 'masar-client-portal' ) ),
			array(
				array(
					array( 'text' => __( 'Public update', 'masar-client-portal' ), 'callback_data' => 'f:u' ),
					array( 'text' => __( 'Internal note', 'masar-client-portal' ), 'callback_data' => 'f:n' ),
				),
				array(
					array( 'text' => __( 'New task', 'masar-client-portal' ), 'callback_data' => 'f:t' ),
					array( 'text' => __( 'Cancel', 'masar-client-portal' ), 'callback_data' => 'f:x' ),
				),
			)
		);
	}

	/**
	 * Handle a callback query.
	 *
	 * @param array $callback Callback query.
	 * @return void
	 */
	private static function handle_callback( array $callback ) {
		$chat_id = self::chat_id( $callback );
		if ( ! $chat_id || ! isset( $callback['message'] ) || ! self::is_private( $callback['message'] ) ) {
			return;
		}
		$data    = isset( $callback['data'] ) ? (string) $callback['data'] : '';
		$cb_id   = isset( $callback['id'] ) ? (string) $callback['id'] : '';

		$row = Tg_Users::by_chat( $chat_id );
		if ( ! $row || empty( $row['wp_user_id'] ) ) {
			Api::answer_callback( $cb_id, __( 'Link your account first.', 'masar-client-portal' ) );
			return;
		}
		$user_id = (int) $row['wp_user_id'];
		$user    = get_userdata( $user_id );
		if ( ! $user || ! user_can( $user, \Masar\Roles::CAP_WORK ) ) {
			Api::answer_callback( $cb_id, __( 'Not allowed.', 'masar-client-portal' ) );
			return;
		}

		wp_set_current_user( $user_id );
		self::use_language( get_user_locale( $user_id ) );

		$ctx = array(
			'chat_id'    => $chat_id,
			'user_id'    => $user_id,
			'row'        => $row,
			'message_id' => isset( $callback['message']['message_id'] ) ? (int) $callback['message']['message_id'] : 0,
			'client_id'  => (int) $row['active_client_id'],
			'project_id' => (int) $row['active_project_id'],
		);

		$parts = explode( ':', $data );
		$kind  = isset( $parts[0] ) ? $parts[0] : '';
		$verb  = isset( $parts[1] ) ? $parts[1] : '';
		$value = isset( $parts[2] ) ? $parts[2] : '';

		Api::answer_callback( $cb_id );
		Commands::callback( $ctx, $kind, $verb, $value );
	}
}
