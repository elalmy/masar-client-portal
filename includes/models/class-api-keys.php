<?php
/**
 * API keys model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;
use Masar\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Hashed REST keys.
 */
final class Api_Keys extends Model {

	protected static $table    = 'api_keys';
	protected static $log_type = '';

	protected static $casts = array(
		'label'        => 'text',
		'key_prefix'   => 'text',
		'key_hash'     => 'text',
		'scopes'       => 'text',
		'client_id'    => 'int',
		'last_used_at' => 'datetime',
		'revoked_at'   => 'datetime',
	);

	/**
	 * Available scopes.
	 *
	 * @return array
	 */
	public static function scopes() {
		return array(
			'read'         => __( 'Read', 'masar-client-portal' ),
			'kpi_write'    => __( 'Write KPI readings', 'masar-client-portal' ),
			'task_write'   => __( 'Write tasks', 'masar-client-portal' ),
			'update_write' => __( 'Write updates', 'masar-client-portal' ),
		);
	}

	/**
	 * Create a key and return the secret once.
	 *
	 * @param string $label     Label.
	 * @param array  $scopes    Scope keys.
	 * @param int    $client_id Optional client restriction.
	 * @return array{id:int,key:string}
	 */
	public static function generate( $label, array $scopes, $client_id = 0 ) {
		$label   = sanitize_text_field( (string) $label );
		$allowed = array_keys( self::scopes() );
		$scopes  = array_values( array_intersect( $allowed, array_map( 'sanitize_key', $scopes ) ) );
		if ( empty( $scopes ) ) {
			$scopes = array( 'read' );
		}
		$secret = 'masar_' . bin2hex( random_bytes( 24 ) );
		$id     = self::insert(
			array(
				'label'      => $label,
				'key_prefix' => substr( $secret, 0, 12 ),
				'key_hash'   => hash( 'sha256', $secret ),
				'scopes'     => implode( ',', $scopes ),
				'client_id'  => (int) $client_id,
				'created_at' => Helpers::now(),
				'updated_at' => Helpers::now(),
			)
		);
		Logger::record( 'api_key.create', 'api_key', $id, null, array( 'id' => $id, 'label' => $label ), 'web' );
		return array(
			'id'  => (int) $id,
			'key' => $secret,
		);
	}

	/**
	 * Verify a presented key.
	 *
	 * @param string $key Raw key.
	 * @return array|null Key row when valid.
	 */
	public static function verify( $key ) {
		$key = is_string( $key ) ? trim( $key ) : '';
		if ( '' === $key ) {
			return null;
		}
		$row = DB::get_row( 'api_keys', array( 'key_hash' => hash( 'sha256', $key ) ) );
		if ( ! $row || ! empty( $row['revoked_at'] ) ) {
			return null;
		}
		self::update( (int) $row['id'], array( 'last_used_at' => Helpers::now() ) );
		return $row;
	}

	/**
	 * Scope list of a key row.
	 *
	 * @param array $row Key row.
	 * @return string[]
	 */
	public static function scope_list( array $row ) {
		return array_filter( array_map( 'trim', explode( ',', (string) $row['scopes'] ) ) );
	}

	/**
	 * Revoke a key.
	 *
	 * @param int $id Key id.
	 * @return bool
	 */
	public static function revoke( $id ) {
		$row = self::get( (int) $id );
		if ( ! $row ) {
			return false;
		}
		self::update( (int) $id, array( 'revoked_at' => Helpers::now() ) );
		Logger::record( 'api_key.revoke', 'api_key', (int) $id, $row, null, 'web' );
		return true;
	}

	/**
	 * All keys.
	 *
	 * @return array
	 */
	public static function all( array $where = array(), $order = 'id DESC', $limit = 0 ) {
		return parent::all( $where, $order, $limit );
	}
}
