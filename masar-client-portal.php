<?php
/**
 * Plugin Name:       Masar – Client Portal
 * Plugin URI:        https://ahmed-abdelhamed.com/masar-client-portal
 * Description:       A free client portal for marketers, media buyers and agencies. Manage each client's plan, tasks, progress and KPIs from WP Admin or Telegram, and share a private portal link where clients follow the work, answer questions, send files and leave feedback.
 * Version:           1.5.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Ahmed Abdelhamed
 * Author URI:        https://ahmed-abdelhamed.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       masar-client-portal
 * Domain Path:       /languages
 *
 * @package Masar
 */

defined( 'ABSPATH' ) || exit;

define( 'MASAR_VERSION', '1.5.3' );
define( 'MASAR_DB_VERSION', '1.5.3' );
define( 'MASAR_FILE', __FILE__ );
define( 'MASAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'MASAR_URL', plugin_dir_url( __FILE__ ) );

require_once MASAR_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, array( 'Masar\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Masar\Installer', 'deactivate' ) );

Masar\Plugin::boot();
