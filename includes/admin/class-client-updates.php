<?php
/**
 * Updates tab.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Attachments;
use Masar\Models\Projects;
use Masar\Models\Updates;

defined( 'ABSPATH' ) || exit;

/**
 * Public updates, internal notes, decisions, experiments and deliverables.
 */
final class Client_Updates {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		$updates   = Updates::for_client( $client_id );
		$projects  = Helpers::project_options( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Add an update', 'masar-client-portal' ) . '</h2>';
		UI::form_open( 'update_save', array( 'client_id' => $client_id ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Type', 'masar-client-portal' ),
			static function () {
				UI::select( 'type', Helpers::update_types(), 'update' );
			}
		);
		UI::row(
			__( 'Visibility', 'masar-client-portal' ),
			static function () {
				UI::select( 'visibility', Helpers::visibilities(), 'public' );
			}
		);
		UI::row(
			__( 'Title', 'masar-client-portal' ),
			static function () {
				UI::input( 'title', '', 'text' );
			}
		);
		UI::row(
			__( 'Body', 'masar-client-portal' ),
			static function () {
				UI::textarea( 'body', '', 5 );
			}
		);
		UI::row(
			__( 'Project', 'masar-client-portal' ),
			static function () use ( $projects ) {
				UI::select( 'project_id', $projects, 0 );
			}
		);
		UI::row(
			__( 'Experiment: hypothesis', 'masar-client-portal' ),
			static function () {
				UI::input( 'meta_hypothesis', '', 'text', array( 'class' => 'large-text' ) );
			}
		);
		UI::row(
			__( 'Experiment: variant A', 'masar-client-portal' ),
			static function () {
				UI::input( 'meta_variant_a', '', 'text', array( 'class' => 'large-text' ) );
			}
		);
		UI::row(
			__( 'Experiment: variant B', 'masar-client-portal' ),
			static function () {
				UI::input( 'meta_variant_b', '', 'text', array( 'class' => 'large-text' ) );
			}
		);
		UI::row(
			__( 'Experiment: result', 'masar-client-portal' ),
			static function () {
				UI::input( 'meta_result', '', 'text', array( 'class' => 'large-text' ) );
			}
		);
		UI::row(
			__( 'Experiment: decision', 'masar-client-portal' ),
			static function () {
				UI::input( 'meta_decision', '', 'text', array( 'class' => 'large-text' ) );
			}
		);
		UI::row(
			__( 'Decision: reason', 'masar-client-portal' ),
			static function () {
				UI::input( 'meta_reason', '', 'text', array( 'class' => 'large-text' ) );
			}
		);
		UI::row(
			__( 'Files', 'masar-client-portal' ),
			static function () {
				printf( '<input type="hidden" name="attachment_ids" id="masar-attachment-ids" value="">' );
				echo '<button type="button" class="button" data-masar-media-multi="masar-attachment-ids">' . esc_html__( 'Choose files', 'masar-client-portal' ) . '</button>';
				echo '<ul class="masar-file-list" data-masar-file-list="masar-attachment-ids"></ul>';
			},
			__( 'Uploaded to the media library and shown to the client as downloads.', 'masar-client-portal' )
		);
		echo '</tbody></table>';
		UI::submit( __( 'Publish update', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Updates', 'masar-client-portal' ) . '</h2>';
		if ( empty( $updates ) ) {
			UI::empty_state( __( 'No updates yet.', 'masar-client-portal' ) );
			echo '</div>';
			return;
		}

		foreach ( $updates as $update ) {
			$meta = Helpers::json( $update['meta'] );
			echo '<div class="masar-update-card">';
			echo '<div class="masar-panel-head">';
			echo '<h3>' . esc_html( $update['title'] ? $update['title'] : Helpers::label( Helpers::update_types(), $update['type'] ) ) . '</h3>';
			\Masar\Portal\Assets::the_markup( UI::badge( Helpers::label( Helpers::update_types(), $update['type'] ), 'is-progress' ) );
			if ( 'internal' === $update['visibility'] ) {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Internal', 'masar-client-portal' ), 'is-planned' ) );
			}
			echo '<span class="description">' . esc_html( Helpers::datetime( $update['created_at'] ) ) . '</span>';
			UI::form_open( 'update_delete', array( 'client_id' => $client_id, 'update_id' => (int) $update['id'] ), 'masar-inline-form masar-danger' );
			UI::submit( __( 'Delete', 'masar-client-portal' ), 'button-link-delete' );
			UI::form_close();
			echo '</div>';

			if ( ! empty( $update['body'] ) ) {
				echo '<div class="masar-update-body">' . wp_kses_post( wpautop( esc_html( $update['body'] ) ) ) . '</div>';
			}

			$meta_rows = array(
				'hypothesis' => __( 'Hypothesis', 'masar-client-portal' ),
				'variant_a'  => __( 'Variant A', 'masar-client-portal' ),
				'variant_b'  => __( 'Variant B', 'masar-client-portal' ),
				'result'     => __( 'Result', 'masar-client-portal' ),
				'decision'   => __( 'Decision', 'masar-client-portal' ),
				'reason'     => __( 'Reason', 'masar-client-portal' ),
			);
			$has_meta  = false;
			foreach ( $meta_rows as $key => $label ) {
				if ( ! empty( $meta[ $key ] ) ) {
					$has_meta = true;
				}
			}
			if ( $has_meta ) {
				echo '<dl class="masar-meta">';
				foreach ( $meta_rows as $key => $label ) {
					if ( empty( $meta[ $key ] ) ) {
						continue;
					}
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $meta[ $key ] ) . '</dd>';
				}
				echo '</dl>';
			}

			$files = Attachments::for_update( (int) $update['id'] );
			if ( $files ) {
				echo '<ul class="masar-attachments">';
				foreach ( $files as $file ) {
					$url = Attachments::url( $file );
					if ( $url ) {
						echo '<li><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( Attachments::name( $file ) ) . '</a></li>';
					}
				}
				echo '</ul>';
			}

			echo '<details class="masar-update-edit"><summary>' . esc_html__( 'Edit', 'masar-client-portal' ) . '</summary>';
			UI::form_open( 'update_save', array( 'client_id' => $client_id, 'update_id' => (int) $update['id'] ) );
			echo '<table class="form-table" role="presentation"><tbody>';
			UI::row(
				__( 'Type', 'masar-client-portal' ),
				static function () use ( $update ) {
					UI::select( 'type', Helpers::update_types(), $update['type'] );
				}
			);
			UI::row(
				__( 'Visibility', 'masar-client-portal' ),
				static function () use ( $update ) {
					UI::select( 'visibility', Helpers::visibilities(), $update['visibility'] );
				}
			);
			UI::row(
				__( 'Title', 'masar-client-portal' ),
				static function () use ( $update ) {
					UI::input( 'title', $update['title'] );
				}
			);
			UI::row(
				__( 'Body', 'masar-client-portal' ),
				static function () use ( $update ) {
					UI::textarea( 'body', $update['body'], 5 );
				}
			);
			foreach ( array( 'hypothesis', 'variant_a', 'variant_b', 'result', 'decision', 'reason' ) as $key ) {
				UI::row(
					$key,
					static function () use ( $meta, $key ) {
						UI::input( 'meta_' . $key, isset( $meta[ $key ] ) ? $meta[ $key ] : '', 'text', array( 'class' => 'large-text' ) );
					}
				);
			}
			echo '</tbody></table>';
			UI::submit( __( 'Save update', 'masar-client-portal' ) );
			UI::form_close();
			echo '</details>';
			echo '</div>';
		}
		echo '</div>';
	}
}
