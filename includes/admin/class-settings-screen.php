<?php
/**
 * Settings screen.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 */
final class Settings_Screen {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Helpers::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'masar-client-portal' ) );
		}

		$settings = Settings::all();

		echo '<div class="wrap masar-wrap">';
		UI::heading( __( 'Settings', 'masar-client-portal' ) );
		UI::form_open( 'settings_save' );
		echo '<table class="form-table" role="presentation"><tbody>';

		UI::row(
			__( 'Portal URL base', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'portal_base', $settings['portal_base'], 'text', array( 'class' => 'regular-text' ) );
				echo '<p class="description">' . esc_html( sprintf( /* translators: %s: example URL. */ __( 'Links look like %s', 'masar-client-portal' ), home_url( '/' . $settings['portal_base'] . '/TOKEN/' ) ) ) . '</p>';
			},
			__( 'Rewrite rules are refreshed automatically when this changes.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Default portal language', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::select(
					'default_language',
					array(
						'ar' => __( 'Arabic', 'masar-client-portal' ),
						'en' => __( 'English', 'masar-client-portal' ),
					),
					$settings['default_language']
				);
			}
		);
		UI::row(
			__( 'Default portal theme', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::select( 'default_portal_theme', \Masar\Portal_Themes::options(), $settings['default_portal_theme'] );
			},
			__( 'Used for new clients until you pick a theme on the client screen.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Numbers', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::select(
					'number_system',
					array(
						'western' => __( 'Western digits (1234)', 'masar-client-portal' ),
						'arabic'  => __( 'Arabic-Indic digits (١٢٣٤)', 'masar-client-portal' ),
					),
					$settings['number_system']
				);
			}
		);
		UI::row(
			__( 'Date format', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::select(
					'date_format',
					array(
						'Y-m-d'    => '2026-12-09',
						'd/m/Y'    => '09/12/2026',
						'm/d/Y'    => '12/09/2026',
						'd.m.Y'    => '09.12.2026',
						'j F Y'    => '9 December 2026',
					),
					$settings['date_format']
				);
			}
		);
		UI::row(
			__( 'Daily digest time', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'digest_time', $settings['digest_time'], 'time', array( 'class' => 'small-text' ) );
			},
			__( 'Site timezone. Sent to Telegram when linked, otherwise by email.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Waiting on client alert', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'waiting_alert_days', $settings['waiting_alert_days'], 'number', array( 'class' => 'small-text', 'min' => 1, 'max' => 90 ) );
			},
			__( 'Days before a waiting item is flagged in the digest.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Stale KPI alert', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'stale_kpi_days', $settings['stale_kpi_days'], 'number', array( 'class' => 'small-text', 'min' => 1, 'max' => 365 ) );
			},
			__( 'Days without a reading before a KPI is flagged.', 'masar-client-portal' )
		);
		UI::row(
			__( 'White-label', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'white_label_name', $settings['white_label_name'], 'text', array( 'class' => 'regular-text' ) );
				echo '<p class="description">' . esc_html__( 'Shown to clients in the portal footer, the before/after page and the weekly email. Leave empty to use the site name.', 'masar-client-portal' ) . '</p>';
				UI::input( 'white_label_logo', (int) $settings['white_label_logo'], 'number', array( 'class' => 'small-text', 'min' => 0 ) );
				echo '<p class="description">' . esc_html__( 'Attachment ID of a logo to show next to it, 0 for none.', 'masar-client-portal' ) . '</p>';
				UI::input( 'brand_accent_default', $settings['brand_accent_default'], 'text', array( 'class' => 'small-text', 'placeholder' => '#0f766e' ) );
				echo '<p class="description">' . esc_html__( 'Accent colour for clients that have none of their own. Leave empty to use each theme accent. Contrast is checked per theme in the client appearance panel.', 'masar-client-portal' ) . '</p>';
			}
		);
		UI::row(
			__( 'Client uploads', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'upload_max_mb', $settings['upload_max_mb'], 'number', array( 'class' => 'small-text', 'min' => 1, 'max' => 50 ) );
				echo ' MB';
			},
			__( 'Largest file a client may send from the portal. PDF, images, Word, Excel, CSV, text and zip only.', 'masar-client-portal' )
		);
		UI::row(
			__( 'File storage folder', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'upload_base', $settings['upload_base'], 'text', array( 'class' => 'regular-text', 'placeholder' => \Masar\Uploads::base() ) );
			},
			__( 'Absolute path for client files, outside the site root. Leave empty to use a folder beside the WordPress root. A path inside the site root can be downloaded by anyone who learns it.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Weekly client report', 'masar-client-portal' ),
			static function () use ( $settings ) {
				$days = array();
				for ( $i = 0; $i < 7; $i++ ) {
					$days[ (string) $i ] = date_i18n( 'l', strtotime( 'sunday +' . $i . ' days' ) );
				}
				UI::select( 'weekly_report_day', $days, (string) (int) $settings['weekly_report_day'] );
				$hours = array();
				for ( $h = 0; $h < 24; $h++ ) {
					$hours[ (string) $h ] = sprintf( '%02d:00', $h );
				}
				UI::select( 'weekly_report_hour', $hours, (string) (int) $settings['weekly_report_hour'] );
			},
			__( 'When the weekly report email goes out to clients who have it switched on.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Engagement alert', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::input( 'engagement_alert_days', $settings['engagement_alert_days'], 'number', array( 'class' => 'small-text', 'min' => 1, 'max' => 180 ) );
			},
			__( 'Days without a portal visit before a client is flagged.', 'masar-client-portal' )
		);
		UI::row(
			__( 'Notifications', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::checkbox( 'overdue_alert', ! empty( $settings['overdue_alert'] ), __( 'Notify once when a task becomes overdue', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'email_portal_opened', ! empty( $settings['email_portal_opened'] ), __( 'Email when a client opens the portal (max once per link per 6 hours)', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'email_phase_completed', ! empty( $settings['email_phase_completed'] ), __( 'Email the client when a phase is completed', 'masar-client-portal' ) );
				echo '<br>';
				UI::checkbox( 'email_report_locked', ! empty( $settings['email_report_locked'] ), __( 'Email the client when a monthly report is locked', 'masar-client-portal' ) );
			}
		);
		UI::row(
			__( 'Uninstall', 'masar-client-portal' ),
			static function () use ( $settings ) {
				UI::checkbox( 'delete_data_on_uninstall', ! empty( $settings['delete_data_on_uninstall'] ), __( 'Delete all Masar data when the plugin is uninstalled', 'masar-client-portal' ) );
			},
			__( 'Off by default. Data is always kept on deactivation.', 'masar-client-portal' )
		);

		echo '</tbody></table>';
		UI::submit( __( 'Save settings', 'masar-client-portal' ) );
		UI::form_close();
		echo '</div>';
	}
}
