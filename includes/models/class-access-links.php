<?php
/**
 * Access links model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;
use Masar\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Secret portal links.
 */
final class Access_Links extends Model {

	protected static $table    = 'access_links';
	protected static $log_type = 'link';

	protected static $casts = array(
		'client_id'       => 'int',
		'label'           => 'text',
		'token'           => 'key',
		'password_hash'   => 'raw',
		'can_see_budget'  => 'bool',
		'can_see_kpis'    => 'bool',
		'can_see_internal' => 'bool',
		'kind'            => 'key',
		'show_absolute'   => 'bool',
		'expires_at'      => 'datetime',
		'revoked_at'      => 'datetime',
		'last_viewed_at'  => 'datetime',
		'view_count'      => 'int',
	);

	/**
	 * Links of a client.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	public static function for_client( $client_id ) {
		return self::all( array( 'client_id' => (int) $client_id ), 'id DESC' );
	}

	/**
	 * Random 64 character hex token.
	 *
	 * @return string
	 */
	public static function new_token() {
		try {
			return bin2hex( random_bytes( 32 ) );
		} catch ( \Exception $e ) {
			return substr( hash( 'sha256', uniqid( (string) wp_rand(), true ) . wp_salt() ), 0, 64 );
		}
	}

	/**
	 * Create a link.
	 *
	 * @param array  $data   Values.
	 * @param string $source Source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$data['token'] = ! empty( $data['token'] ) ? $data['token'] : self::new_token();
		if ( empty( $data['label'] ) ) {
			$data['label'] = __( 'Client link', 'masar-client-portal' );
		}
		$id = parent::create( $data, $source );
		return $id;
	}

	/**
	 * The before/after share page link of a client.
	 *
	 * @param int  $client_id Client id.
	 * @param bool $create    Create or re-enable it when missing or revoked.
	 * @return array|null
	 */
	public static function share_link( $client_id, $create = false ) {
		$client_id = (int) $client_id;
		if ( ! $client_id ) {
			return null;
		}

		$row = DB::get_row( 'access_links', array( 'client_id' => $client_id, 'kind' => 'before_after' ), 'id DESC' );

		if ( $row ) {
			if ( $create && ! empty( $row['revoked_at'] ) ) {
				DB::update( 'access_links', array( 'revoked_at' => null ), array( 'id' => (int) $row['id'] ) );
				$row = self::get( (int) $row['id'] );
			}
			return $row;
		}

		if ( ! $create ) {
			return null;
		}

		$id = self::create(
			array(
				'client_id'     => $client_id,
				'label'         => __( 'Before / after page', 'masar-client-portal' ),
				'kind'          => 'before_after',
				'show_absolute' => 1,
				'can_see_kpis'  => 1,
			)
		);

		return $id ? self::get( $id ) : null;
	}

	/**
	 * Find a link by token, including expired or revoked rows.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function by_token( $token ) {
		$token = strtolower( preg_replace( '/[^a-f0-9]/i', '', (string) $token ) );
		if ( 64 !== strlen( $token ) ) {
			return null;
		}
		return DB::get_row( 'access_links', array( 'token' => $token ) );
	}

	/**
	 * Whether a link is currently usable.
	 *
	 * @param array $link Link row.
	 * @return bool
	 */
	public static function is_valid( array $link ) {
		if ( ! empty( $link['revoked_at'] ) ) {
			return false;
		}
		if ( ! empty( $link['expires_at'] ) && strtotime( $link['expires_at'] ) < time() ) {
			return false;
		}
		$client = Clients::get( (int) $link['client_id'] );
		if ( ! $client || 'archived' === $client['status'] ) {
			return false;
		}
		return true;
	}

	/**
	 * Regenerate the token of a link.
	 *
	 * @param int    $link_id Link id.
	 * @param string $source  Source.
	 * @return string New token.
	 */
	public static function regenerate( $link_id, $source = '' ) {
		$before = self::get( $link_id );
		if ( ! $before ) {
			return '';
		}
		$token = self::new_token();
		self::update( (int) $link_id, array( 'token' => $token ) );
		Logger::record( 'link.regenerate', 'link', (int) $link_id, $before, self::get( (int) $link_id ), $source );
		return $token;
	}

	/**
	 * Revoke a link.
	 *
	 * @param int    $link_id Link id.
	 * @param string $source  Source.
	 * @return bool
	 */
	public static function revoke( $link_id, $source = '' ) {
		$before = self::get( $link_id );
		if ( ! $before ) {
			return false;
		}
		self::update(
			(int) $link_id,
			array(
				'revoked_at'     => Helpers::now(),
				'password_hash'  => '',
			)
		);
		Logger::record( 'link.revoke', 'link', (int) $link_id, $before, self::get( (int) $link_id ), $source );
		return true;
	}

	/**
	 * Record a view.
	 *
	 * @param array $link Link row.
	 * @return void
	 */
	public static function record_view( array $link ) {
		$id = (int) $link['id'];
		Views::log( $id );
		self::update(
			$id,
			array(
				'last_viewed_at' => Helpers::now(),
				'view_count'     => (int) $link['view_count'] + 1,
			)
		);
	}

	/**
	 * Set or clear the password of a link.
	 *
	 * @param int    $link_id  Link id.
	 * @param string $password Plain password, empty to clear.
	 * @param string $source   Source.
	 * @return bool
	 */
	public static function set_password( $link_id, $password, $source = '' ) {
		$before = self::get( $link_id );
		if ( ! $before ) {
			return false;
		}
		$hash = '' === $password ? '' : wp_hash_password( $password );
		self::update( (int) $link_id, array( 'password_hash' => $hash ) );
		Logger::record( 'link.password', 'link', (int) $link_id, $before, self::get( (int) $link_id ), $source );
		return true;
	}

	/**
	 * Check a password against a link.
	 *
	 * @param array  $link     Link row.
	 * @param string $password Plain password.
	 * @return bool
	 */
	public static function password_matches( array $link, $password ) {
		if ( empty( $link['password_hash'] ) ) {
			return true;
		}
		return wp_check_password( (string) $password, $link['password_hash'] );
	}

	/**
	 * Whether a link is protected by a password.
	 *
	 * @param array $link Link row.
	 * @return bool
	 */
	public static function needs_password( array $link ) {
		return ! empty( $link['password_hash'] );
	}
}
