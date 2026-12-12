<?php
/**
 * Telegram webhook route.
 *
 * @package Masar
 */

namespace Masar\REST;

use Masar\Telegram\Bot;
use Masar\Telegram\Setup;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/masar/v1/telegram
 */
final class Telegram_Webhook {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			'masar/v1',
			'/telegram',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( __CLASS__, 'authorize' ),
			)
		);
	}

	/**
	 * Check the Telegram secret header.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function authorize( WP_REST_Request $request ) {
		$secret = (string) get_option( 'masar_telegram_secret', '' );
		if ( '' === $secret ) {
			return new WP_Error( 'masar_tg_unconfigured', __( 'The bot is not configured.', 'masar-client-portal' ), array( 'status' => 403 ) );
		}
		$sent = (string) $request->get_header( 'x_telegram_bot_api_secret_token' );
		if ( '' === $sent || ! hash_equals( $secret, $sent ) ) {
			return new WP_Error( 'masar_tg_forbidden', __( 'Forbidden.', 'masar-client-portal' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Handle an update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function handle( WP_REST_Request $request ) {
		$update = $request->get_json_params();
		if ( ! is_array( $update ) ) {
			$update = array();
		}

		update_option( 'masar_telegram_last_update', current_time( 'mysql' ), false );

		if ( ! empty( $update['update_id'] ) ) {
			$offset = (int) get_option( 'masar_telegram_offset', 0 );
			if ( (int) $update['update_id'] < $offset ) {
				// Telegram re-delivers an update when the first reply was slow;
				// running it twice would create duplicate tasks or readings.
				return rest_ensure_response( array( 'ok' => true ) );
			}
			update_option( 'masar_telegram_offset', (int) $update['update_id'] + 1, false );
		}

		if ( self::can_defer() ) {
			// Answer Telegram first, then do the work: a slow step such as
			// downloading a file no longer delays the reply or causes a retry.
			register_shutdown_function( array( __CLASS__, 'process_after_response' ), $update );
		} else {
			Bot::handle_update( $update );
		}

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Whether the server can close the connection before the work is done.
	 *
	 * @return bool
	 */
	public static function can_defer() {
		$available = function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' );

		/**
		 * Filters whether Telegram updates are processed after the response is sent.
		 *
		 * @param bool $defer True when the server supports it.
		 */
		return (bool) apply_filters( 'masar_telegram_defer', $available );
	}

	/**
	 * Close the HTTP connection, then process the update.
	 *
	 * @param array $update Telegram update.
	 * @return void
	 */
	public static function process_after_response( array $update ) {
		ignore_user_abort( true );

		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- file downloads can take longer than the default limit.
		}

		Bot::handle_update( $update );
	}
}
