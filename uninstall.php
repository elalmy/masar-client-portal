<?php
/**
 * Uninstall routine.
 *
 * Runs only when "Delete data on uninstall" is on. Removes the Telegram
 * webhook, every table, option, transient, scheduled event, the team role,
 * the private client files and the case study posts.
 *
 * @package Masar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$masar_settings = get_option( 'masar_settings', array() );

if ( empty( $masar_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

if ( ! defined( 'MASAR_DIR' ) ) {
	define( 'MASAR_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'MASAR_VERSION' ) ) {
	define( 'MASAR_VERSION', 'uninstall' );
}
require_once MASAR_DIR . 'includes/autoload.php';

// 1. Tell Telegram to stop sending updates to this site.
if ( get_option( 'masar_telegram_token' ) && class_exists( '\Masar\Telegram\Api' ) ) {
	\Masar\Telegram\Api::delete_webhook();
}

// 2. Private client files and the media items the plugin created for them.
$masar_attachments = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_key'       => '_masar_client_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time cleanup of plugin-owned media across all clients.
	)
);
foreach ( $masar_attachments as $masar_attachment_id ) {
	wp_delete_attachment( (int) $masar_attachment_id, true );
}

// The plugin's own folder in uploads: wp-content/uploads/masar-client-portal.
if ( class_exists( '\Masar\Uploads' ) && is_dir( \Masar\Uploads::base() ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->rmdir( \Masar\Uploads::base(), true );
	}
}

// 3. Tables.
$masar_tables = array(
	'clients',
	'projects',
	'phases',
	'tasks',
	'updates',
	'attachments',
	'kpis',
	'kpi_readings',
	'events',
	'budgets',
	'snapshots',
	'access_links',
	'views',
	'task_responses',
	'nps',
	'templates',
	'activity_log',
	'tg_users',
	'api_keys',
);

foreach ( $masar_tables as $masar_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'masar_' . $masar_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removes the whole table.
}

// 4. Options and transients. Every option the plugin owns starts with masar_.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( 'masar_' ) . '%',
		$wpdb->esc_like( '_transient_masar_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_masar_' ) . '%'
	)
);
wp_cache_flush();

// 5. Scheduled events.
$masar_cron = array(
	'masar_daily_digest',
	'masar_recurring_tick',
	'masar_overdue_check',
	'masar_engagement_check',
	'masar_weekly_report',
	'masar_telegram_poll',
	'masar_task_overdue',
);

foreach ( $masar_cron as $masar_hook ) {
	wp_unschedule_hook( $masar_hook );
}

// 6. Role, capabilities and user meta.
if ( get_role( 'masar_team_member' ) ) {
	remove_role( 'masar_team_member' );
}

$masar_admin = get_role( 'administrator' );
if ( $masar_admin ) {
	foreach ( array( 'masar_manage', 'masar_work' ) as $masar_cap ) {
		$masar_admin->remove_cap( $masar_cap );
	}
}

delete_metadata( 'user', 0, 'masar_assigned_clients', '', true );

// 7. Case study posts.
$masar_posts = get_posts(
	array(
		'post_type'      => 'masar_case',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $masar_posts as $masar_post_id ) {
	wp_delete_post( (int) $masar_post_id, true );
}

flush_rewrite_rules();
