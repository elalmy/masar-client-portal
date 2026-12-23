<?php
/**
 * Shared helpers.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Formatting, access and label helpers.
 */
final class Helpers {

	/**
	 * Section heading with an inline icon.
	 *
	 * @param string $icon  Icon name from Portal\Graphics.
	 * @param string $label Heading text.
	 * @return void
	 */
	public static function the_section_heading( $icon, $label ) {
		printf(
			'<h2 class="masar-section-title">%1$s<span>%2$s</span></h2>',
			wp_kses( \Masar\Portal\Graphics::icon( $icon, 20 ), \Masar\Portal\Assets::allowed_html() ),
			esc_html( $label )
		);
	}

	/**
	 * How engaged a client is, from its last portal view.
	 *
	 * @param int $client_id Client id.
	 * @return array last (datetime), days (int|null), level, label, views (date => count).
	 */
	public static function engagement( $client_id ) {
		$last  = \Masar\Models\Views::last_for_client( (int) $client_id );
		$days  = '' === $last ? null : (int) self::days_since( $last );
		$level = self::risk_level( $days );
		$views = \Masar\Models\Views::daily_counts( (int) $client_id, 30 );

		return array(
			'last'  => $last,
			'days'  => $days,
			'level' => $level,
			'label' => self::risk_label( $days ),
			'views' => $views,
		);
	}

	/**
	 * Traffic light for days since the last portal view.
	 *
	 * @param int|null $days Days, or null when never opened.
	 * @return string ok, warn or risk.
	 */
	public static function risk_level( $days ) {
		if ( null === $days ) {
			return 'risk';
		}
		if ( $days < 7 ) {
			return 'ok';
		}
		if ( $days < 14 ) {
			return 'warn';
		}

		return 'risk';
	}

	/**
	 * Short label for the engagement chip.
	 *
	 * @param int|null $days Days since the last view.
	 * @return string
	 */
	public static function risk_label( $days ) {
		if ( null === $days ) {
			return __( 'Never opened', 'masar-client-portal' );
		}

		return sprintf(
			/* translators: %s: number of days. */
			_n( '%s day ago', '%s days ago', $days, 'masar-client-portal' ),
			self::number( $days )
		);
	}

	/**
	 * Current site time in MySQL format.
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql' );
	}

	/**
	 * Today in the site timezone.
	 *
	 * @return string
	 */
	public static function today() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * Current month as YYYY-MM.
	 *
	 * @return string
	 */
	public static function current_period() {
		return current_time( 'Y-m' );
	}

	/**
	 * Sanitize a date to Y-m-d or an empty string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_date( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}
		$time = strtotime( (string) $value );
		if ( ! $time ) {
			return '';
		}
		return gmdate( 'Y-m-d', $time );
	}

	/**
	 * Sanitize a datetime to Y-m-d H:i:s or an empty string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_datetime( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}
		$time = strtotime( (string) $value );
		if ( ! $time ) {
			return '';
		}
		return gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * Sanitize a YYYY-MM period.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_period( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{4})-(\d{2})$/', $value, $m ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			return $m[1] . '-' . $m[2];
		}
		return '';
	}

	/**
	 * Decode a JSON column into an array.
	 *
	 * @param mixed $value Raw column.
	 * @return array
	 */
	public static function json( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return array();
		}
		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Format a number using the configured digit system.
	 *
	 * @param mixed $value    Value.
	 * @param int   $decimals Decimal places.
	 * @param string $empty   Text for empty values.
	 * @return string
	 */
	public static function number( $value, $decimals = 0, $empty = '—' ) {
		if ( null === $value || '' === $value ) {
			return $empty;
		}
		$formatted = number_format( (float) $value, max( 0, (int) $decimals ), '.', ',' );
		if ( 'arabic' === Settings::get( 'number_system', 'western' ) ) {
			$formatted = strtr(
				$formatted,
				array(
					'0' => '٠',
					'1' => '١',
					'2' => '٢',
					'3' => '٣',
					'4' => '٤',
					'5' => '٥',
					'6' => '٦',
					'7' => '٧',
					'8' => '٨',
					'9' => '٩',
				)
			);
		}
		return $formatted;
	}

	/**
	 * Format a date using the configured format.
	 *
	 * @param string $date     Date string.
	 * @param string $fallback Text when empty.
	 * @return string
	 */
	public static function date( $date, $fallback = '—' ) {
		if ( empty( $date ) || '0000-00-00' === $date ) {
			return $fallback;
		}
		$time = strtotime( $date );
		if ( ! $time ) {
			return $fallback;
		}
		return wp_date( Settings::get( 'date_format', 'Y-m-d' ), $time );
	}

	/**
	 * Format a datetime.
	 *
	 * @param string $datetime Datetime string.
	 * @param string $fallback Text when empty.
	 * @return string
	 */
	public static function datetime( $datetime, $fallback = '—' ) {
		if ( empty( $datetime ) ) {
			return $fallback;
		}
		$time = strtotime( $datetime );
		if ( ! $time ) {
			return $fallback;
		}
		return wp_date( Settings::get( 'date_format', 'Y-m-d' ) . ' H:i', $time );
	}

	/**
	 * Month label for a YYYY-MM period.
	 *
	 * @param string $period Period.
	 * @return string
	 */
	public static function period_label( $period ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})$/', (string) $period, $m ) ) {
			return (string) $period;
		}

		return sprintf( '%1$s %2$s', self::month_name( (int) $m[2] ), $m[1] );
	}

	/**
	 * Platform name shown to clients, white-label aware.
	 *
	 * @return string
	 */
	public static function platform_name() {
		$name = trim( (string) Settings::get( 'white_label_name', '' ) );
		if ( '' !== $name ) {
			return $name;
		}

		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Platform logo URL for client-facing pages, empty when none is set.
	 *
	 * @return string
	 */
	public static function platform_logo_url() {
		$id = (int) Settings::get( 'white_label_logo', 0 );
		if ( ! $id ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, 'medium' );

		return $url ? $url : '';
	}

	/**
	 * Month name in the current locale, independent of the core translation files.
	 *
	 * @param int $month Month number, 1 to 12.
	 * @return string
	 */
	public static function month_name( $month ) {
		$names = array(
			1  => __( 'January', 'masar-client-portal' ),
			2  => __( 'February', 'masar-client-portal' ),
			3  => __( 'March', 'masar-client-portal' ),
			4  => __( 'April', 'masar-client-portal' ),
			5  => __( 'May', 'masar-client-portal' ),
			6  => __( 'June', 'masar-client-portal' ),
			7  => __( 'July', 'masar-client-portal' ),
			8  => __( 'August', 'masar-client-portal' ),
			9  => __( 'September', 'masar-client-portal' ),
			10 => __( 'October', 'masar-client-portal' ),
			11 => __( 'November', 'masar-client-portal' ),
			12 => __( 'December', 'masar-client-portal' ),
		);

		$month = (int) $month;

		return isset( $names[ $month ] ) ? $names[ $month ] : '';
	}

	/**
	 * Long date with a localised month name, such as 9 December 2026.
	 *
	 * @param string $date Date, Y-m-d.
	 * @param string $fallback Value when the date is empty.
	 * @return string
	 */
	public static function long_date( $date, $fallback = '—' ) {
		if ( empty( $date ) || '0000-00-00' === $date ) {
			return $fallback;
		}
		$time = strtotime( (string) $date );
		if ( ! $time ) {
			return $fallback;
		}

		return sprintf(
			/* translators: 1: day of the month, 2: month name, 3: year. */
			__( '%1$s %2$s %3$s', 'masar-client-portal' ),
			self::number( (int) gmdate( 'j', $time ) ),
			self::month_name( (int) gmdate( 'n', $time ) ),
			gmdate( 'Y', $time )
		);
	}

	/**
	 * Percent change between two values.
	 *
	 * @param mixed $baseline Baseline value.
	 * @param mixed $latest   Latest value.
	 * @return float|null
	 */
	public static function change_pct( $baseline, $latest ) {
		if ( null === $baseline || null === $latest || '' === $baseline || '' === $latest ) {
			return null;
		}
		$baseline = (float) $baseline;
		$latest   = (float) $latest;
		if ( 0.0 === $baseline ) {
			return null;
		}
		return ( ( $latest - $baseline ) / abs( $baseline ) ) * 100;
	}

	/**
	 * Whether a change is good, bad or neutral for a KPI direction.
	 *
	 * @param float|null $change    Percent change.
	 * @param string     $direction higher_better or lower_better.
	 * @return string up|down|flat
	 */
	public static function trend( $change, $direction ) {
		if ( null === $change || abs( $change ) < 0.005 ) {
			return 'flat';
		}
		$up = $change > 0;
		if ( 'lower_better' === $direction ) {
			return $up ? 'down' : 'up';
		}
		return $up ? 'up' : 'down';
	}

	/**
	 * Format a percent change with sign.
	 *
	 * @param float|null $change Change.
	 * @return string
	 */
	public static function pct_label( $change ) {
		if ( null === $change ) {
			return '—';
		}
		$sign = $change > 0 ? '+' : '';
		return self::ltr( $sign . self::number( $change, 1 ) . '%' );
	}

	/**
	 * Isolate a signed number so bidi keeps the sign in front in RTL text.
	 *
	 * Wraps the value in U+2066 (left-to-right isolate) and U+2069 (pop
	 * directional isolate), so "+26.3%" renders as "+26.3%" inside Arabic.
	 *
	 * @param string $text Text to isolate.
	 * @return string
	 */
	public static function ltr( $text ) {
		return "\u{2066}" . $text . "\u{2069}";
	}

	/**
	 * Format money.
	 *
	 * @param mixed  $value    Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function money( $value, $currency = '' ) {
		$amount = self::number( $value, 2 );
		return trim( $amount . ' ' . $currency );
	}

	/**
	 * Does the current user manage every client?
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( Roles::CAP_MANAGE );
	}

	/**
	 * Can the current user work in the plugin at all?
	 *
	 * @return bool
	 */
	public static function can_work() {
		return current_user_can( Roles::CAP_MANAGE ) || current_user_can( Roles::CAP_WORK );
	}

	/**
	 * Client ids assigned to a user.
	 *
	 * @param int $user_id User id, 0 for current.
	 * @return int[]
	 */
	public static function assigned_client_ids( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return array();
		}
		$raw = get_user_meta( $user_id, 'masar_assigned_clients', true );
		if ( is_string( $raw ) ) {
			$raw = '' === $raw ? array() : explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $raw ) ) ) );
	}

	/**
	 * Assign clients to a user.
	 *
	 * @param int   $user_id    User id.
	 * @param int[] $client_ids Client ids.
	 * @return void
	 */
	public static function set_assigned_clients( $user_id, array $client_ids ) {
		$clean = array_values( array_unique( array_filter( array_map( 'intval', $client_ids ) ) ) );
		update_user_meta( (int) $user_id, 'masar_assigned_clients', $clean );
	}

	/**
	 * Can the current user see a client?
	 *
	 * @param int $client_id Client id.
	 * @return bool
	 */
	public static function can_access_client( $client_id ) {
		$client_id = (int) $client_id;
		if ( $client_id <= 0 ) {
			return false;
		}
		if ( self::can_manage() ) {
			return true;
		}
		if ( ! current_user_can( Roles::CAP_WORK ) ) {
			return false;
		}
		return in_array( $client_id, self::assigned_client_ids(), true );
	}

	/**
	 * Clients the current user may see.
	 *
	 * @param array $extra_where Extra filters for DB::get_rows().
	 * @return array
	 */
	public static function visible_clients( $extra_where = array() ) {
		if ( self::can_manage() ) {
			return Models\Clients::all( $extra_where );
		}
		$ids = self::assigned_client_ids();
		if ( empty( $ids ) ) {
			return array();
		}
		$extra_where['id'] = $ids;
		return Models\Clients::all( $extra_where );
	}

	/**
	 * Client id list the current user may see, or null when unrestricted.
	 *
	 * @return int[]|null
	 */
	public static function client_scope_ids() {
		if ( self::can_manage() ) {
			return null;
		}
		return self::assigned_client_ids();
	}

	/**
	 * Client options for a select.
	 *
	 * @param bool $include_empty Add an empty first option.
	 * @return array
	 */
	public static function client_options( $include_empty = false ) {
		$options = array();
		if ( $include_empty ) {
			$options[''] = __( '— Select client —', 'masar-client-portal' );
		}
		foreach ( self::visible_clients() as $client ) {
			$options[ (int) $client['id'] ] = $client['name'];
		}
		return $options;
	}

	/**
	 * Project options for a client.
	 *
	 * @param int  $client_id     Client id.
	 * @param bool $include_empty Add an empty option.
	 * @return array
	 */
	public static function project_options( $client_id, $include_empty = true ) {
		$options = array();
		if ( $include_empty ) {
			$options[0] = __( '— All projects —', 'masar-client-portal' );
		}
		if ( $client_id ) {
			foreach ( Models\Projects::for_client( $client_id ) as $project ) {
				$options[ (int) $project['id'] ] = $project['title'];
			}
		}
		return $options;
	}

	/**
	 * Team member options.
	 *
	 * @return array
	 */
	public static function team_options() {
		$options = array( 0 => __( '— Unassigned —', 'masar-client-portal' ) );
		$users   = get_users(
			array(
				'capability__in' => array( Roles::CAP_MANAGE, Roles::CAP_WORK ),
				'orderby'        => 'display_name',
				'number'         => 200,
			)
		);
		foreach ( $users as $user ) {
			$options[ (int) $user->ID ] = $user->display_name;
		}
		return $options;
	}

	/**
	 * Build the public portal URL for a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function portal_url( $token ) {
		$base = Settings::get( 'portal_base', 'portal' );
		$base = $base ? $base : 'portal';
		if ( ! get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'masar_portal', $token, home_url( '/' ) );
		}
		return home_url( '/' . $base . '/' . $token . '/' );
	}

	/**
	 * One or two letters to stand in for a missing logo.
	 *
	 * @param string $name Client name.
	 * @return string
	 */
	public static function monogram( $name ) {
		$name  = trim( wp_strip_all_tags( (string) $name ) );
		$words = preg_split( '/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! $words ) {
			return '•';
		}

		$first = function_exists( 'mb_substr' ) ? mb_substr( $words[0], 0, 1 ) : substr( $words[0], 0, 1 );
		if ( count( $words ) > 1 ) {
			$second = function_exists( 'mb_substr' ) ? mb_substr( $words[1], 0, 1 ) : substr( $words[1], 0, 1 );

			return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first . $second ) : strtoupper( $first . $second );
		}

		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first ) : strtoupper( $first );
	}

	/**
	 * True when an attachment is square, so it can serve as an app icon.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return bool
	 */
	public static function logo_is_square( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( ! $attachment_id ) {
			return false;
		}

		$meta   = wp_get_attachment_metadata( $attachment_id );
		$width  = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$height = isset( $meta['height'] ) ? (int) $meta['height'] : 0;

		if ( ! $width || ! $height ) {
			$file = get_attached_file( $attachment_id );
			if ( $file && is_readable( $file ) ) {
				$size = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken file only means no icon.
				if ( $size ) {
					$width  = (int) $size[0];
					$height = (int) $size[1];
				}
			}
		}

		if ( ! $width || ! $height ) {
			return false;
		}

		return abs( $width - $height ) <= max( 2, (int) round( max( $width, $height ) * 0.02 ) );
	}

	/**
	 * Sanitize every string in decoded JSON, keeping numbers, booleans and nulls.
	 *
	 * @param mixed $value Decoded value.
	 * @return mixed
	 */
	public static function sanitize_deep( $value ) {
		if ( ! is_array( $value ) ) {
			return is_string( $value ) ? sanitize_textarea_field( $value ) : $value;
		}

		$clean = array();
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && ( '' === $key || sanitize_key( $key ) !== $key ) ) {
				continue;
			}
			$clean[ $key ] = self::sanitize_deep( $item );
		}
		return $clean;
	}

	/**
	 * Hash of the visitor IP, salted. Raw IPs are never stored.
	 *
	 * @return string
	 */
	public static function ip_hash() {
		$ip = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = (string) filter_var( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), FILTER_VALIDATE_IP );
		}
		return hash( 'sha256', $ip . wp_salt( 'nonce' ) );
	}

	/**
	 * Truncated user agent.
	 *
	 * @return string
	 */
	public static function user_agent() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return mb_substr( $agent, 0, 255 );
	}

	/**
	 * Task status labels.
	 *
	 * @return array
	 */
	public static function task_statuses() {
		return array(
			'planned'        => __( 'Planned', 'masar-client-portal' ),
			'in_progress'    => __( 'In progress', 'masar-client-portal' ),
			'done'           => __( 'Done', 'masar-client-portal' ),
			'waiting_client' => __( 'Waiting on client', 'masar-client-portal' ),
		);
	}

	/**
	 * Lane labels.
	 *
	 * @return array
	 */
	public static function lanes() {
		return array(
			'now'   => __( 'Now', 'masar-client-portal' ),
			'next'  => __( 'Next', 'masar-client-portal' ),
			'later' => __( 'Later', 'masar-client-portal' ),
		);
	}

	/**
	 * Visibility labels.
	 *
	 * @return array
	 */
	public static function visibilities() {
		return array(
			'public'   => __( 'Public', 'masar-client-portal' ),
			'internal' => __( 'Internal', 'masar-client-portal' ),
		);
	}

	/**
	 * Scope type labels.
	 *
	 * @return array
	 */
	public static function scope_types() {
		return array(
			'in_scope'       => __( 'In scope', 'masar-client-portal' ),
			'change_request' => __( 'Change request', 'masar-client-portal' ),
		);
	}

	/**
	 * Health labels.
	 *
	 * @return array
	 */
	public static function health_levels() {
		return array(
			'green'  => __( 'On track', 'masar-client-portal' ),
			'yellow' => __( 'Needs attention', 'masar-client-portal' ),
			'red'    => __( 'At risk', 'masar-client-portal' ),
		);
	}

	/**
	 * Project type labels.
	 *
	 * @return array
	 */
	public static function project_types() {
		return array(
			'ads'        => __( 'Ads', 'masar-client-portal' ),
			'seo'        => __( 'SEO', 'masar-client-portal' ),
			'store'      => __( 'Store', 'masar-client-portal' ),
			'website'    => __( 'Website', 'masar-client-portal' ),
			'automation' => __( 'Automation', 'masar-client-portal' ),
			'other'      => __( 'Other', 'masar-client-portal' ),
		);
	}

	/**
	 * Update type labels.
	 *
	 * @return array
	 */
	public static function update_types() {
		return array(
			'update'      => __( 'Update', 'masar-client-portal' ),
			'internal_note' => __( 'Internal note', 'masar-client-portal' ),
			'decision'    => __( 'Decision', 'masar-client-portal' ),
			'experiment'  => __( 'Experiment', 'masar-client-portal' ),
			'deliverable' => __( 'Deliverable', 'masar-client-portal' ),
		);
	}

	/**
	 * Recurrence labels.
	 *
	 * @return array
	 */
	public static function recurrences() {
		return array(
			'none'    => __( 'Does not repeat', 'masar-client-portal' ),
			'weekly'  => __( 'Weekly', 'masar-client-portal' ),
			'monthly' => __( 'Monthly', 'masar-client-portal' ),
		);
	}

	/**
	 * KPI unit labels.
	 *
	 * @return array
	 */
	public static function units() {
		return array(
			'number'   => __( 'Number', 'masar-client-portal' ),
			'currency' => __( 'Currency', 'masar-client-portal' ),
			'percent'  => __( 'Percent', 'masar-client-portal' ),
			'text'     => __( 'Free text', 'masar-client-portal' ),
		);
	}

	/**
	 * Source labels.
	 *
	 * @return array
	 */
	public static function sources() {
		return array(
			'web'      => __( 'WP Admin', 'masar-client-portal' ),
			'telegram' => __( 'Telegram', 'masar-client-portal' ),
			'api'      => __( 'REST API', 'masar-client-portal' ),
			'cron'     => __( 'Cron', 'masar-client-portal' ),
			'csv'      => __( 'CSV import', 'masar-client-portal' ),
		);
	}

	/**
	 * Client status labels.
	 *
	 * @return array
	 */
	public static function client_statuses() {
		return array(
			'active'   => __( 'Active', 'masar-client-portal' ),
			'paused'   => __( 'Paused', 'masar-client-portal' ),
			'archived' => __( 'Archived', 'masar-client-portal' ),
		);
	}

	/**
	 * Label from a map, with fallback to the raw value.
	 *
	 * @param array  $map   Map.
	 * @param string $value Value.
	 * @return string
	 */
	public static function label( array $map, $value ) {
		return isset( $map[ $value ] ) ? $map[ $value ] : (string) $value;
	}

	/**
	 * Health emoji.
	 *
	 * @param string $health Health key.
	 * @return string
	 */
	public static function health_emoji( $health ) {
		$map = array(
			'green'  => '🟢',
			'yellow' => '🟡',
			'red'    => '🔴',
		);
		return isset( $map[ $health ] ) ? $map[ $health ] : '⚪';
	}

	/**
	 * Days since a datetime, minimum 0.
	 *
	 * @param string $datetime Datetime.
	 * @return int
	 */
	public static function days_since( $datetime ) {
		if ( empty( $datetime ) ) {
			return 0;
		}
		$time = strtotime( $datetime );
		if ( ! $time ) {
			return 0;
		}
		$diff = time() - $time;
		return $diff > 0 ? (int) floor( $diff / DAY_IN_SECONDS ) : 0;
	}

	/**
	 * Number of days a date is overdue, 0 when not overdue.
	 *
	 * @param string $date Due date.
	 * @return int
	 */
	public static function days_overdue( $date ) {
		if ( empty( $date ) ) {
			return 0;
		}
		$due = strtotime( $date . ' 23:59:59' );
		if ( ! $due || $due >= time() ) {
			return 0;
		}
		return (int) floor( ( time() - $due ) / DAY_IN_SECONDS );
	}

	/**
	 * Admin URL for a plugin page.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function admin_url( $page = 'masar', $args = array() ) {
		$args = array_merge( array( 'page' => $page ), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Admin URL for a client screen tab.
	 *
	 * @param int    $client_id Client id.
	 * @param string $tab       Tab slug.
	 * @param array  $args      Extra args.
	 * @return string
	 */
	public static function client_url( $client_id, $tab = 'overview', $args = array() ) {
		return self::admin_url(
			'masar-clients',
			array_merge(
				array(
					'action' => 'edit',
					'id'     => (int) $client_id,
					'tab'    => $tab,
				),
				$args
			)
		);
	}

	/**
	 * Escaped HTML for a status badge class.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function status_class( $status ) {
		$map = array(
			'done'           => 'is-done',
			'in_progress'    => 'is-progress',
			'waiting_client' => 'is-waiting',
			'planned'        => 'is-planned',
			'active'         => 'is-progress',
			'paused'         => 'is-waiting',
			'archived'       => 'is-planned',
			'green'          => 'is-done',
			'yellow'         => 'is-waiting',
			'red'            => 'is-late',
			'overdue'        => 'is-late',
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : 'is-planned';
	}
}
