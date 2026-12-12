<?php
/**
 * Access links tab.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Views;

defined( 'ABSPATH' ) || exit;

/**
 * Secret portal links.
 */
final class Client_Links {

	/**
	 * Render.
	 *
	 * @param array $client Client row.
	 * @return void
	 */
	public static function render( array $client ) {
		$client_id = (int) $client['id'];
		$links     = Access_Links::for_client( $client_id );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Create a link', 'masar-client-portal' ) . '</h2>';
		UI::form_open( 'link_create', array( 'client_id' => $client_id ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Label', 'masar-client-portal' ),
			static function () {
				UI::input( 'label', '', 'text', array( 'placeholder' => __( 'Owner, Marketing manager…', 'masar-client-portal' ) ) );
			}
		);
		UI::row(
			__( 'Password', 'masar-client-portal' ),
			static function () {
				UI::input( 'password', '', 'text', array( 'class' => 'regular-text', 'placeholder' => __( 'Leave empty for no password', 'masar-client-portal' ) ) );
			},
			__( 'Visitors must enter it once; the session is remembered for 30 days.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Permissions', 'masar-client-portal' ),
			static function () {
				UI::checkbox( 'can_see_kpis', true, __( 'Show KPIs and charts', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'can_see_budget', false, __( 'Show the budget', 'masar-client-portal' ) );
			}
		);
		UI::row(
			__( 'Expires', 'masar-client-portal' ),
			static function () {
				UI::input( 'expires_at', '', 'date', array( 'class' => 'small-text' ) );
			},
			__( 'Leave empty for no expiry.', 'masar-client-portal' )
		);
		echo '</tbody></table>';
		UI::submit( __( 'Create link', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Links', 'masar-client-portal' ) . '</h2>';
		if ( empty( $links ) ) {
			UI::empty_state( __( 'No links yet.', 'masar-client-portal' ) );
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped masar-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Label', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Link', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Access', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Views', 'masar-client-portal' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'masar-client-portal' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $links as $link ) {
			$url     = Helpers::portal_url( $link['token'] );
			$valid   = Access_Links::is_valid( $link );
			$history = Views::for_link( (int) $link['id'], 5 );
			echo '<tr>';
			echo '<td><strong>' . esc_html( $link['label'] ) . '</strong></td>';
			echo '<td><input type="text" class="large-text" readonly value="' . esc_url( $url ) . '" onclick="this.select()">';
			printf(
				'<button type="button" class="button button-small" data-masar-copy="%s">%s</button>',
				esc_attr( $url ),
				esc_html__( 'Copy', 'masar-client-portal' )
			);
			echo '<br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open', 'masar-client-portal' ) . '</a>';
			echo '</td>';
			echo '<td>';
			echo esc_html__( 'KPIs', 'masar-client-portal' ) . ': ' . ( $link['can_see_kpis'] ? esc_html__( 'yes', 'masar-client-portal' ) : esc_html__( 'no', 'masar-client-portal' ) );
			echo '<br>' . esc_html__( 'Budget', 'masar-client-portal' ) . ': ' . ( $link['can_see_budget'] ? esc_html__( 'yes', 'masar-client-portal' ) : esc_html__( 'no', 'masar-client-portal' ) );
			echo '<br>' . esc_html__( 'Password', 'masar-client-portal' ) . ': ' . ( Access_Links::needs_password( $link ) ? esc_html__( 'yes', 'masar-client-portal' ) : esc_html__( 'no', 'masar-client-portal' ) );
			echo '</td>';
			echo '<td>' . esc_html( Helpers::number( (int) $link['view_count'] ) );
			echo '<br><span class="description">' . esc_html( $link['last_viewed_at'] ? Helpers::datetime( $link['last_viewed_at'] ) : __( 'never', 'masar-client-portal' ) ) . '</span>';
			echo '</td>';
			echo '<td>';
			if ( $valid ) {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Active', 'masar-client-portal' ), 'is-done' ) );
			} else {
				\Masar\Portal\Assets::the_markup( UI::badge( __( 'Inactive', 'masar-client-portal' ), 'is-late' ) );
			}
			if ( ! empty( $link['expires_at'] ) ) {
				echo '<br><span class="description">' . esc_html( sprintf( /* translators: %s: date. */ __( 'Expires %s', 'masar-client-portal' ), Helpers::date( $link['expires_at'] ) ) ) . '</span>';
			}
			echo '</td>';
			echo '<td class="masar-actions">';
			UI::form_open( 'link_regenerate', array( 'client_id' => $client_id, 'link_id' => (int) $link['id'] ), 'masar-inline-form' );
			UI::submit( __( 'Regenerate', 'masar-client-portal' ), 'button-link' );
			UI::form_close();

			UI::form_open( 'link_password', array( 'client_id' => $client_id, 'link_id' => (int) $link['id'] ), 'masar-inline-form' );
			UI::input( 'password', '', 'text', array( 'class' => 'small-text', 'placeholder' => __( 'new password', 'masar-client-portal' ) ) );
			UI::submit( __( 'Set password', 'masar-client-portal' ), 'button-link' );
			UI::form_close();

			UI::form_open( 'link_revoke', array( 'client_id' => $client_id, 'link_id' => (int) $link['id'] ), 'masar-inline-form masar-danger' );
			UI::submit( __( 'Revoke', 'masar-client-portal' ), 'button-link-delete' );
			UI::form_close();
			echo '</td>';
			echo '</tr>';

			if ( $history ) {
				echo '<tr class="masar-history-row"><td colspan="6">';
				echo '<details><summary>' . esc_html__( 'View history', 'masar-client-portal' ) . '</summary><ul class="masar-list">';
				foreach ( $history as $view ) {
					echo '<li><span>' . esc_html( Helpers::datetime( $view['viewed_at'] ) ) . '</span><span class="description">' . esc_html( mb_substr( $view['user_agent'], 0, 60 ) ) . '</span></li>';
				}
				echo '</ul></details>';
				echo '</td></tr>';
			}
		}

		echo '</tbody></table>';
		echo '</div>';
	}
}
