<?php
/**
 * Base model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Shared CRUD with sanitization driven by a cast map.
 */
abstract class Model {

	/**
	 * Table name without the plugin prefix.
	 *
	 * @var string
	 */
	protected static $table = '';

	/**
	 * Column => cast type.
	 *
	 * @var array
	 */
	protected static $casts = array();

	/**
	 * Whether the table has created_at / updated_at.
	 *
	 * @var bool
	 */
	protected static $timestamps = true;

	/**
	 * Cast a raw value.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Cast type.
	 * @return mixed
	 */
	protected static function cast_value( $value, $type ) {
		switch ( $type ) {
			case 'int':
				return (int) $value;
			case 'float':
				return '' === $value || null === $value ? 0.0 : (float) $value;
			case 'float_null':
				return '' === $value || null === $value ? null : (float) $value;
			case 'bool':
				return $value ? 1 : 0;
			case 'text':
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
			case 'textarea':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
			case 'html':
				return is_scalar( $value ) ? wp_kses_post( (string) $value ) : '';
			case 'email':
				return is_scalar( $value ) ? sanitize_email( (string) $value ) : '';
			case 'key':
				return is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
			case 'slug':
				return is_scalar( $value ) ? sanitize_title( (string) $value ) : '';
			case 'date':
				return Helpers::sanitize_date( $value );
			case 'datetime':
				return Helpers::sanitize_datetime( $value );
			case 'period':
				return Helpers::sanitize_period( $value );
			case 'json':
				return is_string( $value ) ? $value : wp_json_encode( $value );
			case 'raw':
				return is_scalar( $value ) ? (string) $value : '';
			default:
				return is_scalar( $value ) ? (string) $value : '';
		}
	}

	/**
	 * Cast a data array, dropping unknown columns.
	 *
	 * @param array $data Raw data.
	 * @return array
	 */
	public static function cast( array $data ) {
		$clean = array();
		foreach ( $data as $key => $value ) {
			if ( 'id' === $key ) {
				$clean['id'] = (int) $value;
				continue;
			}
			if ( ! array_key_exists( $key, static::$casts ) ) {
				continue;
			}
			$clean[ $key ] = static::cast_value( $value, static::$casts[ $key ] );
		}
		return $clean;
	}

	/**
	 * Table name without prefix.
	 *
	 * @return string
	 */
	public static function table_name() {
		return static::$table;
	}

	/**
	 * Get one row.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}
		return DB::get_row( static::$table, array( 'id' => $id ) );
	}

	/**
	 * All rows.
	 *
	 * @param array  $where Filters.
	 * @param string $order Order clause.
	 * @param int    $limit Limit, 0 for all.
	 * @return array
	 */
	public static function all( array $where = array(), $order = 'id ASC', $limit = 0 ) {
		return DB::get_rows( static::$table, $where, $order, $limit );
	}

	/**
	 * Insert a row.
	 *
	 * @param array $data    Column values.
	 * @param bool  $keep_id Keep an explicit id (used by undo restore).
	 * @return int
	 */
	public static function insert( array $data, $keep_id = false ) {
		$data = static::cast( $data );
		if ( ! $keep_id ) {
			unset( $data['id'] );
		}
		if ( static::$timestamps ) {
			$now                   = Helpers::now();
			$data['created_at']    = isset( $data['created_at'] ) ? $data['created_at'] : $now;
			$data['updated_at']    = $now;
		}
		$id = DB::insert( static::$table, $data );
		return (int) $id;
	}

	/**
	 * Restore a row exactly as it was (undo).
	 *
	 * @param array $row Row data including id.
	 * @return int
	 */
	public static function restore( array $row ) {
		if ( empty( $row['id'] ) ) {
			return static::insert( $row );
		}
		$id = (int) $row['id'];
		if ( static::get( $id ) ) {
			static::update( $id, $row );
			return $id;
		}
		return static::insert( $row, true );
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Row id.
	 * @param array $data Column values.
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		unset( $data['id'] );
		$data = static::cast( $data );
		if ( static::$timestamps ) {
			$data['updated_at'] = Helpers::now();
		}
		if ( empty( $data ) ) {
			return false;
		}
		DB::update( static::$table, $data, array( 'id' => $id ) );
		return true;
	}

	/**
	 * Delete a row.
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		DB::delete( static::$table, array( 'id' => $id ) );
		return true;
	}

	/**
	 * Count rows.
	 *
	 * @param array $where Filters.
	 * @return int
	 */
	public static function count( array $where = array() ) {
		return DB::count( static::$table, $where );
	}

	/**
	 * Log type used by the activity log and undo.
	 *
	 * @var string
	 */
	protected static $log_type = '';

	/**
	 * Insert a row and log it.
	 *
	 * @param array  $data   Column values.
	 * @param string $source Request source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		$id = static::insert( $data );
		if ( $id && static::$log_type ) {
			\Masar\Logger::record( static::$log_type . '.create', static::$log_type, $id, null, static::get( $id ), $source );
		}
		return $id;
	}

	/**
	 * Update a row and log the before/after state.
	 *
	 * @param int    $id     Row id.
	 * @param array  $data   Column values.
	 * @param string $source Request source.
	 * @return bool
	 */
	public static function save( $id, array $data, $source = '' ) {
		$id     = (int) $id;
		$before = static::get( $id );
		if ( ! $before ) {
			return false;
		}
		static::update( $id, $data );
		if ( static::$log_type ) {
			\Masar\Logger::record( static::$log_type . '.update', static::$log_type, $id, $before, static::get( $id ), $source );
		}
		return true;
	}

	/**
	 * Delete a row and log it.
	 *
	 * @param int    $id     Row id.
	 * @param string $source Request source.
	 * @return bool
	 */
	public static function remove( $id, $source = '' ) {
		$before = static::get( (int) $id );
		if ( ! $before ) {
			return false;
		}
		static::delete( (int) $id );
		if ( static::$log_type ) {
			\Masar\Logger::record( static::$log_type . '.delete', static::$log_type, (int) $id, $before, null, $source );
		}
		return true;
	}
}
