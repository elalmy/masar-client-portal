<?php
/**
 * KPIs tab.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Charts;
use Masar\Helpers;
use Masar\Models\Events;
use Masar\Models\Kpi_Readings;
use Masar\Models\Kpis;

defined( 'ABSPATH' ) || exit;

/**
 * KPI definitions, readings, CSV import and chart preview.
 */
final class Client_Kpis {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		$kpis      = Kpis::for_client( $client_id );
		$events    = Events::for_client( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Import readings from CSV', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Columns: kpi_name,date,value. The first row may be a header. Dates use YYYY-MM-DD.', 'masar-client-portal' ) . '</p>';
		UI::form_open( 'kpi_csv', array( 'client_id' => $client_id ), 'masar-form' );
		echo '<p><input type="file" name="masar_csv" accept=".csv,text/csv"></p>';
		UI::textarea( 'csv_text', '', 4 );
		UI::submit( __( 'Import CSV', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Add a KPI', 'masar-client-portal' ) . '</h2>';
		UI::form_open( 'kpi_save', array( 'client_id' => $client_id ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Name', 'masar-client-portal' ),
			static function () {
				UI::input( 'name', '', 'text', array( 'required' => true ) );
			}
		);
		UI::row(
			__( 'Unit', 'masar-client-portal' ),
			static function () {
				UI::select( 'unit', Helpers::units(), 'number' );
			}
		);
		UI::row(
			__( 'Direction', 'masar-client-portal' ),
			static function () {
				UI::select(
					'direction',
					array(
						'higher_better' => __( 'Higher is better', 'masar-client-portal' ),
						'lower_better'  => __( 'Lower is better', 'masar-client-portal' ),
					),
					'higher_better'
				);
			}
		);
		UI::row(
			__( 'Baseline', 'masar-client-portal' ),
			static function () {
				UI::input( 'baseline_value', '', 'number', array( 'class' => 'small-text', 'step' => 'any' ) );
			}
		);
		UI::row(
			__( 'Baseline date', 'masar-client-portal' ),
			static function () {
				UI::input( 'baseline_date', '', 'date', array( 'class' => 'small-text' ) );
			}
		);
		UI::row(
			__( 'Target', 'masar-client-portal' ),
			static function () {
				UI::input( 'target_value', '', 'number', array( 'class' => 'small-text', 'step' => 'any' ) );
			}
		);
		UI::row(
			__( 'Target date', 'masar-client-portal' ),
			static function () {
				UI::input( 'target_date', '', 'date', array( 'class' => 'small-text' ) );
			}
		);
		UI::row(
			__( 'Decimals', 'masar-client-portal' ),
			static function () {
				UI::input( 'decimals', 0, 'number', array( 'class' => 'small-text', 'min' => 0, 'max' => 4 ) );
			}
		);
		UI::row(
			__( 'Data source label', 'masar-client-portal' ),
			static function () {
				UI::input( 'data_source_label', 'manual', 'text', array( 'class' => 'regular-text' ) );
			},
			__( 'For example: Meta Ads Manager, Search Console, manual.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Visible to client', 'masar-client-portal' ),
			static function () {
				UI::checkbox( 'visible_to_client', true, __( 'Show this KPI in the portal', 'masar-client-portal' ) );
			}
		);
		echo '</tbody></table>';
		UI::submit( __( 'Add KPI', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		if ( empty( $kpis ) ) {
			UI::empty_state( __( 'No KPIs yet.', 'masar-client-portal' ) );
			return;
		}

		$chart_payload = array();
		foreach ( $kpis as $kpi ) {
			$summary  = Kpis::summary( $kpi );
			$readings = array_slice( $summary['readings'], -8 );
			$chart    = Charts::kpi( $kpi, $summary['readings'], $events );
			$chart_payload[] = array(
				'id'   => (int) $kpi['id'],
				'data' => $chart,
			);

			echo '<div class="masar-panel masar-kpi-admin">';
			echo '<div class="masar-panel-head"><h2>' . esc_html( $kpi['name'] ) . '</h2>';
			echo '<span class="description">' . esc_html( Helpers::label( Helpers::units(), $kpi['unit'] ) . ' · ' . ( 'lower_better' === $kpi['direction'] ? __( 'Lower is better', 'masar-client-portal' ) : __( 'Higher is better', 'masar-client-portal' ) ) ) . '</span>';
			if ( empty( $kpi['visible_to_client'] ) ) {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Hidden from client', 'masar-client-portal' ), 'is-planned' ) );
			}
			echo '</div>';

			echo '<p class="masar-kpi-line">';
			printf(
				/* translators: 1: latest, 2: change, 3: target. */
				esc_html__( 'Latest %1$s · %2$s vs baseline · target %3$s', 'masar-client-portal' ),
				esc_html( Kpis::format_value( $kpi, $summary['latest_value'] ) ),
				esc_html( Helpers::pct_label( $summary['change'] ) ),
				esc_html( Kpis::format_value( $kpi, $kpi['target_value'] ) )
			);
			echo '</p>';

			echo '<div class="masar-chart-wrap"><canvas id="masar-admin-chart-' . esc_attr( (int) $kpi['id'] ) . '" height="200"></canvas></div>';

			echo '<h3>' . esc_html__( 'Readings', 'masar-client-portal' ) . '</h3>';
			if ( $readings ) {
				echo '<table class="widefat striped masar-table"><thead><tr>';
				echo '<th>' . esc_html__( 'Date', 'masar-client-portal' ) . '</th>';
				echo '<th>' . esc_html__( 'Value', 'masar-client-portal' ) . '</th>';
				echo '<th>' . esc_html__( 'Source', 'masar-client-portal' ) . '</th>';
				echo '<th></th>';
				echo '</tr></thead><tbody>';
				foreach ( $readings as $reading ) {
					echo '<tr>';
					echo '<td>' . esc_html( Helpers::date( $reading['recorded_on'] ) ) . '</td>';
					echo '<td>' . esc_html( Helpers::number( $reading['value'], (int) $kpi['decimals'] ) ) . '</td>';
					echo '<td>' . esc_html( Helpers::label( Helpers::sources(), $reading['source'] ) ) . '</td>';
					echo '<td>';
					UI::form_open( 'reading_delete', array( 'client_id' => $client_id, 'reading_id' => (int) $reading['id'] ), 'masar-inline-form masar-danger' );
					UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
					UI::form_close();
					echo '</td>';
					echo '</tr>';
				}
				echo '</tbody></table>';
			} else {
				UI::empty_state( __( 'No readings yet.', 'masar-client-portal' ) );
			}

			UI::form_open( 'reading_save', array( 'client_id' => $client_id, 'kpi_id' => (int) $kpi['id'] ), 'masar-inline-form' );
			UI::input( 'recorded_on', Helpers::today(), 'date', array( 'class' => 'small-text' ) );
			UI::input( 'value', '', 'number', array( 'class' => 'small-text', 'step' => 'any', 'required' => true ) );
			UI::submit( __( 'Add or update reading', 'masar-client-portal' ), 'button' );
			UI::form_close();

			echo '<details class="masar-kpi-edit"><summary>' . esc_html__( 'Edit KPI', 'masar-client-portal' ) . '</summary>';
			UI::form_open( 'kpi_save', array( 'client_id' => $client_id, 'kpi_id' => (int) $kpi['id'] ) );
			echo '<table class="form-table" role="presentation"><tbody>';
			UI::row(
				__( 'Name', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'name', $kpi['name'], 'text', array( 'required' => true ) );
				}
			);
			UI::row(
				__( 'Unit', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::select( 'unit', Helpers::units(), $kpi['unit'] );
				}
			);
			UI::row(
				__( 'Direction', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::select(
						'direction',
						array(
							'higher_better' => __( 'Higher is better', 'masar-client-portal' ),
							'lower_better'  => __( 'Lower is better', 'masar-client-portal' ),
						),
						$kpi['direction']
					);
				}
			);
			UI::row(
				__( 'Baseline', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'baseline_value', $kpi['baseline_value'], 'number', array( 'class' => 'small-text', 'step' => 'any' ) );
				}
			);
			UI::row(
				__( 'Baseline date', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'baseline_date', $kpi['baseline_date'], 'date', array( 'class' => 'small-text' ) );
				}
			);
			UI::row(
				__( 'Target', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'target_value', $kpi['target_value'], 'number', array( 'class' => 'small-text', 'step' => 'any' ) );
				}
			);
			UI::row(
				__( 'Target date', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'target_date', $kpi['target_date'], 'date', array( 'class' => 'small-text' ) );
				}
			);
			UI::row(
				__( 'Decimals', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'decimals', $kpi['decimals'], 'number', array( 'class' => 'small-text', 'min' => 0, 'max' => 4 ) );
				}
			);
			UI::row(
				__( 'Data source label', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::input( 'data_source_label', $kpi['data_source_label'] );
				}
			);
			UI::row(
				__( 'Visible to client', 'masar-client-portal' ),
				static function () use ( $kpi ) {
					UI::checkbox( 'visible_to_client', ! empty( $kpi['visible_to_client'] ), __( 'Show this KPI in the portal', 'masar-client-portal' ) );
				}
			);
			echo '</tbody></table>';
			UI::submit( __( 'Save KPI', 'masar-client-portal' ) );
			UI::form_close();

			UI::form_open( 'kpi_delete', array( 'client_id' => $client_id, 'kpi_id' => (int) $kpi['id'] ), 'masar-inline-form masar-danger' );
			UI::submit( __( 'Delete KPI', 'masar-client-portal' ), 'button-link-delete' );
			UI::form_close();
			echo '</details>';
			echo '</div>';
		}

		wp_print_inline_script_tag(
			wp_json_encode( $chart_payload, JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type' => 'application/json',
				'id'   => 'masar-admin-chart-data',
			)
		);
	}

	/**
	 * Import a CSV of readings.
	 *
	 * @param int    $client_id Client id.
	 * @param string $csv       CSV text.
	 * @param string $source    Source key.
	 * @return array{imported:int,skipped:int,errors:string[]}
	 */
	public static function import_csv( $client_id, $csv, $source = 'csv' ) {
		$result = array(
			'imported' => 0,
			'skipped'  => 0,
			'errors'   => array(),
		);

		$kpis    = array();
		$kpi_ids = array();
		foreach ( Kpis::for_client( (int) $client_id ) as $kpi ) {
			$kpis[ mb_strtolower( trim( $kpi['name'] ) ) ] = (int) $kpi['id'];
			$kpi_ids[ (int) $kpi['id'] ]                  = (int) $kpi['id'];
		}

		$lines = preg_split( '/\r\n|\r|\n/', (string) $csv );
		$first = true;
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$cells = str_getcsv( $line );
			if ( count( $cells ) < 3 ) {
				++$result['skipped'];
				continue;
			}
			$name  = mb_strtolower( trim( (string) $cells[0] ) );
			$date  = trim( (string) $cells[1] );
			$value = trim( (string) $cells[2] );

			if ( $first && ! is_numeric( $value ) ) {
				$first = false;
				continue;
			}
			$first = false;

			if ( ! isset( $kpis[ $name ] ) && isset( $kpi_ids[ (int) $name ] ) ) {
				$kpis[ $name ] = $kpi_ids[ (int) $name ];
			}

			if ( ! isset( $kpis[ $name ] ) ) {
				/* translators: %s: KPI name. */
				$result['errors'][] = sprintf( __( 'Unknown KPI: %s', 'masar-client-portal' ), $cells[0] );
				++$result['skipped'];
				continue;
			}
			$reading = Kpi_Readings::upsert( $kpis[ $name ], $date, $value, $source );
			if ( is_wp_error( $reading ) ) {
				$result['errors'][] = $reading->get_error_message();
				++$result['skipped'];
				continue;
			}
			++$result['imported'];
		}

		return $result;
	}
}
