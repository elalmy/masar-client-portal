<?php
/**
 * API keys screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Api_Keys;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and revokes REST keys.
 */
final class Api_Keys_Screen {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		$new_key = get_transient( 'masar_new_key_' . get_current_user_id() );
		$keys    = Api_Keys::all();

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'API keys', 'masar-client-portal' ), __( 'Let n8n, Make or Google Apps Script push readings and tasks.', 'masar-client-portal' ) );

		if ( $new_key ) {
			delete_transient( 'masar_new_key_' . get_current_user_id() );
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Copy this key now. It is shown only once.', 'masar-client-portal' ) . '</strong></p>';
			echo '<p><code>' . esc_html( $new_key ) . '</code></p></div>';
		}

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Create a key', 'masar-client-portal' ) . '</h2>';
		UI::form_open( 'api_key_create' );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Label', 'masar-client-portal' ),
			static function () {
				UI::input( 'label', '', 'text', array( 'required' => true, 'placeholder' => __( 'n8n nightly sync', 'masar-client-portal' ) ) );
			}
		);
		UI::row(
			__( 'Scopes', 'masar-client-portal' ),
			static function () {
				foreach ( Api_Keys::scopes() as $scope => $label ) {
					printf(
						'<label class="masar-check"><input type="checkbox" name="scopes[]" value="%1$s"%2$s> %3$s</label><br>',
						esc_attr( $scope ),
						'read' === $scope ? ' checked' : '',
						esc_html( $label )
					);
				}
			}
		);
		UI::row(
			__( 'Client', 'masar-client-portal' ),
			static function () {
				UI::select( 'client_id', Helpers::client_options( true ), 0 );
			},
			__( 'Leave on "all clients" to let the key reach every client.', 'masar-client-portal' )
		);
		echo '</tbody></table>';
		UI::submit( __( 'Create key', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Keys', 'masar-client-portal' ) . '</h2>';
		if ( empty( $keys ) ) {
			UI::empty_state( __( 'No keys yet.', 'masar-client-portal' ) );
		} else {
			echo '<table class="widefat striped masar-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Label', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Key', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Scopes', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Client', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Last used', 'masar-client-portal' ) . '</th>';
			echo '<th></th>';
			echo '</tr></thead><tbody>';
			foreach ( $keys as $key ) {
				echo '<tr>';
				echo '<td><strong>' . esc_html( $key['label'] ) . '</strong></td>';
				echo '<td><code>' . esc_html( $key['key_prefix'] ) . '…</code></td>';
				echo '<td>' . esc_html( implode( ', ', Api_Keys::scope_list( $key ) ) ) . '</td>';
				echo '<td>' . esc_html( $key['client_id'] ? \Masar\Models\Clients::name( (int) $key['client_id'] ) : __( 'All clients', 'masar-client-portal' ) ) . '</td>';
				echo '<td>' . esc_html( $key['last_used_at'] ? Helpers::datetime( $key['last_used_at'] ) : '—' ) . '</td>';
				echo '<td>';
				if ( empty( $key['revoked_at'] ) ) {
					UI::form_open( 'api_key_revoke', array( 'key_id' => (int) $key['id'] ), 'masar-inline-form masar-danger' );
					UI::submit( __( 'Revoke', 'masar-client-portal' ), 'button-link-delete' );
					UI::form_close();
				} else {
					\Masar\Portal\Assets::the_markup( UI::badge( __( 'Revoked', 'masar-client-portal' ), 'is-late' ) );
				}
				echo '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'How to use the API', 'masar-client-portal' ) . '</h2>';
		echo '<p>' . esc_html__( 'Send the key in the X-Masar-Key header. The namespace is masar/v1.', 'masar-client-portal' ) . '</p>';
		$examples = array(
			'GET ' . rest_url( 'masar/v1/clients' ),
			'GET ' . rest_url( 'masar/v1/clients/1/tasks?status=waiting_client' ),
			'POST ' . rest_url( 'masar/v1/kpis/1/readings' ),
			'POST ' . rest_url( 'masar/v1/tasks' ),
			'PATCH ' . rest_url( 'masar/v1/tasks/1' ),
			'POST ' . rest_url( 'masar/v1/updates' ),
			'POST ' . rest_url( 'masar/v1/events' ),
		);
		echo '<ul class="masar-list">';
		foreach ( $examples as $example ) {
			echo '<li><code>' . esc_html( $example ) . '</code></li>';
		}
		echo '</ul>';
		echo '<h3>' . esc_html__( 'Batch KPI readings', 'masar-client-portal' ) . '</h3>';
		echo '<pre class="masar-code">' . esc_html( "curl -X POST '" . rest_url( 'masar/v1/kpis/1/readings' ) . "' \\\n  -H 'X-Masar-Key: masar_xxx' \\\n  -H 'Content-Type: application/json' \\\n  -d '{\"readings\":[{\"date\":\"2026-12-01\",\"value\":1200},{\"date\":\"2026-12-02\",\"value\":1310}]}'" ) . '</pre>';
		echo '<h3>' . esc_html__( 'Create a task', 'masar-client-portal' ) . '</h3>';
		echo '<pre class="masar-code">' . esc_html( "curl -X POST '" . rest_url( 'masar/v1/tasks' ) . "' \\\n  -H 'X-Masar-Key: masar_xxx' \\\n  -H 'Content-Type: application/json' \\\n  -d '{\"client_id\":1,\"title\":\"Fix tracking\",\"lane\":\"now\",\"due_date\":\"2026-12-20\"}'" ) . '</pre>';
		echo '</div>';
		echo '</div>';
	}
}
