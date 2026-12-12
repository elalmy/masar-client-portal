<?php
/**
 * Portal password gate.
 *
 * @package Masar
 */

namespace Masar\Portal;

use Masar\Helpers;
use Masar\Models\Access_Links;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie based password protection with brute force limits.
 */
final class Auth {

	const MAX_ATTEMPTS = 5;
	const WINDOW       = 900;
	const COOKIE_DAYS  = 30;

	/**
	 * Cookie name for a link.
	 *
	 * @param array $link Link row.
	 * @return string
	 */
	public static function cookie_name( array $link ) {
		return 'masar_pw_' . (int) $link['id'];
	}

	/**
	 * HMAC bound to the link id and its current password hash.
	 *
	 * @param array $link Link row.
	 * @return string
	 */
	public static function cookie_value( array $link ) {
		return hash_hmac( 'sha256', (int) $link['id'] . '|' . $link['password_hash'], wp_salt( 'auth' ) );
	}

	/**
	 * Is the visitor already allowed in?
	 *
	 * @param array $link Link row.
	 * @return bool
	 */
	public static function is_authorized( array $link ) {
		if ( ! Access_Links::needs_password( $link ) ) {
			return true;
		}
		$name = self::cookie_name( $link );
		if ( empty( $_COOKIE[ $name ] ) ) {
			return false;
		}
		$value = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
		return hash_equals( self::cookie_value( $link ), $value );
	}

	/**
	 * Set the access cookie.
	 *
	 * @param array $link Link row.
	 * @return void
	 */
	public static function set_cookie( array $link ) {
		$options = array(
			'expires'  => time() + ( self::COOKIE_DAYS * DAY_IN_SECONDS ),
			'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( self::cookie_name( $link ), self::cookie_value( $link ), $options );
	}

	/**
	 * Transient key for failed attempts.
	 *
	 * @param array $link Link row.
	 * @return string
	 */
	private static function attempts_key( array $link ) {
		return 'masar_pwf_' . md5( Helpers::ip_hash() . '|' . (int) $link['id'] );
	}

	/**
	 * Failed attempts in the current window.
	 *
	 * @param array $link Link row.
	 * @return int
	 */
	public static function attempts( array $link ) {
		return (int) get_transient( self::attempts_key( $link ) );
	}

	/**
	 * Record a failed attempt.
	 *
	 * @param array $link Link row.
	 * @return void
	 */
	public static function register_failure( array $link ) {
		$count = self::attempts( $link ) + 1;
		set_transient( self::attempts_key( $link ), $count, self::WINDOW );
	}

	/**
	 * Clear the counter after a successful login.
	 *
	 * @param array $link Link row.
	 * @return void
	 */
	public static function clear_failures( array $link ) {
		delete_transient( self::attempts_key( $link ) );
	}

	/**
	 * Process the password form and render the gate.
	 *
	 * @param array $link   Link row.
	 * @param array $client Client row.
	 * @return void
	 */
	public static function handle( array $link, array $client ) {
		$error = '';
		$blocked = self::attempts( $link ) >= self::MAX_ATTEMPTS;

		if ( isset( $_POST['masar_password_submit'] ) ) {
			$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'masar_portal_pw_' . (int) $link['id'] ) ) {
				$error = __( 'The form expired. Please try again.', 'masar-client-portal' );
			} elseif ( $blocked ) {
				$error = __( 'Too many attempts. Please wait 15 minutes and try again.', 'masar-client-portal' );
			} else {
				$password = isset( $_POST['masar_password'] ) ? (string) wp_unslash( $_POST['masar_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared against a hash, never stored.
				if ( Access_Links::password_matches( $link, $password ) ) {
					self::clear_failures( $link );
					self::set_cookie( $link );
					wp_safe_redirect( Helpers::portal_url( $link['token'] ) );
					exit;
				}
				self::register_failure( $link );
				$blocked = self::attempts( $link ) >= self::MAX_ATTEMPTS;
				$error   = __( 'Wrong password. Please try again.', 'masar-client-portal' );
			}
		}

		$lang = ( 'en' === $client['portal_language'] ) ? 'en' : 'ar';
		\Masar\Plugin::load_locale( $lang );

		$data = array(
			'client'  => $client,
			'link'    => $link,
			'error'   => $error,
			'blocked' => $blocked,
		);
		include MASAR_DIR . 'templates/portal/password.php';
		exit;
	}
}
