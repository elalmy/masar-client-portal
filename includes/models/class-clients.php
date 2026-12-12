<?php
/**
 * Clients model.
 *
 * @package Masar
 */

namespace Masar\Models;

use Masar\DB;
use Masar\Helpers;
use Masar\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Client records and derived progress data.
 */
final class Clients extends Model {

	protected static $table    = 'clients';
	protected static $log_type = 'client';

	protected static $casts = array(
		'name'                => 'text',
		'slug'                => 'slug',
		'logo_attachment_id'  => 'int',
		'contact_name'        => 'text',
		'contact_email'       => 'email',
		'currency'            => 'text',
		'portal_language'     => 'key',
		'portal_theme'        => 'key',
		'brand_primary'       => 'text',
		'brand_accent'        => 'text',
		'health'              => 'key',
		'health_reason'       => 'textarea',
		'scope_text'          => 'textarea',
		'notify_client_email' => 'bool',
		'weekly_report'       => 'bool',
		'upload_dir'          => 'key',
		'is_demo'             => 'bool',
		'status'              => 'key',
	);

	/**
	 * All clients ordered by name.
	 *
	 * @param array $where Filters.
	 * @return array
	 */
	public static function all( array $where = array(), $order = 'name ASC', $limit = 0 ) {
		return parent::all( $where, $order, $limit );
	}

	/**
	 * Create a client with defaults and a unique slug.
	 *
	 * @param array  $data   Column values.
	 * @param string $source Request source.
	 * @return int
	 */
	public static function create( array $data, $source = '' ) {
		if ( empty( $data['slug'] ) && ! empty( $data['name'] ) ) {
			$data['slug'] = sanitize_title( $data['name'] );
		}
		$data['slug']            = self::unique_slug( $data['slug'] ? $data['slug'] : 'client' );
		$data['portal_language'] = ! empty( $data['portal_language'] ) ? $data['portal_language'] : Settings::get( 'default_language', 'ar' );
		$data['currency']        = ! empty( $data['currency'] ) ? $data['currency'] : 'EGP';
		$data['health']          = ! empty( $data['health'] ) ? $data['health'] : 'green';
		$data['status']          = ! empty( $data['status'] ) ? $data['status'] : 'active';
		return parent::create( $data, $source );
	}

	/**
	 * Make a slug unique.
	 *
	 * @param string $slug Base slug.
	 * @return string
	 */
	public static function unique_slug( $slug ) {
		$slug = $slug ? $slug : 'client';
		$try  = $slug;
		$i    = 2;
		while ( DB::get_row( 'clients', array( 'slug' => $try ) ) ) {
			$try = $slug . '-' . $i;
			++$i;
			if ( $i > 500 ) {
				$try = $slug . '-' . wp_generate_password( 4, false );
				break;
			}
		}
		return $try;
	}

	/**
	 * First active project for a client.
	 *
	 * @param int $client_id Client id.
	 * @return array|null
	 */
	public static function primary_project( $client_id ) {
		$projects = Projects::for_client( $client_id );
		foreach ( $projects as $project ) {
			if ( 'active' === $project['status'] ) {
				return $project;
			}
		}
		return $projects ? $projects[0] : null;
	}

	/**
	 * The phase currently being worked on.
	 *
	 * @param int $project_id Project id.
	 * @return array|null
	 */
	public static function current_phase( $project_id ) {
		$phases = Phases::for_project( $project_id );
		foreach ( $phases as $phase ) {
			if ( 'active' === $phase['status'] ) {
				return $phase;
			}
		}
		foreach ( $phases as $phase ) {
			if ( 'done' !== $phase['status'] ) {
				return $phase;
			}
		}
		return $phases ? $phases[ count( $phases ) - 1 ] : null;
	}

	/**
	 * Progress data for a client.
	 *
	 * @param int  $client_id   Client id.
	 * @param bool $public_only Count public tasks only.
	 * @return array
	 */
	public static function progress( $client_id, $public_only = false ) {
		$client  = self::get( $client_id );
		$project = self::primary_project( $client_id );
		$phase   = $project ? self::current_phase( (int) $project['id'] ) : null;

		$total = 0;
		$done  = 0;
		if ( $phase ) {
			$tasks = Tasks::for_phase( (int) $phase['id'], $public_only );
			$total = count( $tasks );
			foreach ( $tasks as $task ) {
				if ( 'done' === $task['status'] ) {
					++$done;
				}
			}
		}

		return array(
			'client'  => $client,
			'project' => $project,
			'phase'   => $phase,
			'total'   => $total,
			'done'    => $done,
			'percent' => $total > 0 ? (int) round( ( $done / $total ) * 100 ) : 0,
		);
	}

	/**
	 * Counters used by the dashboard.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	public static function stats( $client_id ) {
		$progress = self::progress( $client_id );
		$project  = $progress['project'];

		$overdue = 0;
		$waiting = 0;
		$today   = 0;
		if ( $project ) {
			$tasks = Tasks::for_project( (int) $project['id'] );
			foreach ( $tasks as $task ) {
				if ( 'done' === $task['status'] ) {
					continue;
				}
				if ( ! empty( $task['due_date'] ) && $task['due_date'] < Helpers::today() ) {
					++$overdue;
				}
				if ( 'waiting_client' === $task['status'] ) {
					++$waiting;
				}
				if ( ! empty( $task['due_date'] ) && $task['due_date'] === Helpers::today() ) {
					++$today;
				}
			}
		}

		return array(
			'progress' => $progress['percent'],
			'phase'    => $progress['phase'],
			'overdue'  => $overdue,
			'waiting'  => $waiting,
			'today'    => $today,
		);
	}

	/**
	 * Client name for display.
	 *
	 * @param int $client_id Client id.
	 * @return string
	 */
	public static function name( $client_id ) {
		$client = self::get( $client_id );
		return $client ? $client['name'] : '';
	}

	/**
	 * Clients assigned to a user id.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public static function for_user( $user_id ) {
		$ids = Helpers::assigned_client_ids( $user_id );
		if ( empty( $ids ) ) {
			return array();
		}
		return DB::get_rows( 'clients', array( 'id' => $ids ), 'name ASC' );
	}
}
