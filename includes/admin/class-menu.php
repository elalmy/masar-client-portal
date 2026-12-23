<?php
/**
 * Admin menu.
 *
 * @package Masar
 */

namespace Masar\Admin;

use Masar\Helpers;
use Masar\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Masar menu and shared admin assets.
 */
final class Menu {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
		add_action( 'load-masar_page_masar-clients', array( __CLASS__, 'guard_client_screen' ) );
		add_action( 'load-toplevel_page_masar-clients', array( __CLASS__, 'guard_client_screen' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_notices', array( __CLASS__, 'storage_warning' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_fields' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_credit' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_links' ), 10, 2 );
	}

	/**
	 * Is the current admin screen one of the plugin's own?
	 *
	 * @return bool
	 */
	private static function is_masar_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( (string) $screen->id, 'masar' );
	}

	/**
	 * Credit line in the footer of the plugin's own admin screens only.
	 *
	 * @param string $text Default footer text.
	 * @return string
	 */
	public static function footer_credit( $text ) {
		if ( ! self::is_masar_screen() ) {
			return $text;
		}
		return sprintf(
			/* translators: 1: link to the plugin page, 2: link to the developer website. */
			esc_html__( '%1$s is free, made by %2$s.', 'masar-client-portal' ),
			'<a href="' . esc_url( 'https://ahmed-abdelhamed.com/masar-client-portal' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Masar – Client Portal', 'masar-client-portal' ) . '</a>',
			'<a href="' . esc_url( 'https://ahmed-abdelhamed.com/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ahmed Abdelhamed', 'masar-client-portal' ) . '</a>'
		);
	}

	/**
	 * Documentation link under the plugin on the Plugins screen.
	 *
	 * @param array  $links Row links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public static function row_links( $links, $file ) {
		if ( plugin_basename( MASAR_FILE ) !== $file ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( 'https://ahmed-abdelhamed.com/masar-client-portal' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'masar-client-portal' ) . '</a>';
		return $links;
	}

	/**
	 * Register pages.
	 *
	 * @return void
	 */
	public static function register() {
		$work    = Roles::CAP_WORK;
		$manage  = Roles::CAP_MANAGE;

		add_menu_page(
			__( 'Masar – Client Portal', 'masar-client-portal' ),
			__( 'Masar', 'masar-client-portal' ),
			$work,
			'masar',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-chart-line',
			26
		);

		add_submenu_page( 'masar', __( 'Dashboard', 'masar-client-portal' ), __( 'Dashboard', 'masar-client-portal' ), $work, 'masar', array( __CLASS__, 'render_dashboard' ) );
		add_submenu_page( 'masar', __( 'Today', 'masar-client-portal' ), __( 'Today', 'masar-client-portal' ), $work, 'masar-today', array( 'Masar\Admin\Today_Screen', 'render' ) );
		add_submenu_page( 'masar', __( 'Clients', 'masar-client-portal' ), __( 'Clients', 'masar-client-portal' ), $work, 'masar-clients', array( __CLASS__, 'render_clients' ) );
		add_submenu_page( 'masar', __( 'Templates', 'masar-client-portal' ), __( 'Templates', 'masar-client-portal' ), $manage, 'masar-templates', array( __CLASS__, 'render_templates' ) );
		add_submenu_page( 'masar', __( 'Telegram Bot', 'masar-client-portal' ), __( 'Telegram Bot', 'masar-client-portal' ), $manage, 'masar-telegram', array( __CLASS__, 'render_telegram' ) );
		add_submenu_page( 'masar', __( 'API Keys', 'masar-client-portal' ), __( 'API Keys', 'masar-client-portal' ), $manage, 'masar-api-keys', array( __CLASS__, 'render_api_keys' ) );
		add_submenu_page( 'masar', __( 'Activity Log', 'masar-client-portal' ), __( 'Activity Log', 'masar-client-portal' ), $manage, 'masar-activity', array( __CLASS__, 'render_activity' ) );
		add_submenu_page( 'masar', __( 'Tools', 'masar-client-portal' ), __( 'Tools', 'masar-client-portal' ), $manage, 'masar-tools', array( __CLASS__, 'render_tools' ) );
		add_submenu_page( 'masar', __( 'Settings', 'masar-client-portal' ), __( 'Settings', 'masar-client-portal' ), $manage, 'masar-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Dashboard page.
	 *
	 * @return void
	 */
	public static function render_dashboard() {
		Dashboard::render();
	}


	/**
	 * Refuse a client workspace before any output, so the response is a real 403.
	 *
	 * @return void
	 */
	public static function guard_client_screen() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only routing.
		if ( 'edit' !== $action ) {
			return;
		}
		$client_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		if ( $client_id && ! Helpers::can_access_client( $client_id ) ) {
			wp_die( esc_html__( 'You do not have permission to view this client.', 'masar-client-portal' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Clients page.
	 *
	 * @return void
	 */
	public static function render_clients() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only routing.
		if ( 'edit' === $action ) {
			Client_Screen::render();
			return;
		}
		Clients_List::render();
	}

	/**
	 * Templates page.
	 *
	 * @return void
	 */
	public static function render_templates() {
		Templates_Screen::render();
	}

	/**
	 * Telegram page.
	 *
	 * @return void
	 */
	public static function render_telegram() {
		Telegram_Screen::render();
	}

	/**
	 * API keys page.
	 *
	 * @return void
	 */
	public static function render_api_keys() {
		Api_Keys_Screen::render();
	}

	/**
	 * Activity page.
	 *
	 * @return void
	 */
	public static function render_activity() {
		Activity_Screen::render();
	}

	/**
	 * Tools page.
	 *
	 * @return void
	 */
	public static function render_tools() {
		Tools_Screen::render();
	}

	/**
	 * Settings page.
	 *
	 * @return void
	 */
	public static function render_settings() {
		Settings_Screen::render();
	}

	/**
	 * Whether the current screen belongs to the plugin.
	 *
	 * @return bool
	 */
	private static function is_plugin_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection.
		return 0 === strpos( $page, 'masar' );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( ! self::is_plugin_screen() && 'profile.php' !== $hook && 'user-edit.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'masar-admin', MASAR_URL . 'assets/admin.css', array(), MASAR_VERSION );
		wp_enqueue_script( 'masar-admin', MASAR_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), MASAR_VERSION, true );
		wp_localize_script(
			'masar-admin',
			'masarAdmin',
			array(
				'user' => get_current_user_id(),
				'labels' => array(
					'Back' => __( 'Back', 'masar-client-portal' ),
					'Next' => __( 'Next', 'masar-client-portal' ),
					'Skip' => __( 'Skip', 'masar-client-portal' ),
					'Identity' => __( 'Identity', 'masar-client-portal' ),
					'Service' => __( 'Service', 'masar-client-portal' ),
					'Plan' => __( 'Plan', 'masar-client-portal' ),
					'Goals' => __( 'Goals', 'masar-client-portal' ),
					'Appearance' => __( 'Appearance', 'masar-client-portal' ),
					'Share' => __( 'Share', 'masar-client-portal' ),
					'Board' => __( 'Board', 'masar-client-portal' ),
					'Calendar' => __( 'Calendar', 'masar-client-portal' ),
					'Timeline' => __( 'Timeline', 'masar-client-portal' ),
					'List' => __( 'List', 'masar-client-portal' ),
					'No date' => __( 'No date', 'masar-client-portal' ),
					'Undo' => __( 'Undo', 'masar-client-portal' ),
					'Restore draft' => __( 'Restore draft', 'masar-client-portal' ),
					'Discard' => __( 'Discard', 'masar-client-portal' ),
					'Close' => __( 'Close', 'masar-client-portal' ),
					'Saved' => __( 'Saved', 'masar-client-portal' ),
					'Name' => __( 'Name', 'masar-client-portal' ),
					'Phase' => __( 'Phase', 'masar-client-portal' ),
					'Task' => __( 'Task', 'masar-client-portal' ),
					'Start day' => __( 'Start day', 'masar-client-portal' ),
					'Duration' => __( 'Duration', 'masar-client-portal' ),
					'Due after' => __( 'Due after', 'masar-client-portal' ),
					'Add phase' => __( 'Add phase', 'masar-client-portal' ),
					'Add task' => __( 'Add task', 'masar-client-portal' ),
					'Add KPI' => __( 'Add KPI', 'masar-client-portal' ),
					'Remove' => __( 'Remove', 'masar-client-portal' ),
					'Higher is better' => __( 'Higher is better', 'masar-client-portal' ),
					'Lower is better' => __( 'Lower is better', 'masar-client-portal' ),
					'Now' => __( 'Now', 'masar-client-portal' ),
					'Later' => __( 'Later', 'masar-client-portal' ),
					'Public' => __( 'Public', 'masar-client-portal' ),
					'Internal' => __( 'Internal', 'masar-client-portal' ),
					'Add' => __( 'Add', 'masar-client-portal' ),
					'Goal' => __( 'Goal', 'masar-client-portal' ),
					'Draft saved' => __( 'Draft saved', 'masar-client-portal' ),
					'Sample preview' => __( 'Sample preview', 'masar-client-portal' ),
					'Create client' => __( 'Create client', 'masar-client-portal' ),
					'Save changes' => __( 'Save changes', 'masar-client-portal' ),
					'Open plan' => __( 'Open plan', 'masar-client-portal' ),
					'No tasks' => __( 'No tasks', 'masar-client-portal' ),
					'Drag to arrange' => __( 'Drag to arrange', 'masar-client-portal' ),
				),
				'units' => Helpers::units(),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'masar_ajax' ),
				'copied'  => __( 'Copied', 'masar-client-portal' ),
				'copy'    => __( 'Copy link', 'masar-client-portal' ),
				'confirm' => __( 'Are you sure?', 'masar-client-portal' ),
				'i18n'    => array(
					'saved' => __( 'Saved', 'masar-client-portal' ),
					'error' => __( 'Something went wrong. Please try again.', 'masar-client-portal' ),
				),
			)
		);

		if ( self::is_plugin_screen() ) {
			wp_enqueue_media();
			wp_enqueue_script( 'masar-chartjs', MASAR_URL . 'assets/vendor/chart.umd.js', array(), '4.6.3', true );
			wp_enqueue_script( 'masar-chartjs-annotation', MASAR_URL . 'assets/vendor/chartjs-plugin-annotation.min.js', array( 'masar-chartjs' ), '3.1.0', true );
		}
	}

	/**
	 * Print queued notices.
	 *
	 * @return void
	 */
	public static function notices() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}
		$notice = get_transient( 'masar_notice_' . $user_id );
		if ( ! $notice || ! is_array( $notice ) ) {
			return;
		}
		delete_transient( 'masar_notice_' . $user_id );
		$type = isset( $notice['type'] ) && 'error' === $notice['type'] ? 'error' : 'success';
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( isset( $notice['message'] ) ? $notice['message'] : '' )
		);
	}

	/**
	 * Warn on the plugin's own screens when storage needs attention.
	 *
	 * @return void
	 */
	public static function storage_warning() {
		if ( ! self::is_masar_screen() || ! \Masar\Helpers::can_manage() ) {
			return;
		}

		$status = \Masar\Uploads::status();

		if ( ! in_array( $status['state'], array( 'error', 'exposed' ), true ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Masar: client file storage', 'masar-client-portal' ),
			esc_html( $status['summary'] ),
			esc_url( admin_url( 'admin.php?page=masar-tools' ) ),
			esc_html__( 'Open tools', 'masar-client-portal' )
		);
	}

	/**
	 * Queue a notice for the current user.
	 *
	 * @param string $message Message.
	 * @param string $type    success or error.
	 * @return void
	 */
	public static function add_notice( $message, $type = 'success' ) {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}
		set_transient(
			'masar_notice_' . $user_id,
			array(
				'type'    => $type,
				'message' => $message,
			),
			120
		);
	}

	/**
	 * Telegram and team fields on the profile screen.
	 *
	 * @param \WP_User $user User being edited.
	 * @return void
	 */
	public static function profile_fields( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$is_self = get_current_user_id() === (int) $user->ID;
		if ( ! $is_self && ! Helpers::can_manage() ) {
			return;
		}
		$code = get_transient( 'masar_tg_code_display_' . (int) $user->ID );
		$linked = \Masar\Models\Tg_Users::by_user( (int) $user->ID );
		?>
		<h2><?php esc_html_e( 'Masar', 'masar-client-portal' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Telegram', 'masar-client-portal' ); ?></th>
				<td>
					<?php if ( $linked && ! empty( $linked['linked_at'] ) ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: telegram username. */
								esc_html__( 'Linked to chat %s.', 'masar-client-portal' ),
								esc_html( $linked['tg_username'] ? '@' . $linked['tg_username'] : (string) $linked['chat_id'] )
							);
							?>
						</p>
					<?php else : ?>
						<p><?php esc_html_e( 'Not linked yet.', 'masar-client-portal' ); ?></p>
					<?php endif; ?>

					<?php if ( $code ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: one time code. */
								esc_html__( 'Send this code to the bot within 10 minutes: %s', 'masar-client-portal' ),
								'<code>' . esc_html( $code ) . '</code>'
							);
							?>
						</p>
					<?php endif; ?>

					<?php UI::form_open( 'telegram_link_code', array( 'user_id' => (int) $user->ID ), 'masar-inline-form' ); ?>
						<?php UI::submit( __( 'Link my Telegram', 'masar-client-portal' ), 'button' ); ?>
					<?php UI::form_close(); ?>

					<?php if ( $linked && ! empty( $linked['linked_at'] ) ) : ?>
						<?php UI::form_open( 'telegram_unlink', array( 'user_id' => (int) $user->ID ), 'masar-inline-form' ); ?>
							<?php UI::submit( __( 'Unlink', 'masar-client-portal' ), 'button' ); ?>
						<?php UI::form_close(); ?>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( Helpers::can_manage() ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Assigned clients', 'masar-client-portal' ); ?></th>
					<td>
						<?php
						$assigned = Helpers::assigned_client_ids( (int) $user->ID );
						$clients  = \Masar\Models\Clients::all( array(), 'name ASC' );
						if ( empty( $clients ) ) {
							UI::empty_state( __( 'No clients yet.', 'masar-client-portal' ) );
						} else {
							UI::form_open( 'user_clients', array( 'user_id' => (int) $user->ID ) );
							echo '<ul class="masar-check-list">';
							foreach ( $clients as $client ) {
								printf(
									'<li><label><input type="checkbox" name="clients[]" value="%1$d"%2$s> %3$s</label></li>',
									(int) $client['id'],
									in_array( (int) $client['id'], $assigned, true ) ? ' checked' : '',
									esc_html( $client['name'] )
								);
							}
							echo '</ul>';
							UI::submit( __( 'Save assignments', 'masar-client-portal' ) );
							UI::form_close();
						}
						?>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}
}
