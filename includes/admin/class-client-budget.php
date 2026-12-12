<?php
/**
 * Budget tab.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Budgets;
use Masar\Models\Projects;

defined( 'ABSPATH' ) || exit;

/**
 * Monthly planned vs spent.
 */
final class Client_Budget {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		$period    = isset( $_GET['period'] ) ? Helpers::sanitize_period( wp_unslash( $_GET['period'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only, sanitized by sanitize_period().
		if ( ! $period ) {
			$period = Helpers::current_period();
		}
		$projects = Projects::for_client( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Budget', 'masar-client-portal' ) . '</h2>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="masar-inline-form">';
		echo '<input type="hidden" name="page" value="masar-clients">';
		echo '<input type="hidden" name="action" value="edit">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $client_id ) . '">';
		echo '<input type="hidden" name="tab" value="budget">';
		echo '<input type="month" name="period" value="' . esc_attr( $period ) . '">';
		UI::submit( __( 'Show month', 'masar-client-portal' ), 'button' );
		echo '</form>';

		if ( empty( $projects ) ) {
			UI::empty_state( __( 'Add a project first.', 'masar-client-portal' ) );
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped masar-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Project', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Planned', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Spent', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Remaining', 'masar-client-portal' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $projects as $project ) {
			$row = Budgets::for_period( (int) $project['id'], $period );
			echo '<tr><td><strong>' . esc_html( $project['title'] ) . '</strong></td>';
			UI::form_open(
				'budget_save',
				array(
					'client_id'  => $client_id,
					'project_id' => (int) $project['id'],
					'period'     => $period,
				),
				'masar-table-form'
			);
			printf(
				'<td><input type="number" step="0.01" name="planned" value="%s" class="small-text"></td>',
				esc_attr( $row ? $row['planned'] : '0' )
			);
			printf(
				'<td><input type="number" step="0.01" name="spent" value="%s" class="small-text"></td>',
				esc_attr( $row ? $row['spent'] : '0' )
			);
			echo '<td>' . esc_html( Helpers::money( $row ? $row['remaining_balance'] : 0, $client['currency'] ) ) . '</td>';
			echo '<td>';
			UI::submit( __( 'Save', 'masar-client-portal' ), 'button button-small' );
			echo '</td>';
			UI::form_close();
			echo '</tr>';
		}
		echo '</tbody></table>';

		$totals = Budgets::totals( $client_id, $period );
		echo '<p class="masar-kpi-line">';
		printf(
			/* translators: 1: planned, 2: spent, 3: remaining. */
			esc_html__( 'Planned %1$s · Spent %2$s · Remaining %3$s', 'masar-client-portal' ),
			esc_html( Helpers::money( $totals['planned'], $client['currency'] ) ),
			esc_html( Helpers::money( $totals['spent'], $client['currency'] ) ),
			esc_html( Helpers::money( $totals['remaining'], $client['currency'] ) )
		);
		echo '</p>';
		echo '</div>';
	}
}
