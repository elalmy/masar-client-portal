<?php
/**
 * Plugin settings.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and defaults.
 */
final class Settings {

	const OPTION = 'masar_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'portal_base'             => 'portal',
			'default_language'        => 'ar',
			'default_portal_theme'    => 'cards',
			'number_system'           => 'western',
			'date_format'             => 'Y-m-d',
			'digest_time'             => '08:00',
			'waiting_alert_days'      => 3,
			'stale_kpi_days'          => 14,
			'engagement_alert_days'   => 14,
			'weekly_report_day'       => 1,
			'weekly_report_hour'      => 9,
			'upload_max_mb'           => 10,
			'upload_base'             => '',
			'white_label_name'        => '',
			'white_label_logo'        => 0,
			'brand_accent_default'    => '',
			'overdue_alert'           => 1,
			'email_portal_opened'     => 1,
			'email_phase_completed'   => 1,
			'email_report_locked'     => 1,
			'delete_data_on_uninstall' => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Save settings from a posted form.
	 *
	 * @param array $input Raw input.
	 * @return array Sanitized settings.
	 */
	public static function save( array $input ) {
		$defaults = self::defaults();
		$current  = self::all();
		$clean    = array();

		$base = isset( $input['portal_base'] ) ? sanitize_title( $input['portal_base'] ) : '';
		if ( '' === $base ) {
			$base = 'portal';
		}
		$clean['portal_base'] = $base;

		$clean['default_language'] = ( isset( $input['default_language'] ) && 'en' === $input['default_language'] ) ? 'en' : 'ar';
		$clean['number_system']    = ( isset( $input['number_system'] ) && 'arabic' === $input['number_system'] ) ? 'arabic' : 'western';

		$theme = isset( $input['default_portal_theme'] ) ? sanitize_key( $input['default_portal_theme'] ) : '';
		$clean['default_portal_theme'] = in_array( $theme, Portal_Themes::slugs(), true ) ? $theme : 'cards';

		$date_format = isset( $input['date_format'] ) ? sanitize_text_field( $input['date_format'] ) : '';
		$allowed     = array( 'Y-m-d', 'd/m/Y', 'm/d/Y', 'd.m.Y', 'j F Y' );
		$clean['date_format'] = in_array( $date_format, $allowed, true ) ? $date_format : 'Y-m-d';

		$digest = isset( $input['digest_time'] ) ? sanitize_text_field( $input['digest_time'] ) : '';
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $digest ) ) {
			$digest = '08:00';
		}
		$clean['digest_time'] = $digest;

		$clean['waiting_alert_days'] = isset( $input['waiting_alert_days'] ) ? max( 1, min( 90, (int) $input['waiting_alert_days'] ) ) : 3;
		$clean['stale_kpi_days']     = isset( $input['stale_kpi_days'] ) ? max( 1, min( 365, (int) $input['stale_kpi_days'] ) ) : 14;
		$clean['engagement_alert_days'] = isset( $input['engagement_alert_days'] ) ? max( 1, min( 180, (int) $input['engagement_alert_days'] ) ) : 14;
		$clean['weekly_report_day']  = isset( $input['weekly_report_day'] ) ? max( 0, min( 6, (int) $input['weekly_report_day'] ) ) : 1;
		$clean['weekly_report_hour'] = isset( $input['weekly_report_hour'] ) ? max( 0, min( 23, (int) $input['weekly_report_hour'] ) ) : 9;
		$clean['upload_max_mb']      = isset( $input['upload_max_mb'] ) ? max( 1, min( 50, (int) $input['upload_max_mb'] ) ) : 10;
		$upload_base = isset( $input['upload_base'] ) ? trim( sanitize_text_field( $input['upload_base'] ) ) : '';
		if ( '' !== $upload_base ) {
			$upload_base = rtrim( wp_normalize_path( $upload_base ), '/' );
			if ( '/' !== substr( $upload_base, 0, 1 ) && ! preg_match( '/^[A-Za-z]:\//', $upload_base ) ) {
				$upload_base = '';
			}
		}
		$clean['upload_base'] = $upload_base;
		$clean['white_label_name']   = isset( $input['white_label_name'] ) ? sanitize_text_field( $input['white_label_name'] ) : '';
		$clean['white_label_logo']   = isset( $input['white_label_logo'] ) ? absint( $input['white_label_logo'] ) : 0;
		$clean['brand_accent_default'] = isset( $input['brand_accent_default'] ) ? \Masar\Portal_Themes::hex( $input['brand_accent_default'], '' ) : '';
		$clean['overdue_alert']      = empty( $input['overdue_alert'] ) ? 0 : 1;

		$clean['email_portal_opened']   = empty( $input['email_portal_opened'] ) ? 0 : 1;
		$clean['email_phase_completed'] = empty( $input['email_phase_completed'] ) ? 0 : 1;
		$clean['email_report_locked']   = empty( $input['email_report_locked'] ) ? 0 : 1;
		$clean['delete_data_on_uninstall'] = empty( $input['delete_data_on_uninstall'] ) ? 0 : 1;

		$clean = array_merge( $defaults, $current, $clean );
		update_option( self::OPTION, $clean );

		if ( ! isset( $current['portal_base'] ) || $current['portal_base'] !== $clean['portal_base'] ) {
			set_transient( 'masar_flush_rewrite', 1, 60 );
		}

		return $clean;
	}
}
