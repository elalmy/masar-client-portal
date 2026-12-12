<?php
/**
 * A team member can only touch the clients assigned to them.
 *
 * @package Masar
 */

use Masar\Helpers;
use Masar\Logger;
use Masar\Models\Access_Links;
use Masar\Models\Budgets;
use Masar\Models\Kpis;
use Masar\Models\Phases;
use Masar\Models\Snapshots;
use Masar\Models\Tasks;
use Masar\Models\Updates;

/**
 * Permission tests for admin forms, helpers and undo.
 */
class Test_Masar_Permissions extends Masar_Test_Case {

	public function test_member_sees_only_assigned_clients() {
		wp_set_current_user( $this->member );

		$this->assertTrue( Helpers::can_access_client( $this->a['client'] ) );
		$this->assertFalse( Helpers::can_access_client( $this->b['client'] ) );

		$ids = wp_list_pluck( Helpers::visible_clients(), 'id' );
		$this->assertSame( array( $this->a['client'] ), array_map( 'intval', $ids ) );
	}

	public function test_admin_sees_every_client() {
		wp_set_current_user( $this->admin );
		$this->assertTrue( Helpers::can_access_client( $this->b['client'] ) );
	}

	public function test_member_cannot_post_for_unassigned_client() {
		wp_set_current_user( $this->member );
		$this->expectException( WPDieException::class );
		$this->run_form(
			'link_revoke',
			array(
				'client_id' => $this->b['client'],
				'link_id'   => $this->b['link'],
			)
		);
	}

	/**
	 * Handlers that take an item id must refuse an item of another client,
	 * even when the client id sent is one the member is assigned to.
	 *
	 * @return array
	 */
	public function foreign_item_provider() {
		return array(
			'revoke link'     => array( 'link_revoke', 'link_id', 'link' ),
			'regenerate link' => array( 'link_regenerate', 'link_id', 'link' ),
			'link password'   => array( 'link_password', 'link_id', 'link' ),
		);
	}

	/**
	 * @dataProvider foreign_item_provider
	 *
	 * @param string $handler Form handler.
	 * @param string $field   POST field.
	 * @param string $key     Fixture key.
	 */
	public function test_member_cannot_change_foreign_link( $handler, $field, $key ) {
		$before = Access_Links::get( $this->b[ $key ] );

		wp_set_current_user( $this->member );
		$result = $this->run_form(
			$handler,
			array(
				'client_id' => $this->a['client'],
				$field      => $this->b[ $key ],
				'password'  => 'secret',
			)
		);

		$this->assertWPError( $result );
		$after = Access_Links::get( $this->b[ $key ] );
		$this->assertSame( $before['token'], $after['token'] );
		$this->assertEmpty( $after['revoked_at'] );
		$this->assertEmpty( $after['password_hash'] );
	}

	public function test_member_can_revoke_own_link() {
		wp_set_current_user( $this->member );
		$this->run_form(
			'link_revoke',
			array(
				'client_id' => $this->a['client'],
				'link_id'   => $this->a['link'],
			)
		);
		$this->assertNotEmpty( Access_Links::get( $this->a['link'] )['revoked_at'] );
	}

	public function test_member_cannot_edit_foreign_task() {
		wp_set_current_user( $this->member );
		$result = $this->run_form(
			'task_save',
			array(
				'client_id'  => $this->a['client'],
				'project_id' => $this->a['project'],
				'task_id'    => $this->b['task'],
				'title'      => 'Hijacked',
			)
		);

		$this->assertWPError( $result );
		$task = Tasks::get( $this->b['task'] );
		$this->assertSame( $this->b['project'], (int) $task['project_id'] );
		$this->assertNotSame( 'Hijacked', $task['title'] );
	}

	public function test_member_cannot_edit_foreign_kpi() {
		wp_set_current_user( $this->member );
		$result = $this->run_form(
			'kpi_save',
			array(
				'client_id' => $this->a['client'],
				'kpi_id'    => $this->b['kpi'],
				'name'      => 'Hijacked',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( $this->b['client'], (int) Kpis::get( $this->b['kpi'] )['client_id'] );
	}

	public function test_member_cannot_edit_foreign_update() {
		wp_set_current_user( $this->member );
		$result = $this->run_form(
			'update_save',
			array(
				'client_id' => $this->a['client'],
				'update_id' => $this->b['update'],
				'title'     => 'Hijacked',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( $this->b['client'], (int) Updates::get( $this->b['update'] )['client_id'] );
	}

	public function test_member_cannot_delete_foreign_phase() {
		wp_set_current_user( $this->member );
		$this->run_form(
			'phase_delete',
			array(
				'client_id' => $this->a['client'],
				'phase_id'  => $this->b['phase'],
			)
		);
		$this->assertNotEmpty( Phases::get( $this->b['phase'] ) );
	}

	public function test_member_cannot_add_phase_to_foreign_project() {
		wp_set_current_user( $this->member );
		$result = $this->run_form(
			'phase_save',
			array(
				'client_id'  => $this->a['client'],
				'project_id' => $this->b['project'],
				'title'      => 'Injected',
			)
		);
		$this->assertWPError( $result );
		$this->assertCount( 1, Phases::all( array( 'project_id' => $this->b['project'] ) ) );
	}

	public function test_member_cannot_write_foreign_budget() {
		wp_set_current_user( $this->member );
		$result = $this->run_form(
			'budget_save',
			array(
				'client_id'  => $this->a['client'],
				'project_id' => $this->b['project'],
				'period'     => Helpers::current_period(),
				'planned'    => 999,
				'spent'      => 1,
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 0, Budgets::count( array( 'project_id' => $this->b['project'] ) ) );
	}

	public function test_member_cannot_undo_someone_elses_action() {
		wp_set_current_user( $this->admin );
		Tasks::save( $this->a['task'], array( 'title' => 'Renamed by admin' ) );
		$entry = Logger::last_undoable( $this->admin );

		wp_set_current_user( $this->member );
		$this->assertFalse( Logger::can_undo( (int) $entry['id'] ) );
	}

	public function test_member_can_undo_own_action_on_assigned_client() {
		wp_set_current_user( $this->member );
		Tasks::save( $this->a['task'], array( 'title' => 'Renamed by member' ) );
		$entry = Logger::last_undoable( $this->member );

		$this->assertTrue( Logger::can_undo( (int) $entry['id'] ) );
		$this->assertTrue( Logger::undo( (int) $entry['id'] ) );
		$this->assertSame( 'Client A task', Tasks::get( $this->a['task'] )['title'] );
	}

	public function test_member_loses_undo_after_unassignment() {
		wp_set_current_user( $this->member );
		Tasks::save( $this->a['task'], array( 'title' => 'Renamed by member' ) );
		$entry = Logger::last_undoable( $this->member );

		Helpers::set_assigned_clients( $this->member, array() );
		$this->assertFalse( Logger::can_undo( (int) $entry['id'] ) );
	}

	public function test_locked_snapshot_cannot_be_undone() {
		wp_set_current_user( $this->admin );
		$id = Snapshots::build( $this->a['client'], Helpers::current_period() );
		$this->assertIsInt( $id );

		$entry = Logger::last_undoable( $this->admin );
		$this->assertTrue( ! $entry || 'snapshot' !== $entry['object_type'], 'A snapshot must never be offered for undo.' );

		$log = Masar\DB::get_row( 'activity_log', array( 'object_type' => 'snapshot' ), 'id DESC' );
		$this->assertWPError( Logger::undo( (int) $log['id'] ) );
		$this->assertNotEmpty( Snapshots::get( $id ) );
	}
}
