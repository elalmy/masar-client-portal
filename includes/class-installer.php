<?php
/**
 * Installer: schema, options, roles, cron.
 *
 * @package Masar
 */

namespace Masar;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the database.
 */
final class Installer {

	/**
	 * Activation routine.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install();
		Cron\Cron::schedule();
		set_transient( 'masar_flush_rewrite', 1, 60 );
	}

	/**
	 * Deactivation routine: unschedule cron, keep data.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Cron\Cron::unschedule();
		flush_rewrite_rules( false );
	}

	/**
	 * Create or upgrade tables, roles and options.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . 'masar_';

		$schema = array();

		$schema[] = "CREATE TABLE {$p}clients (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(190) NOT NULL DEFAULT '',
 slug varchar(190) NOT NULL DEFAULT '',
 logo_attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
 contact_name varchar(190) NOT NULL DEFAULT '',
 contact_email varchar(190) NOT NULL DEFAULT '',
 currency varchar(3) NOT NULL DEFAULT 'EGP',
 portal_language varchar(5) NOT NULL DEFAULT 'ar',
 portal_theme varchar(32) NOT NULL DEFAULT 'cards',
 brand_primary varchar(7) NOT NULL DEFAULT '',
 brand_accent varchar(7) NOT NULL DEFAULT '',
 health varchar(10) NOT NULL DEFAULT 'green',
 health_reason text NULL,
 scope_text longtext NULL,
 notify_client_email tinyint(1) NOT NULL DEFAULT 0,
 weekly_report tinyint(1) NOT NULL DEFAULT 0,
 upload_dir varchar(32) NOT NULL DEFAULT '',
 is_demo tinyint(1) NOT NULL DEFAULT 0,
 status varchar(20) NOT NULL DEFAULT 'active',
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY status (status),
 KEY slug (slug)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}projects (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 title varchar(190) NOT NULL DEFAULT '',
 type varchar(20) NOT NULL DEFAULT 'other',
 start_date date NULL DEFAULT NULL,
 end_date date NULL DEFAULT NULL,
 status varchar(20) NOT NULL DEFAULT 'active',
 sort int(11) NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY client_id (client_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}phases (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 title varchar(190) NOT NULL DEFAULT '',
 start_date date NULL DEFAULT NULL,
 end_date date NULL DEFAULT NULL,
 status varchar(20) NOT NULL DEFAULT 'planned',
 sort int(11) NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY project_id (project_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}tasks (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 phase_id bigint(20) unsigned NOT NULL DEFAULT 0,
 title varchar(255) NOT NULL DEFAULT '',
 description longtext NULL,
 status varchar(20) NOT NULL DEFAULT 'planned',
 lane varchar(10) NOT NULL DEFAULT 'next',
 is_current tinyint(1) NOT NULL DEFAULT 0,
 visibility varchar(10) NOT NULL DEFAULT 'public',
 scope_type varchar(20) NOT NULL DEFAULT 'in_scope',
 due_date date NULL DEFAULT NULL,
 started_at datetime NULL DEFAULT NULL,
 completed_at datetime NULL DEFAULT NULL,
 waiting_since datetime NULL DEFAULT NULL,
 assignee_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
 recurrence varchar(20) NOT NULL DEFAULT 'none',
 recurrence_day tinyint(2) NOT NULL DEFAULT 0,
 workspace longtext NULL,
 parent_recurring_id bigint(20) unsigned NOT NULL DEFAULT 0,
 sort int(11) NOT NULL DEFAULT 0,
 created_by bigint(20) unsigned NOT NULL DEFAULT 0,
 source varchar(20) NOT NULL DEFAULT 'web',
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY project_id (project_id),
 KEY phase_id (phase_id),
 KEY lane (lane),
 KEY status (status)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}updates (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 task_id bigint(20) unsigned NOT NULL DEFAULT 0,
 type varchar(20) NOT NULL DEFAULT 'update',
 visibility varchar(10) NOT NULL DEFAULT 'public',
 title varchar(255) NOT NULL DEFAULT '',
 body longtext NULL,
 meta longtext NULL,
 created_by bigint(20) unsigned NOT NULL DEFAULT 0,
 source varchar(20) NOT NULL DEFAULT 'web',
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY client_id (client_id),
 KEY project_id (project_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}attachments (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 update_id bigint(20) unsigned NOT NULL DEFAULT 0,
 task_id bigint(20) unsigned NOT NULL DEFAULT 0,
 access_link_id bigint(20) unsigned NOT NULL DEFAULT 0,
 attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
 original_name varchar(255) NOT NULL DEFAULT '',
 mime varchar(100) NOT NULL DEFAULT '',
 telegram_file_unique_id varchar(190) NOT NULL DEFAULT '',
 created_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY update_id (update_id),
 KEY task_id (task_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}kpis (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 name varchar(190) NOT NULL DEFAULT '',
 unit varchar(30) NOT NULL DEFAULT 'number',
 direction varchar(20) NOT NULL DEFAULT 'higher_better',
 baseline_value decimal(20,4) NULL DEFAULT NULL,
 baseline_date date NULL DEFAULT NULL,
 target_value decimal(20,4) NULL DEFAULT NULL,
 target_date date NULL DEFAULT NULL,
 decimals tinyint(2) NOT NULL DEFAULT 0,
 data_source_label varchar(60) NOT NULL DEFAULT 'manual',
 visible_to_client tinyint(1) NOT NULL DEFAULT 1,
 sort int(11) NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY client_id (client_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}kpi_readings (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 kpi_id bigint(20) unsigned NOT NULL DEFAULT 0,
 value decimal(20,4) NOT NULL DEFAULT 0,
 recorded_on date NULL DEFAULT NULL,
 source varchar(20) NOT NULL DEFAULT 'web',
 note varchar(255) NOT NULL DEFAULT '',
 created_by bigint(20) unsigned NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY kpi_date (kpi_id,recorded_on),
 KEY kpi_id (kpi_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}events (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 event_date date NULL DEFAULT NULL,
 label varchar(190) NOT NULL DEFAULT '',
 description text NULL,
 visibility varchar(10) NOT NULL DEFAULT 'public',
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY client_id (client_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}budgets (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 period char(7) NOT NULL DEFAULT '',
 planned decimal(20,2) NOT NULL DEFAULT 0,
 spent decimal(20,2) NOT NULL DEFAULT 0,
 remaining_balance decimal(20,2) NOT NULL DEFAULT 0,
 currency varchar(3) NOT NULL DEFAULT 'EGP',
 updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY project_period (project_id,period)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}snapshots (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 period char(7) NOT NULL DEFAULT '',
 data longtext NULL,
 locked_at datetime NULL DEFAULT NULL,
 locked_by bigint(20) unsigned NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY client_period (client_id,period)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}access_links (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 label varchar(190) NOT NULL DEFAULT '',
 token char(64) NOT NULL DEFAULT '',
 password_hash varchar(255) NOT NULL DEFAULT '',
 can_see_budget tinyint(1) NOT NULL DEFAULT 0,
 can_see_kpis tinyint(1) NOT NULL DEFAULT 1,
 can_see_internal tinyint(1) NOT NULL DEFAULT 0,
 kind varchar(20) NOT NULL DEFAULT 'portal',
 show_absolute tinyint(1) NOT NULL DEFAULT 1,
 expires_at datetime NULL DEFAULT NULL,
 revoked_at datetime NULL DEFAULT NULL,
 last_viewed_at datetime NULL DEFAULT NULL,
 view_count int(11) NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY token (token),
 KEY client_id (client_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}views (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 access_link_id bigint(20) unsigned NOT NULL DEFAULT 0,
 viewed_at datetime NULL DEFAULT NULL,
 ip_hash char(64) NOT NULL DEFAULT '',
 user_agent varchar(255) NOT NULL DEFAULT '',
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY access_link_id (access_link_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}task_responses (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 task_id bigint(20) unsigned NOT NULL DEFAULT 0,
 access_link_id bigint(20) unsigned NOT NULL DEFAULT 0,
 kind varchar(16) NOT NULL DEFAULT 'done',
 comment text NULL,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY client_id (client_id),
 KEY task_id (task_id),
 KEY access_link_id (access_link_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}nps (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 access_link_id bigint(20) unsigned NOT NULL DEFAULT 0,
 period char(7) NOT NULL DEFAULT '',
 score tinyint(2) NOT NULL DEFAULT 0,
 comment text NULL,
 allow_as_testimonial tinyint(1) NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY link_period (access_link_id,period)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}templates (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 name varchar(190) NOT NULL DEFAULT '',
 description text NULL,
 structure longtext NULL,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}activity_log (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 user_id bigint(20) unsigned NOT NULL DEFAULT 0,
 source varchar(20) NOT NULL DEFAULT 'web',
 action varchar(60) NOT NULL DEFAULT '',
 object_type varchar(30) NOT NULL DEFAULT '',
 object_id bigint(20) unsigned NOT NULL DEFAULT 0,
 before_json longtext NULL,
 after_json longtext NULL,
 undone tinyint(1) NOT NULL DEFAULT 0,
 created_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY object_type (object_type),
 KEY user_id (user_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}tg_users (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
 chat_id bigint(20) NOT NULL DEFAULT 0,
 tg_username varchar(190) NOT NULL DEFAULT '',
 linked_at datetime NULL DEFAULT NULL,
 active_client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 active_project_id bigint(20) unsigned NOT NULL DEFAULT 0,
 state longtext NULL,
 state_expires_at datetime NULL DEFAULT NULL,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY chat_id (chat_id),
 KEY wp_user_id (wp_user_id)
) {$charset};";

		$schema[] = "CREATE TABLE {$p}api_keys (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 label varchar(190) NOT NULL DEFAULT '',
 key_prefix varchar(16) NOT NULL DEFAULT '',
 key_hash char(64) NOT NULL DEFAULT '',
 scopes varchar(255) NOT NULL DEFAULT '',
 client_id bigint(20) unsigned NOT NULL DEFAULT 0,
 last_used_at datetime NULL DEFAULT NULL,
 revoked_at datetime NULL DEFAULT NULL,
 created_at datetime NULL DEFAULT NULL,
 updated_at datetime NULL DEFAULT NULL,
 PRIMARY KEY  (id),
 KEY key_hash (key_hash)
) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( $schema as $statement ) {
			dbDelta( $statement );
		}

		// dbDelta does not always add columns to an existing table on every
		// database layer, so the later columns are added explicitly.
		self::add_column( 'tasks', 'workspace' );
		self::add_column( 'access_links', 'kind' );
		self::add_column( 'access_links', 'show_absolute' );
		self::add_column( 'clients', 'weekly_report' );
		self::add_column( 'clients', 'upload_dir' );
		self::add_column( 'attachments', 'access_link_id' );

		// Bring files an earlier version stored elsewhere into uploads. A new
		// install has none, so activation writes no files and sends no requests.
		delete_option( Uploads::OPTION_ERROR );
		delete_option( Uploads::OPTION_PROBE );
		Uploads::migrate_legacy();

		Roles::install();
		self::install_options();
		self::repair_slugged_titles();
		Demo::refresh_existing();

		Cron\Cron::schedule();
		update_option( 'masar_db_version', MASAR_DB_VERSION );

		if ( ! get_option( 'masar_templates_seeded' ) ) {
			update_option( 'masar_library_v2', 1 );
			Models\Templates::seed_defaults();
			update_option( 'masar_templates_seeded', 1 );
		} elseif ( ! get_option( 'masar_library_v2' ) ) {
			Models\Templates::install_extra();
			update_option( 'masar_library_v2', 1 );
		}
	}


	/**
	 * Restore spaces in demo titles that an earlier build stored as slugs.
	 *
	 * Runs once. Only touches rows that belong to a demo client and look
	 * exactly like a slug, so real titles are never changed.
	 *
	 * @return void
	 */
	public static function repair_slugged_titles() {
		if ( get_option( 'masar_titles_repaired' ) ) {
			return;
		}

		$demo_clients = array_map( 'intval', wp_list_pluck( DB::get_rows( 'clients', array( 'is_demo' => 1 ) ), 'id' ) );

		if ( $demo_clients ) {
			$projects = array_map( 'intval', wp_list_pluck( DB::get_rows( 'projects', array( 'client_id' => $demo_clients ) ), 'id' ) );

			if ( $projects ) {
				foreach ( array( 'tasks', 'phases' ) as $table ) {
					self::fix_titles( $table, DB::get_rows( $table, array( 'project_id' => $projects ) ) );
				}
			}

			self::fix_titles( 'updates', DB::get_rows( 'updates', array( 'client_id' => $demo_clients ) ) );
		}

		update_option( 'masar_titles_repaired', 1 );
	}

	/**
	 * Replace slug style titles in the given rows.
	 *
	 * @param string $table Table name without prefix.
	 * @param array  $rows  Rows with id and title.
	 * @return void
	 */
	private static function fix_titles( $table, array $rows ) {
		foreach ( $rows as $row ) {
			$title = isset( $row['title'] ) ? (string) $row['title'] : '';
			if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+){2,}$/', $title ) ) {
				continue;
			}
			$fixed = ucfirst( str_replace( '-', ' ', $title ) );
			DB::update( $table, array( 'title' => $fixed ), array( 'id' => (int) $row['id'] ) );
		}
	}

	/**
	 * Add a column when the table exists without it.
	 *
	 * @param string $table      Table name without prefix.
	 * @param string $column     Column name.
	 * @return void
	 */
	private static function add_column( $table, $column ) {
		global $wpdb;

		$full = $wpdb->prefix . 'masar_' . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a plugin table, every value prepared.
		$have = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $full, $wpdb->esc_like( $column ) ) );

		if ( $have ) {
			return;
		}

		$suppress = $wpdb->suppress_errors( true );
		// Fixed schema definitions only. WordPress does not expose a schema API for the fallback.
		switch ( $column ) {
			case 'workspace':
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i longtext NULL", $full, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time fallback if dbDelta missed this column.
				break;
			case 'kind':
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i varchar(20) NOT NULL DEFAULT 'portal'", $full, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time fallback if dbDelta missed this column.
				break;
			case 'show_absolute':
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i tinyint(1) NOT NULL DEFAULT 1", $full, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time fallback if dbDelta missed this column.
				break;
			case 'weekly_report':
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i tinyint(1) NOT NULL DEFAULT 0", $full, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time fallback if dbDelta missed this column.
				break;
			case 'upload_dir':
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i varchar(32) NOT NULL DEFAULT ''", $full, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time fallback if dbDelta missed this column.
				break;
			case 'access_link_id':
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i bigint(20) unsigned NOT NULL DEFAULT 0", $full, $column ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time fallback if dbDelta missed this column.
				break;
		}
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Create default options without overwriting existing ones.
	 *
	 * @return void
	 */
	public static function install_options() {
		$settings = get_option( 'masar_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		update_option( 'masar_settings', array_merge( Settings::defaults(), $settings ) );

		if ( ! get_option( 'masar_next_slug' ) ) {
			update_option( 'masar_next_slug', 1 );
		}
	}

	/**
	 * Remove every option the plugin owns.
	 *
	 * @return void
	 */
	public static function delete_options() {
		$options = array(
			'masar_settings',
			'masar_db_version',
			'masar_templates_seeded',
			'masar_titles_repaired',
			'masar_demo_refreshed',
			'masar_next_slug',
			'masar_telegram_token',
			'masar_telegram_bot_id',
			'masar_telegram_bot_username',
			'masar_telegram_secret',
			'masar_telegram_mode',
			'masar_telegram_offset',
			'masar_telegram_last_update',
			'masar_telegram_webhook_error',
		);
		foreach ( $options as $option ) {
			delete_option( $option );
		}
	}
}
