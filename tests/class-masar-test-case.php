<?php
/**
 * Shared fixtures: two clients, an admin and a team member assigned to client A only.
 *
 * @package Masar
 */

use Masar\Helpers;
use Masar\Models\Access_Links;
use Masar\Models\Clients;
use Masar\Models\Kpis;
use Masar\Models\Phases;
use Masar\Models\Projects;
use Masar\Models\Tasks;
use Masar\Models\Updates;

/**
 * Base class for the Masar tests.
 */
abstract class Masar_Test_Case extends WP_UnitTestCase {

	/**
	 * Administrator id.
	 *
	 * @var int
	 */
	protected $admin;

	/**
	 * Team member id, assigned to client A only.
	 *
	 * @var int
	 */
	protected $member;

	/**
	 * Fixture ids for client A and client B.
	 *
	 * @var array
	 */
	protected $a = array();

	/**
	 * Fixture ids for client B.
	 *
	 * @var array
	 */
	protected $b = array();

	/**
	 * Build the fixtures.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->member = self::factory()->user->create( array( 'role' => Masar\Roles::ROLE ) );

		wp_set_current_user( $this->admin );
		$this->a = $this->make_client( 'Client A' );
		$this->b = $this->make_client( 'Client B' );

		Helpers::set_assigned_clients( $this->member, array( $this->a['client'] ) );
	}

	/**
	 * Clean request globals between tests.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	/**
	 * Create a client with one of everything.
	 *
	 * @param string $name Client name.
	 * @return array Ids.
	 */
	protected function make_client( $name ) {
		$client  = Clients::create( array( 'name' => $name ) );
		$project = Projects::create(
			array(
				'client_id' => $client,
				'title'     => $name . ' project',
			)
		);
		$phase   = Phases::create(
			array(
				'project_id' => $project,
				'title'      => 'Phase 1',
			)
		);
		$task    = Tasks::create(
			array(
				'project_id' => $project,
				'phase_id'   => $phase,
				'title'      => $name . ' task',
				'visibility' => 'public',
			)
		);
		$kpi     = Kpis::create(
			array(
				'client_id' => $client,
				'name'      => 'Sales',
			)
		);
		$update  = Updates::create(
			array(
				'client_id' => $client,
				'title'     => $name . ' update',
			)
		);
		$link    = Access_Links::create( array( 'client_id' => $client ) );

		return array(
			'client'  => (int) $client,
			'project' => (int) $project,
			'phase'   => (int) $phase,
			'task'    => (int) $task,
			'kpi'     => (int) $kpi,
			'update'  => (int) $update,
			'link'    => (int) $link,
		);
	}

	/**
	 * Run one private admin form handler with the given POST values.
	 *
	 * @param string $handler Method name on Masar\Admin\Forms.
	 * @param array  $post    POST values.
	 * @return mixed Handler result.
	 */
	protected function run_form( $handler, array $post ) {
		$_POST  = wp_slash( $post );
		$method = new ReflectionMethod( 'Masar\Admin\Forms', $handler );
		$method->setAccessible( true );
		return $method->invoke( null );
	}
}
