<?php
/**
 * Telegram bot setup and status.
 *
 * @package Masar
 */

namespace Masar\Telegram;

use Masar\Models\Tg_Users;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Token storage, webhook or polling configuration and pairing codes.
 */
final class Setup {

	const OPT_TOKEN   = 'masar_telegram_token';
	const OPT_BOT_ID  = 'masar_telegram_bot_id';
	const OPT_BOT_USER = 'masar_telegram_bot_username';
	const OPT_SECRET  = 'masar_telegram_secret';
	const OPT_MODE    = 'masar_telegram_mode';

	/**
	 * Encrypt a value with a key derived from the site salts.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'plain:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- fallback storage.
		}
		$key = hash( 'sha256', wp_salt( 'auth' ) . '|masar-telegram', true );
		$iv  = random_bytes( 16 );
		$raw = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $raw ) {
			return 'plain:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		return 'enc:' . base64_encode( $iv . $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a stored value.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}
		if ( 0 === strpos( $stored, 'plain:' ) ) {
			return (string) base64_decode( substr( $stored, 6 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		}
		if ( 0 !== strpos( $stored, 'enc:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! $raw || strlen( $raw ) < 17 ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ) . '|masar-telegram', true );
		$iv  = substr( $raw, 0, 16 );
		$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		return false === $out ? '' : $out;
	}

	/**
	 * Stored bot token.
	 *
	 * @return string
	 */
	public static function token() {
		return self::decrypt( (string) get_option( self::OPT_TOKEN, '' ) );
	}

	/**
	 * Masked token for display.
	 *
	 * @return string
	 */
	public static function masked_token() {
		$token = self::token();
		if ( '' === $token ) {
			return '';
		}
		$parts = explode( ':', $token );
		$tail  = isset( $parts[1] ) ? substr( $parts[1], -4 ) : '';
		return $parts[0] . ':••••' . $tail;
	}

	/**
	 * Webhook URL.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( 'masar/v1/telegram' );
	}

	/**
	 * Current mode.
	 *
	 * @return string
	 */
	public static function mode() {
		$mode = (string) get_option( self::OPT_MODE, 'webhook' );
		return 'polling' === $mode ? 'polling' : 'webhook';
	}

	/**
	 * Store the mode.
	 *
	 * @param string $mode Mode.
	 * @return void
	 */
	public static function set_mode( $mode ) {
		update_option( self::OPT_MODE, 'polling' === $mode ? 'polling' : 'webhook' );
	}

	/**
	 * Validate and store a token.
	 *
	 * @param string $token Token.
	 * @return true|WP_Error
	 */
	public static function save_token( $token ) {
		$token = trim( (string) $token );
		if ( ! preg_match( '/^\d{6,}:[A-Za-z0-9_-]{20,}$/', $token ) ) {
			return new WP_Error( 'masar_tg_format', __( 'That does not look like a bot token. It looks like 123456:ABC-DEF…', 'masar-client-portal' ) );
		}

		$me = Api::get_me( $token );
		if ( is_wp_error( $me ) ) {
			return new WP_Error(
				'masar_tg_invalid',
				sprintf(
					/* translators: %s: error message. */
					__( 'Telegram rejected the token: %s', 'masar-client-portal' ),
					$me->get_error_message()
				)
			);
		}

		update_option( self::OPT_TOKEN, self::encrypt( $token ) );
		update_option( self::OPT_BOT_ID, isset( $me['id'] ) ? (int) $me['id'] : 0 );
		update_option( self::OPT_BOT_USER, isset( $me['username'] ) ? sanitize_text_field( $me['username'] ) : '' );

		if ( ! get_option( self::OPT_SECRET ) ) {
			update_option( self::OPT_SECRET, wp_generate_password( 40, false, false ) );
		}

		return true;
	}

	/**
	 * Bot username.
	 *
	 * @return string
	 */
	public static function username() {
		return (string) get_option( self::OPT_BOT_USER, '' );
	}

	/**
	 * Command menu for setMyCommands.
	 *
	 * @param string $language ar or en.
	 * @return array
	 */
	private static function command_menu( $language = 'en' ) {
		$labels = array(
			'ar' => array(
				'/start'      => 'البدء وربط الحساب',
				'/help'       => 'كل الأوامر',
				'/clients'    => 'العملاء والحالة',
				'/client'     => 'اختيار العميل الحالي',
				'/today'      => 'مهام اليوم والمتأخرة',
				'/next'       => 'الخطوات القادمة',
				'/add'        => 'إضافة مهمة',
				'/phase'      => 'إضافة مرحلة',
				'/done'       => 'إنجاز مهمة',
				'/now'        => 'تحديد ما تعمل عليه الآن',
				'/wait'       => 'بانتظار العميل',
				'/kpi'        => 'إضافة قراءة مؤشر',
				'/event'      => 'إضافة حدث للرسم',
				'/update'     => 'تحديث للعميل',
				'/note'       => 'ملاحظة داخلية',
				'/decision'   => 'تسجيل قرار',
				'/experiment' => 'تسجيل تجربة',
				'/budget'     => 'تحديث الميزانية',
				'/status'     => 'تغيير حالة العميل',
				'/link'       => 'روابط البوابة',
				'/report'     => 'إنشاء تقرير الشهر',
				'/find'       => 'بحث',
				'/undo'       => 'تراجع عن آخر إجراء',
				'/cancel'     => 'إلغاء',
				'/logout'     => 'فصل الحساب',
			),
			'en' => array(
				'/start'      => 'Start and link your account',
				'/help'       => 'All commands',
				'/clients'    => 'Clients and health',
				'/client'     => 'Choose the active client',
				'/today'      => 'Due today and overdue',
				'/next'       => 'Remaining steps',
				'/add'        => 'Add a task',
				'/phase'      => 'Add a phase',
				'/done'       => 'Mark a task done',
				'/now'        => 'Set the working-on-now task',
				'/wait'       => 'Mark waiting on client',
				'/kpi'        => 'Add a KPI reading',
				'/event'      => 'Add a chart event',
				'/update'     => 'Public update',
				'/note'       => 'Internal note',
				'/decision'   => 'Log a decision',
				'/experiment' => 'Log an experiment',
				'/budget'     => 'Update the budget',
				'/status'     => 'Set client health',
				'/link'       => 'Portal links',
				'/report'     => 'Lock this month',
				'/find'       => 'Search',
				'/undo'       => 'Undo my last action',
				'/cancel'     => 'Cancel',
				'/logout'     => 'Unlink this chat',
			),
		);

		$map = isset( $labels[ $language ] ) ? $labels[ $language ] : $labels['en'];
		$out = array();
		foreach ( $map as $command => $description ) {
			$out[] = array(
				'command'     => ltrim( $command, '/' ),
				'description' => $description,
			);
		}
		return $out;
	}

	/**
	 * Configure the webhook or polling mode.
	 *
	 * @return true|WP_Error
	 */
	public static function run_setup() {
		$token = self::token();
		if ( '' === $token ) {
			return new WP_Error( 'masar_tg_no_token', __( 'Save a bot token first.', 'masar-client-portal' ) );
		}

		$secret = (string) get_option( self::OPT_SECRET, '' );
		if ( '' === $secret ) {
			$secret = wp_generate_password( 40, false, false );
			update_option( self::OPT_SECRET, $secret );
		}

		$use_polling = 'polling' === self::mode() || ! is_ssl();

		if ( $use_polling ) {
			Api::delete_webhook();
			self::set_mode( 'polling' );
			\Masar\Cron\Cron::schedule_polling( true );
		} else {
			$result = Api::set_webhook( self::webhook_url(), $secret );
			if ( is_wp_error( $result ) ) {
				return new WP_Error(
					'masar_tg_webhook',
					sprintf(
						/* translators: %s: error message. */
						__( 'The webhook could not be set: %s', 'masar-client-portal' ),
						$result->get_error_message()
					)
				);
			}
			\Masar\Cron\Cron::schedule_polling( false );
		}

		Api::set_my_commands( self::command_menu( 'en' ) );
		Api::set_my_commands( self::command_menu( 'ar' ), 'ar' );

		return true;
	}

	/**
	 * Status for the settings screen.
	 *
	 * @return array
	 */
	public static function status() {
		$info = array(
			'masked_token' => self::masked_token(),
			'username'     => self::username(),
			'webhook_url'  => self::webhook_url(),
			'pending'      => 0,
			'last_error'   => '',
			'last_update'  => (string) get_option( 'masar_telegram_last_update', '' ),
			'linked'       => count( Tg_Users::all( array(), 'id DESC' ) ),
		);

		if ( '' === self::token() ) {
			return $info;
		}

		$webhook = Api::get_webhook_info();
		if ( ! is_wp_error( $webhook ) && is_array( $webhook ) ) {
			$info['pending']    = isset( $webhook['pending_update_count'] ) ? (int) $webhook['pending_update_count'] : 0;
			$info['last_error'] = isset( $webhook['last_error_message'] ) ? (string) $webhook['last_error_message'] : '';
			if ( ! empty( $webhook['url'] ) ) {
				$info['webhook_url'] = (string) $webhook['url'];
			}
		}

		return $info;
	}

	/**
	 * Send a test message to every linked chat.
	 *
	 * @return true|WP_Error
	 */
	public static function send_test() {
		$chats = Tg_Users::all( array(), 'id DESC' );
		if ( empty( $chats ) ) {
			return new WP_Error( 'masar_tg_no_chats', __( 'No chat is linked yet. Link your Telegram from your profile first.', 'masar-client-portal' ) );
		}
		$sent = 0;
		foreach ( $chats as $chat ) {
			if ( empty( $chat['wp_user_id'] ) ) {
				continue;
			}
			$result = Api::send_message( (int) $chat['chat_id'], Bot::escape( __( 'Masar is connected. Send /help to see what I can do.', 'masar-client-portal' ) ) );
			if ( ! is_wp_error( $result ) ) {
				++$sent;
			}
		}
		if ( 0 === $sent ) {
			return new WP_Error( 'masar_tg_send_failed', __( 'No message could be delivered.', 'masar-client-portal' ) );
		}
		return true;
	}

	/**
	 * Remove the bot configuration.
	 *
	 * @return void
	 */
	public static function disconnect() {
		Api::delete_webhook();
		delete_option( self::OPT_TOKEN );
		delete_option( self::OPT_BOT_ID );
		delete_option( self::OPT_BOT_USER );
		delete_option( self::OPT_SECRET );
		delete_option( 'masar_telegram_offset' );
		\Masar\Cron\Cron::schedule_polling( false );
	}

	/**
	 * Create a one time pairing code for a user.
	 *
	 * @param int $user_id User id.
	 * @return string|WP_Error
	 */
	public static function create_link_code( $user_id ) {
		if ( '' === self::token() ) {
			return new WP_Error( 'masar_tg_no_token', __( 'Save a bot token first.', 'masar-client-portal' ) );
		}
		$code = strtoupper( wp_generate_password( 8, false, false ) );
		set_transient( 'masar_tg_code_' . $code, (int) $user_id, 10 * MINUTE_IN_SECONDS );
		set_transient( 'masar_tg_code_display_' . (int) $user_id, $code, 10 * MINUTE_IN_SECONDS );
		return $code;
	}

	/**
	 * Redeem a pairing code.
	 *
	 * @param string $code     Code.
	 * @param int    $chat_id  Chat id.
	 * @param string $username Telegram username.
	 * @return int|WP_Error User id.
	 */
	public static function redeem_code( $code, $chat_id, $username ) {
		$code = strtoupper( trim( (string) $code ) );
		if ( '' === $code ) {
			return new WP_Error( 'masar_tg_code', __( 'Send the code from your profile.', 'masar-client-portal' ) );
		}
		$user_id = (int) get_transient( 'masar_tg_code_' . $code );
		if ( ! $user_id ) {
			return new WP_Error( 'masar_tg_code', __( 'That code is invalid or expired.', 'masar-client-portal' ) );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'masar_tg_code', __( 'That code is invalid or expired.', 'masar-client-portal' ) );
		}
		if ( ! user_can( $user, \Masar\Roles::CAP_WORK ) ) {
			return new WP_Error( 'masar_tg_cap', __( 'That account cannot use Masar.', 'masar-client-portal' ) );
		}

		delete_transient( 'masar_tg_code_' . $code );
		delete_transient( 'masar_tg_code_display_' . $user_id );
		Tg_Users::link( $user_id, (int) $chat_id, (string) $username );

		return $user_id;
	}

	/**
	 * Cron handler for polling mode.
	 *
	 * @return void
	 */
	public static function poll() {
		if ( 'polling' !== self::mode() || '' === self::token() ) {
			return;
		}
		$offset  = (int) get_option( 'masar_telegram_offset', 0 );
		$updates = Api::get_updates( $offset );
		if ( is_wp_error( $updates ) || ! is_array( $updates ) ) {
			return;
		}
		foreach ( $updates as $update ) {
			if ( isset( $update['update_id'] ) ) {
				update_option( 'masar_telegram_offset', (int) $update['update_id'] + 1, false );
			}
			Bot::handle_update( $update );
		}
		if ( $updates ) {
			update_option( 'masar_telegram_last_update', current_time( 'mysql' ), false );
		}
	}
}
