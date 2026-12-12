<?php
/**
 * Events tab.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Events;
use Masar\Models\Projects;

defined( 'ABSPATH' ) || exit;

/**
 * Chart annotations.
 */
final class Client_Events {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		$events    = Events::for_client( $client_id );
		$projects  = Helpers::project_options( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Add an event', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Events appear as vertical markers on the KPI charts.', 'masar-client-portal' ) . '</p>';
		UI::form_open( 'event_save', array( 'client_id' => $client_id ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Label', 'masar-client-portal' ),
			static function () {
				UI::input( 'label', '', 'text', array( 'required' => true, 'placeholder' => __( 'Launched retargeting', 'masar-client-portal' ) ) );
			}
		);
		UI::row(
			__( 'Date', 'masar-client-portal' ),
			static function () {
				UI::input( 'event_date', Helpers::today(), 'date', array( 'class' => 'small-text' ) );
			}
		);
		UI::row(
			__( 'Description', 'masar-client-portal' ),
			static function () {
				UI::textarea( 'description', '', 2 );
			}
		);
		UI::row(
			__( 'Project', 'masar-client-portal' ),
			static function () use ( $projects ) {
				UI::select( 'project_id', $projects, 0 );
			}
		);
		UI::row(
			__( 'Visibility', 'masar-client-portal' ),
			static function () {
				UI::select( 'visibility', Helpers::visibilities(), 'public' );
			}
		);
		echo '</tbody></table>';
		UI::submit( __( 'Add event', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Events', 'masar-client-portal' ) . '</h2>';
		if ( empty( $events ) ) {
			UI::empty_state( __( 'No events yet.', 'masar-client-portal' ) );
		} else {
			echo '<table class="widefat striped masar-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Date', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Label', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Description', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Visibility', 'masar-client-portal' ) . '</th>';
			echo '<th></th>';
			echo '</tr></thead><tbody>';
			foreach ( $events as $event ) {
				echo '<tr>';
				echo '<td>' . esc_html( Helpers::date( $event['event_date'] ) ) . '</td>';
				echo '<td><strong>' . esc_html( $event['label'] ) . '</strong></td>';
				echo '<td>' . esc_html( $event['description'] ) . '</td>';
				echo '<td>' . esc_html( Helpers::label( Helpers::visibilities(), $event['visibility'] ) ) . '</td>';
				echo '<td>';
				UI::form_open( 'event_delete', array( 'client_id' => $client_id, 'event_id' => (int) $event['id'] ), 'masar-inline-form masar-danger' );
				UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
				UI::form_close();
				echo '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
