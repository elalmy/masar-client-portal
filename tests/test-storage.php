<?php
/**
 * Private file storage, request sanitizing and portal credit tests.
 *
 * @package Masar
 */

use Masar\Models\Clients;
use Masar\Settings;
use Masar\Uploads;

/**
 * Client files live in uploads, stay private, and old ones are moved safely.
 */
class Test_Masar_Storage extends Masar_Test_Case {

	/**
	 * Temporary legacy folder.
	 *
	 * @var string
	 */
	private $legacy = '';

	/**
	 * Remove every folder a test created.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( array_filter( array( $this->legacy, Uploads::base() ) ) as $dir ) {
			$this->rrmdir( $dir );
		}
		parent::tear_down();
	}

	/**
	 * Delete a folder recursively.
	 *
	 * @param string $dir Folder.
	 * @return void
	 */
	private function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( array_diff( scandir( $dir ), array( '.', '..' ) ) as $item ) {
			is_dir( $dir . '/' . $item ) ? $this->rrmdir( $dir . '/' . $item ) : unlink( $dir . '/' . $item );
		}
		rmdir( $dir );
	}

	/**
	 * A private attachment stored the way 1.5.2 did it.
	 *
	 * @param string $folder Folder name under the legacy base.
	 * @return array Attachment id and path.
	 */
	private function legacy_file( $folder ) {
		$this->legacy = wp_normalize_path( untrailingslashit( get_temp_dir() ) ) . '/masar-legacy-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->legacy . '/' . $folder );
		$path = $this->legacy . '/' . $folder . '/contract.txt';
		file_put_contents( $path, 'client file' );
		file_put_contents( $this->legacy . '/' . $folder . '/unrelated.txt', 'not ours' );

		$id = wp_insert_attachment( array( 'post_title' => 'contract', 'post_mime_type' => 'text/plain', 'post_status' => 'inherit' ), $path );
		update_post_meta( $id, Uploads::META_CLIENT, $this->a['client'] );
		update_post_meta( $id, Uploads::META_PRIVATE, 1 );
		update_post_meta( $id, Uploads::META_PATH, $path );

		return array( $id, $path );
	}

	/**
	 * Storage is the plugin folder in uploads and is guarded.
	 */
	public function test_storage_is_in_uploads_with_guards() {
		$uploads = wp_upload_dir( null, false );
		$this->assertSame( wp_normalize_path( $uploads['basedir'] ) . '/masar-client-portal', Uploads::base() );

		$dir = Uploads::client_dir( $this->a['client'] );
		$this->assertMatchesRegularExpression( '#/masar-client-portal/[a-f0-9]{32}$#', $dir );
		foreach ( array( Uploads::base(), $dir ) as $folder ) {
			$this->assertFileExists( $folder . '/index.php' );
			$this->assertStringContainsString( 'denied', file_get_contents( $folder . '/.htaccess' ) );
		}
	}

	/**
	 * Installing creates no folder, sends no request and prints nothing.
	 */
	public function test_install_is_quiet() {
		$requests = 0;
		$spy      = static function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $spy );
		ob_start();
		Masar\Installer::activate();
		$output = ob_get_clean();
		remove_filter( 'pre_http_request', $spy );

		$this->assertSame( '', $output );
		$this->assertSame( 0, $requests );
		$this->assertDirectoryDoesNotExist( Uploads::base() );
	}

	/**
	 * An old file is moved, and nothing else in its folder is touched.
	 */
	public function test_legacy_file_is_moved() {
		$token = str_repeat( 'a1', 16 );
		Clients::update( $this->a['client'], array( 'upload_dir' => $token ) );
		list( $id, $old ) = $this->legacy_file( $token );

		$this->assertSame( 1, Uploads::migrate_legacy() );

		$new = Uploads::path_for( array( 'attachment_id' => $id ) );
		$this->assertTrue( Uploads::in_storage( $new ) );
		$this->assertSame( 'client file', file_get_contents( $new ) );
		$this->assertSame( $new, wp_normalize_path( get_attached_file( $id ) ) );
		$this->assertFileDoesNotExist( $old );
		$this->assertFileExists( dirname( $old ) . '/unrelated.txt' );
		$this->assertSame( 'private', get_post_status( $id ) );
		$this->assertSame( 0, Uploads::migrate_legacy(), 'A second run has nothing to do.' );
	}

	/** Archives must never be migrated, even with a text extension. */
	public function test_legacy_archive_is_not_copied() {
		$this->assertArrayNotHasKey( 'zip', Uploads::mimes() );
		$token = str_repeat( 'b2', 16 );
		Clients::update( $this->a['client'], array( 'upload_dir' => $token ) );
		list( $id, $old ) = $this->legacy_file( $token );
		file_put_contents( $old, "PK\x05\x06" . str_repeat( "\0", 18 ) );
		$this->assertSame( 0, Uploads::migrate_legacy() );
		$this->assertFileExists( $old );
		$this->assertSame( $old, Uploads::path_for( array( 'attachment_id' => $id ) ) );
		$this->assertFileDoesNotExist( Uploads::client_dir( $this->a['client'] ) . '/contract.txt' );
	}

	/** Sanitize nested keys without changing array indexes or numeric values. */
	public function test_template_keys_and_values() {
		$data = array( 'tasks' => array( array( '<bad>' => 1, 'offset' => 0, 'title' => '<b>OK</b>' ) ) );
		$this->assertSame( array( 'tasks' => array( array( 'offset' => 0, 'title' => 'OK' ) ) ), \Masar\Helpers::sanitize_deep( $data ) );
	}

	/**
	 * A path outside the owner's random folder is never moved or deleted.
	 */
	public function test_unverified_path_is_left_alone() {
		Clients::update( $this->a['client'], array( 'upload_dir' => str_repeat( 'a1', 16 ) ) );
		list( , $old ) = $this->legacy_file( 'some-other-folder' );

		$this->assertSame( 0, Uploads::migrate_legacy() );
		$this->assertFileExists( $old );
	}

	/**
	 * Visitors cannot find a client file through the media REST routes.
	 */
	public function test_private_file_is_not_public() {
		list( $id ) = $this->legacy_file( 'x' );
		Uploads::migrate_legacy();
		$this->assertFalse( wp_get_attachment_url( $id ) );

		wp_set_current_user( 0 );
		$list = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media' ) );
		$this->assertNotContains( $id, wp_list_pluck( $list->get_data(), 'id' ) );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $id ) )->get_status() );
	}

	/**
	 * The credit is opt-in, and an old storage path is dropped on save.
	 */
	public function test_credit_is_off_by_default() {
		$this->assertSame( 0, Settings::defaults()['portal_credit'] );
		update_option( Settings::OPTION, array( 'upload_base' => '/somewhere/else' ) );
		$saved = Settings::save( array() );
		$this->assertSame( 0, $saved['portal_credit'] );
		$this->assertArrayNotHasKey( 'upload_base', $saved );
		$this->assertSame( 1, Settings::save( array( 'portal_credit' => '1' ) )['portal_credit'] );
	}

	/**
	 * Form values are sanitized when they are read, passwords are kept as typed.
	 */
	public function test_form_values_are_sanitized() {
		$_POST = wp_slash(
			array(
				'label'    => "<script>x</script>Key\nname",
				'body'     => "line 1\n<b>line 2</b>",
				'password' => ' p<a>ss%20"word\\ ',
				'ids'      => array( '3', 'x', '7' ),
				'list'     => array( 'not', 'text' ),
			)
		);
		$call = static function ( $method, $key ) {
			$ref = new ReflectionMethod( 'Masar\Admin\Forms', $method );
			if ( PHP_VERSION_ID < 80100 ) {
				$ref->setAccessible( true );
			}
			return $ref->invoke( null, $key );
		};

		$this->assertSame( 'Key name', $call( 'post', 'label' ) );
		$this->assertSame( "line 1\nline 2", $call( 'post_textarea', 'body' ) );
		$this->assertSame( ' p<a>ss%20"word\\ ', $call( 'post_password', 'password' ) );
		$this->assertSame( array( 3, 7 ), $call( 'post_ids', 'ids' ) );
		$this->assertSame( '', $call( 'post', 'list' ) );
	}

	/**
	 * The API key label is clean in the log as well as in the table.
	 */
	public function test_api_key_label_is_clean_in_log() {
		global $wpdb;
		Masar\Models\Api_Keys::generate( '<img src=x onerror=alert(1)>Zapier', array( 'read' ) );
		$log = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}masar_activity_log WHERE action = 'api_key.create' ORDER BY id DESC LIMIT 1", ARRAY_A );
		$this->assertStringContainsString( 'Zapier', wp_json_encode( $log ) );
		$this->assertStringNotContainsString( 'onerror', wp_json_encode( $log ) );
	}

	/**
	 * Imported JSON is sanitized, and its nested JSON columns stay valid.
	 */
	public function test_import_is_sanitized() {
		$result = Masar\Import_Export::import(
			array(
				'plugin' => 'masar-client-portal',
				'tables' => array(
					'updates' => array(
						array(
							'id'        => 990001,
							'client_id' => $this->a['client'],
							'title'     => 'Won 50% <script>x</script>more',
							'body'      => "a\nb",
							'meta'      => '{"result":"<b>up</b> \"2x\""}',
						),
					),
				),
			)
		);
		$this->assertSame( 1, $result['created'] );
		$row = Masar\Models\Updates::get( 990001 );
		$this->assertSame( 'Won 50% more', $row['title'] );
		$this->assertSame( "a\nb", $row['body'] );
		$this->assertSame( array( 'result' => 'up "2x"' ), json_decode( $row['meta'], true ) );
	}
}
