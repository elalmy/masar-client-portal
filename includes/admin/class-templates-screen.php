<?php
/**
 * Templates screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for plan templates.
 */
final class Templates_Screen {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		$edit_id  = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$editing  = $edit_id ? Templates::get( $edit_id ) : null;
		$template = Templates::all();

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'Templates', 'masar-client-portal' ), __( 'Reusable plans: phases, tasks and KPI definitions.', 'masar-client-portal' ) );

		echo '<div class="masar-panel">';
		echo '<h2>' . ( $editing ? esc_html__( 'Edit template', 'masar-client-portal' ) : esc_html__( 'New template', 'masar-client-portal' ) ) . '</h2>';
		UI::form_open( 'template_save', $editing ? array( 'template_id' => (int) $editing['id'] ) : array() );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Name', 'masar-client-portal' ),
			static function () use ( $editing ) {
				UI::input( 'name', $editing ? $editing['name'] : '', 'text', array( 'required' => true ) );
			}
		);
		UI::row(
			__( 'Description', 'masar-client-portal' ),
			static function () use ( $editing ) {
				UI::textarea( 'description', $editing ? $editing['description'] : '', 2 );
			}
		);
		UI::row(
			__( 'Structure (JSON)', 'masar-client-portal' ),
			static function () use ( $editing ) {
				$structure = $editing ? $editing['structure'] : '{"phases":[{"title":"Phase 1","offset":0,"duration":7,"tasks":[{"title":"First task","lane":"now","due_offset":2,"visibility":"public"}]}],"kpis":[{"name":"Sessions","unit":"number","direction":"higher_better"}]}';
				UI::textarea( 'structure', $structure, 10 );
			},
			__( 'phases[] with title, offset (days from start), duration (days) and tasks[] with title, lane, due_offset and visibility. Optional kpis[].', 'masar-client-portal' )
		);
		echo '</tbody></table>';
		UI::submit( $editing ? __( 'Save template', 'masar-client-portal' ) : __( 'Create template', 'masar-client-portal' ) );
		if ( $editing ) {
			printf(
				' <a class="button" href="%s">%s</a>',
				esc_url( Helpers::admin_url( 'masar-templates' ) ),
				esc_html__( 'Cancel', 'masar-client-portal' )
			);
		}
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'All templates', 'masar-client-portal' ) . '</h2>';
		echo '<table class="widefat striped masar-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Name', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Description', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Phases', 'masar-client-portal' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';
		foreach ( $template as $row ) {
			$structure = Helpers::json( $row['structure'] );
			$phases    = isset( $structure['phases'] ) ? count( (array) $structure['phases'] ) : 0;
			echo '<tr>';
			echo '<td><strong>' . esc_html( $row['name'] ) . '</strong></td>';
			echo '<td>' . esc_html( $row['description'] ) . '</td>';
			echo '<td>' . esc_html( Helpers::number( $phases ) ) . '</td>';
			echo '<td class="masar-actions">';
			printf(
				'<a href="%s">%s</a> ',
				esc_url( Helpers::admin_url( 'masar-templates', array( 'id' => (int) $row['id'] ) ) ),
				esc_html__( 'Edit', 'masar-client-portal' )
			);
			UI::form_open( 'template_delete', array( 'template_id' => (int) $row['id'] ), 'masar-inline-form masar-danger' );
			UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
			UI::form_close();
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		UI::form_open( 'template_seed', array(), 'masar-inline-form' );
		UI::submit( __( 'Restore the four default templates', 'masar-client-portal' ), 'button' );
		UI::form_close();
		echo '</div>';
		echo '</div>';
	}
}
