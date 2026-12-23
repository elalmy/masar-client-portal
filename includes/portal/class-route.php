<?php
/**
 * Portal routing and rendering.
 *
 * @package Masar
 */

namespace Masar\Portal;

use Masar\DB;
use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Clients;
use Masar\Models\Nps;
use Masar\Models\Task_Responses;
use Masar\Models\Tasks;
use Masar\Portal_Themes;
use Masar\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Serves /{base}/{token}/ as a standalone, no-index page.
 */
final class Route {

	/**
	 * Responses one link may send per hour.
	 */
	const RESPONSE_LIMIT = 20;


	/**
	 * True while rendering an admin theme preview.
	 *
	 * @var bool
	 */
	private static $preview = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rule' ) );
		add_action( 'parse_request', array( __CLASS__, 'protect_cache' ), 1 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'dispatch' ), 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
	}

	/**
	 * Base slug of the portal.
	 *
	 * @return string
	 */
	public static function base() {
		$base = Settings::get( 'portal_base', 'portal' );
		$base = $base ? sanitize_title( $base ) : 'portal';
		return $base ? $base : 'portal';
	}

	/**
	 * Add the rewrite rule.
	 *
	 * @return void
	 */
	public static function add_rule() {
		$base = preg_quote( self::base(), '#' );
		add_rewrite_rule( '^' . $base . '/([a-f0-9]{64})/?$', 'index.php?masar_portal=$matches[1]', 'top' );
	}

	/**
	 * Register the query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'masar_portal';
		return $vars;
	}

	/**
	 * Mark both pretty URLs and query-string portals before WP sends headers.
	 *
	 * @param \WP $wp Parsed WordPress request.
	 */
	public static function protect_cache( $wp ) {
		$token = $wp->query_vars['masar_portal'] ?? '';
		if ( is_string( $token ) && preg_match( '/\A[a-f0-9]{64}\z/i', $token ) ) {
			self::disable_page_cache();
		}
	}

	/** Signal page caches once, without changing other requests or site settings. */
	private static function disable_page_cache() {
		static $protected = false;
		if ( $protected ) {
			return;
		}
		$protected = true;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- External page-cache API requires this exact name.
			define( 'DONOTCACHEPAGE', true );
		}
		add_filter( 'do_rocket_generate_caching_files', '__return_false' );
		nocache_headers();
	}

	/**
	 * Token from the current request, if any.
	 *
	 * @return string
	 */
	public static function request_token() {
		$token = get_query_var( 'masar_portal' );
		if ( ! $token && isset( $_GET['masar_portal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only route.
			$token = sanitize_text_field( wp_unslash( $_GET['masar_portal'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$token = is_string( $token ) ? strtolower( preg_replace( '/[^a-f0-9]/i', '', $token ) ) : '';
		return 64 === strlen( $token ) ? $token : '';
	}

	/**
	 * Add noindex to the robots meta tag.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( ! self::request_token() ) {
			return $robots;
		}
		$robots['noindex']   = true;
		$robots['nofollow']  = true;
		$robots['noarchive'] = true;
		$robots['nosnippet'] = true;
		return $robots;
	}

	/**
	 * Send the privacy headers used by every portal response.
	 *
	 * @return void
	 */
	private static function send_headers() {
		self::disable_page_cache();
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive, nosnippet' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * Handle the request.
	 *
	 * @return void
	 */
	public static function dispatch() {
		$token = self::request_token();
		if ( ! $token ) {
			return;
		}
		self::send_headers();

		$link = Access_Links::by_token( $token );
		if ( ! $link || ! Access_Links::is_valid( $link ) ) {
			self::not_found();
			return;
		}

		$client = Clients::get( (int) $link['client_id'] );
		if ( ! $client ) {
			self::not_found();
			return;
		}

		if ( 'before_after' === ( isset( $link['kind'] ) ? $link['kind'] : 'portal' ) ) {
			if ( Access_Links::needs_password( $link ) && ! Auth::is_authorized( $link ) ) {
				Auth::handle( $link, $client );
				return;
			}
			self::render_before_after( $client, $link );
			return;
		}

		$client = self::maybe_preview( $client );

		if ( Access_Links::needs_password( $link ) && ! Auth::is_authorized( $link ) ) {
			Auth::handle( $link, $client );
			return;
		}

		if ( isset( $_GET['masar_manifest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public manifest.
			self::output_manifest( $client, $link );
			return;
		}

		if ( isset( $_GET['masar_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only download, ownership checked in serve_file().
			self::serve_file( $link, $client );
			return;
		}

		if ( isset( $_POST['masar_upload'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified inside handle_upload().
			self::handle_upload( $link, $client );
			return;
		}

		if ( isset( $_POST['masar_response'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified inside handle_response().
			self::handle_response( $link, $client );
			return;
		}

		if ( isset( $_POST['masar_nps_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified inside handle_nps().
			self::handle_nps( $link, $client );
			return;
		}

		if ( isset( $_GET['masar_report'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only report view.
			self::render_report( $client, $link );
			return;
		}

		if ( ! self::$preview ) {
			Access_Links::record_view( $link );
			do_action( 'masar_portal_opened', $link, $client );
		}

		$project_id = isset( $_GET['project'] ) ? absint( wp_unslash( $_GET['project'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public filter.
		self::render( $client, $link, $project_id );
	}

	/**
	 * Apply a theme preview from the admin without saving it.
	 *
	 * Only a user who can manage clients can preview, and the preview never
	 * counts as a portal view.
	 *
	 * @param array $client Client row.
	 * @return array
	 */
	private static function maybe_preview( array $client ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only preview, capability checked.
		if ( ! isset( $_GET['masar_preview'] ) || ! Helpers::can_manage() ) {
			return $client;
		}

		self::$preview = true;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only preview values, escaped on output.
		if ( isset( $_GET['masar_theme'] ) ) {
			$client['portal_theme'] = sanitize_key( wp_unslash( $_GET['masar_theme'] ) );
		}
		if ( isset( $_GET['masar_primary'] ) ) {
			$client['brand_primary'] = Portal_Themes::hex( sanitize_text_field( wp_unslash( $_GET['masar_primary'] ) ), '' );
		}
		if ( isset( $_GET['masar_accent'] ) ) {
			$client['brand_accent'] = Portal_Themes::hex( sanitize_text_field( wp_unslash( $_GET['masar_accent'] ) ), '' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $client;
	}

	/**
	 * Switch translations to the client language.
	 *
	 * @param array $client Client row.
	 * @return string Language code.
	 */
	private static function switch_language( array $client ) {
		$lang = ( 'en' === $client['portal_language'] ) ? 'en' : 'ar';
		\Masar\Plugin::load_locale( $lang );
		return $lang;
	}

	/**
	 * Render the portal.
	 *
	 * @param array $client     Client row.
	 * @param array $link       Link row.
	 * @param int   $project_id Selected project.
	 * @return void
	 */
	private static function render( array $client, array $link, $project_id = 0 ) {
		$lang = self::switch_language( $client );
		$data = Data::payload( $client, $link, $project_id );
		$data['language'] = $lang;

		$layout = \Masar\Workspace::layout( $client['id'] );
		if ( ! $layout['results'] ) {
			$data['kpis'] = array();
			$data['hero'] = null;
		}
		$data['summary'] = Data::summary_lines( $client['id'], $layout['phase'] ? $data['progress'] : array( 'total' => 0 ), $data['kpis'], $layout['waiting'] ? $data['waiting'] : array() );
		$chart_data = array();
		foreach ( $data['kpis'] as $summary ) {
			$chart_data[] = array(
				'id'    => (int) $summary['kpi']['id'],
				'title' => $summary['kpi']['name'],
				'data'  => \Masar\Charts::kpi( $summary['kpi'], $summary['readings'], $data['events'] ),
			);
		}


		$template = MASAR_DIR . 'templates/portal/layout.php';
		if ( ! is_readable( $template ) ) {
			wp_die( esc_html__( 'The portal template is missing.', 'masar-client-portal' ) );
		}
		include $template;
		exit;
	}

	/**
	 * Render the read-only before/after share page.
	 *
	 * @param array $client Client row.
	 * @param array $link   Share link row.
	 * @return void
	 */
	private static function render_before_after( array $client, array $link ) {
		$lang = self::switch_language( $client );
		$wins = \Masar\Monthly_Wins::for_client( (int) $client['id'] );

		$template = MASAR_DIR . 'templates/portal/before-after.php';
		if ( ! is_readable( $template ) ) {
			wp_die( esc_html__( 'The share page template is missing.', 'masar-client-portal' ) );
		}
		include $template;
		exit;
	}

	/**
	 * Render a locked monthly report.
	 *
	 * @param array $client Client row.
	 * @param array $link   Link row.
	 * @return void
	 */
	private static function render_report( array $client, array $link ) {
		$lang     = self::switch_language( $client );
		$period   = isset( $_GET['masar_report'] ) ? Helpers::sanitize_period( wp_unslash( $_GET['masar_report'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only, sanitized by sanitize_period().
		$snapshot = $period ? \Masar\Models\Snapshots::for_period( (int) $client['id'], $period ) : null;
		if ( ! $snapshot || empty( $snapshot['locked_at'] ) ) {
			self::not_found();
			return;
		}
		$payload = \Masar\Models\Snapshots::payload( $snapshot );
		if ( empty( $link['can_see_kpis'] ) ) {
			unset( $payload['kpis'], $payload['metrics'] );
		}
		if ( empty( $link['can_see_budget'] ) ) {
			unset( $payload['budget'], $payload['metrics'] );
		}
		$data = array(
			'client'   => $client,
			'link'     => $link,
			'snapshot' => $snapshot,
			'payload'  => $payload,
			'language' => $lang,
		);
		include MASAR_DIR . 'templates/portal/report.php';
		exit;
	}

	/**
	 * Generic 404 for invalid, expired or revoked links.
	 *
	 * @return void
	 */
	public static function not_found() {
		status_header( 404 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		include MASAR_DIR . 'templates/portal/not-found.php';
		exit;
	}

	/**
	 * Output the web app manifest for a portal link.
	 *
	 * @param array $client Client row.
	 * @param array $link   Link row.
	 * @return void
	 */
	private static function output_manifest( array $client, array $link ) {
		$icon      = '';
		$icon_size = '512x512';
		$logo_id   = ! empty( $client['logo_attachment_id'] ) ? (int) $client['logo_attachment_id'] : 0;
		if ( $logo_id && Helpers::logo_is_square( $logo_id ) ) {
			$icon = wp_get_attachment_image_url( $logo_id, 'full' );
			$meta = wp_get_attachment_metadata( $logo_id );
			if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$icon_size = (int) $meta['width'] . 'x' . (int) $meta['height'];
			}
		}
		$colors   = Portal_Themes::manifest_colors( $client );
		$manifest = array(
			'name'             => $client['name'],
			'short_name'       => mb_substr( $client['name'], 0, 12 ),
			'start_url'        => Helpers::portal_url( $link['token'] ),
			'scope'            => Helpers::portal_url( $link['token'] ),
			'display'          => 'standalone',
			'background_color' => $colors['background_color'],
			'theme_color'      => $colors['theme_color'],
			'dir'              => ( 'en' === $client['portal_language'] ) ? 'ltr' : 'rtl',
			'lang'             => ( 'en' === $client['portal_language'] ) ? 'en' : 'ar',
		);
		if ( $icon ) {
			$manifest['icons'] = array(
				array(
					'src'   => $icon,
					'sizes' => $icon_size,
					'type'  => 'image/png',
				),
			);
		}
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( $manifest );
		exit;
	}

	/**
	 * Stream a private file the client owns.
	 *
	 * @param array $link   Link row.
	 * @param array $client Client row.
	 * @return void
	 */
	private static function serve_file( array $link, array $client ) {
		$row_id = isset( $_GET['masar_file'] ) ? absint( wp_unslash( $_GET['masar_file'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only download.
		$row    = $row_id ? \Masar\Models\Attachments::get( $row_id ) : null;

		if ( ! $row || ! \Masar\Uploads::owns( $row, (int) $client['id'] ) || ! \Masar\Uploads::is_client_visible( $row ) ) {
			wp_die( esc_html__( 'That file is not available.', 'masar-client-portal' ), '', array( 'response' => 404 ) );
		}

		\Masar\Uploads::stream( $row );
	}

	/**
	 * Accept a file the client sends from a waiting item.
	 *
	 * @param array $link   Link row.
	 * @param array $client Client row.
	 * @return void
	 */
	private static function handle_upload( array $link, array $client ) {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'masar_upload_' . (int) $link['id'] ) ) {
			self::redirect_upload( $link, 'error' );
		}

		$task_id = isset( $_POST['masar_task_id'] ) ? absint( wp_unslash( $_POST['masar_task_id'] ) ) : 0;
		$task    = $task_id ? Tasks::get( $task_id ) : null;

		if ( ! $task || 'public' !== ( $task['visibility'] ?? '' ) || (int) Tasks::client_id( $task_id ) !== (int) $client['id'] || 'waiting_client' !== $task['status'] ) {
			self::redirect_upload( $link, 'error' );
		}

		if ( \Masar\Models\Attachments::count_since( (int) $link['id'], HOUR_IN_SECONDS ) >= \Masar\Uploads::RATE_LIMIT ) {
			self::redirect_upload( $link, 'limit' );
		}

		if ( ! isset( $_FILES['masar_file']['name'], $_FILES['masar_file']['tmp_name'], $_FILES['masar_file']['error'], $_FILES['masar_file']['size'] ) || ! is_string( $_FILES['masar_file']['name'] ) || ! is_string( $_FILES['masar_file']['tmp_name'] ) || ! is_int( $_FILES['masar_file']['size'] ) || ! is_int( $_FILES['masar_file']['error'] ) ) {
			self::redirect_upload( $link, 'error' );
		}

		$file = array(
			'name'     => sanitize_text_field( wp_unslash( $_FILES['masar_file']['name'] ) ),
			'type'     => '', // Never trusted: the real type is read from the file.
			'tmp_name' => $_FILES['masar_file']['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- server-made path, checked with is_uploaded_file().
			'error'    => absint( $_FILES['masar_file']['error'] ),
			'size'     => absint( $_FILES['masar_file']['size'] ),
		);

		$row = \Masar\Uploads::handle( $client, $file, $task_id, (int) $link['id'] );
		if ( is_wp_error( $row ) ) {
			self::redirect_upload( $link, 'failed' );
		}

		do_action( 'masar_client_upload', $client, $task, $row );

		self::redirect_upload( $link, 'ok' );
	}

	/**
	 * Back to the waiting section with a notice.
	 *
	 * @param array  $link Link row.
	 * @param string $code Notice code.
	 * @return void
	 */
	private static function redirect_upload( array $link, $code ) {
		$url = add_query_arg( 'masar_upload', $code, Helpers::portal_url( $link['token'] ) );
		wp_safe_redirect( $url . '#masar-waiting', 302 );
		exit;
	}

	/**
	 * Store a client response on an item waiting on them.
	 *
	 * The portal's only write: bound to the link token, nonce checked, rate
	 * limited, and limited to tasks that belong to this client and are still
	 * waiting on them.
	 *
	 * @param array $link   Link row.
	 * @param array $client Client row.
	 * @return void
	 */
	private static function handle_response( array $link, array $client ) {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'masar_response_' . (int) $link['id'] ) ) {
			self::redirect_response( $link, 'error' );
		}

		$kind = isset( $_POST['masar_response'] ) ? sanitize_key( wp_unslash( $_POST['masar_response'] ) ) : '';
		if ( ! in_array( $kind, array( 'done', 'question' ), true ) ) {
			self::redirect_response( $link, 'error' );
		}

		$task_id = isset( $_POST['masar_task_id'] ) ? absint( wp_unslash( $_POST['masar_task_id'] ) ) : 0;
		$task    = $task_id ? Tasks::get( $task_id ) : null;

		if ( ! $task || 'public' !== ( $task['visibility'] ?? '' ) || (int) Tasks::client_id( $task_id ) !== (int) $client['id'] || 'waiting_client' !== $task['status'] ) {
			self::redirect_response( $link, 'error' );
		}

		if ( Task_Responses::count_since( (int) $link['id'], HOUR_IN_SECONDS ) >= self::RESPONSE_LIMIT ) {
			self::redirect_response( $link, 'limit' );
		}

		$note = isset( $_POST['masar_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['masar_comment'] ) ) : '';
		$note = trim( $note );
		$note = function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 500 ) : substr( $note, 0, 500 );

		if ( 'done' === $kind ) {
			Tasks::save( $task_id, array( 'status' => 'in_progress' ), 'portal' );
			// The datetime cast turns a null into a zero date, so clear the
			// column directly to a real NULL.
			DB::update( 'tasks', array( 'waiting_since' => null ), array( 'id' => $task_id ) );
		}

		Task_Responses::record( $client, $task, $link, $kind, $note );

		do_action( 'masar_client_response', $client, $task, $kind, $note );

		self::redirect_response( $link, $kind );
	}

	/**
	 * Send the client back to the waiting section with a short status.
	 *
	 * @param array  $link Link row.
	 * @param string $code done, question, limit or error.
	 * @return void
	 */
	private static function redirect_response( array $link, $code ) {
		$url = add_query_arg( 'masar_response', $code, Helpers::portal_url( $link['token'] ) );
		wp_safe_redirect( $url . '#masar-waiting' );
		exit;
	}

	/**
	 * Store an NPS answer.
	 *
	 * @param array $link   Link row.
	 * @param array $client Client row.
	 * @return void
	 */
	private static function handle_nps( array $link, array $client ) {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'masar_nps_' . (int) $link['id'] ) ) {
			wp_die( esc_html__( 'The form expired. Please reload the page.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}
		$score       = isset( $_POST['masar_nps_score'] ) ? absint( wp_unslash( $_POST['masar_nps_score'] ) ) : -1;
		$comment     = isset( $_POST['masar_nps_comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['masar_nps_comment'] ) ) : '';
		$testimonial = ! empty( $_POST['masar_nps_testimonial'] );
		$comment     = function_exists( 'mb_substr' ) ? mb_substr( $comment, 0, 1000 ) : substr( $comment, 0, 1000 );
		// Feedback is always for the current month, so an old month can never be overwritten.
		$period = Helpers::current_period();

		Nps::submit( (int) $client['id'], (int) $link['id'], $period, $score, $comment, $testimonial );

		$url = add_query_arg( 'nps', 'thanks', Helpers::portal_url( $link['token'] ) );
		wp_safe_redirect( $url );
		exit;
	}
}
