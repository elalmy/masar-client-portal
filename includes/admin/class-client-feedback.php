<?php
/**
 * Feedback and case study tabs.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Case_Study;
use Masar\Helpers;
use Masar\Models\Kpis;
use Masar\Models\Nps;

defined( 'ABSPATH' ) || exit;

/**
 * NPS results and the case study builder.
 */
final class Client_Feedback {

	/**
	 * NPS tab.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render_feedback( array $client ) {
		$client_id = (int) $client['id'];
		$scores    = Nps::for_client( $client_id );
		$average   = Nps::average( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Feedback', 'masar-client-portal' ) . '</h2>';
		if ( null !== $average ) {
			echo '<p class="masar-kpi-line">';
			printf(
				/* translators: %s: average score. */
				esc_html__( 'Average score: %s out of 10', 'masar-client-portal' ),
				esc_html( Helpers::number( $average, 1 ) )
			);
			echo '</p>';
		}

		if ( empty( $scores ) ) {
			UI::empty_state( __( 'No feedback yet.', 'masar-client-portal' ) );
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped masar-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Month', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Score', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Comment', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Testimonial', 'masar-client-portal' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $scores as $score ) {
			echo '<tr>';
			echo '<td>' . esc_html( Helpers::period_label( $score['period'] ) ) . '</td>';
			echo '<td>' . esc_html( Helpers::number( (int) $score['score'] ) ) . '</td>';
			echo '<td>' . esc_html( $score['comment'] ) . '</td>';
			echo '<td>';
			if ( ! empty( $score['allow_as_testimonial'] ) ) {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Allowed', 'masar-client-portal' ), 'is-done' ) );
			} else {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Not allowed', 'masar-client-portal' ), 'is-planned' ) );
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Case study tab.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render_case( array $client ) {
		$client_id = (int) $client['id'];
		$existing  = Case_Study::for_client( $client_id );
		$kpis      = Kpis::for_client( $client_id );
		$current   = $existing ? $existing[0] : null;
		$data      = $current ? Case_Study::data( (int) $current->ID ) : array();
		$selected  = isset( $data['kpi_ids'] ) ? array_map( 'intval', (array) $data['kpi_ids'] ) : array();
		$kpi_opts  = array();
		foreach ( $kpis as $kpi ) {
			$kpi_opts[ (int) $kpi['id'] ] = $kpi['name'];
		}

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Case study', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A public page with anonymized results. Only what you select here is published.', 'masar-client-portal' ) . '</p>';

		UI::form_open( 'case_save', array( 'client_id' => $client_id, 'post_id' => $current ? (int) $current->ID : 0 ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Public display name', 'masar-client-portal' ),
			static function () use ( $data ) {
				UI::input( 'anonymized_name', isset( $data['anonymized_name'] ) ? $data['anonymized_name'] : '', 'text', array( 'placeholder' => __( 'Fashion store in Riyadh', 'masar-client-portal' ) ) );
			},
			__( 'Never use the real client name unless the client approved it.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Intro', 'masar-client-portal' ),
			static function () use ( $data ) {
				UI::textarea( 'intro', isset( $data['intro'] ) ? $data['intro'] : '', 3 );
			}
		);
		UI::row(
			__( 'KPIs to include', 'masar-client-portal' ),
			static function () use ( $kpi_opts, $selected ) {
				UI::select( 'kpi_ids', $kpi_opts, $selected, true );
			}
		);
		UI::row(
			__( 'Options', 'masar-client-portal' ),
			static function () use ( $data ) {
				UI::checkbox( 'hide_absolutes', ! empty( $data['hide_absolutes'] ), __( 'Show percent change only, hide absolute numbers', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'include_events', ! empty( $data['include_events'] ), __( 'Include selected events', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'include_experiments', ! empty( $data['include_experiments'] ), __( 'Include experiments', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'use_testimonial', ! empty( $data['use_testimonial'] ), __( 'Include the testimonial from feedback', 'masar-client-portal' ) );
			}
		);
		echo '</tbody></table>';
		UI::submit( __( 'Save case study', 'masar-client-portal' ) );
		UI::form_close();

		if ( $current ) {
			echo '<h3>' . esc_html__( 'Publish', 'masar-client-portal' ) . '</h3>';
			echo '<p>' . esc_html__( 'Shortcode:', 'masar-client-portal' ) . ' <code>[masar_case_study id="' . esc_html( (string) $current->ID ) . '"]</code></p>';
			$permalink = get_permalink( (int) $current->ID );
			if ( $permalink ) {
				echo '<p><a class="button" href="' . esc_url( $permalink ) . '" target="_blank" rel="noopener">' . esc_html__( 'View page', 'masar-client-portal' ) . '</a></p>';
			}
			echo '<p class="description">' . esc_html__( 'You can also add the Masar Case Study block in the editor.', 'masar-client-portal' ) . '</p>';
		}
		echo '</div>';
	}
}
