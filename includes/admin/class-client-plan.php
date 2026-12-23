<?php
/**
 * Plan tab: projects, phases and the Now/Next/Later board.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Phases;
use Masar\Models\Projects;
use Masar\Models\Tasks;
use Masar\Models\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Plan board.
 */
final class Client_Plan {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		$projects  = Projects::for_client( $client_id );
		$templates = Templates::all();

		echo '<div class="masar-project-options">';
		echo '<details class="masar-panel"' . ( empty( $projects ) ? ' open' : '' ) . '><summary>＋ ' . esc_html__( 'Apply a template', 'masar-client-portal' ) . '</summary>';
		UI::form_open( 'template_apply', array( 'client_id' => $client_id ), 'masar-inline-form' );
		$options = array();
		foreach ( $templates as $template ) {
			$options[ (int) $template['id'] ] = $template['name'];
		}
		UI::select( 'template_id', $options, 0 );
		UI::input( 'start_date', Helpers::today(), 'date', array( 'class' => 'small-text' ) );
		UI::submit( __( 'Create project from template', 'masar-client-portal' ), 'button' );
		UI::form_close();
		echo '</details>';
		echo '<details class="masar-panel"><summary>＋ ' . esc_html__( 'Add a project', 'masar-client-portal' ) . '</summary>';
		UI::form_open( 'project_save', array( 'client_id' => $client_id ), 'masar-inline-form' );
		UI::input( 'title', '', 'text', array( 'placeholder' => __( 'Project title', 'masar-client-portal' ), 'required' => true ) );
		UI::select( 'type', Helpers::project_types(), 'other' );
		UI::input( 'start_date', Helpers::today(), 'date', array( 'class' => 'small-text' ) );
		UI::input( 'end_date', '', 'date', array( 'class' => 'small-text' ) );
		UI::submit( __( 'Add project', 'masar-client-portal' ), 'button' );
		UI::form_close();
		echo '</details></div>';

		if ( empty( $projects ) ) {
			UI::empty_state( __( 'No projects yet. Apply a template or add a project.', 'masar-client-portal' ) );
			return;
		}

		foreach ( $projects as $project ) {
			self::render_project( $client, $project );
		}
	}

	/**
	 * One project with phases and the board.
	 *
	 * @param array $client  Client row.
	 * @param array $project Project row.
	 * @return void
	 */
	public static function render_project( array $client, array $project ) {
		$project_id = (int) $project['id'];
		$phases     = Phases::for_project( $project_id );
		$tasks      = Tasks::for_project( $project_id );
		$lanes      = Tasks::by_lane( $tasks );
		$assignees  = Helpers::team_options();
		$phase_opts = array( 0 => __( '— No phase —', 'masar-client-portal' ) );
		foreach ( $phases as $phase ) {
			$phase_opts[ (int) $phase['id'] ] = $phase['title'];
		}

		echo '<div class="masar-panel masar-project" data-project="' . esc_attr( $project_id ) . '">';
		echo '<div class="masar-panel-head">';
		echo '<h2>' . esc_html( $project['title'] ) . '</h2>';
		echo '<span class="description">';
		echo esc_html( Helpers::label( Helpers::project_types(), $project['type'] ) . ' · ' . Helpers::date( $project['start_date'] ) . ' → ' . Helpers::date( $project['end_date'] ) );
		echo '</span>';
		UI::form_open( 'project_delete', array( 'client_id' => (int) $client['id'], 'project_id' => $project_id ), 'masar-inline-form masar-danger' );
		UI::submit( __( 'Delete project', 'masar-client-portal' ), 'button-link-delete' );
		UI::form_close();
		echo '</div>';

		echo '<details class="masar-phase-box"><summary>' . esc_html__( 'Phases and sprints', 'masar-client-portal' ) . '</summary>';
		if ( $phases ) {
			echo '<table class="widefat striped masar-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Phase', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Dates', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Status', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Progress', 'masar-client-portal' ) . '</th>';
			echo '<th></th>';
			echo '</tr></thead><tbody>';
			foreach ( $phases as $phase ) {
				$progress = Phases::progress( (int) $phase['id'] );
				echo '<tr>';
				echo '<td><strong>' . esc_html( $phase['title'] ) . '</strong></td>';
				echo '<td>' . esc_html( Helpers::date( $phase['start_date'] ) . ' → ' . Helpers::date( $phase['end_date'] ) ) . '</td>';
				echo '<td>';
				UI::form_open( 'phase_status', array( 'client_id' => (int) $client['id'], 'phase_id' => (int) $phase['id'] ), 'masar-inline-form' );
				UI::select(
					'status',
					array(
						'planned' => __( 'Planned', 'masar-client-portal' ),
						'active'  => __( 'Active', 'masar-client-portal' ),
						'done'    => __( 'Done', 'masar-client-portal' ),
					),
					$phase['status']
				);
				UI::submit( __( 'Set', 'masar-client-portal' ), 'button button-small' );
				UI::form_close();
				echo '</td>';
				echo '<td>' . esc_html( Helpers::number( $progress['done'] ) . '/' . Helpers::number( $progress['total'] ) ) . '</td>';
				echo '<td>';
				UI::form_open( 'phase_delete', array( 'client_id' => (int) $client['id'], 'phase_id' => (int) $phase['id'] ), 'masar-inline-form masar-danger' );
				UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
				UI::form_close();
				echo '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		} else {
			UI::empty_state( __( 'No phases yet.', 'masar-client-portal' ) );
		}

		UI::form_open( 'phase_save', array( 'client_id' => (int) $client['id'], 'project_id' => $project_id ), 'masar-inline-form' );
		UI::input( 'title', '', 'text', array( 'placeholder' => __( 'Phase title', 'masar-client-portal' ), 'required' => true ) );
		UI::input( 'start_date', '', 'date', array( 'class' => 'small-text' ) );
		UI::input( 'end_date', '', 'date', array( 'class' => 'small-text' ) );
		UI::submit( __( 'Add phase', 'masar-client-portal' ), 'button' );
		UI::form_close();
		echo '</details>';

		echo '<a class="button masar-jump" href="#masar-add-' . esc_attr( $project_id ) . '">' . esc_html__( 'Add a task', 'masar-client-portal' ) . '</a>';
		echo '<div class="masar-board">';
		foreach ( Helpers::lanes() as $lane_key => $lane_label ) {
			echo '<div class="masar-lane-box">';
			echo '<h3>' . esc_html( $lane_label ) . '</h3>';
			echo '<ul class="masar-lane-list" data-lane="' . esc_attr( $lane_key ) . '" data-project="' . esc_attr( $project_id ) . '">';
			if ( empty( $lanes[ $lane_key ] ) ) {
				echo '<li class="masar-lane-empty">' . esc_html__( 'Drop tasks here', 'masar-client-portal' ) . '</li>';
			}
			foreach ( $lanes[ $lane_key ] as $task ) {
				self::render_task( $client, $project, $task, $phase_opts, $assignees );
			}
			echo '</ul>';
			echo '</div>';
		}
		echo '</div>';

		echo '<details class="masar-add-task" id="masar-add-' . esc_attr( $project_id ) . '"><summary>' . esc_html__( 'Add a task', 'masar-client-portal' ) . '</summary>';
		UI::form_open( 'task_save', array( 'client_id' => (int) $client['id'], 'project_id' => $project_id ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Title', 'masar-client-portal' ),
			static function () {
				UI::input( 'title', '', 'text', array( 'required' => true ) );
			}
		);
		UI::row(
			__( 'Description', 'masar-client-portal' ),
			static function () {
				UI::textarea( 'description', '', 3 );
			}
		);
		UI::row(
			__( 'Phase', 'masar-client-portal' ),
			static function () use ( $phase_opts ) {
				UI::select( 'phase_id', $phase_opts, 0 );
			}
		);
		UI::row(
			__( 'Lane', 'masar-client-portal' ),
			static function () {
				UI::select( 'lane', Helpers::lanes(), 'next' );
			}
		);
		UI::row(
			__( 'Status', 'masar-client-portal' ),
			static function () {
				UI::select( 'status', Helpers::task_statuses(), 'planned' );
			}
		);
		UI::row(
			__( 'Visibility', 'masar-client-portal' ),
			static function () {
				UI::select( 'visibility', Helpers::visibilities(), 'public' );
			},
			__( 'Internal tasks never appear in the portal.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Scope', 'masar-client-portal' ),
			static function () {
				UI::select( 'scope_type', Helpers::scope_types(), 'in_scope' );
			}
		);
		UI::row(
			__( 'Due date', 'masar-client-portal' ),
			static function () {
				UI::input( 'due_date', '', 'date', array( 'class' => 'small-text' ) );
			}
		);
		UI::row(
			__( 'Recurrence', 'masar-client-portal' ),
			static function () {
				UI::select( 'recurrence', Helpers::recurrences(), 'none' );
			}
		);
		UI::row(
			__( 'Assignee', 'masar-client-portal' ),
			static function () use ( $assignees ) {
				UI::select( 'assignee_user_id', $assignees, 0 );
			}
		);
		echo '</tbody></table>';
		\Masar\Workspace::task_fields();
		UI::submit( __( 'Add task', 'masar-client-portal' ) );
		UI::form_close();
		echo '</details>';

		echo '</div>';
	}

	/**
	 * One task row.
	 *
	 * @param array $client    Client row.
	 * @param array $project   Project row.
	 * @param array $task      Task row.
	 * @param array $phase_opts Phase options.
	 * @param array $assignees Assignee options.
	 * @return void
	 */
	private static function render_task( array $client, array $project, array $task, array $phase_opts, array $assignees ) {
		$task_id  = (int) $task['id'];
		$overdue  = Helpers::days_overdue( $task['due_date'] );
		$classes  = 'masar-task-row';
		if ( $overdue && 'done' !== $task['status'] ) {
			$classes .= ' is-overdue';
		}
		if ( ! empty( $task['is_current'] ) ) {
			$classes .= ' is-current';
		}

		echo '<li id="masar-task-' . esc_attr( $task_id ) . '" class="' . esc_attr( $classes ) . '" data-task-id="' . esc_attr( $task_id ) . '">';
		echo '<span class="masar-drag" aria-hidden="true">⋮⋮</span>';
		echo '<div class="masar-task-body">';
		echo '<strong class="masar-task-title">' . esc_html( $task['title'] ) . '</strong>';
		echo '<div class="masar-task-badges">';
		$meta = Helpers::json( $task['workspace'] ?? '' );
		$priority = $meta['priority'] ?? 'normal';
		echo '<span class="mr-priority mr-' . esc_attr( $priority ) . '">' . esc_html( \Masar\Workspace::priorities()[ $priority ] ?? '' ) . '</span>';
		$steps = array_merge( $meta['checks'] ?? array(), $meta['subtasks'] ?? array() );
		if ( $steps ) {
			echo '<b>' . absint( round( 100 * array_sum( array_column( $steps, 'done' ) ) / count( $steps ) ) ) . '%</b>';
		}
		\Masar\Portal\Assets::the_markup( UI::badge( Helpers::label( Helpers::task_statuses(), $task['status'] ), Helpers::status_class( $task['status'] ) ) );
		if ( 'internal' === $task['visibility'] ) {
			\Masar\Portal\Assets::the_markup( UI::badge( __( 'Internal', 'masar-client-portal' ), 'is-planned' ) );
		}
		if ( 'change_request' === $task['scope_type'] ) {
			\Masar\Portal\Assets::the_markup( UI::badge( __( 'Change request', 'masar-client-portal' ), 'is-waiting' ) );
		}
		if ( ! empty( $task['recurrence'] ) && 'none' !== $task['recurrence'] ) {
			\Masar\Portal\Assets::the_markup( UI::badge( Helpers::label( Helpers::recurrences(), $task['recurrence'] ), 'is-progress' ) );
		}
		if ( $overdue && 'done' !== $task['status'] ) {
			\Masar\Portal\Assets::the_markup( UI::badge( sprintf( /* translators: %s: days. */ __( '%s days late', 'masar-client-portal' ), Helpers::number( $overdue ) ), 'is-late' ) );
		}
		if ( ! empty( $task['due_date'] ) ) {
			echo '<span class="description">' . esc_html( Helpers::date( $task['due_date'] ) ) . '</span>';
		}
		echo '</div>';
		$responses = \Masar\Models\Task_Responses::for_task( $task_id, 3 );
		if ( $responses ) {
			echo '<div class="masar-client-responses">';
			foreach ( $responses as $response ) {
				echo '<p class="masar-client-response">';
				echo '<strong>' . esc_html( \Masar\Models\Task_Responses::label( $response['kind'] ) ) . '</strong> ';
				echo '<span class="description">' . esc_html( Helpers::datetime( $response['created_at'] ) ) . '</span>';
				if ( '' !== (string) $response['comment'] ) {
					echo '<br><span>' . esc_html( $response['comment'] ) . '</span>';
				}
				echo '</p>';
			}
			echo '</div>';
		}
		$task_files = \Masar\Uploads::for_task( $task_id );
		if ( $task_files ) {
			echo '<div class="masar-task-files">';
			foreach ( $task_files as $task_file ) {
				$file_url = wp_nonce_url( admin_url( 'admin-post.php?action=masar_file&file=' . (int) $task_file['id'] ), 'masar_file' );
				echo '<p class="masar-task-file"><a href="' . esc_url( $file_url ) . '">' . esc_html( \Masar\Models\Attachments::name( $task_file ) ) . '</a> <span class="description">' . esc_html( size_format( (int) $task_file['size'], 1 ) ) . ' · ' . esc_html( Helpers::datetime( $task_file['created_at'] ) ) . '</span></p>';
			}
			echo '</div>';
		}
		echo '</div>';

		echo '<div class="masar-task-tools">';
		if ( 'done' !== $task['status'] ) {
			echo '<button type="button" class="button button-small" data-masar-status="done" data-task="' . esc_attr( $task_id ) . '">' . esc_html( Helpers::label( Helpers::task_statuses(), 'done' ) ) . '</button>';
		}
		printf(
			'<button type="button" class="button button-small masar-ajax-current%1$s" data-masar-current="%2$d" title="%3$s">%4$s</button>',
			esc_attr( ! empty( $task['is_current'] ) ? ' is-active' : '' ),
			absint( $task_id ),
			esc_attr__( 'Mark as working on now', 'masar-client-portal' ),
			esc_html( ! empty( $task['is_current'] ) ? '★' : '☆' )
		);
		UI::form_open( 'task_delete', array( 'client_id' => (int) $client['id'], 'task_id' => $task_id ), 'masar-inline-form masar-danger' );
		UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
		UI::form_close();
		echo '</div>';

		echo '<details class="masar-task-edit"><summary>' . esc_html__( 'Edit', 'masar-client-portal' ) . '</summary>';
		UI::form_open( 'task_save', array( 'client_id' => (int) $client['id'], 'project_id' => (int) $project['id'], 'task_id' => $task_id ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Title', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::input( 'title', $task['title'], 'text', array( 'required' => true ) );
			}
		);
		UI::row(
			__( 'Description', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::textarea( 'description', $task['description'], 3 );
			}
		);
		UI::row(
			__( 'Phase', 'masar-client-portal' ),
			static function () use ( $phase_opts, $task ) {
				UI::select( 'phase_id', $phase_opts, (int) $task['phase_id'] );
			}
		);
		UI::row(
			__( 'Lane', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::select( 'lane', Helpers::lanes(), $task['lane'] );
			}
		);
		UI::row(
			__( 'Status', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::select( 'status', Helpers::task_statuses(), $task['status'] );
			}
		);
		UI::row(
			__( 'Visibility', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::select( 'visibility', Helpers::visibilities(), $task['visibility'] );
			}
		);
		UI::row(
			__( 'Scope', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::select( 'scope_type', Helpers::scope_types(), $task['scope_type'] );
			}
		);
		UI::row(
			__( 'Due date', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::input( 'due_date', $task['due_date'], 'date', array( 'class' => 'small-text' ) );
			}
		);
		UI::row(
			__( 'Recurrence', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::select( 'recurrence', Helpers::recurrences(), $task['recurrence'] );
			}
		);
		UI::row(
			__( 'Recurrence day', 'masar-client-portal' ),
			static function () use ( $task ) {
				UI::input( 'recurrence_day', $task['recurrence_day'], 'number', array( 'class' => 'small-text', 'min' => 0, 'max' => 28 ) );
			},
			__( 'Day of the month for monthly tasks, 0 uses the due date day.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Assignee', 'masar-client-portal' ),
			static function () use ( $assignees, $task ) {
				UI::select( 'assignee_user_id', $assignees, (int) $task['assignee_user_id'] );
			}
		);
		echo '</tbody></table>';
		\Masar\Workspace::task_fields( $task );
		UI::submit( __( 'Save task', 'masar-client-portal' ) );
		UI::form_close();
		echo '</details>';
		echo '</li>';
	}
}
