<?php
/**
 * Import and export.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Exports and imports the Masar tables as JSON.
 */
final class Import_Export {

	/**
	 * Tables in insert order.
	 *
	 * @var array
	 */
	private static $tables = array(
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
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Actions run through the Tools screen.
	}


	/**
	 * Ids of rows whose column matches one of the given values.
	 *
	 * @param string $table  Table name without prefix.
	 * @param string $column Column name.
	 * @param array  $values Values, cast to int.
	 * @return int[]
	 */
	private static function ids_in( $table, $column, array $values ) {
		$values = array_values( array_filter( array_map( 'intval', $values ) ) );
		if ( empty( $values ) ) {
			return array();
		}

		return array_map( 'intval', array_column( DB::get_rows( $table, array( $column => $values ) ), 'id' ) );
	}

	/**
	 * Export everything, or one client with its children.
	 *
	 * @param int $client_id Client id, 0 for everything.
	 * @return array
	 */
	public static function export( $client_id = 0 ) {
		global $wpdb;
		$client_id = (int) $client_id;
		$out       = array(
			'plugin'      => 'masar-client-portal',
			'version'     => MASAR_VERSION,
			'db_version'  => MASAR_DB_VERSION,
			'exported_at' => Helpers::now(),
			'site'        => home_url(),
			'scope'       => $client_id ? 'client' : 'all',
			'tables'      => array(),
		);

		$ids = array();

		if ( $client_id ) {
			$projects = self::ids_in( 'projects', 'client_id', array( $client_id ) );
			$phases   = self::ids_in( 'phases', 'project_id', $projects );
			$tasks    = self::ids_in( 'tasks', 'project_id', $projects );
			$updates  = self::ids_in( 'updates', 'client_id', array( $client_id ) );
			$kpis     = self::ids_in( 'kpis', 'client_id', array( $client_id ) );
			$links    = self::ids_in( 'access_links', 'client_id', array( $client_id ) );

			$ids = array(
				'clients'      => array( (int) $client_id ),
				'projects'     => $projects,
				'phases'       => $phases,
				'tasks'        => $tasks,
				'updates'      => $updates,
				'kpis'         => $kpis,
				'kpi_readings' => self::ids_in( 'kpi_readings', 'kpi_id', $kpis ),
				'events'       => self::ids_in( 'events', 'client_id', array( $client_id ) ),
				'budgets'      => self::ids_in( 'budgets', 'project_id', $projects ),
				'snapshots'    => self::ids_in( 'snapshots', 'client_id', array( $client_id ) ),
				'access_links' => $links,
				'views'        => self::ids_in( 'views', 'access_link_id', $links ),
				'nps'          => self::ids_in( 'nps', 'client_id', array( $client_id ) ),
				'attachments'  => array_values( array_unique( array_merge( self::ids_in( 'attachments', 'task_id', $tasks ), self::ids_in( 'attachments', 'update_id', $updates ) ) ) ),
				'templates'    => array(),
			);
		}

		foreach ( self::$tables as $table ) {
			$full = $wpdb->prefix . 'masar_' . $table;
			if ( $client_id ) {
				if ( empty( $ids[ $table ] ) ) {
					$out['tables'][ $table ] = array();
					continue;
				}
				$rows = DB::get_rows( $table, array( 'id' => $ids[ $table ] ), 'id ASC' );
			} else {
				$rows = DB::get_rows( $table, array(), 'id ASC' );
			}
			$out['tables'][ $table ] = is_array( $rows ) ? $rows : array();
		}

		return $out;
	}

	/**
	 * Import a JSON export.
	 *
	 * @param array $data Decoded export.
	 * @return array
	 */
	public static function import( array $data ) {
		global $wpdb;

		if ( empty( $data['plugin'] ) || 'masar-client-portal' !== $data['plugin'] || empty( $data['tables'] ) || ! is_array( $data['tables'] ) ) {
			return array(
				'created' => 0,
				'skipped' => 0,
			);
		}

		$created = 0;
		$skipped = 0;

		foreach ( self::$tables as $table ) {
			if ( empty( $data['tables'][ $table ] ) || ! is_array( $data['tables'][ $table ] ) ) {
				continue;
			}
			$full = $wpdb->prefix . 'masar_' . $table;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
			$cols = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $full ) );
			if ( empty( $cols ) ) {
				$cols = array();
			}
			foreach ( $data['tables'][ $table ] as $row ) {
				if ( ! is_array( $row ) ) {
					$skipped++;
					continue;
				}
				$row = array_intersect_key( $row, array_flip( $cols ) );
				if ( empty( $row ) ) {
					$skipped++;
					continue;
				}
				if ( ! empty( $row['id'] ) ) {
					$exists = DB::get_row( $table, array( 'id' => (int) $row['id'] ) );
					if ( $exists ) {
						$skipped++;
						continue;
					}
				}
				$result = DB::insert( $table, array_map( array( __CLASS__, 'clean_value' ), $row ) );
				if ( $result ) {
					$created++;
				} else {
					$skipped++;
				}
			}
		}

		return array(
			'created' => $created,
			'skipped' => $skipped,
		);
	}

	/**
	 * Sanitize one imported column. JSON columns are cleaned value by value.
	 *
	 * @param mixed $value Raw value from the file.
	 * @return mixed
	 */
	private static function clean_value( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return wp_json_encode( Helpers::sanitize_deep( $value ) );
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		$decoded = json_decode( $value, true );

		return is_array( $decoded ) ? wp_json_encode( Helpers::sanitize_deep( $decoded ) ) : sanitize_textarea_field( $value );
	}
}
