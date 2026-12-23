<?php
/**
 * Admin form handler.
 *
 * Every mutating admin form posts to admin-post.php with action=masar_action
 * and a masar_action field naming the operation.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Case_Study;
use Masar\Demo;
use Masar\Helpers;
use Masar\Import_Export;
use Masar\Logger;
use Masar\Models\Access_Links;
use Masar\Models\Api_Keys;
use Masar\Models\Attachments;
use Masar\Models\Budgets;
use Masar\Models\Clients;
use Masar\Models\Events;
use Masar\Models\Kpi_Readings;
use Masar\Models\Kpis;
use Masar\Models\Nps;
use Masar\Models\Phases;
use Masar\Models\Projects;
use Masar\Models\Snapshots;
use Masar\Models\Tasks;
use Masar\Models\Templates;
use Masar\Models\Tg_Users;
use Masar\Models\Updates;
use Masar\Settings;
use Masar\Telegram\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * Handles admin_post_masar_action.
 */
final class Forms {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_masar_action', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_masar_file', array( __CLASS__, 'download' ) );
	}

	/**
	 * Stream a task file to a staff member who may see the client.
	 *
	 * @return void
	 */
	public static function download() {
		if ( ! is_user_logged_in() || ! current_user_can( \Masar\Roles::CAP_WORK ) ) {
			wp_die( esc_html__( 'You are not allowed to open this file.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'masar_file' );

		$row_id = isset( $_GET['file'] ) ? absint( wp_unslash( $_GET['file'] ) ) : 0;
		$row    = $row_id ? \Masar\Models\Attachments::get( $row_id ) : null;

		if ( ! $row ) {
			wp_die( esc_html__( 'That file is not available.', 'masar-client-portal' ), '', array( 'response' => 404 ) );
		}

		$client_id = \Masar\Uploads::client_of( $row );
		if ( ! $client_id ? ! Helpers::can_manage() : ! Helpers::can_access_client( $client_id ) ) {
			wp_die( esc_html__( 'You are not allowed to open this file.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}

		\Masar\Uploads::stream( $row );
	}

	/**
	 * Entry point.
	 *
	 * @return void
	 */
	public static function handle() {
		check_admin_referer( 'masar_action' );

		if ( ! Helpers::can_work() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}

		$action = isset( $_POST['masar_action'] ) ? sanitize_key( wp_unslash( $_POST['masar_action'] ) ) : '';
		$result = self::dispatch( $action );

		if ( is_wp_error( $result ) ) {
			Menu::add_notice( $result->get_error_message(), 'error' );
		} elseif ( is_string( $result ) && '' !== $result ) {
			Menu::add_notice( $result );
		}

		$redirect = isset( $_POST['masar_redirect'] ) ? sanitize_url( wp_unslash( $_POST['masar_redirect'] ) ) : '';
		$redirect = wp_validate_redirect( $redirect, Helpers::admin_url() );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Check that client files cannot be fetched by URL.
	 *
	 * @return string|\WP_Error
	 */
	private static function storage_probe() {
		if ( ! Helpers::can_manage() ) {
			return new \WP_Error( 'masar_storage_cap', __( 'You do not have permission to do that.', 'masar-client-portal' ) );
		}

		\Masar\Uploads::probe();
		$status = \Masar\Uploads::status();

		if ( 'ok' === $status['state'] ) {
			return $status['summary'];
		}
		if ( 'unchecked' === $status['state'] ) {
			return new \WP_Error( 'masar_storage_unchecked', __( 'The site could not reach its own address, so the check gave no answer. Client files stay protected by the access check.', 'masar-client-portal' ) );
		}

		return new \WP_Error( 'masar_storage_state', $status['summary'] );
	}

	/**
	 * Single-line value from the request, sanitized.
	 *
	 * The nonce and the capability are checked in handle() before any handler runs.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	private static function post( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
	}

	/**
	 * Multi-line value from the request, sanitized.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post_textarea( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Rich text value from the request, limited to post HTML.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post_html( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		return isset( $_POST[ $key ] ) ? wp_kses_post( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Password from the request. Only hashed, never stored, logged or printed,
	 * and sanitizing it would silently change what the manager typed.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post_password( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in handle(), see above.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
	}

	/**
	 * List of ids from the request.
	 *
	 * @param string $key Key.
	 * @return int[]
	 */
	private static function post_ids( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		return isset( $_POST[ $key ] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST[ $key ] ) ) ) ) : array();
	}

	/**
	 * Text of an uploaded data file. It is read from PHP's temporary folder and
	 * never copied to the site, so client data is not left in public uploads.
	 *
	 * @param string   $key        File field.
	 * @param string[] $extensions Accepted extensions.
	 * @return string|\WP_Error
	 */
	private static function uploaded_text( $key, array $extensions ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$name  = isset( $_FILES[ $key ]['name'] ) ? sanitize_file_name( wp_unslash( $_FILES[ $key ]['name'] ) ) : '';
		$error = isset( $_FILES[ $key ]['error'] ) ? absint( $_FILES[ $key ]['error'] ) : UPLOAD_ERR_NO_FILE;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- server-made path, checked with is_uploaded_file().
		$tmp = isset( $_FILES[ $key ]['tmp_name'] ) ? (string) $_FILES[ $key ]['tmp_name'] : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $tmp ) ) {
			return new \WP_Error( 'masar_file_read', __( 'The file could not be read. Try again.', 'masar-client-portal' ) );
		}
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), $extensions, true ) ) {
			return new \WP_Error( 'masar_file_type', __( 'That file type is not accepted.', 'masar-client-portal' ) );
		}

		return (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temporary upload.
	}

	/**
	 * Checked client id from the request.
	 *
	 * @return int
	 */
	private static function client_id() {
		$client_id = absint( self::post( 'client_id', 0 ) );
		if ( ! $client_id || ! Helpers::can_access_client( $client_id ) ) {
			wp_die( esc_html__( 'You do not have permission to edit this client.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}
		return $client_id;
	}

	/**
	 * Does a project belong to a client? Zero (no project) is allowed.
	 *
	 * @param int $project_id Project id.
	 * @param int $client_id  Client id.
	 * @return bool
	 */
	private static function project_belongs( $project_id, $client_id ) {
		$project_id = (int) $project_id;
		if ( ! $project_id ) {
			return true;
		}
		$project = Projects::get( $project_id );
		return $project && (int) $project['client_id'] === (int) $client_id;
	}

	/**
	 * Does a phase belong to a client?
	 *
	 * @param int $phase_id  Phase id.
	 * @param int $client_id Client id.
	 * @return bool
	 */
	private static function phase_belongs( $phase_id, $client_id ) {
		$phase = Phases::get( (int) $phase_id );
		return $phase && (int) $phase['project_id'] && self::project_belongs( (int) $phase['project_id'], $client_id );
	}

	/**
	 * Does an access link belong to a client?
	 *
	 * @param int $link_id   Link id.
	 * @param int $client_id Client id.
	 * @return bool
	 */
	private static function link_belongs( $link_id, $client_id ) {
		$link = Access_Links::get( (int) $link_id );
		return $link && (int) $link['client_id'] === (int) $client_id;
	}

	/**
	 * Require a management capability.
	 *
	 * @return void
	 */
	private static function require_manage() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Route an action.
	 *
	 * @param string $action Action key.
	 * @return string|\WP_Error|null
	 */
	private static function dispatch( $action ) {
		switch ( $action ) {
			case 'client_save':
				return self::client_save();
			case 'client_appearance':
				return self::client_appearance();
			case 'client_clone':
				return self::client_clone();
			case 'client_status':
				return self::client_status();
			case 'client_delete':
				return self::client_delete();
			case 'project_save':
				return self::project_save();
			case 'project_delete':
				return self::project_delete();
			case 'phase_save':
				return self::phase_save();
			case 'phase_status':
				return self::phase_status();
			case 'phase_delete':
				return self::phase_delete();
			case 'task_save':
				return self::task_save();
			case 'task_delete':
				return self::task_delete();
			case 'template_apply':
				return self::template_apply();
			case 'kpi_save':
				return self::kpi_save();
			case 'kpi_delete':
				return self::kpi_delete();
			case 'reading_save':
				return self::reading_save();
			case 'reading_delete':
				return self::reading_delete();
			case 'kpi_csv':
				return self::kpi_csv();
			case 'event_save':
				return self::event_save();
			case 'event_delete':
				return self::event_delete();
			case 'budget_save':
				return self::budget_save();
			case 'update_save':
				return self::update_save();
			case 'update_delete':
				return self::update_delete();
			case 'link_create':
				return self::link_create();
			case 'link_regenerate':
				return self::link_regenerate();
			case 'link_password':
				return self::link_password();
			case 'share_create':
				return self::share_create();
			case 'share_mode':
				return self::share_mode();
			case 'share_revoke':
				return self::share_revoke();
			case 'link_revoke':
				return self::link_revoke();
			case 'snapshot_lock':
				return self::snapshot_lock();
			case 'template_save':
				return self::template_save();
			case 'template_delete':
				return self::template_delete();
			case 'template_seed':
				return self::template_seed();
			case 'api_key_create':
				return self::api_key_create();
			case 'api_key_revoke':
				return self::api_key_revoke();
			case 'settings_save':
				return self::settings_save();
			case 'telegram_save':
				return self::telegram_save();
			case 'telegram_setup':
				return self::telegram_setup();
			case 'telegram_test':
				return self::telegram_test();
			case 'telegram_disconnect':
				return self::telegram_disconnect();
			case 'telegram_link_code':
				return self::telegram_link_code();
			case 'telegram_unlink':
				return self::telegram_unlink();
			case 'user_clients':
				return self::user_clients();
			case 'undo':
				return self::undo();
			case 'storage_probe':
				return self::storage_probe();
			case 'tools_export':
				return self::tools_export();
			case 'tools_import':
				return self::tools_import();
			case 'demo_create':
				return self::demo_create();
			case 'case_save':
				return self::case_save();
			default:
				return new \WP_Error( 'masar_unknown_action', __( 'Unknown action.', 'masar-client-portal' ) );
		}
	}

	/**
	 * Save the portal theme and brand colours for a client.
	 *
	 * @return string|\WP_Error
	 */
	private static function client_appearance() {
		$client_id = absint( self::post( 'client_id', 0 ) );

		if ( ! $client_id || ! Helpers::can_access_client( $client_id ) ) {
			return new \WP_Error( 'masar_forbidden', __( 'You do not have permission to edit this client.', 'masar-client-portal' ) );
		}

		$primary = self::post( 'brand_primary_reset' ) ? '' : \Masar\Portal_Themes::hex( self::post( 'brand_primary' ), '' );
		$accent  = self::post( 'brand_accent_reset' ) ? '' : \Masar\Portal_Themes::hex( self::post( 'brand_accent' ), '' );

		Clients::update(
			$client_id,
			array(
				'portal_theme'  => self::theme_slug( self::post( 'portal_theme', '' ) ),
				'brand_primary' => $primary,
				'brand_accent'  => $accent,
			)
		);

		return __( 'Portal appearance saved.', 'masar-client-portal' );
	}

	/**
	 * Validate a portal theme slug.
	 *
	 * @param string $value Submitted slug.
	 * @return string
	 */
	private static function theme_slug( $value ) {
		$value = sanitize_key( (string) $value );

		return in_array( $value, \Masar\Portal_Themes::slugs(), true ) ? $value : \Masar\Portal_Themes::default_slug();
	}

	/**
	 * Save or create a client.
	 *
	 * @return string|\WP_Error
	 */
	private static function client_save() {
		$client_id = absint( self::post( 'client_id', 0 ) );
		$data      = array(
			'name'                => self::post( 'name' ),
			'contact_name'        => self::post( 'contact_name' ),
			'contact_email'       => self::post( 'contact_email' ),
			'currency'            => substr( strtoupper( sanitize_text_field( self::post( 'currency', 'EGP' ) ) ), 0, 3 ),
			'portal_language'     => self::post( 'portal_language', 'ar' ),
			'portal_theme'        => self::theme_slug( self::post( 'portal_theme', '' ) ),
			'brand_primary'       => \Masar\Portal_Themes::hex( self::post( 'brand_primary' ), '' ),
			'brand_accent'        => \Masar\Portal_Themes::hex( self::post( 'brand_accent' ), '' ),
			'health'              => self::post( 'health', 'green' ),
			'health_reason'       => self::post_textarea( 'health_reason' ),
			'scope_text'          => self::post_textarea( 'scope_text' ),
			'notify_client_email' => self::post( 'notify_client_email' ) ? 1 : 0,
			'weekly_report'       => self::post( 'weekly_report' ) ? 1 : 0,
			'logo_attachment_id'  => absint( self::post( 'logo_attachment_id', 0 ) ),
		);

		if ( '' === trim( (string) $data['name'] ) ) {
			return new \WP_Error( 'masar_client_name', __( 'The client needs a name.', 'masar-client-portal' ) );
		}

		if ( $client_id ) {
			if ( ! Helpers::can_access_client( $client_id ) ) {
				return new \WP_Error( 'masar_forbidden', __( 'You do not have permission to edit this client.', 'masar-client-portal' ) );
			}
			unset( $data['portal_theme'], $data['brand_primary'], $data['brand_accent'] );
			$data['status'] = self::post( 'status', 'active' );
			Clients::save( $client_id, $data );
			return __( 'Client saved.', 'masar-client-portal' );
		}

		$project = 0;
		$new_id = Clients::create( $data );
		if ( ! $new_id ) {
			return new \WP_Error( 'masar_client_failed', __( 'The client could not be created.', 'masar-client-portal' ) );
		}

		$template_id = absint( self::post( 'template_id', 0 ) );
		if ( $template_id ) {
			$project = Templates::apply( $template_id, $new_id, self::post( 'start_date', Helpers::today() ) );
			if ( is_wp_error( $project ) ) {
				return $project;
			}
		}

		$setup = array();
		foreach ( array( 'service', 'start_date', 'goal', 'target', 'planned', 'create_access' ) as $key ) {
			$setup[ $key ] = self::post( $key );
		}
		\Masar\Workspace::onboard( $new_id, $project, $setup );
		wp_safe_redirect( Helpers::client_url( $new_id, $setup['create_access'] ? 'links' : 'overview' ) );
		exit;
	}

	/**
	 * Clone a client with its plan.
	 *
	 * @return string|\WP_Error
	 */
	private static function client_clone() {
		$client_id = self::client_id();
		$source    = Clients::get( $client_id );
		if ( ! $source ) {
			return new \WP_Error( 'masar_client_missing', __( 'Client not found.', 'masar-client-portal' ) );
		}

		$copy = $source;
		unset( $copy['id'], $copy['upload_dir'] );
		$copy['name'] = $source['name'] . ' ' . __( '(copy)', 'masar-client-portal' );
		$copy['slug'] = '';
		$new_id       = Clients::create( $copy );
		if ( ! $new_id ) {
			return new \WP_Error( 'masar_client_failed', __( 'The client could not be cloned.', 'masar-client-portal' ) );
		}

		foreach ( Projects::for_client( $client_id ) as $project ) {
			$project_copy = $project;
			unset( $project_copy['id'] );
			$project_copy['client_id'] = $new_id;
			$new_project               = Projects::create( $project_copy );

			foreach ( Phases::for_project( (int) $project['id'] ) as $phase ) {
				$phase_copy = $phase;
				unset( $phase_copy['id'] );
				$phase_copy['project_id'] = $new_project;
				$new_phase                = Phases::create( $phase_copy );

				foreach ( Tasks::for_phase( (int) $phase['id'] ) as $task ) {
					$task_copy = $task;
					unset( $task_copy['id'], $task_copy['workspace'] );
					$task_copy['project_id']    = $new_project;
					$task_copy['phase_id']      = $new_phase;
					$task_copy['status']        = 'planned';
					$task_copy['is_current']    = 0;
					$task_copy['completed_at']  = '';
					$task_copy['waiting_since'] = '';
					Tasks::create( $task_copy );
				}
			}

			foreach ( Tasks::all(
				array(
					'project_id' => (int) $project['id'],
					'phase_id'   => 0,
				)
			) as $task ) {
				$task_copy = $task;
				unset( $task_copy['id'], $task_copy['workspace'] );
				$task_copy['project_id'] = $new_project;
				$task_copy['phase_id']   = 0;
				$task_copy['status']     = 'planned';
				$task_copy['is_current'] = 0;
				Tasks::create( $task_copy );
			}
		}

		foreach ( Kpis::for_client( $client_id ) as $kpi ) {
			$kpi_copy = $kpi;
			unset( $kpi_copy['id'] );
			$kpi_copy['client_id']  = $new_id;
			$kpi_copy['project_id'] = 0;
			Kpis::create( $kpi_copy );
		}

		return __( 'Client cloned.', 'masar-client-portal' );
	}

	/**
	 * Change the client status.
	 *
	 * @return string|\WP_Error
	 */
	private static function client_status() {
		$client_id = self::client_id();
		$status    = sanitize_key( self::post( 'status', 'active' ) );
		if ( ! array_key_exists( $status, Helpers::client_statuses() ) ) {
			return new \WP_Error( 'masar_client_status', __( 'Unknown status.', 'masar-client-portal' ) );
		}
		Clients::save( $client_id, array( 'status' => $status ) );
		return __( 'Client status updated.', 'masar-client-portal' );
	}

	/**
	 * Delete a client and everything attached.
	 *
	 * @return string|\WP_Error
	 */
	private static function client_delete() {
		self::require_manage();
		$client_id = self::client_id();

		foreach ( Projects::for_client( $client_id ) as $project ) {
			Projects::delete_tree( (int) $project['id'] );
		}
		foreach ( Kpis::for_client( $client_id ) as $kpi ) {
			Kpis::delete_tree( (int) $kpi['id'] );
		}
		foreach ( Updates::for_client( $client_id ) as $update ) {
			Updates::delete( (int) $update['id'] );
		}
		foreach ( Access_Links::for_client( $client_id ) as $link ) {
			Access_Links::delete( (int) $link['id'] );
		}
		foreach ( Events::for_client( $client_id ) as $event ) {
			Events::delete( (int) $event['id'] );
		}
		foreach ( Snapshots::for_client( $client_id ) as $snapshot ) {
			Snapshots::delete( (int) $snapshot['id'] );
		}

		Logger::record( 'client.delete', 'client', $client_id, Clients::get( $client_id ), null );
		foreach ( array( 'auto', 'sent', 'finance', 'reports', 'renew', 'layout' ) as $option ) {
			delete_option( 'masar_' . $option . '_' . $client_id );
		}
		Clients::delete( $client_id );

		wp_safe_redirect( Helpers::admin_url( 'masar-clients' ) );
		exit;
	}

	/**
	 * Save a project.
	 *
	 * @return string|\WP_Error
	 */
	private static function project_save() {
		$client_id  = self::client_id();
		$project_id = absint( self::post( 'project_id', 0 ) );
		$data       = array(
			'client_id'  => $client_id,
			'title'      => self::post( 'title' ),
			'type'       => sanitize_key( self::post( 'type', 'other' ) ),
			'start_date' => self::post( 'start_date' ),
			'end_date'   => self::post( 'end_date' ),
			'status'     => sanitize_key( self::post( 'status', 'active' ) ),
		);
		if ( '' === trim( (string) $data['title'] ) ) {
			return new \WP_Error( 'masar_project_title', __( 'The project needs a title.', 'masar-client-portal' ) );
		}
		if ( $project_id ) {
			Projects::save( $project_id, $data );
			return __( 'Project saved.', 'masar-client-portal' );
		}
		Projects::create( $data );
		return __( 'Project created.', 'masar-client-portal' );
	}

	/**
	 * Delete a project.
	 *
	 * @return string
	 */
	private static function project_delete() {
		$client_id  = self::client_id();
		$project_id = absint( self::post( 'project_id', 0 ) );
		$project    = Projects::get( $project_id );
		if ( $project && (int) $project['client_id'] === $client_id ) {
			Projects::delete_tree( $project_id );
		}
		return __( 'Project deleted.', 'masar-client-portal' );
	}

	/**
	 * Save a phase.
	 *
	 * @return string|\WP_Error
	 */
	private static function phase_save() {
		$client_id  = self::client_id();
		$project_id = absint( self::post( 'project_id', 0 ) );
		$phase_id   = absint( self::post( 'phase_id', 0 ) );
		if ( ! $project_id || ! self::project_belongs( $project_id, $client_id ) ) {
			return new \WP_Error( 'masar_phase_project', __( 'Project not found.', 'masar-client-portal' ) );
		}
		if ( $phase_id && ! self::phase_belongs( $phase_id, $client_id ) ) {
			return new \WP_Error( 'masar_phase_missing', __( 'Phase not found.', 'masar-client-portal' ) );
		}
		$data       = array(
			'project_id' => $project_id,
			'title'      => self::post( 'title' ),
			'start_date' => self::post( 'start_date' ),
			'end_date'   => self::post( 'end_date' ),
			'status'     => sanitize_key( self::post( 'status', 'planned' ) ),
		);
		if ( '' === trim( (string) $data['title'] ) ) {
			return new \WP_Error( 'masar_phase_title', __( 'The phase needs a title.', 'masar-client-portal' ) );
		}
		if ( $phase_id ) {
			Phases::save( $phase_id, $data );
			return __( 'Phase saved.', 'masar-client-portal' );
		}
		Phases::create( $data );
		return __( 'Phase created.', 'masar-client-portal' );
	}

	/**
	 * Change a phase status.
	 *
	 * @return string
	 */
	private static function phase_status() {
		$client_id = self::client_id();
		$phase_id  = absint( self::post( 'phase_id', 0 ) );
		$status    = sanitize_key( self::post( 'status', 'planned' ) );
		$phase     = Phases::get( $phase_id );
		if ( ! $phase ) {
			return __( 'Phase not found.', 'masar-client-portal' );
		}
		$project = Projects::get( (int) $phase['project_id'] );
		if ( ! $project || (int) $project['client_id'] !== $client_id ) {
			return __( 'Phase not found.', 'masar-client-portal' );
		}
		$was = $phase['status'];
		Phases::save( $phase_id, array( 'status' => $status ) );
		if ( 'done' === $status && 'done' !== $was ) {
			do_action( 'masar_phase_completed', Phases::get( $phase_id ), $client_id );
		}
		return __( 'Phase updated.', 'masar-client-portal' );
	}

	/**
	 * Delete a phase.
	 *
	 * @return string
	 */
	private static function phase_delete() {
		$client_id = self::client_id();
		$phase_id  = absint( self::post( 'phase_id', 0 ) );
		$phase     = Phases::get( $phase_id );
		if ( $phase && self::phase_belongs( $phase_id, $client_id ) ) {
			foreach ( Tasks::for_phase( $phase_id ) as $task ) {
				Tasks::update( (int) $task['id'], array( 'phase_id' => 0 ) );
			}
			Phases::remove( $phase_id );
		}
		return __( 'Phase deleted.', 'masar-client-portal' );
	}

	/**
	 * Save or create a task.
	 *
	 * @return string|\WP_Error
	 */
	public static function task_save() {
		$client_id  = self::client_id();
		$project_id = absint( self::post( 'project_id', 0 ) );
		$task_id    = absint( self::post( 'task_id', 0 ) );
		$data       = array(
			'project_id'       => $project_id,
			'phase_id'         => absint( self::post( 'phase_id', 0 ) ),
			'title'            => self::post( 'title' ),
			'description'      => self::post_textarea( 'description' ),
			'lane'             => sanitize_key( self::post( 'lane', 'next' ) ),
			'visibility'       => sanitize_key( self::post( 'visibility', 'public' ) ),
			'scope_type'       => sanitize_key( self::post( 'scope_type', 'in_scope' ) ),
			'due_date'         => self::post( 'due_date' ),
			'recurrence'       => sanitize_key( self::post( 'recurrence', 'none' ) ),
			'recurrence_day'   => absint( self::post( 'recurrence_day', 0 ) ),
			'assignee_user_id' => absint( self::post( 'assignee_user_id', 0 ) ),
		);

		if ( '' === trim( (string) $data['title'] ) ) {
			return new \WP_Error( 'masar_task_title', __( 'The task needs a title.', 'masar-client-portal' ) );
		}

		$project = Projects::get( $project_id );
		if ( ! $project || (int) $project['client_id'] !== $client_id ) {
			return new \WP_Error( 'masar_task_project', __( 'Project not found.', 'masar-client-portal' ) );
		}

		if ( $data['phase_id'] && (int) ( Phases::get( $data['phase_id'] )['project_id'] ?? 0 ) !== $project_id ) {
			$data['phase_id'] = 0;
		}

		$status = sanitize_key( self::post( 'status', 'planned' ) );

		if ( $task_id ) {
			$before = Tasks::get( $task_id );
			if ( ! $before || (int) $before['project_id'] !== $project_id || Tasks::client_id( $task_id ) !== $client_id ) {
				return new \WP_Error( 'masar_task_missing', __( 'Task not found.', 'masar-client-portal' ) );
			}
			$file = \Masar\Workspace::attach( $task_id, $client_id );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			if ( isset( $_POST['priority'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by handle or edit_task.
				$data['workspace'] = \Masar\Workspace::task_meta( $before );
			}
			Tasks::save( $task_id, $data );
			if ( $status && $status !== $before['status'] ) {
				Tasks::set_status( $task_id, $status );
			}
			return __( 'Task saved.', 'masar-client-portal' );
		}

		$data['status'] = 'planned';
		$data['workspace'] = \Masar\Workspace::task_meta( array() );
		$task_id = Tasks::create( $data );
		if ( ! $task_id ) {
			return new \WP_Error( 'masar_save', __( 'Something went wrong. Please try again.', 'masar-client-portal' ) );
		}
		if ( $status && 'planned' !== $status ) {
			Tasks::set_status( $task_id, $status );
		}
		$file = \Masar\Workspace::attach( $task_id, $client_id );
		return is_wp_error( $file ) ? $file : __( 'Task created.', 'masar-client-portal' );
	}

	/**
	 * Delete a task.
	 *
	 * @return string
	 */
	private static function task_delete() {
		$client_id = self::client_id();
		$task_id   = absint( self::post( 'task_id', 0 ) );
		if ( $task_id && Tasks::client_id( $task_id ) === $client_id ) {
			Tasks::remove( $task_id );
		}
		return __( 'Task deleted.', 'masar-client-portal' );
	}

	/**
	 * Apply a template to a client.
	 *
	 * @return string|\WP_Error
	 */
	private static function template_apply() {
		$client_id   = self::client_id();
		$template_id = absint( self::post( 'template_id', 0 ) );
		$project     = Templates::apply( $template_id, $client_id, self::post( 'start_date', Helpers::today() ) );
		if ( is_wp_error( $project ) ) {
			return $project;
		}
		return __( 'Project created from the template.', 'masar-client-portal' );
	}

	/**
	 * Save or create a KPI.
	 *
	 * @return string|\WP_Error
	 */
	private static function kpi_save() {
		$client_id = self::client_id();
		$kpi_id    = absint( self::post( 'kpi_id', 0 ) );
		$data      = array(
			'client_id'         => $client_id,
			'name'              => self::post( 'name' ),
			'unit'              => sanitize_key( self::post( 'unit', 'number' ) ),
			'direction'         => sanitize_key( self::post( 'direction', 'higher_better' ) ),
			'baseline_value'    => self::post( 'baseline_value' ),
			'baseline_date'     => self::post( 'baseline_date' ),
			'target_value'      => self::post( 'target_value' ),
			'target_date'       => self::post( 'target_date' ),
			'decimals'          => absint( self::post( 'decimals', 0 ) ),
			'data_source_label' => self::post( 'data_source_label', 'manual' ),
			'visible_to_client' => self::post( 'visible_to_client' ) ? 1 : 0,
		);
		if ( '' === trim( (string) $data['name'] ) ) {
			return new \WP_Error( 'masar_kpi_name', __( 'The KPI needs a name.', 'masar-client-portal' ) );
		}
		if ( $kpi_id ) {
			$existing = Kpis::get( $kpi_id );
			if ( ! $existing || (int) $existing['client_id'] !== $client_id ) {
				return new \WP_Error( 'masar_kpi_missing', __( 'KPI not found.', 'masar-client-portal' ) );
			}
			Kpis::save( $kpi_id, $data );
			return __( 'KPI saved.', 'masar-client-portal' );
		}
		Kpis::create( $data );
		return __( 'KPI created.', 'masar-client-portal' );
	}

	/**
	 * Delete a KPI.
	 *
	 * @return string
	 */
	private static function kpi_delete() {
		$client_id = self::client_id();
		$kpi_id    = absint( self::post( 'kpi_id', 0 ) );
		$kpi       = Kpis::get( $kpi_id );
		if ( $kpi && (int) $kpi['client_id'] === $client_id ) {
			Kpis::delete_tree( $kpi_id );
		}
		return __( 'KPI deleted.', 'masar-client-portal' );
	}

	/**
	 * Save a reading.
	 *
	 * @return string|\WP_Error
	 */
	private static function reading_save() {
		$client_id = self::client_id();
		$kpi_id    = absint( self::post( 'kpi_id', 0 ) );
		$kpi       = Kpis::get( $kpi_id );
		if ( ! $kpi || (int) $kpi['client_id'] !== $client_id ) {
			return new \WP_Error( 'masar_kpi_missing', __( 'KPI not found.', 'masar-client-portal' ) );
		}
		$reading = Kpi_Readings::upsert( $kpi_id, self::post( 'recorded_on' ), self::post( 'value' ), 'web' );
		if ( is_wp_error( $reading ) ) {
			return $reading;
		}
		return __( 'Reading saved.', 'masar-client-portal' );
	}

	/**
	 * Delete a reading.
	 *
	 * @return string
	 */
	private static function reading_delete() {
		$client_id  = self::client_id();
		$reading_id = absint( self::post( 'reading_id', 0 ) );
		$reading    = Kpi_Readings::get( $reading_id );
		if ( $reading ) {
			$kpi = Kpis::get( (int) $reading['kpi_id'] );
			if ( $kpi && (int) $kpi['client_id'] === $client_id ) {
				Kpi_Readings::remove( $reading_id );
			}
		}
		return __( 'Reading deleted.', 'masar-client-portal' );
	}

	/**
	 * Import KPI readings from a CSV file or pasted text.
	 *
	 * @return string|\WP_Error
	 */
	private static function kpi_csv() {
		$client_id = self::client_id();
		$csv       = self::post_textarea( 'csv_text' );

		if ( ! empty( $_FILES['masar_csv']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
			$csv = self::uploaded_text( 'masar_csv', array( 'csv', 'txt' ) );
			if ( is_wp_error( $csv ) ) {
				return $csv;
			}
			$csv = sanitize_textarea_field( $csv );
		}

		if ( '' === trim( $csv ) ) {
			return new \WP_Error( 'masar_csv_empty', __( 'Paste a CSV or choose a file.', 'masar-client-portal' ) );
		}

		$result  = Client_Kpis::import_csv( $client_id, $csv, 'csv' );
		$message = sprintf(
			/* translators: 1: imported rows, 2: skipped rows. */
			__( 'Imported %1$s readings, skipped %2$s.', 'masar-client-portal' ),
			Helpers::number( $result['imported'] ),
			Helpers::number( $result['skipped'] )
		);
		if ( ! empty( $result['errors'] ) ) {
			$message .= ' ' . implode( ' ', array_slice( $result['errors'], 0, 3 ) );
		}
		return $message;
	}

	/**
	 * Save an event.
	 *
	 * @return string|\WP_Error
	 */
	private static function event_save() {
		$client_id = self::client_id();
		$label     = self::post( 'label' );
		if ( '' === trim( (string) $label ) ) {
			return new \WP_Error( 'masar_event_label', __( 'The event needs a label.', 'masar-client-portal' ) );
		}
		if ( ! self::project_belongs( absint( self::post( 'project_id', 0 ) ), $client_id ) ) {
			return new \WP_Error( 'masar_event_project', __( 'Project not found.', 'masar-client-portal' ) );
		}
		Events::create(
			array(
				'client_id'   => $client_id,
				'project_id'  => absint( self::post( 'project_id', 0 ) ),
				'label'       => $label,
				'event_date'  => self::post( 'event_date', Helpers::today() ),
				'description' => self::post_textarea( 'description' ),
				'visibility'  => sanitize_key( self::post( 'visibility', 'public' ) ),
			)
		);
		return __( 'Event added.', 'masar-client-portal' );
	}

	/**
	 * Delete an event.
	 *
	 * @return string
	 */
	private static function event_delete() {
		$client_id = self::client_id();
		$event_id  = absint( self::post( 'event_id', 0 ) );
		$event     = Events::get( $event_id );
		if ( $event && (int) $event['client_id'] === $client_id ) {
			Events::remove( $event_id );
		}
		return __( 'Event deleted.', 'masar-client-portal' );
	}

	/**
	 * Save a budget month.
	 *
	 * @return string
	 */
	private static function budget_save() {
		$client_id  = self::client_id();
		$project_id = absint( self::post( 'project_id', 0 ) );
		if ( ! $project_id || ! self::project_belongs( $project_id, $client_id ) ) {
			return new \WP_Error( 'masar_budget_project', __( 'Project not found.', 'masar-client-portal' ) );
		}
		$client = Clients::get( $client_id );
		Budgets::save_month(
			$project_id,
			self::post( 'period', Helpers::current_period() ),
			self::post( 'planned', 0 ),
			self::post( 'spent', 0 ),
			$client ? $client['currency'] : 'EGP'
		);
		return __( 'Budget saved.', 'masar-client-portal' );
	}

	/**
	 * Save or create an update.
	 *
	 * @return string|\WP_Error
	 */
	private static function update_save() {
		$client_id = self::client_id();
		$update_id = absint( self::post( 'update_id', 0 ) );
		$meta      = array();
		foreach ( array( 'hypothesis', 'variant_a', 'variant_b', 'result', 'decision', 'reason' ) as $key ) {
			$value = self::post( 'meta_' . $key, '' );
			if ( '' !== trim( (string) $value ) ) {
				$meta[ $key ] = sanitize_text_field( $value );
			}
		}
		$data = array(
			'client_id'  => $client_id,
			'project_id' => absint( self::post( 'project_id', 0 ) ),
			'type'       => sanitize_key( self::post( 'type', 'update' ) ),
			'visibility' => sanitize_key( self::post( 'visibility', 'public' ) ),
			'title'      => self::post( 'title' ),
			'body'       => self::post_textarea( 'body' ),
			'meta'       => wp_json_encode( $meta ),
		);

		if ( ! self::project_belongs( $data['project_id'], $client_id ) ) {
			$data['project_id'] = 0;
		}

		if ( $update_id ) {
			$existing = Updates::get( $update_id );
			if ( ! $existing || (int) $existing['client_id'] !== $client_id ) {
				return new \WP_Error( 'masar_update_missing', __( 'Update not found.', 'masar-client-portal' ) );
			}
			Updates::save( $update_id, $data );
			return __( 'Update saved.', 'masar-client-portal' );
		}

		$update_id = Updates::create( $data );
		if ( ! $update_id ) {
			return new \WP_Error( 'masar_update_failed', __( 'The update could not be saved.', 'masar-client-portal' ) );
		}

		$ids = array_filter( array_map( 'absint', explode( ',', (string) self::post( 'attachment_ids', '' ) ) ) );
		foreach ( $ids as $attachment_id ) {
			if ( 'attachment' !== get_post_type( $attachment_id ) || ! current_user_can( 'read_post', $attachment_id ) ) {
				continue;
			}
			$file = get_attached_file( $attachment_id );
			Attachments::add(
				array(
					'update_id'     => $update_id,
					'attachment_id' => $attachment_id,
					'original_name' => $file ? wp_basename( $file ) : '',
					'mime'          => get_post_mime_type( $attachment_id ),
				)
			);
		}

		return __( 'Update published.', 'masar-client-portal' );
	}

	/**
	 * Delete an update.
	 *
	 * @return string
	 */
	private static function update_delete() {
		$client_id = self::client_id();
		$update_id = absint( self::post( 'update_id', 0 ) );
		$update    = Updates::get( $update_id );
		if ( $update && (int) $update['client_id'] === $client_id ) {
			Updates::remove( $update_id );
		}
		return __( 'Update deleted.', 'masar-client-portal' );
	}

	/**
	 * Create an access link.
	 *
	 * @return string|\WP_Error
	 */
	private static function link_create() {
		$client_id = self::client_id();
		$password  = self::post_password( 'password' );
		$expires   = Helpers::sanitize_date( self::post( 'expires_at', '' ) );

		$link_id = Access_Links::create(
			array(
				'client_id'      => $client_id,
				'label'          => self::post( 'label', __( 'Client link', 'masar-client-portal' ) ),
				'can_see_kpis'   => self::post( 'can_see_kpis' ) ? 1 : 0,
				'can_see_budget' => self::post( 'can_see_budget' ) ? 1 : 0,
				'expires_at'     => $expires ? $expires . ' 23:59:59' : '',
			)
		);
		if ( ! $link_id ) {
			return new \WP_Error( 'masar_link_failed', __( 'The link could not be created.', 'masar-client-portal' ) );
		}
		if ( '' !== $password ) {
			Access_Links::set_password( $link_id, $password );
		}
		return __( 'Link created. Copy it from the list below.', 'masar-client-portal' );
	}

	/**
	 * Regenerate a link token.
	 *
	 * @return string
	 */
	private static function link_regenerate() {
		$client_id = self::client_id();
		$link_id   = absint( self::post( 'link_id', 0 ) );
		if ( ! self::link_belongs( $link_id, $client_id ) ) {
			return new \WP_Error( 'masar_link_missing', __( 'Link not found.', 'masar-client-portal' ) );
		}
		Access_Links::regenerate( $link_id );
		return __( 'New token generated. The old link stopped working.', 'masar-client-portal' );
	}

	/**
	 * Set or clear a link password.
	 *
	 * @return string
	 */
	private static function link_password() {
		$client_id = self::client_id();
		$link_id   = absint( self::post( 'link_id', 0 ) );
		if ( ! self::link_belongs( $link_id, $client_id ) ) {
			return new \WP_Error( 'masar_link_missing', __( 'Link not found.', 'masar-client-portal' ) );
		}
		Access_Links::set_password( $link_id, self::post_password( 'password' ) );
		return __( 'Password updated.', 'masar-client-portal' );
	}

	/**
	 * Revoke a link.
	 *
	 * @return string
	 */
	private static function share_create() {
		$client_id = self::client_id();
		$link      = Access_Links::share_link( $client_id, true );
		if ( ! $link ) {
			return new \WP_Error( 'masar_share_failed', __( 'The page could not be created.', 'masar-client-portal' ) );
		}

		return __( 'Before / after page is ready. Copy the link from the panel.', 'masar-client-portal' );
	}

	/**
	 * Show or hide absolute values on the before/after page.
	 *
	 * @return string|\WP_Error
	 */
	private static function share_mode() {
		$client_id = self::client_id();
		$link      = Access_Links::share_link( $client_id );
		if ( ! $link ) {
			return new \WP_Error( 'masar_share_missing', __( 'The page does not exist yet.', 'masar-client-portal' ) );
		}

		Access_Links::update(
			(int) $link['id'],
			array(
				'show_absolute' => self::post( 'show_absolute' ) ? 1 : 0,
			)
		);

		return __( 'Share page updated.', 'masar-client-portal' );
	}

	/**
	 * Revoke the before/after page link.
	 *
	 * @return string|\WP_Error
	 */
	private static function share_revoke() {
		$client_id = self::client_id();
		$link      = Access_Links::share_link( $client_id );
		if ( $link ) {
			Access_Links::revoke( (int) $link['id'] );
		}

		return __( 'Before / after page revoked.', 'masar-client-portal' );
	}

	/**
	 * Revoke a portal link.
	 *
	 * @return string|\WP_Error
	 */
	private static function link_revoke() {
		$client_id = self::client_id();
		$link_id   = absint( self::post( 'link_id', 0 ) );
		if ( ! self::link_belongs( $link_id, $client_id ) ) {
			return new \WP_Error( 'masar_link_missing', __( 'Link not found.', 'masar-client-portal' ) );
		}
		Access_Links::revoke( $link_id );
		return __( 'Link revoked.', 'masar-client-portal' );
	}

	/**
	 * Lock a monthly snapshot.
	 *
	 * @return string|\WP_Error
	 */
	private static function snapshot_lock() {
		$client_id = self::client_id();
		$period    = self::post( 'period', Helpers::current_period() );
		$result    = Snapshots::build( $client_id, $period );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return __( 'Month locked.', 'masar-client-portal' );
	}

	/**
	 * Save a template.
	 *
	 * @return string|\WP_Error
	 */
	private static function template_save() {
		self::require_manage();
		$template_id = absint( self::post( 'template_id', 0 ) );
		$structure = self::post_textarea( 'structure' );
		$decoded   = Helpers::sanitize_deep( json_decode( $structure, true, 32 ) );
		if ( ! Templates::valid_structure( $decoded ) ) {
			return new \WP_Error( 'masar_template_json', __( 'The structure must be valid JSON.', 'masar-client-portal' ) );
		}
		$data    = array(
			'name'        => self::post( 'name' ),
			'description' => self::post_textarea( 'description' ),
			'structure'   => wp_json_encode( $decoded ),
		);
		if ( '' === trim( (string) $data['name'] ) ) {
			return new \WP_Error( 'masar_template_name', __( 'The template needs a name.', 'masar-client-portal' ) );
		}
		if ( $template_id ) {
			Templates::save( $template_id, $data );
			return __( 'Template saved.', 'masar-client-portal' );
		}
		Templates::create( $data );
		return __( 'Template created.', 'masar-client-portal' );
	}

	/**
	 * Delete a template.
	 *
	 * @return string
	 */
	private static function template_delete() {
		self::require_manage();
		Templates::remove( absint( self::post( 'template_id', 0 ) ) );
		return __( 'Template deleted.', 'masar-client-portal' );
	}

	/**
	 * Recreate the default templates.
	 *
	 * @return string
	 */
	private static function template_seed() {
		self::require_manage();
		foreach ( Templates::defaults() as $template ) {
			Templates::create(
				array(
					'name'        => $template['name'],
					'description' => $template['description'],
					'structure'   => wp_json_encode( $template['structure'] ),
				)
			);
		}
		return __( 'Default templates restored.', 'masar-client-portal' );
	}

	/**
	 * Create an API key.
	 *
	 * @return string|\WP_Error
	 */
	private static function api_key_create() {
		self::require_manage();
		$scopes = isset( $_POST['scopes'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['scopes'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		$result = Api_Keys::generate(
			self::post( 'label', __( 'API key', 'masar-client-portal' ) ),
			$scopes,
			absint( self::post( 'client_id', 0 ) )
		);
		set_transient( 'masar_new_key_' . get_current_user_id(), $result['key'], 300 );
		return __( 'Key created. Copy it now, it is shown only once.', 'masar-client-portal' );
	}

	/**
	 * Revoke an API key.
	 *
	 * @return string
	 */
	private static function api_key_revoke() {
		self::require_manage();
		Api_Keys::revoke( absint( self::post( 'key_id', 0 ) ) );
		return __( 'Key revoked.', 'masar-client-portal' );
	}

	/**
	 * Save settings.
	 *
	 * @return string
	 */
	private static function settings_save() {
		self::require_manage();
		$input = array();
		foreach ( array_keys( Settings::defaults() ) as $key ) {
			$value = self::post( $key, null );
			if ( null !== $value ) {
				$input[ $key ] = $value;
			}
		}
		Settings::save( $input );
		return __( 'Settings saved.', 'masar-client-portal' );
	}

	/**
	 * Save the bot token and configure it.
	 *
	 * @return string|\WP_Error
	 */
	private static function telegram_save() {
		self::require_manage();
		$token = trim( (string) self::post( 'token', '' ) );
		$mode  = sanitize_key( self::post( 'mode', 'webhook' ) );

		if ( '' !== $token ) {
			$saved = Setup::save_token( $token );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		Setup::set_mode( $mode );
		$result = Setup::run_setup();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return __( 'Bot configured.', 'masar-client-portal' );
	}

	/**
	 * Re-run the bot setup.
	 *
	 * @return string|\WP_Error
	 */
	private static function telegram_setup() {
		self::require_manage();
		$result = Setup::run_setup();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return __( 'Setup completed.', 'masar-client-portal' );
	}

	/**
	 * Send a test message to every linked chat.
	 *
	 * @return string|\WP_Error
	 */
	private static function telegram_test() {
		self::require_manage();
		$result = Setup::send_test();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return __( 'Test message sent.', 'masar-client-portal' );
	}

	/**
	 * Disconnect the bot.
	 *
	 * @return string
	 */
	private static function telegram_disconnect() {
		self::require_manage();
		Setup::disconnect();
		return __( 'Bot disconnected.', 'masar-client-portal' );
	}

	/**
	 * Generate a pairing code.
	 *
	 * @return string|\WP_Error
	 */
	private static function telegram_link_code() {
		$user_id = absint( self::post( 'user_id', 0 ) );
		if ( ! $user_id ) {
			return new \WP_Error( 'masar_tg_user', __( 'Choose a user first.', 'masar-client-portal' ) );
		}
		if ( get_current_user_id() !== $user_id ) {
			self::require_manage();
		}
		$code = Setup::create_link_code( $user_id );
		if ( is_wp_error( $code ) ) {
			return $code;
		}
		return sprintf(
			/* translators: %s: code. */
			__( 'Send /start %s to the bot within 10 minutes.', 'masar-client-portal' ),
			$code
		);
	}

	/**
	 * Unlink a user from Telegram.
	 *
	 * @return string
	 */
	private static function telegram_unlink() {
		$user_id = absint( self::post( 'user_id', 0 ) );
		if ( get_current_user_id() !== $user_id ) {
			self::require_manage();
		}
		Tg_Users::unlink_user( $user_id );
		return __( 'Telegram unlinked.', 'masar-client-portal' );
	}

	/**
	 * Save the client assignments of a user.
	 *
	 * @return string
	 */
	private static function user_clients() {
		self::require_manage();
		$user_id = absint( self::post( 'user_id', 0 ) );
		$clients = self::post_ids( 'clients' );
		Helpers::set_assigned_clients( $user_id, $clients );
		return __( 'Assignments saved.', 'masar-client-portal' );
	}

	/**
	 * Undo a logged action.
	 *
	 * @return string|\WP_Error
	 */
	private static function undo() {
		$log_id = absint( self::post( 'log_id', 0 ) );
		if ( ! Logger::can_undo( $log_id ) ) {
			return new \WP_Error( 'masar_undo_forbidden', __( 'You do not have permission to undo that action.', 'masar-client-portal' ) );
		}
		$result = Logger::undo( $log_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return __( 'Action undone.', 'masar-client-portal' );
	}

	/**
	 * Stream a JSON export.
	 *
	 * @return void
	 */
	private static function tools_export() {
		self::require_manage();
		$client_id = absint( self::post( 'client_id', 0 ) );
		$payload   = Import_Export::export( $client_id );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="masar-export-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( $payload );
		exit;
	}

	/**
	 * Import a JSON export.
	 *
	 * @return string|\WP_Error
	 */
	private static function tools_import() {
		self::require_manage();
		if ( empty( $_FILES['masar_json']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
			return new \WP_Error( 'masar_import_file', __( 'Choose a JSON file first.', 'masar-client-portal' ) );
		}
		$contents = self::uploaded_text( 'masar_json', array( 'json' ) );
		if ( is_wp_error( $contents ) ) {
			return $contents;
		}

		$data = json_decode( $contents, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'masar_import_json', __( 'That file is not a valid Masar export.', 'masar-client-portal' ) );
		}

		$result = Import_Export::import( $data );
		return sprintf(
			/* translators: 1: created rows, 2: skipped rows. */
			__( 'Imported %1$s rows, skipped %2$s.', 'masar-client-portal' ),
			Helpers::number( $result['created'] ),
			Helpers::number( $result['skipped'] )
		);
	}

	/**
	 * Create the demo client.
	 *
	 * @return string|\WP_Error
	 */
	private static function demo_create() {
		self::require_manage();
		$result = Demo::create();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		wp_safe_redirect( Helpers::client_url( $result ) );
		exit;
	}

	/**
	 * Save the case study.
	 *
	 * @return string|\WP_Error
	 */
	private static function case_save() {
		$client_id = self::client_id();
		$post_id   = absint( self::post( 'post_id', 0 ) );
		$kpi_ids   = self::post_ids( 'kpi_ids' );
		$data      = array(
			'client_id'           => $client_id,
			'anonymized_name'     => self::post( 'anonymized_name' ),
			'intro'               => self::post_html( 'intro' ),
			'kpi_ids'             => $kpi_ids,
			'hide_absolutes'      => self::post( 'hide_absolutes' ) ? 1 : 0,
			'include_events'      => self::post( 'include_events' ) ? 1 : 0,
			'include_experiments' => self::post( 'include_experiments' ) ? 1 : 0,
			'use_testimonial'     => self::post( 'use_testimonial' ) ? 1 : 0,
		);
		$result    = Case_Study::save( $client_id, $post_id, $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return __( 'Case study saved.', 'masar-client-portal' );
	}
}
