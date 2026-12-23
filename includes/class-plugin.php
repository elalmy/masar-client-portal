<?php
/**
 * Plugin bootstrap.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Boots every part of the plugin.
 */
final class Plugin {

	/**
	 * Register hooks and components.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrite' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );

		Workspace::init();
		Admin\Menu::init();
		Admin\Ajax::init();
		Admin\Forms::init();

		Uploads::init();
		Portal\Route::init();

		REST\Controller::init();
		REST\Telegram_Webhook::init();

		Cron\Cron::init();
		Notifications\Notifier::init();

		Privacy::init();
		Case_Study::init();
		Demo::init();
		Import_Export::init();
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$file   = MASAR_DIR . 'languages/masar-client-portal-' . $locale . '.mo';

		// The plugin ships its own .mo, so load it directly instead of relying
		// on a WordPress language pack being installed for that locale.
		if ( 'en_US' !== $locale && file_exists( $file ) ) {
			load_textdomain( 'masar-client-portal', $file, $locale );
			return;
		}

		$global = WP_LANG_DIR . '/plugins/masar-client-portal-' . $locale . '.mo';
		if ( file_exists( $global ) ) {
			load_textdomain( 'masar-client-portal', $global, $locale );
		}
	}

	/**
	 * Reload the text domain after the locale changed mid request.
	 *
	 * @return void
	 */
	public static function reload_textdomain() {
		if ( function_exists( 'unload_textdomain' ) ) {
			unload_textdomain( 'masar-client-portal' );
		}
		self::load_textdomain();
	}

	/**
	 * Switch the locale for one request and load the matching plugin file.
	 *
	 * Works even when the locale has no WordPress language pack installed,
	 * because the plugin ships its own .mo file.
	 *
	 * @param string $lang Language code.
	 * @return void
	 */
	public static function load_locale( $lang ) {
		$lang = ( 'ar' === $lang ) ? 'ar' : 'en_US';

		if ( 'en_US' !== $lang ) {
			$file = MASAR_DIR . 'languages/masar-client-portal-' . $lang . '.mo';
			if ( file_exists( $file ) ) {
				if ( function_exists( 'unload_textdomain' ) ) {
					unload_textdomain( 'masar-client-portal' );
				}
				load_textdomain( 'masar-client-portal', $file, $lang );
				if ( function_exists( 'switch_to_locale' ) ) {
					switch_to_locale( $lang );
				}
				return;
			}
		}

		if ( function_exists( 'switch_to_locale' ) ) {
			switch_to_locale( $lang );
		}
		self::reload_textdomain();
	}

	/**
	 * Flush rewrite rules once after activation or a base change.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrite() {
		if ( get_transient( 'masar_flush_rewrite' ) ) {
			delete_transient( 'masar_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Run the installer when the stored schema version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'masar_db_version' ) !== MASAR_DB_VERSION ) {
			Installer::install();
		}
	}
}
