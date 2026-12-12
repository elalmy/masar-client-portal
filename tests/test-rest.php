<?php
/**
 * REST API keys, scopes and client limits.
 *
 * @package Masar
 */

use Masar\Models\Api_Keys;
use Masar\Models\Kpi_Readings;

/**
 * REST tests.
 */
class Test_Masar_Rest extends Masar_Test_Case {

	/**
	 * Key limited to client A with the kpi_write scope.
	 *
	 * @var array
	 */
	private $key;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$this->key = Api_Keys::generate( 'test', array( 'kpi_write', 'read' ), $this->a['client'] );
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	/**
	 * POST readings to a KPI.
	 *
	 * @param int        $kpi_id KPI id.
	 * @param array      $body   JSON body.
	 * @param string|null $key   Key, null for none.
	 * @return WP_REST_Response
	 */
	private function post_readings( $kpi_id, array $body, $key ) {
		$request = new WP_REST_Request( 'POST', '/masar/v1/kpis/' . (int) $kpi_id . '/readings' );
		$request->set_header( 'Content-Type', 'application/json' );
		if ( null !== $key ) {
			$request->set_header( 'X-Masar-Key', $key );
		}
		$request->set_body( wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	public function test_batch_readings_are_saved_and_upserted() {
		$body = array(
			'readings' => array(
				array( 'date' => '2026-12-01', 'value' => 10 ),
				array( 'date' => '2026-12-02', 'value' => 20 ),
			),
		);
		$response = $this->post_readings( $this->a['kpi'], $body, $this->key['key'] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $response->get_data()['saved'] );

		$response = $this->post_readings( $this->a['kpi'], array( 'date' => '2026-12-02', 'value' => 25 ), $this->key['key'] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 2, Kpi_Readings::count( array( 'kpi_id' => $this->a['kpi'] ) ) );
	}

	public function test_missing_key_is_rejected() {
		$response = $this->post_readings( $this->a['kpi'], array( 'date' => '2026-12-01', 'value' => 1 ), null );
		$this->assertSame( 401, $response->get_status() );
	}

	public function test_invalid_key_is_rejected() {
		$response = $this->post_readings( $this->a['kpi'], array( 'date' => '2026-12-01', 'value' => 1 ), 'masar_not_a_real_key' );
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_revoked_key_is_rejected() {
		Api_Keys::update( $this->key['id'], array( 'revoked_at' => current_time( 'mysql' ) ) );
		$response = $this->post_readings( $this->a['kpi'], array( 'date' => '2026-12-01', 'value' => 1 ), $this->key['key'] );
		$this->assertSame( 403, $response->get_status() );
	}

	public function test_key_cannot_write_to_another_client() {
		$response = $this->post_readings( $this->b['kpi'], array( 'date' => '2026-12-01', 'value' => 1 ), $this->key['key'] );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 0, Kpi_Readings::count( array( 'kpi_id' => $this->b['kpi'] ) ) );
	}

	public function test_key_without_scope_is_rejected() {
		$request = new WP_REST_Request( 'POST', '/masar/v1/tasks' );
		$request->set_header( 'X-Masar-Key', $this->key['key'] );
		$request->set_param( 'client_id', $this->a['client'] );
		$request->set_param( 'title', 'Nope' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_oversized_batch_is_rejected() {
		$rows = array();
		for ( $i = 0; $i < 1001; $i++ ) {
			$rows[] = array( 'date' => '2026-01-01', 'value' => $i );
		}
		$response = $this->post_readings( $this->a['kpi'], array( 'readings' => $rows ), $this->key['key'] );
		$this->assertSame( 413, $response->get_status() );
	}

	public function test_client_list_is_limited_to_the_key_client() {
		$request = new WP_REST_Request( 'GET', '/masar/v1/clients' );
		$request->set_header( 'X-Masar-Key', $this->key['key'] );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( array( $this->a['client'] ), array_map( 'intval', wp_list_pluck( $data, 'id' ) ) );
	}
}
