<?php
/**
 * Tools screen: export, import and demo data.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Clients;

defined( 'ABSPATH' ) || exit;

/**
 * Data tools.
 */
final class Tools_Screen {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'Tools', 'masar-client-portal' ), __( 'Export, import and seed demo data.', 'masar-client-portal' ) );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Export', 'masar-client-portal' ) . '</h2>';
		UI::form_open( 'tools_export', array(), 'masar-inline-form' );
		UI::select( 'client_id', array_merge( array( 0 => __( 'All clients', 'masar-client-portal' ) ), Helpers::client_options() ), 0 );
		UI::submit( __( 'Download JSON', 'masar-client-portal' ), 'button' );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Import', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Upload a JSON file produced by the export above. Existing rows are skipped by id.', 'masar-client-portal' ) . '</p>';
		UI::form_open( 'tools_import', array(), 'masar-form' );
		echo '<p><input type="file" name="masar_json" accept="application/json,.json"></p>';
		UI::submit( __( 'Import JSON', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		$status = \Masar\Uploads::status();

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Client file storage', 'masar-client-portal' ) . '</h2>';
		echo '<p><code>' . esc_html( $status['base'] ) . '</code></p>';
		echo '<p>' . esc_html( $status['summary'] ) . '</p>';
		if ( $status['time'] ) {
			echo '<p class="description">' . esc_html( sprintf(
				/* translators: 1: date, 2: HTTP status of the probe request, 3: HTTP status of the control request. */
				__( 'Last check: %1$s. Probe request: HTTP %2$s. Control request: HTTP %3$s.', 'masar-client-portal' ),
				Helpers::datetime( gmdate( 'Y-m-d H:i:s', (int) $status['time'] ) ),
				$status['code'] ? (string) $status['code'] : __( 'not run', 'masar-client-portal' ),
				$status['control'] ? (string) $status['control'] : __( 'not run', 'masar-client-portal' )
			) ) . '</p>';
		}
		UI::form_open( 'storage_probe', array(), 'masar-inline-form' );
		UI::submit( __( 'Check storage now', 'masar-client-portal' ), 'button' );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Demo client', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Creates a realistic demo client with projects, tasks, 90 days of KPI readings, events, budget, updates, an experiment and a locked snapshot.', 'masar-client-portal' ) . '</p>';
		UI::form_open( 'demo_create', array(), 'masar-inline-form' );
		UI::submit( __( 'Create demo client', 'masar-client-portal' ), 'button' );
		UI::form_close();

		$demo = Clients::all( array( 'is_demo' => 1 ) );
		if ( $demo ) {
			echo '<h3>' . esc_html__( 'Existing demo clients', 'masar-client-portal' ) . '</h3><ul class="masar-list">';
			foreach ( $demo as $client ) {
				echo '<li><a href="' . esc_url( Helpers::client_url( (int) $client['id'] ) ) . '">' . esc_html( $client['name'] ) . '</a>';
				UI::form_open( 'client_delete', array( 'client_id' => (int) $client['id'] ), 'masar-inline-form masar-danger' );
				UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
				UI::form_close();
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
		echo '</div>';
	}
}
