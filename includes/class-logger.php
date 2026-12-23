<?php
/**
 * Activity log and undo.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Records every change and can revert the last one.
 */
final class Logger {

	/**
	 * Table => model class map used by undo.
	 *
	 * @return array
	 */
	private static function models() {
		return array(
			'client'   => 'Masar\Models\Clients',
			'project'  => 'Masar\Models\Projects',
			'phase'    => 'Masar\Models\Phases',
			'task'     => 'Masar\Models\Tasks',
			'update'   => 'Masar\Models\Updates',
			'kpi'      => 'Masar\Models\Kpis',
			'reading'  => 'Masar\Models\Kpi_Readings',
			'event'    => 'Masar\Models\Events',
			'budget'   => 'Masar\Models\Budgets',
			// Snapshots are left out on purpose: a locked month must never change.
			'link'     => 'Masar\Models\Access_Links',
			'template' => 'Masar\Models\Templates',
		);
	}

	/**
	 * Write a log entry.
	 *
	 * @param string     $action      Action key, e.g. task.update.
	 * @param string     $object_type Object type.
	 * @param int        $object_id   Object id.
	 * @param array|null $before      Row before the change.
	 * @param array|null $after       Row after the change.
	 * @param string     $source      web, telegram, api, cron.
	 * @return int
	 */
	public static function record( $action, $object_type, $object_id, $before = null, $after = null, $source = '' ) {
		if ( ! $source ) {
			$source = self::current_source();
		}
		return DB::insert(
			'activity_log',
			array(
				'user_id'     => get_current_user_id(),
				'source'      => $source,
				'action'      => substr( (string) $action, 0, 60 ),
				'object_type' => substr( (string) $object_type, 0, 30 ),
				'object_id'   => (int) $object_id,
				'before_json' => null === $before ? null : wp_json_encode( $before ),
				'after_json'  => null === $after ? null : wp_json_encode( $after ),
				'undone'      => 0,
				'created_at'  => Helpers::now(),
			)
		);
	}

	/**
	 * Guess the current request source.
	 *
	 * @return string
	 */
	public static function current_source() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'api';
		}
		if ( did_action( 'masar_telegram_action' ) ) {
			return 'telegram';
		}
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		return 'web';
	}

	/**
	 * Revert one log entry.
	 *
	 * @param int $log_id Log row id.
	 * @return true|\WP_Error
	 */
	public static function undo( $log_id ) {
		$log = DB::get_row( 'activity_log', array( 'id' => (int) $log_id ) );
		if ( ! $log ) {
			return new \WP_Error( 'masar_undo_missing', __( 'That log entry no longer exists.', 'masar-client-portal' ) );
		}
		if ( (int) $log['undone'] ) {
			return new \WP_Error( 'masar_undo_done', __( 'That action was already undone.', 'masar-client-portal' ) );
		}
		$models = self::models();
		$type   = $log['object_type'];
		if ( ! isset( $models[ $type ] ) ) {
			return new \WP_Error( 'masar_undo_unsupported', __( 'That action cannot be undone.', 'masar-client-portal' ) );
		}
		$class  = $models[ $type ];
		$before = $log['before_json'] ? Helpers::json( $log['before_json'] ) : null;
		$after  = $log['after_json'] ? Helpers::json( $log['after_json'] ) : null;
		$id     = (int) $log['object_id'];

		if ( null === $before && null !== $after ) {
			$class::delete( $id );
		} elseif ( null !== $before && null === $after ) {
			$class::restore( $before );
		} elseif ( null !== $before ) {
			$class::update( $id, $before );
		} else {
			return new \WP_Error( 'masar_undo_empty', __( 'That action cannot be undone.', 'masar-client-portal' ) );
		}

		DB::update( 'activity_log', array( 'undone' => 1 ), array( 'id' => (int) $log_id ) );
		return true;
	}

	/**
	 * Most recent undoable entry for a user.
	 *
	 * @param int $user_id User id.
	 * @return array|null
	 */
	public static function last_undoable( $user_id = 0 ) {
		global $wpdb;
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$types   = array_keys( self::models() );
		$holders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The interpolated part is a list of placeholders, one per value.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE user_id = %d AND undone = 0 AND object_type IN ({$holders}) AND (before_json IS NOT NULL OR after_json IS NOT NULL) ORDER BY id DESC LIMIT 1", array_merge( array( DB::table( 'activity_log' ), $user_id ), $types ) ), ARRAY_A );
	}

	/**
	 * Whether the current user may undo a log entry.
	 *
	 * Managers may undo anything. Team members may undo only their own
	 * actions, and only on clients they are still assigned to.
	 *
	 * @param int $log_id Log id.
	 * @return bool
	 */
	public static function can_undo( $log_id ) {
		if ( Helpers::can_manage() ) {
			return true;
		}
		$log = DB::get_row( 'activity_log', array( 'id' => (int) $log_id ) );
		if ( ! $log || (int) $log['user_id'] !== get_current_user_id() ) {
			return false;
		}
		$client_id = self::entry_client_id( $log );
		return $client_id && Helpers::can_access_client( $client_id );
	}

	/**
	 * Recent entries.
	 *
	 * @param int $limit      Max rows.
	 * @param int $client_id  Optional client filter (resolves via object map).
	 * @param int $user_id    Optional user filter.
	 * @return array
	 */
	public static function recent( $limit = 50, $client_id = 0, $user_id = 0 ) {
		$where = $user_id ? array( 'user_id' => (int) $user_id ) : array();
		$rows  = DB::get_rows( 'activity_log', $where, 'id DESC', max( 1, (int) $limit ) );
		if ( $client_id ) {
			$rows = array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $client_id ) {
						return self::entry_client_id( $row ) === (int) $client_id;
					}
				)
			);
		}
		return $rows;
	}

	/**
	 * Resolve the client a log entry belongs to.
	 *
	 * @param array $row Log row.
	 * @return int
	 */
	public static function entry_client_id( $row ) {
		$type = isset( $row['object_type'] ) ? $row['object_type'] : '';
		$id   = isset( $row['object_id'] ) ? (int) $row['object_id'] : 0;
		if ( 'client' === $type ) {
			return $id;
		}
		$data = isset( $row['after_json'] ) && $row['after_json'] ? Helpers::json( $row['after_json'] ) : array();
		if ( empty( $data ) && isset( $row['before_json'] ) && $row['before_json'] ) {
			$data = Helpers::json( $row['before_json'] );
		}
		if ( isset( $data['client_id'] ) ) {
			return (int) $data['client_id'];
		}
		if ( 'project' === $type || 'phase' === $type ) {
			$project_id = isset( $data['project_id'] ) ? (int) $data['project_id'] : ( 'project' === $type ? $id : 0 );
			if ( $project_id ) {
				$project = Models\Projects::get( $project_id );
				return $project ? (int) $project['client_id'] : 0;
			}
		}
		if ( 'task' === $type && ! empty( $data['project_id'] ) ) {
			$project = Models\Projects::get( (int) $data['project_id'] );
			return $project ? (int) $project['client_id'] : 0;
		}
		return 0;
	}
}
