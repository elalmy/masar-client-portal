<?php
/** Workspace regression coverage. */

use Masar\Models\Budgets;
use Masar\Models\Clients;
use Masar\Models\Kpis;
use Masar\Models\Kpi_Readings;
use Masar\Models\Projects;
use Masar\Models\Templates;
use Masar\Portal\Data;

class Masar_Workspace_Test extends Masar_Test_Case {
	public function test_read_bindings_preserve_literal_percent_and_unicode() {
		$name   = "إعلان 50% O'Neil 🔍";
		$client = Clients::create( array( 'name' => $name ) );
		$this->assertGreaterThan( 0, $client );
		$this->assertSame( $name, Clients::get( $client )['name'] );
		$this->assertEquals( $client, Masar\DB::get_row( 'clients', array( 'name' => $name ) )['id'] );
		$this->assertNull( Masar\DB::get_row( 'clients', array( 'name' => "x' OR '1'='1" ) ) );
	}

	public function test_prepared_lists_order_limit_and_aggregates() {
		global $wpdb;
		$a = Clients::create( array( 'name' => 'A' ) );
		$b = Clients::create( array( 'name' => 'B' ) );
		$c = Clients::create( array( 'name' => 'C' ) );
		$rows = Masar\DB::get_rows( 'clients', array( 'id' => array( $a, $b, $c ) ), 'name DESC, id ASC', 2 );
		$this->assertSame( array( 'C', 'B' ), wp_list_pluck( $rows, 'name' ) );
		$this->assertSame( 2, Masar\DB::count( 'clients', array( 'id' => array( $a, $c ) ) ) );
		$this->assertSame( array(), Masar\DB::get_rows( 'clients', array( 'id' => array() ) ) );
		$this->assertCount( 3, Masar\DB::get_rows( 'clients', array( 'id' => array( $a, $b, $c ) ), 'name; DROP TABLE x' ) );
		$p1 = Projects::create( array( 'client_id' => $a, 'title' => 'One', 'sort' => 4 ) );
		$this->assertSame( 5, Projects::next_sort( $a ) );
		$t = Masar\Models\Tasks::create( array( 'project_id' => $p1, 'title' => 'Get 50% off' ) );
		$this->assertCount( 1, Masar\Models\Tasks::search( $a, '50%' ) );
		$this->assertCount( 0, Masar\Models\Tasks::search( $b, '50%' ) );
		Masar\Models\Updates::create( array( 'client_id' => $a, 'title' => 'Launch', 'body' => 'Body' ) );
		$this->assertCount( 1, Masar\Models\Updates::search( $a, 'aunc' ) );
		Masar\Models\Tasks::set_status( $t, 'done' );
		$this->assertIsArray( Masar\Logger::last_undoable( get_current_user_id() ) );
		$this->assertNotEmpty( Masar\Logger::recent( 5 ) );
		$export = Masar\Import_Export::export( $a );
		$this->assertCount( 1, $export['tables']['clients'] );
		$this->assertCount( 1, $export['tables']['projects'] );
		$this->assertSame( '', $wpdb->last_error );
	}

	public function test_demo_titles_are_repaired_only_for_demo_clients() {
		$demo   = Clients::create( array( 'name' => 'Demo' ) );
		$real   = Clients::create( array( 'name' => 'Real' ) );
		Masar\DB::update( 'clients', array( 'is_demo' => 1 ), array( 'id' => $demo ) );
		$ids = array();
		foreach ( array( $demo, $real ) as $client ) {
			$project = Projects::create( array( 'client_id' => $client, 'title' => 'P' ) );
			$ids[]   = Masar\Models\Tasks::create( array( 'project_id' => $project, 'title' => 'launch-first-campaign' ) );
		}
		delete_option( 'masar_titles_repaired' );
		Masar\Installer::repair_slugged_titles();
		$this->assertSame( 'Launch first campaign', Masar\Models\Tasks::get( $ids[0] )['title'] );
		$this->assertSame( 'launch-first-campaign', Masar\Models\Tasks::get( $ids[1] )['title'] );
	}

	public function test_response_rate_limit_counts_saved_rows() {
		global $wpdb;
		foreach ( array( 'UTC', 'Africa/Cairo', 'America/New_York' ) as $n => $zone ) {
			update_option( 'timezone_string', $zone );
			$link = 77 + $n;
			foreach ( array( 60, 2 * HOUR_IN_SECONDS ) as $age ) {
				$when = wp_date( 'Y-m-d H:i:s', time() - $age );
				Masar\DB::insert( 'task_responses', array( 'client_id' => 1, 'task_id' => 1, 'access_link_id' => $link, 'kind' => 'done', 'created_at' => $when ) );
				Masar\DB::insert( 'attachments', array( 'task_id' => 1, 'attachment_id' => 1, 'access_link_id' => $link, 'created_at' => $when ) );
			}
			$this->assertSame( 1, Masar\Models\Task_Responses::count_since( $link ), $zone );
			$this->assertSame( 1, Masar\Models\Attachments::count_since( $link, HOUR_IN_SECONDS ), $zone );
		}
		$this->assertSame( '', $wpdb->last_error );
	}

	public function test_completed_tasks_are_excluded_from_open_work() {
		$client  = Clients::create( array( 'name' => 'Monthly tasks' ) );
		$project = Projects::create( array( 'client_id' => $client, 'title' => 'Campaign' ) );
		$task    = Masar\Models\Tasks::create( array( 'project_id' => $project, 'title' => 'Publish' ) );
		$this->assertCount( 1, Masar\Models\Tasks::open_tasks( array( $client ) ) );
		Masar\Models\Tasks::set_status( $task, 'done' );
		$this->assertCount( 0, Masar\Models\Tasks::open_tasks( array( $client ) ) );
		$this->assertSame( 1, Masar\Monthly_Wins::for_client( $client )['tasks'] );
	}

	public function test_built_in_plans_are_valid() {
		$plans = Templates::defaults();
		$this->assertGreaterThanOrEqual( 10, count( $plans ) );
		foreach ( $plans as $plan ) {
			$this->assertTrue( Templates::valid_structure( $plan['structure'] ) );
		}
	}

	public function test_report_excludes_next_month_and_uses_recorded_spend() {
		$client  = Clients::create( array( 'name' => 'Analytics' ) );
		$project = Projects::create( array( 'client_id' => $client, 'title' => 'Ads', 'start_date' => '2026-01-01' ) );
		$kpi     = Kpis::create( array( 'client_id' => $client, 'name' => 'Sales', 'visible_to_client' => 1 ) );
		foreach ( array( '2026-08-05' => 10, '2026-09-30' => 30, '2026-10-01' => 120 ) as $date => $value ) {
			Kpi_Readings::upsert( $kpi, $date, $value );
		}
		Budgets::save_month( $project, '2026-09', 100, 100, 'EGP' );
		update_option( 'masar_reports_' . $client, array( '2026-09' => array( 'currency' => 'EGP', 'sales' => 200, 'orders' => 4, 'leads' => 10 ) ), false );
		$data = Data::snapshot_payload( $client, '2026-09' );
		$this->assertEquals( 30, $data['kpis'][0]['latest'] );
		$this->assertEquals( 200, $data['kpis'][0]['month_change'] );
		$this->assertSame( array( 'ROAS' => 2.0, 'CPL' => 10.0, 'CPA' => 25.0, 'currency' => 'EGP' ), $data['metrics']['2026-09'] );
	}
}
