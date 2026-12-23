<?php
/**
 * Global activity log screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Filterable audit log with undo.
 */
final class Activity_Screen {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}

		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filter.
		$user   = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$entries = Logger::recent( 200, 0, $user );
		if ( $source ) {
			$entries = array_values(
				array_filter(
					$entries,
					static function ( $entry ) use ( $source ) {
						return $entry['source'] === $source;
					}
				)
			);
		}

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'Activity log', 'masar-client-portal' ), __( 'Every change from the admin, Telegram and the REST API.', 'masar-client-portal' ) );

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="masar-filter-form">';
		echo '<input type="hidden" name="page" value="masar-activity">';
		echo '<p class="search-box masar-filters">';
		UI::select( 'source', array_merge( array( '' => __( 'Any source', 'masar-client-portal' ) ), Helpers::sources() ), $source );
		$users = get_users( array( 'capability__in' => array( \Masar\Roles::CAP_WORK ), 'number' => 200 ) );
		$opts  = array( 0 => __( 'Any user', 'masar-client-portal' ) );
		foreach ( $users as $user_row ) {
			$opts[ (int) $user_row->ID ] = $user_row->display_name;
		}
		UI::select( 'user_id', $opts, $user );
		UI::submit( __( 'Filter', 'masar-client-portal' ), 'button' );
		echo '</p></form>';

		echo '<table class="wp-list-table widefat fixed striped masar-table"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'User', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Action', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Object', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Source', 'masar-client-portal' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		if ( empty( $entries ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No entries.', 'masar-client-portal' ) . '</td></tr>';
		}

		foreach ( $entries as $entry ) {
			$user_row = $entry['user_id'] ? get_userdata( (int) $entry['user_id'] ) : null;
			$can_undo = ! (int) $entry['undone'] && ( ! empty( $entry['before_json'] ) || ! empty( $entry['after_json'] ) );
			echo '<tr>';
			echo '<td>' . esc_html( Helpers::datetime( $entry['created_at'] ) ) . '</td>';
			echo '<td>' . esc_html( $user_row ? $user_row->display_name : __( 'System', 'masar-client-portal' ) ) . '</td>';
			echo '<td><code>' . esc_html( $entry['action'] ) . '</code></td>';
			echo '<td>' . esc_html( $entry['object_type'] . ' #' . (int) $entry['object_id'] ) . '</td>';
			echo '<td>' . esc_html( Helpers::label( Helpers::sources(), $entry['source'] ) ) . '</td>';
			echo '<td>';
			if ( (int) $entry['undone'] ) {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Undone', 'masar-client-portal' ), 'is-planned' ) );
			} elseif ( $can_undo ) {
				UI::form_open( 'undo', array( 'log_id' => (int) $entry['id'] ), 'masar-inline-form' );
				UI::submit( __( 'Undo', 'masar-client-portal' ), 'button-link' );
				UI::form_close();
			}
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</div>';
	}
}
