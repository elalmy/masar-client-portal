<?php
/**
 * Internal items never reach the client.
 *
 * @package Masar
 */

use Masar\Models\Access_Links;
use Masar\Models\Clients;
use Masar\Models\Tasks;
use Masar\Models\Updates;
use Masar\Portal\Data;
use Masar\Uploads;

/**
 * Portal privacy tests.
 */
class Test_Masar_Privacy extends Masar_Test_Case {

	public function test_internal_note_is_internal_even_when_marked_public() {
		$id = Updates::create(
			array(
				'client_id'  => $this->a['client'],
				'type'       => 'internal_note',
				'visibility' => 'public',
				'title'      => 'Secret',
			)
		);
		$this->assertSame( 'internal', Updates::get( $id )['visibility'] );

		Updates::save( $id, array( 'visibility' => 'public' ) );
		$this->assertSame( 'internal', Updates::get( $id )['visibility'] );
	}

	public function test_portal_payload_has_no_internal_rows() {
		Tasks::create(
			array(
				'project_id' => $this->a['project'],
				'title'      => 'Internal task',
				'visibility' => 'internal',
			)
		);
		Updates::create(
			array(
				'client_id' => $this->a['client'],
				'type'      => 'internal_note',
				'title'     => 'Internal note',
			)
		);

		$client  = Clients::get( $this->a['client'] );
		$link    = Access_Links::get( $this->a['link'] );
		$payload = wp_json_encode( Data::payload( $client, $link ) );

		$this->assertStringNotContainsString( 'Internal task', $payload );
		$this->assertStringNotContainsString( 'Internal note', $payload );
		$this->assertStringContainsString( 'Client A task', $payload );
	}

	public function test_file_on_internal_task_is_hidden_from_client() {
		$internal = Tasks::create(
			array(
				'project_id' => $this->a['project'],
				'title'      => 'Internal task',
				'visibility' => 'internal',
			)
		);

		$this->assertFalse( Uploads::is_client_visible( array( 'task_id' => $internal, 'update_id' => 0, 'access_link_id' => 0 ) ) );
		$this->assertTrue( Uploads::is_client_visible( array( 'task_id' => $this->a['task'], 'update_id' => 0, 'access_link_id' => 0 ) ) );
	}

	public function test_file_on_internal_update_is_hidden_from_client() {
		$note = Updates::create(
			array(
				'client_id' => $this->a['client'],
				'type'      => 'internal_note',
				'title'     => 'Internal note',
			)
		);

		$this->assertFalse( Uploads::is_client_visible( array( 'task_id' => 0, 'update_id' => $note, 'access_link_id' => 0 ) ) );
		$this->assertTrue( Uploads::is_client_visible( array( 'task_id' => 0, 'update_id' => $this->a['update'], 'access_link_id' => 0 ) ) );
	}

	public function test_file_the_client_sent_stays_visible_to_them() {
		$internal = Tasks::create(
			array(
				'project_id' => $this->a['project'],
				'title'      => 'Internal task',
				'visibility' => 'internal',
			)
		);
		$this->assertTrue( Uploads::is_client_visible( array( 'task_id' => $internal, 'update_id' => 0, 'access_link_id' => $this->a['link'] ) ) );
	}

	public function test_file_client_is_resolved_through_update() {
		$this->assertSame( $this->b['client'], Uploads::client_of( array( 'task_id' => 0, 'update_id' => $this->b['update'], 'attachment_id' => 0 ) ) );
	}

	public function test_revoked_and_expired_links_are_invalid() {
		$this->assertTrue( Access_Links::is_valid( Access_Links::get( $this->a['link'] ) ) );

		Access_Links::revoke( $this->a['link'] );
		$this->assertFalse( Access_Links::is_valid( Access_Links::get( $this->a['link'] ) ) );

		$expired = Access_Links::create(
			array(
				'client_id'  => $this->a['client'],
				'expires_at' => '2020-01-01 00:00:00',
			)
		);
		$this->assertFalse( Access_Links::is_valid( Access_Links::get( $expired ) ) );
	}
}
