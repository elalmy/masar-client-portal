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
	 * Build a WHERE clause from an associative array.
	 *
	 * @param array $where Column => value pairs.
	 * @return array{0:string,1:array}
	 */
	public static function where_sql( array $where ) {
		$parts = array();
		$args  = array();

		foreach ( $where as $key => $value ) {
			if ( ! preg_match( '/^[a-z0-9_]+$/', (string) $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				if ( empty( $value ) ) {
					return array( '1=0', array() );
				}
				$holders = array();
				foreach ( $value as $item ) {
					$holders[] = is_int( $item ) ? '%d' : '%s';
					$args[]    = $item;
				}
				$parts[] = $key . ' IN (' . implode( ', ', $holders ) . ')';
			} elseif ( null === $value ) {
				$parts[] = $key . ' IS NULL';
			} else {
				$parts[] = $key . ' = ' . ( is_int( $value ) ? '%d' : '%s' );
				$args[]  = $value;
			}
		}

		return array( $parts ? implode( ' AND ', $parts ) : '1=1', $args );
	}

	/**
	 * Run a prepared query and return rows.
	 *
	 * @param string $sql  Query with placeholders. Table names may be interpolated.
	 * @param array  $args Placeholder values.
	 * @return array
	 */
	public static function get_results( $sql, $args = array() ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Query built by this class from whitelisted column names.
		$query = $args ? $wpdb->prepare( $sql, $args ) : $sql;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $query, ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Run a prepared query and return one row.
	 *
	 * @param string $sql  Query.
	 * @param array  $args Values.
	 * @return array|null
	 */
	public static function get_row_sql( $sql, $args = array() ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$query = $args ? $wpdb->prepare( $sql, $args ) : $sql;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $query, ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Run a prepared query and return a single value.
	 *
	 * @param string $sql  Query.
	 * @param array  $args Values.
	 * @return string|null
	 */
	public static function get_var( $sql, $args = array() ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$query = $args ? $wpdb->prepare( $sql, $args ) : $sql;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_var( $query );
	}

	/**
	 * Fetch one row by column values.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @param string $order Order clause, already safe.
	 * @return array|null
	 */
	public static function get_row( $table, array $where, $order = '' ) {
		list( $sql_where, $args ) = self::where_sql( $where );
		$name                     = self::table( $table );
		$sql                      = "SELECT * FROM {$name} WHERE {$sql_where}";
		if ( $order ) {
			$sql .= ' ORDER BY ' . $order;
		}
		$sql .= ' LIMIT 1';
		return self::get_row_sql( $sql, $args );
	}

	/**
	 * Fetch rows by column values.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @param string $order Order clause, already safe.
	 * @param int    $limit Max rows, 0 for no limit.
	 * @return array
	 */
	public static function get_rows( $table, array $where = array(), $order = '', $limit = 0 ) {
		list( $sql_where, $args ) = self::where_sql( $where );
		$name                     = self::table( $table );
		$sql                      = "SELECT * FROM {$name} WHERE {$sql_where}";
		if ( $order ) {
			$sql .= ' ORDER BY ' . $order;
		}
		if ( $limit > 0 ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		return self::get_results( $sql, $args );
	}

	/**
	 * Count rows by column values.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $where Column => value.
	 * @return int
	 */
	public static function count( $table, array $where = array() ) {
		list( $sql_where, $args ) = self::where_sql( $where );
		$name                     = self::table( $table );
		$sql                      = "SELECT COUNT(*) FROM {$name} WHERE {$sql_where}";
		return (int) self::get_var( $sql, $args );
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
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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
			$wpdb->query( "DROP TABLE IF EXISTS {$name}" );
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
