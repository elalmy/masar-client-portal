<?php
/**
 * Notifications.
 *
 * @package Masar
 */

namespace Masar\Notifications;

use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Clients;
use Masar\Models\Kpi_Readings;
use Masar\Models\Kpis;
use Masar\Models\Tasks;
use Masar\Models\Tg_Users;
use Masar\Settings;
use Masar\Telegram\Api;
use Masar\Telegram\Bot;

defined( 'ABSPATH' ) || exit;

/**
 * Telegram and email notifications.
 */
final class Notifier {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'masar_portal_opened', array( __CLASS__, 'portal_opened' ), 10, 2 );
		add_action( 'masar_client_response', array( __CLASS__, 'client_response' ), 10, 4 );
		add_action( 'masar_client_upload', array( __CLASS__, 'client_upload' ), 10, 3 );
		add_action( 'masar_task_done', array( __CLASS__, 'task_done' ), 10, 2 );
		add_action( 'masar_phase_completed', array( __CLASS__, 'phase_completed' ), 10, 2 );
		add_action( 'masar_snapshot_locked', array( __CLASS__, 'snapshot_locked' ), 10, 4 );
		add_action( 'masar_nps_submitted', array( __CLASS__, 'nps_submitted' ), 10, 4 );
		add_action( 'masar_task_overdue', array( __CLASS__, 'task_overdue' ) );
		add_action( 'masar_engagement_alert', array( __CLASS__, 'engagement_alert' ) );
	}

	/**
	 * Linked chats of the users who may see a client.
	 *
	 * @param int $client_id Client id.
	 * @return array
	 */
	private static function chats_for_client( $client_id ) {
		$chats = array();
		foreach ( Tg_Users::all() as $row ) {
			if ( empty( $row['wp_user_id'] ) ) {
				continue;
			}
			$user = get_userdata( (int) $row['wp_user_id'] );
			if ( ! $user ) {
				continue;
			}
			if ( user_can( $user, \Masar\Roles::CAP_MANAGE ) ) {
				$chats[] = (int) $row['chat_id'];
				continue;
			}
			if ( user_can( $user, \Masar\Roles::CAP_WORK ) && in_array( (int) $client_id, Helpers::assigned_client_ids( (int) $user->ID ), true ) ) {
				$chats[] = (int) $row['chat_id'];
			}
		}
		return array_values( array_unique( $chats ) );
	}

	/**
	 * Send a Telegram message to the staff of a client.
	 *
	 * @param int        $client_id Client id.
	 * @param string     $text      HTML text.
	 * @param array|null $keyboard  Inline keyboard.
	 * @return void
	 */
	public static function to_staff( $client_id, $text, $keyboard = null ) {
		foreach ( self::chats_for_client( $client_id ) as $chat_id ) {
			Api::send_message( $chat_id, $text, $keyboard );
		}
	}

	/**
	 * Email the client contact.
	 *
	 * @param array  $client  Client row.
	 * @param string $subject Subject.
	 * @param array  $lines   Body lines.
	 * @return void
	 */
	public static function to_client( array $client, $subject, array $lines ) {
		if ( empty( $client['notify_client_email'] ) || empty( $client['contact_email'] ) ) {
			return;
		}
		$body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;color:#0f172a;">';
		$body .= '<h1 style="font-size:18px;margin:0 0 4px;">' . esc_html( $client['name'] ) . '</h1>';
		$body .= '<p style="color:#64748b;font-size:13px;margin:0 0 16px;">' . esc_html( Helpers::platform_name() ) . '</p>';
		$body .= '<h2 style="font-size:16px;margin:0 0 8px;">' . esc_html( $subject ) . '</h2>';
		foreach ( $lines as $line ) {
			$body .= '<p style="margin:0 0 8px;font-size:14px;">' . esc_html( $line ) . '</p>';
		}
		$body .= '<hr style="border:0;border-top:1px solid #e2e8f0;margin:16px 0;">';
		$body .= '<p style="color:#64748b;font-size:12px;">' . esc_html__( 'You receive this email because email notifications are enabled for your client portal. Ask your account manager to turn them off.', 'masar-client-portal' ) . '</p>';
		$body .= '</div>';

		wp_mail(
			$client['contact_email'],
			$subject,
			$body,
			array( 'Content-Type: text/html; charset=UTF-8' )
		);
	}

	/**
	 * Portal opened, throttled to once per link per six hours.
	 *
	 * @param array $link   Link row.
	 * @param array $client Client row.
	 * @return void
	 */
	public static function portal_opened( array $link, array $client ) {
		$key = 'masar_opened_' . (int) $link['id'];
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 6 * HOUR_IN_SECONDS );

		$text = sprintf(
			/* translators: 1: client, 2: link label. */
			__( '👀 <b>%1$s</b> opened the portal (%2$s).', 'masar-client-portal' ),
			Bot::escape( $client['name'] ),
			Bot::escape( $link['label'] )
		);
		self::to_staff(
			(int) $client['id'],
			$text,
			array(
				array(
					array(
						'text' => __( 'Open in WP', 'masar-client-portal' ),
						'url'  => Helpers::client_url( (int) $client['id'] ),
					),
				),
			)
		);

		if ( Settings::get( 'email_portal_opened', 1 ) ) {
			self::to_client(
				$client,
				__( 'Your portal was opened', 'masar-client-portal' ),
				array(
					sprintf(
						/* translators: %s: date. */
						__( 'Someone opened your Masar portal on %s.', 'masar-client-portal' ),
						Helpers::datetime( Helpers::now() )
					),
				)
			);
		}
	}

	/**
	 * Task marked done.
	 *
	 * @param array $task   Task row.
	 * @param array $before Row before the change.
	 * @return void
	 */
	public static function task_done( $task, $before ) {
		if ( ! is_array( $task ) ) {
			return;
		}
		$client_id = Tasks::client_id( (int) $task['id'] );
		$client    = Clients::get( $client_id );
		if ( ! $client ) {
			return;
		}
		$text = sprintf(
			/* translators: 1: task, 2: client. */
			__( '✅ <b>%1$s</b> done for %2$s.', 'masar-client-portal' ),
			Bot::escape( $task['title'] ),
			Bot::escape( $client['name'] )
		);
		self::to_staff( $client_id, $text );
	}

	/**
	 * Phase completed.
	 *
	 * @param array $phase     Phase row.
	 * @param int   $client_id Client id.
	 * @return void
	 */
	public static function phase_completed( $phase, $client_id ) {
		$client = Clients::get( (int) $client_id );
		if ( ! $client || ! is_array( $phase ) ) {
			return;
		}
		self::to_staff(
			(int) $client_id,
			sprintf(
				/* translators: 1: phase, 2: client. */
				__( '🏁 Phase <b>%1$s</b> completed for %2$s.', 'masar-client-portal' ),
				Bot::escape( $phase['title'] ),
				Bot::escape( $client['name'] )
			)
		);
		if ( Settings::get( 'email_phase_completed', 1 ) ) {
			self::to_client(
				$client,
				__( 'A phase was completed', 'masar-client-portal' ),
				array(
					sprintf(
						/* translators: %s: phase title. */
						__( 'The phase "%s" is complete. Open your portal to see what is next.', 'masar-client-portal' ),
						$phase['title']
					),
				)
			);
		}
	}

	/**
	 * Monthly report locked.
	 *
	 * @param int    $client_id Client id.
	 * @param string $period    Period.
	 * @param int    $snapshot  Snapshot id.
	 * @return void
	 */
	public static function snapshot_locked( $client_id, $period, $snapshot, $source = '' ) {
		$client = Clients::get( (int) $client_id );
		if ( ! $client ) {
			return;
		}
		self::to_staff(
			(int) $client_id,
			sprintf(
				/* translators: 1: month, 2: client. */
				__( '🔒 Report locked for %1$s · %2$s.', 'masar-client-portal' ),
				Bot::escape( Helpers::period_label( $period ) ),
				Bot::escape( $client['name'] )
			)
		);
		if ( 'monthly' !== $source && Settings::get( 'email_report_locked', 1 ) ) {
			self::to_client(
				$client,
				__( 'Your monthly report is ready', 'masar-client-portal' ),
				array(
					sprintf(
						/* translators: %s: month. */
						__( 'The report for %s is locked and ready to read.', 'masar-client-portal' ),
						Helpers::period_label( $period )
					),
				)
			);
		}
	}

	/**
	 * NPS received.
	 *
	 * @param int    $client_id Client id.
	 * @param int    $score     Score.
	 * @param string $comment   Comment.
	 * @param int    $row_id    Row id.
	 * @return void
	 */
	public static function nps_submitted( $client_id, $score, $comment, $row_id ) {
		$client = Clients::get( (int) $client_id );
		if ( ! $client ) {
			return;
		}
		self::to_staff(
			(int) $client_id,
			sprintf(
				/* translators: 1: client, 2: score. */
				__( '⭐ <b>%1$s</b> left a score of %2$s/10.', 'masar-client-portal' ),
				Bot::escape( $client['name'] ),
				Helpers::number( (int) $score )
			)
		);
	}

	/**
	 * A client answered an item that was waiting on them.
	 *
	 * Telegram when the client has a linked chat, the admin email otherwise.
	 *
	 * @param array  $client  Client row.
	 * @param array  $task    Task row.
	 * @param string $kind    done or question.
	 * @param string $comment Client note.
	 * @return void
	 */
	public static function client_response( array $client, array $task, $kind, $comment ) {
		$question = 'question' === $kind;
		$lines    = array();

		$lines[] = $question
			? sprintf(
				/* translators: 1: client name, 2: task title. */
				__( '❓ %1$s asked about "%2$s"', 'masar-client-portal' ),
				Bot::escape( $client['name'] ),
				Bot::escape( $task['title'] )
			)
			: sprintf(
				/* translators: 1: client name, 2: task title. */
				__( '✅ %1$s marked "%2$s" done', 'masar-client-portal' ),
				Bot::escape( $client['name'] ),
				Bot::escape( $task['title'] )
			);

		if ( '' !== trim( (string) $comment ) ) {
			$lines[] = '“' . Bot::escape( $comment ) . '”';
		}

		$text = implode( "\n", $lines );

		if ( self::chats_for_client( (int) $client['id'] ) ) {
			self::to_staff(
				(int) $client['id'],
				$text,
				array(
					array(
						array(
							'text' => __( 'Open in WP', 'masar-client-portal' ),
							'url'  => Helpers::client_url( (int) $client['id'], 'plan' ),
						),
					),
				)
			);
			return;
		}

		$admin_email = get_option( 'admin_email' );
		if ( $admin_email ) {
			wp_mail(
				$admin_email,
				sprintf(
					/* translators: 1: site name, 2: client name. */
					__( '[%1$s] %2$s replied in the portal', 'masar-client-portal' ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					$client['name']
				),
				wp_strip_all_tags( $text )
			);
		}
	}

	/**
	 * A task became overdue.
	 *
	 * @param array $task Task row.
	 * @return void
	 */
	public static function task_overdue( $task ) {
		if ( ! is_array( $task ) ) {
			return;
		}
		$client_id = Tasks::client_id( (int) $task['id'] );
		$client    = Clients::get( $client_id );
		if ( ! $client ) {
			return;
		}
		self::to_staff(
			$client_id,
			sprintf(
				/* translators: 1: task, 2: client, 3: days. */
				__( '⏰ <b>%1$s</b> is overdue for %2$s (%3$s days).', 'masar-client-portal' ),
				Bot::escape( $task['title'] ),
				Bot::escape( $client['name'] ),
				Helpers::number( Helpers::days_overdue( $task['due_date'] ) )
			),
			array(
				array(
					array(
						'text'          => __( '✅ Done', 'masar-client-portal' ),
						'callback_data' => 't:d:' . (int) $task['id'],
					),
					array(
						'text'          => __( '⏰ Postpone 1 day', 'masar-client-portal' ),
						'callback_data' => 't:p:' . (int) $task['id'],
					),
					array(
						'text'          => __( 'Open in WP', 'masar-client-portal' ),
						'url'           => Helpers::client_url( $client_id, 'plan' ),
					),
				),
			)
		);
	}

	/**
	 * A client sent a file from the portal.
	 *
	 * @param array $client Client row.
	 * @param array $task   Task row.
	 * @param array $row    Attachment row.
	 * @return void
	 */
	public static function client_upload( array $client, array $task, $row ) {
		$text = sprintf(
			/* translators: 1: client name, 2: file name, 3: task title. */
			__( '📎 %1$s sent "%2$s" on "%3$s"', 'masar-client-portal' ),
			$client['name'],
			\Masar\Models\Attachments::name( (array) $row ),
			$task['title']
		);

		self::to_staff( (int) $client['id'], $text );
	}

	/**
	 * Clients who have not opened the portal for longer than the alert threshold.
	 *
	 * @return array Rows with id, name, days and label.
	 */
	public static function quiet_clients() {
		$limit = max( 1, (int) Settings::get( 'engagement_alert_days', 14 ) );
		$out   = array();

		foreach ( Clients::all( array(), 'name ASC', 200 ) as $client ) {
			$state = Helpers::engagement( (int) $client['id'] );
			if ( null === $state['days'] ) {
				if ( Helpers::days_since( $client['created_at'] ) < $limit ) {
					continue;
				}
			} elseif ( $state['days'] < $limit ) {
				continue;
			}

			$out[] = array(
				'id'    => (int) $client['id'],
				'name'  => $client['name'],
				'days'  => $state['days'],
				'label' => $state['label'],
			);
		}

		return $out;
	}

	/**
	 * One summary notification for every quiet client.
	 */
	public static function engagement_alert() {
		$quiet = self::quiet_clients();
		if ( empty( $quiet ) ) {
			return;
		}

		$lines   = array( '<b>' . Bot::escape( __( 'Portal engagement alert', 'masar-client-portal' ) ) . '</b>' );
		$lines[] = sprintf(
			/* translators: %s: number of clients. */
			_n( '%s client has not opened the portal for a while.', '%s clients have not opened the portal for a while.', count( $quiet ), 'masar-client-portal' ),
			Helpers::number( count( $quiet ) )
		);

		foreach ( array_slice( $quiet, 0, 10 ) as $row ) {
			$lines[] = '• ' . Bot::escape( $row['name'] ) . ' · ' . Bot::escape( $row['label'] );
		}

		$text = implode( "\n", $lines );
		$sent = false;

		foreach ( Tg_Users::all() as $row ) {
			if ( empty( $row['wp_user_id'] ) ) {
				continue;
			}
			$user = get_userdata( (int) $row['wp_user_id'] );
			if ( ! $user || ! user_can( $user, \Masar\Roles::CAP_WORK ) ) {
				continue;
			}
			$result = Api::send_message(
				(int) $row['chat_id'],
				$text,
				array(
					array(
						array(
							'text' => __( 'Open dashboard', 'masar-client-portal' ),
							'url'  => Helpers::admin_url( 'masar' ),
						),
					),
				)
			);
			if ( ! is_wp_error( $result ) ) {
				$sent = true;
			}
		}

		if ( $sent ) {
			return;
		}

		$admin_email = get_option( 'admin_email' );
		if ( $admin_email ) {
			wp_mail(
				$admin_email,
				sprintf(
					/* translators: %s: site name. */
					__( '[%s] Masar portal engagement alert', 'masar-client-portal' ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
				),
				wp_strip_all_tags( str_replace( '</b>', '', str_replace( '<b>', '', $text ) ) )
			);
		}
	}

	/**
	 * Daily digest: Telegram when linked, email otherwise.
	 *
	 * @return void
	 */
	public static function daily_digest() {
		$waiting_days = (int) Settings::get( 'waiting_alert_days', 3 );
		$stale_days   = (int) Settings::get( 'stale_kpi_days', 14 );
		$today        = Helpers::today();
		$tomorrow     = gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) );

		$digest = array(
			'due'     => Tasks::due_on( $today ),
			'overdue' => Tasks::overdue(),
			'tomorrow' => Tasks::due_on( $tomorrow ),
			'waiting' => array(),
			'stale'   => array(),
		);

		foreach ( Tasks::waiting() as $task ) {
			if ( Helpers::days_since( $task['waiting_since'] ) >= $waiting_days ) {
				$digest['waiting'][] = $task;
			}
		}

		foreach ( Kpis::all( array( 'visible_to_client' => 1 ) ) as $kpi ) {
			$last = Kpi_Readings::last_date( (int) $kpi['id'] );
			if ( '' === $last || Helpers::days_since( $last . ' 00:00:00' ) >= $stale_days ) {
				$digest['stale'][] = $kpi;
			}
		}

		$lines = array( '<b>' . Bot::escape( __( 'Daily digest', 'masar-client-portal' ) ) . '</b>' );
		$lines[] = sprintf(
			/* translators: 1: due, 2: overdue, 3: waiting. */
			__( 'Due today %1$s · overdue %2$s · waiting %3$s', 'masar-client-portal' ),
			Helpers::number( count( $digest['due'] ) ),
			Helpers::number( count( $digest['overdue'] ) ),
			Helpers::number( count( $digest['waiting'] ) )
		);

		foreach ( array_slice( $digest['overdue'], 0, 5 ) as $task ) {
			$lines[] = '🔴 ' . Bot::escape( $task['title'] ) . ' · ' . Bot::escape( Clients::name( Tasks::client_id( (int) $task['id'] ) ) );
		}
		foreach ( array_slice( $digest['due'], 0, 5 ) as $task ) {
			$lines[] = '• ' . Bot::escape( $task['title'] ) . ' · ' . Bot::escape( Clients::name( Tasks::client_id( (int) $task['id'] ) ) );
		}
		if ( $digest['waiting'] ) {
			$lines[] = '';
			$lines[] = '<b>' . Bot::escape( __( 'Waiting on clients', 'masar-client-portal' ) ) . '</b>';
			foreach ( array_slice( $digest['waiting'], 0, 5 ) as $task ) {
				$lines[] = '⏳ ' . Bot::escape( $task['title'] ) . ' · ' . Helpers::number( Helpers::days_since( $task['waiting_since'] ) ) . ' ' . Bot::escape( __( 'days', 'masar-client-portal' ) );
			}
		}
		$quiet = self::quiet_clients();
		if ( $quiet ) {
			$lines[] = '';
			$lines[] = '<b>' . Bot::escape( __( 'Clients who have not opened the portal', 'masar-client-portal' ) ) . '</b>';
			foreach ( array_slice( $quiet, 0, 5 ) as $row ) {
				$lines[] = '👋 ' . Bot::escape( $row['name'] ) . ' · ' . Bot::escape( $row['label'] );
			}
		}
		if ( $digest['stale'] ) {
			$lines[] = '';
			$lines[] = '<b>' . Bot::escape( __( 'Stale KPIs', 'masar-client-portal' ) ) . '</b>';
			foreach ( array_slice( $digest['stale'], 0, 5 ) as $kpi ) {
				$lines[] = '📉 ' . Bot::escape( $kpi['name'] ) . ' · ' . Bot::escape( Clients::name( (int) $kpi['client_id'] ) );
			}
		}
		$text = implode( "\n", $lines );

		$sent = false;
		foreach ( Tg_Users::all() as $row ) {
			if ( empty( $row['wp_user_id'] ) ) {
				continue;
			}
			$user = get_userdata( (int) $row['wp_user_id'] );
			if ( ! $user || ! user_can( $user, \Masar\Roles::CAP_WORK ) ) {
				continue;
			}
			$result = Api::send_message(
				(int) $row['chat_id'],
				$text,
				array(
					array(
						array(
							'text' => __( 'Open dashboard', 'masar-client-portal' ),
							'url'  => Helpers::admin_url( 'masar' ),
						),
					),
				)
			);
			if ( ! is_wp_error( $result ) ) {
				$sent = true;
			}
		}

		if ( $sent ) {
			return;
		}

		$admin_email = get_option( 'admin_email' );
		if ( $admin_email ) {
			wp_mail(
				$admin_email,
				sprintf(
					/* translators: %s: site name. */
					__( '[%s] Masar daily digest', 'masar-client-portal' ),
					wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
				),
				wp_strip_all_tags( str_replace( '<b>', '', str_replace( '</b>', '', $text ) ) )
			);
		}
	}
}
