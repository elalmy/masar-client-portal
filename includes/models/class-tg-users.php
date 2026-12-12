<?php
/**
 * Telegram user model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Linked Telegram chats and their conversation state.
 */
final class Tg_Users extends Model {

	protected static $table    = 'tg_users';
	protected static $log_type = '';

	protected static $casts = array(
		'wp_user_id'       => 'int',
		'chat_id'          => 'int',
		'tg_username'      => 'text',
		'linked_at'        => 'datetime',
		'active_client_id' => 'int',
		'active_project_id' => 'int',
		'state'            => 'json',
		'state_expires_at' => 'datetime',
	);

	/**
	 * Row for a chat.
	 *
	 * @param int $chat_id Chat id.
	 * @return array|null
	 */
	public static function by_chat( $chat_id ) {
		return DB::get_row( 'tg_users', array( 'chat_id' => (int) $chat_id ) );
	}

	/**
	 * Row for a WP user.
	 *
	 * @param int $user_id User id.
	 * @return array|null
	 */
	public static function by_user( $user_id ) {
		return DB::get_row( 'tg_users', array( 'wp_user_id' => (int) $user_id ) );
	}

	/**
	 * Link a chat to a WP user.
	 *
	 * @param int    $user_id  User id.
	 * @param int    $chat_id  Chat id.
	 * @param string $username Telegram username.
	 * @return int
	 */
	public static function link( $user_id, $chat_id, $username = '' ) {
		$user_id = (int) $user_id;
		$chat_id = (int) $chat_id;

		$existing_chat = self::by_chat( $chat_id );
		if ( $existing_chat ) {
			self::update(
				(int) $existing_chat['id'],
				array(
					'wp_user_id'       => $user_id,
					'tg_username'      => $username,
					'linked_at'        => Helpers::now(),
					'active_client_id' => 0,
					'active_project_id' => 0,
					'state'            => '',
					'state_expires_at' => '',
				)
			);
			return (int) $existing_chat['id'];
		}

		$existing_user = self::by_user( $user_id );
		if ( $existing_user ) {
			self::update(
				(int) $existing_user['id'],
				array(
					'chat_id'     => $chat_id,
					'tg_username' => $username,
					'linked_at'   => Helpers::now(),
				)
			);
			return (int) $existing_user['id'];
		}

		return self::insert(
			array(
				'wp_user_id'  => $user_id,
				'chat_id'     => $chat_id,
				'tg_username' => $username,
				'linked_at'   => Helpers::now(),
				'created_at'  => Helpers::now(),
				'updated_at'  => Helpers::now(),
			)
		);
	}

	/**
	 * Remove the link for a chat.
	 *
	 * @param int $chat_id Chat id.
	 * @return bool
	 */
	public static function unlink_chat( $chat_id ) {
		$row = self::by_chat( $chat_id );
		if ( ! $row ) {
			return false;
		}
		self::update(
			(int) $row['id'],
			array(
				'wp_user_id'       => 0,
				'linked_at'        => '',
				'state'            => '',
				'state_expires_at' => '',
				'active_client_id' => 0,
				'active_project_id' => 0,
			)
		);
		return true;
	}

	/**
	 * Remove the link for a WP user.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function unlink_user( $user_id ) {
		$row = self::by_user( $user_id );
		if ( ! $row ) {
			return false;
		}
		self::update(
			(int) $row['id'],
			array(
				'wp_user_id'       => 0,
				'linked_at'        => '',
				'state'            => '',
				'state_expires_at' => '',
				'active_client_id' => 0,
				'active_project_id' => 0,
			)
		);
		return true;
	}

	/**
	 * Store a multi step conversation state.
	 *
	 * @param int   $chat_id Chat id.
	 * @param array $state   State payload.
	 * @param int   $ttl     Seconds until expiry.
	 * @return void
	 */
	public static function set_state( $chat_id, array $state, $ttl = 600 ) {
		$row = self::by_chat( $chat_id );
		if ( ! $row ) {
			return;
		}
		self::update(
			(int) $row['id'],
			array(
				'state'            => wp_json_encode( $state ),
				'state_expires_at' => gmdate( 'Y-m-d H:i:s', time() + (int) $ttl ),
			)
		);
	}

	/**
	 * Read the active state, or null when expired or empty.
	 *
	 * @param int $chat_id Chat id.
	 * @return array|null
	 */
	public static function get_state( $chat_id ) {
		$row = self::by_chat( $chat_id );
		if ( ! $row || empty( $row['state'] ) ) {
			return null;
		}
		if ( ! empty( $row['state_expires_at'] ) && strtotime( $row['state_expires_at'] ) < time() ) {
			self::clear_state( $chat_id );
			return null;
		}
		$state = Helpers::json( $row['state'] );
		return $state ? $state : null;
	}

	/**
	 * Clear the conversation state.
	 *
	 * @param int $chat_id Chat id.
	 * @return void
	 */
	public static function clear_state( $chat_id ) {
		$row = self::by_chat( $chat_id );
		if ( ! $row ) {
			return;
		}
		self::update(
			(int) $row['id'],
			array(
				'state'            => '',
				'state_expires_at' => '',
			)
		);
	}

	/**
	 * Set the active client and project.
	 *
	 * @param int $chat_id    Chat id.
	 * @param int $client_id  Client id.
	 * @param int $project_id Project id.
	 * @return void
	 */
	public static function set_active( $chat_id, $client_id, $project_id = 0 ) {
		$row = self::by_chat( $chat_id );
		if ( ! $row ) {
			return;
		}
		self::update(
			(int) $row['id'],
			array(
				'active_client_id'  => (int) $client_id,
				'active_project_id' => (int) $project_id,
			)
		);
	}

	/**
	 * Chats linked to a user.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public static function chats_for_user( $user_id ) {
		return self::all( array( 'wp_user_id' => (int) $user_id ) );
	}
}
