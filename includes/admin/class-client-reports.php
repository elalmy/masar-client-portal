<?php
/**
 * Reports tab.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Snapshots;

defined( 'ABSPATH' ) || exit;

/**
 * Monthly locked snapshots.
 */
final class Client_Reports {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		\Masar\Workspace::ledger( $client );
		$snapshots = Snapshots::for_client( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Generate a monthly report', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A locked snapshot keeps the numbers exactly as they were. Later edits never change it.', 'masar-client-portal' ) . '</p>';
		UI::form_open( 'snapshot_lock', array( 'client_id' => $client_id ), 'masar-inline-form' );
		UI::input( 'period', Helpers::current_period(), 'month', array( 'class' => 'small-text' ) );
		UI::submit( __( 'Generate and lock month', 'masar-client-portal' ), 'button button-primary' );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Locked months', 'masar-client-portal' ) . '</h2>';
		if ( empty( $snapshots ) ) {
			UI::empty_state( __( 'No locked months yet.', 'masar-client-portal' ) );
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped masar-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Month', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Locked', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'By', 'masar-client-portal' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';
		foreach ( $snapshots as $snapshot ) {
			$user = $snapshot['locked_by'] ? get_userdata( (int) $snapshot['locked_by'] ) : null;
			echo '<tr>';
			echo '<td><strong>' . esc_html( Helpers::period_label( $snapshot['period'] ) ) . '</strong></td>';
			echo '<td>' . esc_html( Helpers::datetime( $snapshot['locked_at'] ) ) . '</td>';
			echo '<td>' . esc_html( $user ? $user->display_name : '—' ) . '</td>';
			echo '<td>';
			$links = array_values( array_filter( \Masar\Models\Access_Links::for_client( $client_id ), static function ( $link ) {
				return 'portal' === $link['kind'] && \Masar\Models\Access_Links::is_valid( $link );
			} ) );
			if ( ! empty( $links ) ) {
				$url = add_query_arg( 'masar_report', $snapshot['period'], Helpers::portal_url( $links[0]['token'] ) );
				echo '<a class="button button-small" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Printable view', 'masar-client-portal' ) . '</a>';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';
	}
}
