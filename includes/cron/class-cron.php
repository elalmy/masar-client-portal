<?php
/**
 * Cron jobs.
 *
 * @package Masar
 */

namespace Masar\Cron;

use Masar\Helpers;
use Masar\Models\Tasks;
use Masar\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Schedules the digest, recurring tasks, overdue checks and Telegram polling.
 */
final class Cron {

	const HOOK_DIGEST  = 'masar_daily_digest';
	const HOOK_RECUR   = 'masar_recurring_tick';
	const HOOK_OVERDUE = 'masar_overdue_check';
	const HOOK_ENGAGE  = 'masar_engagement_check';
	const HOOK_WEEKLY  = 'masar_weekly_report';
	const HOOK_POLL    = 'masar_telegram_poll';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::HOOK_DIGEST, array( 'Masar\Notifications\Notifier', 'daily_digest' ) );
		add_action( self::HOOK_RECUR, array( __CLASS__, 'recurring_tick' ) );
		add_action( self::HOOK_OVERDUE, array( __CLASS__, 'overdue_check' ) );
		add_action( self::HOOK_ENGAGE, array( 'Masar\Notifications\Notifier', 'engagement_alert' ) );
		add_action( self::HOOK_WEEKLY, array( 'Masar\Weekly_Report', 'tick' ) );
		add_action( self::HOOK_POLL, array( 'Masar\Telegram\Setup', 'poll' ) );
	}

	/**
	 * Add the one minute schedule used by polling.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		if ( ! isset( $schedules['masar_minute'] ) ) {
			$schedules['masar_minute'] = array(
				'interval' => 60,
				'display'  => __( 'Every minute (Masar)', 'masar-client-portal' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule everything.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK_DIGEST ) ) {
			$time = Settings::get( 'digest_time', '08:00' );
			$tz   = wp_timezone();
			$now  = new \DateTimeImmutable( 'now', $tz );
			try {
				$next = new \DateTimeImmutable( $now->format( 'Y-m-d' ) . ' ' . $time, $tz );
			} catch ( \Exception $e ) {
				$next = $now->modify( '+1 hour' );
			}
			if ( $next <= $now ) {
				$next = $next->modify( '+1 day' );
			}
			wp_schedule_event( $next->getTimestamp(), 'daily', self::HOOK_DIGEST );
		}

		if ( ! wp_next_scheduled( self::HOOK_RECUR ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK_RECUR );
		}
		if ( ! wp_next_scheduled( self::HOOK_WEEKLY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK_WEEKLY );
		}
		if ( ! wp_next_scheduled( self::HOOK_ENGAGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_ENGAGE );
		}
		if ( ! wp_next_scheduled( self::HOOK_OVERDUE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK_OVERDUE );
		}
	}

	/**
	 * Remove every event.
	 *
	 * @return void
	 */
	public static function unschedule() {
		foreach ( array( self::HOOK_DIGEST, self::HOOK_RECUR, self::HOOK_OVERDUE, self::HOOK_ENGAGE, self::HOOK_WEEKLY, self::HOOK_POLL ) as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
			}
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Turn the polling schedule on or off.
	 *
	 * @param bool $enabled Enabled.
	 * @return void
	 */
	public static function schedule_polling( $enabled ) {
		$scheduled = wp_next_scheduled( self::HOOK_POLL );
		if ( $enabled && ! $scheduled ) {
			wp_schedule_event( time() + 60, 'masar_minute', self::HOOK_POLL );
		} elseif ( ! $enabled && $scheduled ) {
			wp_clear_scheduled_hook( self::HOOK_POLL );
		}
	}

	/**
	 * Create the next instance of every completed recurring task.
	 *
	 * @return void
	 */
	public static function recurring_tick() {
		$tasks = Tasks::all( array( 'status' => 'done' ) );
		foreach ( $tasks as $task ) {
			if ( empty( $task['recurrence'] ) || 'none' === $task['recurrence'] ) {
				continue;
			}
			Tasks::maybe_create_next( $task, 'cron' );
		}
	}

	/**
	 * Notify once about tasks that became overdue.
	 *
	 * @return void
	 */
	public static function overdue_check() {
		if ( ! Settings::get( 'overdue_alert', 1 ) ) {
			return;
		}
		foreach ( Tasks::overdue() as $task ) {
			$key = 'masar_overdue_' . (int) $task['id'];
			if ( get_transient( $key ) ) {
				continue;
			}
			set_transient( $key, 1, 30 * DAY_IN_SECONDS );
			do_action( 'masar_task_overdue', $task );
		}
	}

	/**
	 * Whether the digest is due today.
	 *
	 * @return string
	 */
	public static function next_digest() {
		$timestamp = wp_next_scheduled( self::HOOK_DIGEST );
		return $timestamp ? Helpers::datetime( gmdate( 'Y-m-d H:i:s', $timestamp ) ) : '';
	}
}
