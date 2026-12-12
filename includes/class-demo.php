<?php
/**
 * Demo content.
 *
 * @package Masar
 */

namespace Masar;

use Masar\Models\Access_Links;
use Masar\Models\Budgets;
use Masar\Models\Clients;
use Masar\Models\Events;
use Masar\Models\Kpi_Readings;
use Masar\Models\Kpis;
use Masar\Models\Phases;
use Masar\Models\Projects;
use Masar\Models\Snapshots;
use Masar\Models\Tasks;
use Masar\Models\Updates;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a full demo client so the plugin can be explored before real data is
 * entered.
 */
final class Demo {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Nothing to hook; the demo is created on demand from Tools.
	}

	/**
	 * Create the demo client.
	 *
	 * @return int|\WP_Error
	 */
	public static function create() {
		$previous = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

		// Seed the demo in Arabic so an Arabic-first install shows the product
		// the way an Arabic client sees it.
		\Masar\Plugin::load_locale( 'ar' );
		$result = self::build();
		\Masar\Plugin::load_locale( 0 === strpos( (string) $previous, 'ar' ) ? 'ar' : 'en_US' );

		return $result;
	}

	/**
	 * Rebuild the content of any demo client that already exists.
	 *
	 * The client row and its portal link are kept, so a shared demo link keeps
	 * working, and the content is replaced with the current demo. Runs once per
	 * install after the seed changed shape.
	 *
	 * @return int Number of demo clients refreshed.
	 */
	public static function refresh_existing() {
		if ( get_option( 'masar_demo_refreshed' ) ) {
			return 0;
		}

		$previous = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		\Masar\Plugin::load_locale( 'ar' );

		$count   = 0;
		$clients = Clients::all( array( 'is_demo' => 1 ), 'id ASC' );

		foreach ( (array) $clients as $client ) {
			$client_id = (int) $client['id'];
			self::wipe( $client_id );
			$result = self::build( $client_id );
			if ( ! is_wp_error( $result ) ) {
				$count++;
			}
		}

		\Masar\Plugin::load_locale( 0 === strpos( (string) $previous, 'ar' ) ? 'ar' : 'en_US' );
		update_option( 'masar_demo_refreshed', 1 );

		return $count;
	}

	/**
	 * Delete the demo content of one client, keeping the client and its links.
	 *
	 * @param int $client_id Client id.
	 * @return void
	 */
	private static function wipe( $client_id ) {
		global $wpdb;

		$client_id = (int) $client_id;
		$projects  = $wpdb->prefix . 'masar_projects';
		$kpis      = $wpdb->prefix . 'masar_kpis';
		$in        = $wpdb->prepare( "SELECT id FROM {$projects} WHERE client_id = %d", $client_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// $in is a prepared SELECT, so the three IN lists below need no further
		// placeholders.
		$deletes = array(
			"DELETE FROM {$wpdb->prefix}masar_tasks WHERE project_id IN ( {$in} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"DELETE FROM {$wpdb->prefix}masar_phases WHERE project_id IN ( {$in} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"DELETE FROM {$wpdb->prefix}masar_budgets WHERE project_id IN ( {$in} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}masar_kpi_readings WHERE kpi_id IN ( SELECT id FROM {$kpis} WHERE client_id = %d )", $client_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "DELETE FROM {$kpis} WHERE client_id = %d", $client_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}masar_updates WHERE client_id = %d", $client_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}masar_events WHERE client_id = %d", $client_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}masar_snapshots WHERE client_id = %d", $client_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "DELETE FROM {$projects} WHERE client_id = %d", $client_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		foreach ( $deletes as $sql ) {
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
	}

	/**
	 * Build the demo rows.
	 *
	 * @return int|\WP_Error
	 */
	private static function build( $client_id = 0 ) {
		$today  = Helpers::today();
		$fields = array(
			'name'                => __( 'Nile Fashion (demo)', 'masar-client-portal' ),
			'slug'                => 'nile-fashion-demo',
			'contact_name'        => __( 'Demo contact', 'masar-client-portal' ),
			'contact_email'       => '',
			'currency'            => 'EGP',
			'portal_language'     => 'ar',
			'health'              => 'green',
			'health_reason'       => __( 'On track', 'masar-client-portal' ),
			'scope_text'          => __( 'Grow online revenue 25% in one quarter through better product pages, email flows and a cleaner checkout.', 'masar-client-portal' ),
			'notify_client_email' => 0,
			'is_demo'             => 1,
			'status'              => 'active',
		);

		$client_id = (int) $client_id;

		if ( $client_id ) {
			Clients::update( $client_id, $fields );
		} else {
			$existing = Clients::all( array( 'is_demo' => 1 ), 'id ASC', 1 );
			if ( $existing ) {
				return new \WP_Error(
					'masar_demo_exists',
					__( 'A demo client already exists. Delete it first if you want a fresh one.', 'masar-client-portal' )
				);
			}

			$client_id = (int) Clients::create( $fields, 'demo' );
		}

		if ( ! $client_id ) {
			return new \WP_Error( 'masar_demo_failed', __( 'The demo client could not be created.', 'masar-client-portal' ) );
		}

		$project_id = Projects::create(
			array(
				'client_id'  => $client_id,
				'title'      => __( 'Q1 growth plan', 'masar-client-portal' ),
				'type'       => 'other',
				'start_date' => gmdate( 'Y-m-d', strtotime( $today . ' -75 days' ) ),
				'end_date'   => gmdate( 'Y-m-d', strtotime( $today . ' +15 days' ) ),
				'status'     => 'active',
				'sort'       => 0,
			),
			'demo'
		);

		$phase_titles = array(
			array( __( 'Audit and setup', 'masar-client-portal' ), -75, -50, 'done' ),
			array( __( 'Build and launch', 'masar-client-portal' ), -50, -20, 'done' ),
			array( __( 'Scale', 'masar-client-portal' ), -20, 15, 'active' ),
		);
		$phase_ids    = array();
		foreach ( $phase_titles as $index => $phase ) {
			$phase_ids[] = Phases::create(
				array(
					'project_id' => $project_id,
					'title'      => $phase[0],
					'start_date' => gmdate( 'Y-m-d', strtotime( $today . ' ' . $phase[1] . ' days' ) ),
					'end_date'   => gmdate( 'Y-m-d', strtotime( $today . ' ' . $phase[2] . ' days' ) ),
					'status'     => $phase[3],
					'sort'       => $index,
				),
				'demo'
			);
		}

		$tasks = array(
			// title, phase index, status, lane, due offset, visibility, completed offset, current.
			array( __( 'Review analytics and ad accounts', 'masar-client-portal' ), 0, 'done', 'next', -70, 'public', -66, 0 ),
			array( __( 'Write the growth plan', 'masar-client-portal' ), 0, 'done', 'next', -64, 'public', -60, 0 ),
			array( __( 'Rebuild 12 product pages', 'masar-client-portal' ), 1, 'done', 'next', -55, 'public', -40, 0 ),
			array( __( 'Set up three email flows', 'masar-client-portal' ), 1, 'done', 'next', -40, 'public', -30, 0 ),
			array( __( 'Fix checkout steps on mobile', 'masar-client-portal' ), 1, 'done', 'next', -32, 'public', -24, 0 ),
			array( __( 'Improve the product page on mobile', 'masar-client-portal' ), 2, 'done', 'next', -18, 'public', -14, 0 ),
			array( __( 'Launch a retargeting campaign', 'masar-client-portal' ), 2, 'done', 'next', -12, 'public', -9, 0 ),
			array( __( 'Launch the abandoned cart flow', 'masar-client-portal' ), 2, 'in_progress', 'now', 3, 'public', 0, 1 ),
			array( __( 'Waiting on product photos from the client', 'masar-client-portal' ), 2, 'waiting_client', 'now', 1, 'public', 0, 0 ),
			array( __( 'Run a landing page test', 'masar-client-portal' ), 2, 'planned', 'next', 6, 'public', 0, 0 ),
			array( __( 'Test bundle pricing', 'masar-client-portal' ), 2, 'planned', 'next', 10, 'public', 0, 0 ),
			array( __( 'Monthly report for the client', 'masar-client-portal' ), 2, 'planned', 'next', 14, 'public', 0, 0 ),
			array( __( 'Review ad budget internally', 'masar-client-portal' ), 2, 'planned', 'later', 16, 'internal', 0, 0 ),
			array( __( 'Prepare the next quarter proposal', 'masar-client-portal' ), 2, 'planned', 'later', 22, 'public', 0, 0 ),
		);
		$sort = 0;
		foreach ( $tasks as $task ) {
			$data = array(
				'project_id'   => $project_id,
				'phase_id'     => $phase_ids[ $task[1] ],
				'title'        => $task[0],
				'status'       => $task[2],
				'lane'         => $task[3],
				'visibility'   => $task[5],
				'due_date'     => $task[4] ? gmdate( 'Y-m-d', strtotime( $today . ' ' . $task[4] . ' days' ) ) : null,
				'sort'         => $sort,
				'is_current'   => 0,
				'scope_type'   => 'in_scope',
				'recurrence'   => 'none',
			);
			$sort++;
			if ( $task[6] ) {
				$data['completed_at'] = gmdate( 'Y-m-d H:i:s', strtotime( $today . ' ' . $task[6] . ' days' ) );
			}
			if ( 'waiting_client' === $task[2] ) {
				$data['waiting_since'] = gmdate( 'Y-m-d H:i:s', strtotime( $today . ' -5 days' ) );
			}
			$task_id = Tasks::create( $data, 'demo' );
			if ( ! empty( $task[7] ) ) {
				Tasks::set_current( (int) $task_id, 'demo' );
			}
		}

		$kpis = array(
			array( __( 'Monthly revenue', 'masar-client-portal' ), 'currency', 'higher_better', 380000, 480000, 0 ),
			array( __( 'Orders per month', 'masar-client-portal' ), 'number', 'higher_better', 1240, 1600, 0 ),
			array( __( 'Conversion rate', 'masar-client-portal' ), 'percent', 'higher_better', 1.4, 2.2, 2 ),
			array( __( 'Cost per order', 'masar-client-portal' ), 'currency', 'lower_better', 92, 70, 0 ),
		);
		$kpi_ids = array();
		foreach ( $kpis as $index => $kpi ) {
			$kpi_id    = Kpis::create(
				array(
					'client_id'         => $client_id,
					'project_id'        => $project_id,
					'name'              => $kpi[0],
					'unit'              => $kpi[1],
					'direction'         => $kpi[2],
					'baseline_value'    => $kpi[3],
					'baseline_date'     => gmdate( 'Y-m-d', strtotime( $today . ' -90 days' ) ),
					'target_value'      => $kpi[4],
					'target_date'       => gmdate( 'Y-m-d', strtotime( $today . ' +15 days' ) ),
					'decimals'          => $kpi[5],
					'data_source_label' => __( 'Manual', 'masar-client-portal' ),
					'visible_to_client' => 1,
					'sort'              => $index,
				),
				'demo'
			);
			$kpi_ids[] = $kpi_id;

			for ( $day = 90; $day >= 0; $day -= 3 ) {
				$progress = ( 90 - $day ) / 90;
				$value    = $kpi[3] + ( ( $kpi[4] - $kpi[3] ) * $progress );
				$noise    = 1 + ( sin( (float) $day / 7 ) * 0.03 );
				Kpi_Readings::upsert(
					$kpi_id,
					gmdate( 'Y-m-d', strtotime( $today . ' -' . $day . ' days' ) ),
					round( $value * $noise, 2 ),
					'demo'
				);
			}
		}

		$events = array(
			array( __( 'Kickoff', 'masar-client-portal' ), __( 'Scope agreed and access handed over.', 'masar-client-portal' ), -75 ),
			array( __( 'New product pages live', 'masar-client-portal' ), __( 'Twelve pages rebuilt and published.', 'masar-client-portal' ), -40 ),
			array( __( 'Email flows launched', 'masar-client-portal' ), __( 'Welcome, abandoned cart and win-back.', 'masar-client-portal' ), -30 ),
			array( __( 'Checkout fix shipped', 'masar-client-portal' ), __( 'Two steps removed on mobile.', 'masar-client-portal' ), -24 ),
		);
		foreach ( $events as $event ) {
			Events::create(
				array(
					'client_id'   => $client_id,
					'project_id'  => $project_id,
					'event_date'  => gmdate( 'Y-m-d', strtotime( $today . ' ' . $event[2] . ' days' ) ),
					'label'       => $event[0],
					'description' => $event[1],
					'visibility'  => 'public',
				),
				'demo'
			);
		}

		$updates = array(
			array( 'update', 'public', __( 'Week 6 summary', 'masar-client-portal' ), __( 'Revenue is up 18% against the baseline. The cart flow is the biggest single win so far.', 'masar-client-portal' ) ),
			array( 'experiment', 'public', __( 'Test: free shipping over 750 EGP', 'masar-client-portal' ), __( 'Hypothesis: average order value rises more than shipping cost. Running for two weeks.', 'masar-client-portal' ) ),
			array( 'decision', 'public', __( 'Paused the discount code test', 'masar-client-portal' ), __( 'Margin dropped below the floor we agreed, so we stopped it early.', 'masar-client-portal' ) ),
			array( 'deliverable', 'public', __( 'Growth plan PDF', 'masar-client-portal' ), __( 'The full plan with the quarter timeline.', 'masar-client-portal' ) ),
			array( 'note', 'internal', __( 'Client asked about a bigger retainer', 'masar-client-portal' ), __( 'Follow up next week with a proposal.', 'masar-client-portal' ) ),
		);
		foreach ( $updates as $update ) {
			Updates::create(
				array(
					'client_id'  => $client_id,
					'project_id' => $project_id,
					'type'       => $update[0],
					'visibility' => $update[1],
					'title'      => $update[2],
					'body'       => $update[3],
				),
				'demo'
			);
		}

		for ( $month = 3; $month >= 0; $month-- ) {
			$period = gmdate( 'Y-m', strtotime( $today . ' -' . $month . ' months' ) );
			Budgets::save_month(
				$project_id,
				$period,
				45000,
				round( 38000 + ( ( 3 - $month ) * 1500 ), 2 ),
				'EGP',
				'demo'
			);
		}

		$last_period = gmdate( 'Y-m', strtotime( $today . ' -1 month' ) );
		Snapshots::build( $client_id, $last_period, 'demo' );

		if ( ! Access_Links::for_client( $client_id ) ) {
			Access_Links::create(
				array(
					'client_id'        => $client_id,
					'label'            => __( 'Demo link', 'masar-client-portal' ),
					'token'            => Access_Links::new_token(),
					'can_see_budget'   => 1,
					'can_see_kpis'     => 1,
					'can_see_internal' => 0,
				),
				'demo'
			);
		}

		return $client_id;
	}
}
