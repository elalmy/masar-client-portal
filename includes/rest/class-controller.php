<?php
/**
 * REST API.
 *
 * @package Masar
 */

namespace Masar\REST;

use Masar\Helpers;
use Masar\Models\Api_Keys;
use Masar\Models\Clients;
use Masar\Models\Events;
use Masar\Models\Kpi_Readings;
use Masar\Models\Kpis;
use Masar\Models\Projects;
use Masar\Models\Tasks;
use Masar\Models\Updates;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * masar/v1 endpoints authenticated with X-Masar-Key.
 */
final class Controller {

	/**
	 * Key row for the current request.
	 *
	 * @var array|null
	 */
	private static $key = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			'masar/v1',
			'/clients',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_clients' ),
				'permission_callback' => self::guard( 'read' ),
			)
		);

		register_rest_route(
			'masar/v1',
			'/clients/(?P<id>\d+)/tasks',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_tasks' ),
				'permission_callback' => self::guard( 'read' ),
				'args'                => array(
					'status' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			'masar/v1',
			'/tasks',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_task' ),
				'permission_callback' => self::guard( 'task_write' ),
			)
		);

		register_rest_route(
			'masar/v1',
			'/tasks/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( __CLASS__, 'update_task' ),
				'permission_callback' => self::guard( 'task_write' ),
			)
		);

		register_rest_route(
			'masar/v1',
			'/updates',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_update' ),
				'permission_callback' => self::guard( 'update_write' ),
			)
		);

		register_rest_route(
			'masar/v1',
			'/kpis/(?P<id>\d+)/readings',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_readings' ),
				'permission_callback' => self::guard( 'kpi_write' ),
			)
		);

		register_rest_route(
			'masar/v1',
			'/events',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_event' ),
				'permission_callback' => self::guard( array( 'task_write', 'update_write' ) ),
			)
		);
	}

	/**
	 * Build a permission callback for a scope.
	 *
	 * @param string|array $scopes Required scopes, any of them.
	 * @return callable
	 */
	private static function guard( $scopes ) {
		$scopes = (array) $scopes;
		return static function ( WP_REST_Request $request ) use ( $scopes ) {
			$key = self::authenticate( $request );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$granted = Api_Keys::scope_list( $key );
			foreach ( $scopes as $scope ) {
				if ( in_array( $scope, $granted, true ) ) {
					self::$key = $key;
					return true;
				}
			}
			return new WP_Error(
				'masar_insufficient_scope',
				__( 'This key is missing the required scope.', 'masar-client-portal' ),
				array( 'status' => 403 )
			);
		};
	}

	/**
	 * Validate the presented key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	private static function authenticate( WP_REST_Request $request ) {
		$key = $request->get_header( 'x_masar_key' );
		if ( ! $key ) {
			return new WP_Error( 'masar_missing_key', __( 'Send an X-Masar-Key header.', 'masar-client-portal' ), array( 'status' => 401 ) );
		}
		$row = Api_Keys::verify( $key );
		if ( ! $row ) {
			return new WP_Error( 'masar_invalid_key', __( 'That key is invalid or revoked.', 'masar-client-portal' ), array( 'status' => 403 ) );
		}
		return $row;
	}

	/**
	 * Whether the key may reach a client.
	 *
	 * @param int $client_id Client id.
	 * @return true|WP_Error
	 */
	private static function check_client( $client_id ) {
		$client_id = (int) $client_id;
		if ( $client_id <= 0 ) {
			return new WP_Error( 'masar_client_required', __( 'A client_id is required.', 'masar-client-portal' ), array( 'status' => 400 ) );
		}
		$client = Clients::get( $client_id );
		if ( ! $client ) {
			return new WP_Error( 'masar_client_missing', __( 'That client does not exist.', 'masar-client-portal' ), array( 'status' => 404 ) );
		}
		if ( self::$key && (int) self::$key['client_id'] > 0 && (int) self::$key['client_id'] !== $client_id ) {
			return new WP_Error( 'masar_client_scope', __( 'This key is limited to another client.', 'masar-client-portal' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET /clients.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_clients( WP_REST_Request $request ) {
		$where = array();
		if ( self::$key && (int) self::$key['client_id'] > 0 ) {
			$where['id'] = (int) self::$key['client_id'];
		}
		$out = array();
		foreach ( Clients::all( $where, 'name ASC' ) as $client ) {
			$progress = Clients::progress( (int) $client['id'] );
			$out[]    = array(
				'id'       => (int) $client['id'],
				'name'     => $client['name'],
				'status'   => $client['status'],
				'health'   => $client['health'],
				'currency' => $client['currency'],
				'progress' => (int) $progress['percent'],
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * GET /clients/{id}/tasks.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_tasks( WP_REST_Request $request ) {
		$client_id = (int) $request['id'];
		$allowed   = self::check_client( $client_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$status = $request->get_param( 'status' );
		$out    = array();
		foreach ( Projects::for_client( $client_id ) as $project ) {
			foreach ( Tasks::for_project( (int) $project['id'] ) as $task ) {
				if ( $status && $task['status'] !== $status ) {
					continue;
				}
				$out[] = self::task_payload( $task );
			}
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /tasks.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_task( WP_REST_Request $request ) {
		$client_id = (int) $request->get_param( 'client_id' );
		$allowed   = self::check_client( $client_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$title = sanitize_text_field( (string) $request->get_param( 'title' ) );
		if ( '' === $title ) {
			return new WP_Error( 'masar_task_title', __( 'A title is required.', 'masar-client-portal' ), array( 'status' => 400 ) );
		}

		$project_id = (int) $request->get_param( 'project_id' );
		$phase_id   = (int) $request->get_param( 'phase_id' );
		if ( ! $project_id ) {
			$project = Clients::primary_project( $client_id );
			$project_id = $project ? (int) $project['id'] : 0;
		}
		$project = Projects::get( $project_id );
		if ( ! $project || (int) $project['client_id'] !== $client_id ) {
			return new WP_Error( 'masar_task_project', __( 'That project does not belong to the client.', 'masar-client-portal' ), array( 'status' => 400 ) );
		}

		$task_id = Tasks::create(
			array(
				'project_id'  => $project_id,
				'phase_id'    => self::phase_in_project( $phase_id, $project_id ),
				'title'       => $title,
				'description' => sanitize_textarea_field( (string) $request->get_param( 'description' ) ),
				'lane'        => sanitize_key( (string) $request->get_param( 'lane' ) ),
				'visibility'  => sanitize_key( (string) $request->get_param( 'visibility' ) ),
				'scope_type'  => sanitize_key( (string) $request->get_param( 'scope_type' ) ),
				'due_date'    => (string) $request->get_param( 'due_date' ),
				'status'      => 'planned',
			),
			'api'
		);

		$task = Tasks::get( $task_id );
		return rest_ensure_response( self::task_payload( $task ) );
	}

	/**
	 * PATCH /tasks/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_task( WP_REST_Request $request ) {
		$task_id = (int) $request['id'];
		$task    = Tasks::get( $task_id );
		if ( ! $task ) {
			return new WP_Error( 'masar_task_missing', __( 'Task not found.', 'masar-client-portal' ), array( 'status' => 404 ) );
		}
		$allowed = self::check_client( Tasks::client_id( $task_id ) );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$fields = array();
		foreach ( array( 'title', 'description', 'lane', 'visibility', 'scope_type', 'due_date' ) as $field ) {
			$value = $request->get_param( $field );
			if ( null !== $value ) {
				$fields[ $field ] = $value;
			}
		}
		if ( ! empty( $fields ) ) {
			Tasks::save( $task_id, $fields, 'api' );
		}

		$status = $request->get_param( 'status' );
		if ( $status ) {
			Tasks::set_status( $task_id, sanitize_key( (string) $status ), 'api' );
		}

		return rest_ensure_response( self::task_payload( Tasks::get( $task_id ) ) );
	}

	/**
	 * POST /updates.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_update( WP_REST_Request $request ) {
		$client_id = (int) $request->get_param( 'client_id' );
		$allowed   = self::check_client( $client_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$title = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$body  = sanitize_textarea_field( (string) $request->get_param( 'body' ) );
		if ( '' === $title && '' === $body ) {
			return new WP_Error( 'masar_update_empty', __( 'Send a title or a body.', 'masar-client-portal' ), array( 'status' => 400 ) );
		}

		$update_id = Updates::create(
			array(
				'client_id'  => $client_id,
				'project_id' => self::project_of_client( (int) $request->get_param( 'project_id' ), $client_id ),
				'task_id'    => ( Tasks::client_id( (int) $request->get_param( 'task_id' ) ) === $client_id ) ? (int) $request->get_param( 'task_id' ) : 0,
				'type'       => sanitize_key( (string) $request->get_param( 'type' ) ),
				'visibility' => sanitize_key( (string) $request->get_param( 'visibility' ) ),
				'title'      => $title,
				'body'       => $body,
				'meta'       => wp_json_encode( (array) $request->get_param( 'meta' ) ),
			),
			'api'
		);

		return rest_ensure_response(
			array(
				'id'      => (int) $update_id,
				'created' => (bool) $update_id,
			)
		);
	}

	/**
	 * POST /kpis/{id}/readings, single or batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_readings( WP_REST_Request $request ) {
		$kpi_id = (int) $request['id'];
		$kpi    = Kpis::get( $kpi_id );
		if ( ! $kpi ) {
			return new WP_Error( 'masar_kpi_missing', __( 'KPI not found.', 'masar-client-portal' ), array( 'status' => 404 ) );
		}
		$allowed = self::check_client( (int) $kpi['client_id'] );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$body = $request->get_json_params();

		if ( is_array( $body ) && isset( $body['readings'] ) && is_array( $body['readings'] ) ) {
			// {"readings":[{"date":"...","value":1}]}
			$rows = $body['readings'];
		} elseif ( is_array( $body ) && isset( $body[0] ) && is_array( $body[0] ) ) {
			// [{"date":"...","value":1},{"date":"...","value":2}]
			$rows = $body;
		} elseif ( is_array( $body ) && ( isset( $body['date'] ) || isset( $body['value'] ) ) ) {
			// {"date":"...","value":1}
			$rows = array( $body );
		} else {
			$batch = $request->get_param( 'readings' );
			$rows  = is_array( $batch ) ? $batch : array( array( 'date' => $request->get_param( 'date' ), 'value' => $request->get_param( 'value' ) ) );
		}

		if ( count( $rows ) > 1000 ) {
			return new WP_Error( 'masar_readings_too_many', __( 'Send at most 1000 readings per request.', 'masar-client-portal' ), array( 'status' => 413 ) );
		}

		$saved  = array();
		$errors = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$date  = isset( $row['date'] ) ? $row['date'] : '';
			$value = isset( $row['value'] ) ? $row['value'] : '';
			$result = Kpi_Readings::upsert( $kpi_id, $date, $value, 'api' );
			if ( is_wp_error( $result ) ) {
				$errors[] = array(
					'date'    => $date,
					'message' => $result->get_error_message(),
				);
				continue;
			}
			$saved[] = array(
				'id'    => (int) $result,
				'date'  => Helpers::sanitize_date( $date ),
				'value' => (float) $value,
			);
		}

		if ( empty( $saved ) && ! empty( $errors ) ) {
			return new WP_Error( 'masar_readings_failed', __( 'No reading could be saved.', 'masar-client-portal' ), array( 'status' => 400, 'errors' => $errors ) );
		}

		return rest_ensure_response(
			array(
				'saved'  => $saved,
				'errors' => $errors,
			)
		);
	}

	/**
	 * POST /events.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_event( WP_REST_Request $request ) {
		$client_id = (int) $request->get_param( 'client_id' );
		$allowed   = self::check_client( $client_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$label = sanitize_text_field( (string) $request->get_param( 'label' ) );
		if ( '' === $label ) {
			return new WP_Error( 'masar_event_label', __( 'A label is required.', 'masar-client-portal' ), array( 'status' => 400 ) );
		}

		$event_id = Events::create(
			array(
				'client_id'   => $client_id,
				'project_id'  => self::project_of_client( (int) $request->get_param( 'project_id' ), $client_id ),
				'label'       => $label,
				'event_date'  => (string) $request->get_param( 'event_date' ),
				'description' => sanitize_textarea_field( (string) $request->get_param( 'description' ) ),
				'visibility'  => sanitize_key( (string) $request->get_param( 'visibility' ) ),
			),
			'api'
		);

		return rest_ensure_response(
			array(
				'id'      => (int) $event_id,
				'created' => (bool) $event_id,
			)
		);
	}

	/**
	 * Keep a project id only when it belongs to the client.
	 *
	 * @param int $project_id Project id.
	 * @param int $client_id  Client id.
	 * @return int
	 */
	private static function project_of_client( $project_id, $client_id ) {
		$project = $project_id ? Projects::get( (int) $project_id ) : null;
		return ( $project && (int) $project['client_id'] === (int) $client_id ) ? (int) $project_id : 0;
	}

	/**
	 * Keep a phase id only when it belongs to the project.
	 *
	 * @param int $phase_id   Phase id.
	 * @param int $project_id Project id.
	 * @return int
	 */
	private static function phase_in_project( $phase_id, $project_id ) {
		$phase = $phase_id ? \Masar\Models\Phases::get( (int) $phase_id ) : null;
		return ( $phase && (int) $phase['project_id'] === (int) $project_id ) ? (int) $phase_id : 0;
	}

	/**
	 * Public task shape.
	 *
	 * @param array|null $task Task row.
	 * @return array
	 */
	private static function task_payload( $task ) {
		if ( ! $task ) {
			return array();
		}
		return array(
			'id'         => (int) $task['id'],
			'project_id' => (int) $task['project_id'],
			'phase_id'   => (int) $task['phase_id'],
			'title'      => $task['title'],
			'status'     => $task['status'],
			'lane'       => $task['lane'],
			'visibility' => $task['visibility'],
			'scope_type' => $task['scope_type'],
			'due_date'   => $task['due_date'],
			'is_current' => (int) $task['is_current'],
		);
	}
}
