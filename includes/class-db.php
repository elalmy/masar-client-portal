<?php
/**
 * Thin database helper.
 *
 * Every query in the plugin runs through this class so that table names are
 * always built from $wpdb->prefix and every value goes through prepare().
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Query helpers.
 */
final class DB {

	/** Request-local reuse for repeated model lookups, cleared on every write. */
	private static $lookups = array();

	/**
	 * Full table name for a plugin table.
	 *
	 * @param string $name Table name without prefix.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'masar_' . $name;
	}

	/**
	 * Read rows from a plugin table.
	 *
	 * The statement is put together from fixed text and placeholders only. The
	 * table and every column are bound with %i, every value and every item of an
	 * IN() list with its own %d or %s.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value. An array value becomes an IN() list.
	 * @param string $order Comma separated "column ASC|DESC" list.
	 * @param int    $limit Max rows, 0 for no limit.
	 * @param bool   $count Return one row with the number of matches as "total".
	 * @return array
	 */
	private static function read( $table, array $where, $order = '', $limit = 0, $count = false ) {
		global $wpdb;

		$conditions = array( '1 = 1' );
		$sorting    = array();
		$args       = array( self::table( $table ) );

		foreach ( $where as $column => $value ) {
			$args[] = $column;
			if ( null === $value ) {
				$conditions[] = '%i IS NULL';
				continue;
			}
			if ( is_array( $value ) && ! $value ) {
				return array();
			}

			// One placeholder per value, a single value is a list of one.
			$values = array_values( (array) $value );
			$args   = array_merge( $args, $values );
			if ( count( $values ) === count( array_filter( $values, 'is_int' ) ) ) {
				$conditions[] = sprintf( '%%i IN (%s)', implode( ', ', array_fill( 0, count( $values ), '%d' ) ) );
			} else {
				$conditions[] = sprintf( '%%i IN (%s)', implode( ', ', array_fill( 0, count( $values ), '%s' ) ) );
			}
		}

		if ( $count ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $conditions holds only the placeholder strings above.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT COUNT(*) AS total FROM %i WHERE ' . implode( ' AND ', $conditions ), $args ), ARRAY_A );
			return is_array( $rows ) ? $rows : array();
		}

		// Sort by the requested columns, or keep the table order when the list is not valid.
		if ( preg_match( '/^[a-z0-9_]+(?: (?:ASC|DESC))?(?:,\s*[a-z0-9_]+(?: (?:ASC|DESC))?)*$/iD', (string) $order ) ) {
			foreach ( explode( ',', $order ) as $item ) {
				$item   = explode( ' ', trim( $item ) );
				$args[] = $item[0];
				if ( isset( $item[1] ) && 'DESC' === strtoupper( $item[1] ) ) {
					$sorting[] = '%i DESC';
					continue;
				}
				$sorting[] = '%i ASC';
			}
		}
		$args[] = $limit > 0 ? (int) $limit : PHP_INT_MAX;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $conditions and $sorting hold only the placeholder strings above.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . implode( ' AND ', $conditions ) . ( $sorting ? ' ORDER BY ' . implode( ', ', $sorting ) : '' ) . ' LIMIT %d', $args ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch one row by column values.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @param string $order Comma separated "column ASC|DESC" list.
	 * @return array|null
	 */
	public static function get_row( $table, array $where, $order = '' ) {
		if ( ! in_array( $table, array( 'clients', 'projects', 'phases', 'tasks', 'kpis' ), true ) ) {
			return self::read( $table, $where, $order, 1 )[0] ?? null;
		}
		$key = md5( wp_json_encode( array( self::table( $table ), $where, $order ) ) );
		if ( ! isset( self::$lookups[ $key ] ) ) {
			if ( count( self::$lookups ) > 500 ) {
				self::$lookups = array();
			}
			self::$lookups[ $key ] = self::read( $table, $where, $order, 1 )[0] ?? null;
		}
		return self::$lookups[ $key ];
	}

	/**
	 * Fetch rows by column values.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @param string $order Comma separated "column ASC|DESC" list.
	 * @param int    $limit Max rows, 0 for no limit.
	 * @return array
	 */
	public static function get_rows( $table, array $where = array(), $order = '', $limit = 0 ) {
		return self::read( $table, $where, $order, $limit );
	}

	/**
	 * Count rows by column values.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @return int
	 */
	public static function count( $table, array $where = array() ) {
		return (int) ( self::read( $table, $where, '', 0, true )[0]['total'] ?? 0 );
	}

	/**
	 * Insert a row.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $data  Column => value.
	 * @return int Insert id, 0 on failure.
	 */
	public static function insert( $table, array $data ) {
		global $wpdb;
		$name = self::table( $table );
		self::$lookups = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin tables invalidate the local cache.
		$ok = $wpdb->insert( $name, $data );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update rows.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $data  Column => value.
	 * @param array  $where Column => value.
	 * @return int Affected rows.
	 */
	public static function update( $table, array $data, array $where ) {
		global $wpdb;
		$name = self::table( $table );
		self::$lookups = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin tables invalidate the local cache.
		$ok = $wpdb->update( $name, $data, $where );
		return false === $ok ? 0 : (int) $ok;
	}

	/**
	 * Delete rows.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @return int Affected rows.
	 */
	public static function delete( $table, array $where ) {
		global $wpdb;
		$name = self::table( $table );
		self::$lookups = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes to plugin tables invalidate the local cache.
		$ok = $wpdb->delete( $name, $where );
		return false === $ok ? 0 : (int) $ok;
	}

	/**
	 * Insert or update a row based on a unique key.
	 *
	 * @param string $table  Table name without prefix.
	 * @param array  $data   Column => value.
	 * @param array  $unique Unique key columns.
	 * @return int Row id.
	 */
	public static function upsert( $table, array $data, array $unique ) {
		$where = array();
		foreach ( $unique as $column ) {
			if ( ! isset( $data[ $column ] ) ) {
				return self::insert( $table, $data );
			}
			$where[ $column ] = $data[ $column ];
		}
		$existing = self::get_row( $table, $where );
		if ( $existing ) {
			self::update( $table, $data, array( 'id' => (int) $existing['id'] ) );
			return (int) $existing['id'];
		}
		return self::insert( $table, $data );
	}

	/**
	 * Drop every plugin table (uninstall only).
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;
		foreach ( self::table_names() as $table ) {
			$name = self::table( $table );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $name ) );
		}
	}

	/**
	 * All plugin table names without prefix.
	 *
	 * @return string[]
	 */
	public static function table_names() {
		return array(
			'clients',
			'projects',
			'phases',
			'tasks',
			'updates',
			'attachments',
			'kpis',
			'kpi_readings',
			'events',
			'budgets',
			'snapshots',
			'access_links',
			'views',
			'nps',
			'templates',
			'activity_log',
			'tg_users',
			'api_keys',
		);
	}
}
