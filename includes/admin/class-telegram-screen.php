<?php
/**
 * Telegram settings screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Models\Tg_Users;
use Masar\Telegram\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * Bot token, status panel and pairing.
 */
final class Telegram_Screen {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		$status  = Setup::status();
		$mode    = Setup::mode();
		$has_key = '' !== Setup::token();

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'Telegram bot', 'masar-client-portal' ), __( 'Manage clients, tasks and KPIs from Telegram.', 'masar-client-portal' ) );

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Bot token', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Create a bot with @BotFather, paste the token and save. The webhook and the command menu are configured automatically.', 'masar-client-portal' ) . '</p>';
		UI::form_open( 'telegram_save' );
		echo '<table class="form-table" role="presentation"><tbody>';
		UI::row(
			__( 'Token', 'masar-client-portal' ),
			static function () use ( $status ) {
				UI::input( 'token', '', 'text', array( 'class' => 'regular-text', 'placeholder' => $status['masked_token'] ? $status['masked_token'] : '123456:ABC-DEF…' ) );
			},
			__( 'Leave empty to keep the stored token.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Mode', 'masar-client-portal' ),
			static function () use ( $mode ) {
				UI::select(
					'mode',
					array(
						'webhook' => __( 'Webhook (recommended, needs HTTPS)', 'masar-client-portal' ),
						'polling' => __( 'Polling (every minute)', 'masar-client-portal' ),
					),
					$mode
				);
			}
		);
		echo '</tbody></table>';
		UI::submit( __( 'Save and configure', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Status', 'masar-client-portal' ) . '</h2>';
		echo '<table class="widefat striped masar-table"><tbody>';
		$rows = array(
			__( 'Bot', 'masar-client-portal' )        => $status['username'] ? '@' . $status['username'] : '—',
			__( 'Token', 'masar-client-portal' )      => $status['masked_token'] ? $status['masked_token'] : __( 'not set', 'masar-client-portal' ),
			__( 'Mode', 'masar-client-portal' )       => 'polling' === $mode ? __( 'Polling', 'masar-client-portal' ) : __( 'Webhook', 'masar-client-portal' ),
			__( 'Webhook URL', 'masar-client-portal' ) => $status['webhook_url'],
			__( 'Pending updates', 'masar-client-portal' ) => (string) $status['pending'],
			__( 'Last error', 'masar-client-portal' ) => $status['last_error'] ? $status['last_error'] : '—',
			__( 'Last update', 'masar-client-portal' ) => $status['last_update'] ? Helpers::datetime( $status['last_update'] ) : __( 'never', 'masar-client-portal' ),
			__( 'Linked users', 'masar-client-portal' ) => (string) $status['linked'],
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<p class="masar-actions">';
		UI::form_open( 'telegram_setup', array(), 'masar-inline-form' );
		UI::submit( __( 'Re-run setup', 'masar-client-portal' ), 'button' );
		UI::form_close();
		UI::form_open( 'telegram_test', array(), 'masar-inline-form' );
		UI::submit( __( 'Send test message', 'masar-client-portal' ), 'button' );
		UI::form_close();
		if ( $has_key ) {
			UI::form_open( 'telegram_disconnect', array(), 'masar-inline-form masar-danger' );
			UI::submit( __( 'Disconnect bot', 'masar-client-portal' ), 'button-link-delete' );
			UI::form_close();
		}
		echo '</p>';
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Link a user', 'masar-client-portal' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Open Users → Profile, press "Link my Telegram" and send the code to the bot. Codes expire after 10 minutes.', 'masar-client-portal' ) . '</p>';
		$linked = Tg_Users::all( array(), 'id DESC' );
		if ( $linked ) {
			echo '<table class="widefat striped masar-table"><thead><tr>';
			echo '<th>' . esc_html__( 'User', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Chat', 'masar-client-portal' ) . '</th>';
			echo '<th>' . esc_html__( 'Linked', 'masar-client-portal' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $linked as $row ) {
				$user = $row['wp_user_id'] ? get_userdata( (int) $row['wp_user_id'] ) : null;
				echo '<tr>';
				echo '<td>' . esc_html( $user ? $user->display_name : __( 'unlinked', 'masar-client-portal' ) ) . '</td>';
				echo '<td>' . esc_html( $row['tg_username'] ? '@' . $row['tg_username'] : (string) $row['chat_id'] ) . '</td>';
				echo '<td>' . esc_html( $row['linked_at'] ? Helpers::datetime( $row['linked_at'] ) : '—' ) . '</td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		echo '<div class="masar-panel">';
		echo '<h2>' . esc_html__( 'Commands', 'masar-client-portal' ) . '</h2>';
		$commands = array(
			'/start'      => __( 'Link or show help', 'masar-client-portal' ),
			'/help'       => __( 'List every command', 'masar-client-portal' ),
			'/clients'    => __( 'Clients with health and progress', 'masar-client-portal' ),
			'/client'     => __( 'Choose the active client and project', 'masar-client-portal' ),
			'/today'      => __( 'Due today and overdue across my clients', 'masar-client-portal' ),
			'/next'       => __( 'Remaining steps for the active client', 'masar-client-portal' ),
			'/add'        => __( 'Add a task', 'masar-client-portal' ),
			'/phase'      => __( 'Add a phase', 'masar-client-portal' ),
			'/done'       => __( 'Mark a task done', 'masar-client-portal' ),
			'/now'        => __( 'Set the working-on-now task', 'masar-client-portal' ),
			'/wait'       => __( 'Mark a task as waiting on the client', 'masar-client-portal' ),
			'/kpi'        => __( 'Add a KPI reading', 'masar-client-portal' ),
			'/event'      => __( 'Add a chart annotation', 'masar-client-portal' ),
			'/update'     => __( 'Public update to the client', 'masar-client-portal' ),
			'/note'       => __( 'Internal note', 'masar-client-portal' ),
			'/decision'   => __( 'Log a decision with a reason', 'masar-client-portal' ),
			'/experiment' => __( 'Log an experiment', 'masar-client-portal' ),
			'/budget'     => __( 'Update spent for this month', 'masar-client-portal' ),
			'/status'     => __( 'Set health and reason', 'masar-client-portal' ),
			'/link'       => __( 'Portal links for the active client', 'masar-client-portal' ),
			'/report'     => __( 'Generate and lock this month', 'masar-client-portal' ),
			'/find'       => __( 'Search tasks and updates', 'masar-client-portal' ),
			'/undo'       => __( 'Undo my last action', 'masar-client-portal' ),
			'/cancel'     => __( 'Cancel the current step', 'masar-client-portal' ),
			'/logout'     => __( 'Unlink this chat', 'masar-client-portal' ),
		);
		echo '<ul class="masar-list masar-command-list">';
		foreach ( $commands as $command => $label ) {
			echo '<li><code>' . esc_html( $command ) . '</code><span>' . esc_html( $label ) . '</span></li>';
		}
		echo '</ul>';
		echo '</div>';
		echo '</div>';
	}
}
