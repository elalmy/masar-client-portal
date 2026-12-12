<?php
/**
 * Client uploads: private storage, ownership checks and streaming.
 *
 * @package Masar
 */

namespace Masar;

use Masar\Models\Attachments;
use Masar\Models\Clients;

defined( 'ABSPATH' ) || exit;

/**
 * Stores files a client sends from the portal outside the public library.
 */
final class Uploads {

	/**
	 * Uploads one link may send per hour.
	 */
	const RATE_LIMIT = 10;

	/**
	 * Attachment meta key holding the owning client id.
	 */
	const META_CLIENT = '_masar_client_id';

	/**
	 * Attachment meta key marking a private portal file.
	 */
	const META_PRIVATE = '_masar_private';

	/**
	 * Attachment meta key holding the absolute path of a private file.
	 */
	const META_PATH = '_masar_path';

	/**
	 * Option holding the last storage self-check.
	 */
	const OPTION_PROBE = 'masar_upload_probe';

	/**
	 * Option holding the base path when it could not be created.
	 */
	const OPTION_ERROR = 'masar_upload_base_error';

	/**
	 * File types a client may send.
	 *
	 * @return array
	 */
	public static function mimes() {
		return array(
			'pdf'      => 'application/pdf',
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'gif'      => 'image/gif',
			'doc'      => 'application/msword',
			'docx'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'      => 'application/vnd.ms-excel',
			'xlsx'     => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'csv'      => 'text/csv',
			'txt'      => 'text/plain',
			'zip'      => 'application/zip',
		);
	}

	/**
	 * Size limit in bytes.
	 *
	 * @return int
	 */
	public static function max_bytes() {
		$mb = (int) Settings::get( 'upload_max_mb', 10 );
		$mb = max( 1, min( 50, $mb ) );

		return $mb * MB_IN_BYTES;
	}

	/**
	 * Private directory of a client, created on first use.
	 *
	 * @param int $client_id Client id.
	 * @return string Absolute path without a trailing slash, or empty on failure.
	 */
	public static function client_dir( $client_id ) {
		$client_id = (int) $client_id;
		$client    = Clients::get( $client_id );
		if ( ! $client ) {
			return '';
		}

		$token = isset( $client['upload_dir'] ) ? (string) $client['upload_dir'] : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$token = bin2hex( random_bytes( 16 ) );
			DB::update( 'clients', array( 'upload_dir' => $token ), array( 'id' => $client_id ) );
		}

		if ( ! self::ensure_base() ) {
			return '';
		}

		$path = self::base() . '/' . $token;

		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
			self::guard( $path );
		}

		return is_dir( $path ) ? $path : '';
	}

	/**
	 * Storage base for private client files.
	 *
	 * Defaults to a directory beside the WordPress root, which no web server
	 * serves, because a guard file only works where the server reads it.
	 *
	 * @return string Absolute path without a trailing slash.
	 */
	public static function base() {
		$custom = trim( (string) Settings::get( 'upload_base', '' ) );

		if ( '' !== $custom ) {
			return rtrim( wp_normalize_path( $custom ), '/' );
		}

		// One folder per install, so two sites beside each other never share a
		// private folder and one site's files can never surface on the other.
		$suffix = substr( md5( untrailingslashit( wp_normalize_path( ABSPATH ) ) ), 0, 10 );

		return rtrim( wp_normalize_path( dirname( untrailingslashit( ABSPATH ) ) ), '/' ) . '/masar-private-' . $suffix;
	}

	/**
	 * Create the storage base and its guards.
	 *
	 * @return bool
	 */
	public static function ensure_base() {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$base = self::base();

		if ( ! is_dir( $base ) && ! wp_mkdir_p( $base ) ) {
			update_option( self::OPTION_ERROR, $base );

			return false;
		}

		if ( ! wp_is_writable( $base ) ) {
			update_option( self::OPTION_ERROR, $base );

			return false;
		}

		delete_option( self::OPTION_ERROR );
		self::guard( $base );

		return true;
	}

	/**
	 * Absolute path of a stored private file.
	 *
	 * @param array $row Attachment row.
	 * @return string
	 */
	public static function path_for( array $row ) {
		$attachment_id = (int) $row['attachment_id'];
		if ( ! $attachment_id ) {
			return '';
		}

		$stored = (string) get_post_meta( $attachment_id, self::META_PATH, true );
		if ( '' !== $stored && file_exists( $stored ) ) {
			return $stored;
		}

		$file = get_attached_file( $attachment_id );

		return $file ? $file : '';
	}

	/**
	 * Origin of the site URL.
	 *
	 * @return string
	 */
	private static function origin() {
		$parts = wp_parse_url( home_url() );
		$host  = isset( $parts['host'] ) ? $parts['host'] : '';
		$port  = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$https = isset( $parts['scheme'] ) && 'https' === $parts['scheme'];

		return ( $https ? 'https://' : 'http://' ) . $host . $port;
	}

	/**
	 * Document root as the running server sees it.
	 *
	 * @return string
	 */
	private static function docroot() {
		$root = isset( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( (string) $_SERVER['DOCUMENT_ROOT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- filesystem path.

		return '' === $root ? '' : rtrim( wp_normalize_path( $root ), '/' );
	}

	/**
	 * Whether a path sits inside the document root.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function inside_web_root( $path ) {
		$path = wp_normalize_path( (string) $path );
		$root = self::docroot();

		if ( '' === $root ) {
			$root = rtrim( wp_normalize_path( ABSPATH ), '/' );
		}

		return 0 === strpos( trailingslashit( $path ), trailingslashit( $root ) );
	}

	/**
	 * URLs a probe file would be reachable at, if the base were served.
	 *
	 * @param string $name Probe file name.
	 * @return array
	 */
	private static function probe_urls( $name ) {
		$urls    = array();
		$base    = rtrim( wp_normalize_path( self::base() ), '/' );
		$docroot = self::docroot();

		if ( '' !== $docroot && 0 === strpos( trailingslashit( $base ), trailingslashit( $docroot ) ) ) {
			$relative = ltrim( substr( $base, strlen( $docroot ) ), '/' );
			$urls[]   = self::origin() . '/' . $relative . '/' . $name;
		}

		$abspath = rtrim( wp_normalize_path( ABSPATH ), '/' );
		if ( 0 === strpos( trailingslashit( $base ), trailingslashit( $abspath ) ) ) {
			$relative = ltrim( substr( $base, strlen( $abspath ) ), '/' );
			$urls[]   = trailingslashit( home_url() ) . $relative . '/' . $name;
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Write a probe file and fetch it over the site's own HTTP address.
	 *
	 * A probe that comes back with the token means a direct request reaches
	 * stored client files with no ownership check.
	 *
	 * @return array
	 */
	public static function probe() {
		$result = array(
			'exposed'  => false,
			'checked'  => false,
			'code'     => 0,
			'url'      => '',
			'base'     => self::base(),
			'inside'   => self::inside_web_root( self::base() ),
			'time'     => time(),
			'control'  => 0,
			'error'    => '',
		);

		if ( ! self::ensure_base() ) {
			$result['error'] = 'base';
			update_option( self::OPTION_PROBE, $result );

			return $result;
		}

		$token = wp_generate_password( 24, false, false );
		$name  = 'masar-probe-' . $token . '.txt';
		$path  = self::base() . '/' . $name;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary probe file.
		if ( false === file_put_contents( $path, 'masar-probe ' . $token ) ) {
			$result['error'] = 'write';
			update_option( self::OPTION_PROBE, $result );

			return $result;
		}

		foreach ( self::probe_urls( $name ) as $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 5,
					'redirection' => 0,
					'sslverify'   => false,
				)
			);

			$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$body = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );

			$result['url']  = $url;
			$result['code'] = $code;

			if ( $code > 0 ) {
				$result['checked'] = true;
			}

			if ( 200 === $code && false !== strpos( $body, $token ) ) {
				$result['exposed'] = true;
				break;
			}
		}

		// Positive control: the same probe in the public uploads folder must be
		// reachable, which proves the check itself works on this host.
		$uploads = wp_upload_dir( null, false );
		$public  = trailingslashit( $uploads['basedir'] ) . 'masar-probe-control';
		if ( '' === $result['error'] && wp_mkdir_p( $public ) && wp_is_writable( $public ) ) {
			$control_name = 'masar-probe-' . $token . '.txt';
			$control_path = $public . '/' . $control_name;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary control file.
			if ( false !== file_put_contents( $control_path, 'masar-probe ' . $token ) ) {
				$control_url = trailingslashit( $uploads['baseurl'] ) . 'masar-probe-control/' . $control_name;
				$control     = wp_remote_get(
					$control_url,
					array(
						'timeout'     => 5,
						'redirection' => 0,
						'sslverify'   => false,
					)
				);
				$result['control'] = is_wp_error( $control ) ? 0 : (int) wp_remote_retrieve_response_code( $control );
				if ( $result['control'] > 0 ) {
					$result['checked'] = true;
				}
				wp_delete_file( $control_path );
			}
			// Leave nothing behind: the control folder is only for the check.
			wp_delete_file( $public . '/index.php' );
			rmdir( $public ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty probe folder.
		}

		wp_delete_file( $path );
		update_option( self::OPTION_PROBE, $result );

		return $result;
	}

	/**
	 * Storage status for the admin screens.
	 *
	 * @return array
	 */
	public static function status() {
		$probe  = get_option( self::OPTION_PROBE, array() );
		$probe  = is_array( $probe ) ? $probe : array();
		$error  = (string) get_option( self::OPTION_ERROR, '' );
		$base   = self::base();
		$inside = self::inside_web_root( $base );
		$state  = 'ok';

		if ( '' !== $error ) {
			$state = 'error';
		} elseif ( ! empty( $probe['exposed'] ) ) {
			$state = 'exposed';
		} elseif ( $inside ) {
			$state = 'inside';
		}

		$summary = '';
		if ( 'error' === $state ) {
			$summary = sprintf(
				/* translators: %s: folder path. */
				__( 'The storage folder could not be created at %s, so client uploads are refused until it exists.', 'masar-client-portal' ),
				$base
			);
		} elseif ( 'exposed' === $state ) {
			$summary = sprintf(
				/* translators: 1: folder path, 2: URL that returned the probe file. */
				__( 'Client files are reachable by URL. A direct request to %1$s returned the probe file at %2$s. Move the folder outside the site root in Settings.', 'masar-client-portal' ),
				$base,
				isset( $probe['url'] ) ? (string) $probe['url'] : ''
			);
		} elseif ( 'inside' === $state ) {
			$summary = sprintf(
				/* translators: %s: folder path. */
				__( 'The storage folder %s sits inside the site root. Server rules decide whether it is served, so move it outside the site root in Settings.', 'masar-client-portal' ),
				$base
			);
		} else {
			$summary = sprintf(
				/* translators: %s: folder path. */
				__( 'Private: %s is outside the site root, so a direct request cannot reach a stored file.', 'masar-client-portal' ),
				$base
			);
		}

		return array(
			'state'   => $state,
			'base'    => $base,
			'inside'  => $inside,
			'exposed' => ! empty( $probe['exposed'] ),
			'checked' => ! empty( $probe['checked'] ),
			'code'    => isset( $probe['code'] ) ? (int) $probe['code'] : 0,
			'control' => isset( $probe['control'] ) ? (int) $probe['control'] : 0,
			'url'     => isset( $probe['url'] ) ? (string) $probe['url'] : '',
			'time'    => isset( $probe['time'] ) ? (int) $probe['time'] : 0,
			'summary' => $summary,
		);
	}

	/**
	 * Move files an earlier version stored inside uploads.
	 *
	 * @return int Number of files moved.
	 */
	public static function migrate_legacy() {
		$uploads = wp_upload_dir( null, false );
		$base    = self::base();
		$olds    = array(
			rtrim( wp_normalize_path( trailingslashit( $uploads['basedir'] ) . 'masar-private' ), '/' ),
			rtrim( wp_normalize_path( dirname( untrailingslashit( ABSPATH ) ) . '/masar-private' ), '/' ),
		);

		$moved = 0;

		foreach ( array_unique( $olds ) as $old ) {
			if ( ! is_dir( $old ) || 0 === strpos( trailingslashit( $base ), trailingslashit( $old ) ) ) {
				continue;
			}

			$moved += self::migrate_from( $old, $base );
			self::prune( $old );
		}

		return $moved;
	}

	/**
	 * Move every private file under one old base into the current base.
	 *
	 * @param string $old  Old base.
	 * @param string $base Current base.
	 * @return int
	 */
	private static function migrate_from( $old, $base ) {
		if ( ! self::ensure_base() ) {
			return 0;
		}

		$posts = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_PRIVATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one time upgrade scan.
				'meta_value'     => 1, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one time upgrade scan.
			)
		);

		$moved = 0;

		foreach ( $posts as $attachment_id ) {
			$file = (string) get_post_meta( (int) $attachment_id, self::META_PATH, true );

			if ( '' === $file || ! file_exists( $file ) ) {
				$file = get_attached_file( (int) $attachment_id );
			}

			if ( ! $file ) {
				continue;
			}

			$file = wp_normalize_path( $file );
			if ( 0 !== strpos( trailingslashit( $file ), trailingslashit( $old ) ) ) {
				continue;
			}

			$relative = ltrim( substr( $file, strlen( $old ) ), '/' );
			$target   = $base . '/' . $relative;
			$dir      = dirname( $target );

			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}

			if ( file_exists( $file ) && ! file_exists( $target ) ) {
				if ( ! copy( $file, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- moving a private file between two plugin folders.
					continue;
				}
				wp_delete_file( $file );
			}

			if ( file_exists( $target ) ) {
				update_post_meta( (int) $attachment_id, self::META_PATH, $target );
				++$moved;
			}
		}

		return $moved;
	}

	/**
	 * Remove empty directories left behind by a move.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	private static function prune( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$items = scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}

		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				self::prune( $path );
			}
		}

		$left = array_diff( (array) scandir( $dir ), array( '.', '..', 'index.php', '.htaccess' ) );
		if ( ! $left ) {
			wp_delete_file( $dir . '/index.php' );
			wp_delete_file( $dir . '/.htaccess' );
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty private folder.
		}
	}

	/**
	 * Drop the index and deny files into a private directory.
	 *
	 * @param string $path Directory.
	 * @return void
	 */
	private static function guard( $path ) {
		$index = $path . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard file, no filesystem credentials needed.
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		$htaccess = $path . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- static deny rules, Apache only.
			file_put_contents( $htaccess, "Require all denied\nDeny from all\n" );
		}
	}

	/**
	 * Store one uploaded file and attach it to a task.
	 *
	 * @param array $client  Client row.
	 * @param array $file    Entry from $_FILES.
	 * @param int   $task_id Task id.
	 * @param int   $link_id Access link id.
	 * @return array|\WP_Error Attachment row or an error.
	 */
	public static function handle( array $client, array $file, $task_id, $link_id = 0 ) {
		$client_id = (int) $client['id'];

		if ( empty( $file['tmp_name'] ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new \WP_Error( 'masar_upload_missing', __( 'No file arrived. Try again.', 'masar-client-portal' ) );
		}

		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'masar_upload_invalid', __( 'That upload could not be read.', 'masar-client-portal' ) );
		}

		if ( (int) $file['size'] <= 0 ) {
			return new \WP_Error( 'masar_upload_empty', __( 'That file is empty.', 'masar-client-portal' ) );
		}

		if ( (int) $file['size'] > self::max_bytes() ) {
			return new \WP_Error(
				'masar_upload_big',
				sprintf(
					/* translators: %s: size in megabytes. */
					__( 'That file is larger than %s MB.', 'masar-client-portal' ),
					Helpers::number( (int) Settings::get( 'upload_max_mb', 10 ) )
				)
			);
		}

		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::mimes() );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return new \WP_Error( 'masar_upload_type', __( 'That file type is not accepted.', 'masar-client-portal' ) );
		}

		$dir = self::client_dir( $client_id );
		if ( '' === $dir ) {
			return new \WP_Error( 'masar_upload_dir', __( 'The file could not be stored.', 'masar-client-portal' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$to_dir = static function ( $dirs ) use ( $dir ) {
			$dirs['path']   = $dir;
			$dirs['url']    = '';
			$dirs['subdir'] = '';
			$dirs['basedir'] = $dir;
			$dirs['baseurl'] = '';
			return $dirs;
		};

		add_filter( 'upload_dir', $to_dir );
		$moved = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => self::mimes(),
			)
		);
		remove_filter( 'upload_dir', $to_dir );

		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) ) {
			return new \WP_Error( 'masar_upload_move', __( 'The file could not be stored.', 'masar-client-portal' ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $moved['type'],
				'post_title'     => sanitize_text_field( $file['name'] ),
				'post_status'    => 'inherit',
			),
			$moved['file']
		);

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return new \WP_Error( 'masar_upload_save', __( 'The file could not be stored.', 'masar-client-portal' ) );
		}

		update_post_meta( (int) $attachment_id, self::META_CLIENT, $client_id );
		update_post_meta( (int) $attachment_id, self::META_PRIVATE, 1 );
		update_post_meta( (int) $attachment_id, self::META_PATH, wp_normalize_path( $moved['file'] ) );

		$meta = wp_generate_attachment_metadata( (int) $attachment_id, $moved['file'] );
		if ( $meta ) {
			wp_update_attachment_metadata( (int) $attachment_id, $meta );
		}

		$row_id = Attachments::add(
			array(
				'task_id'        => (int) $task_id,
				'access_link_id' => (int) $link_id,
				'attachment_id'  => (int) $attachment_id,
				'original_name' => sanitize_text_field( $file['name'] ),
				'mime'          => (string) $moved['type'],
			)
		);

		$row = $row_id ? Attachments::get( (int) $row_id ) : null;

		if ( $row ) {
			Logger::record(
				'attachment.create',
				'attachment',
				(int) $row_id,
				null,
				array(
					'task_id'       => (int) $task_id,
					'client_id'     => $client_id,
					'original_name' => $row['original_name'],
					'mime'          => $row['mime'],
					'source'        => 'portal',
				),
				'portal'
			);
		}

		return $row ? $row : new \WP_Error( 'masar_upload_row', __( 'The file could not be stored.', 'masar-client-portal' ) );
	}

	/**
	 * Client that an attachment row belongs to, through its task or update.
	 *
	 * @param array $row Attachment row.
	 * @return int Client id, 0 when unknown.
	 */
	public static function client_of( array $row ) {
		if ( ! empty( $row['task_id'] ) ) {
			$client_id = (int) \Masar\Models\Tasks::client_id( (int) $row['task_id'] );
			if ( $client_id ) {
				return $client_id;
			}
		}
		if ( ! empty( $row['update_id'] ) ) {
			$update = \Masar\Models\Updates::get( (int) $row['update_id'] );
			if ( $update ) {
				return (int) $update['client_id'];
			}
		}
		$owner = ! empty( $row['attachment_id'] ) ? (int) get_post_meta( (int) $row['attachment_id'], self::META_CLIENT, true ) : 0;
		return $owner;
	}

	/**
	 * Whether the client may see a row: its task or update must be public.
	 *
	 * Files the client uploaded through the portal stay visible to them.
	 *
	 * @param array $row Attachment row.
	 * @return bool
	 */
	public static function is_client_visible( array $row ) {
		if ( ! empty( $row['access_link_id'] ) ) {
			return true;
		}
		if ( ! empty( $row['task_id'] ) ) {
			$task = \Masar\Models\Tasks::get( (int) $row['task_id'] );
			if ( ! $task || 'public' !== $task['visibility'] ) {
				return false;
			}
		}
		if ( ! empty( $row['update_id'] ) ) {
			$update = \Masar\Models\Updates::get( (int) $row['update_id'] );
			if ( ! $update || 'public' !== $update['visibility'] || 'internal_note' === $update['type'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a row is a private portal upload of this client.
	 *
	 * @param array $row       Attachment row.
	 * @param int   $client_id Client id.
	 * @return bool
	 */
	public static function owns( array $row, $client_id ) {
		$attachment_id = (int) $row['attachment_id'];
		if ( ! $attachment_id ) {
			return false;
		}

		$owner = (int) get_post_meta( $attachment_id, self::META_CLIENT, true );
		if ( $owner ) {
			return $owner === (int) $client_id;
		}

		// Rows that came in another way are allowed only through their task.
		$task_id = (int) $row['task_id'];
		if ( ! $task_id ) {
			return false;
		}

		return (int) \Masar\Models\Tasks::client_id( $task_id ) === (int) $client_id;
	}

	/**
	 * Stream a file to the browser.
	 *
	 * @param array $row Attachment row.
	 * @return void
	 */
	public static function stream( array $row ) {
		$path = self::path_for( $row );
		if ( ! $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'That file is no longer available.', 'masar-client-portal' ), '', array( 'response' => 404 ) );
		}

		$name = Attachments::name( $row );
		$type = $row['mime'] ? (string) $row['mime'] : 'application/octet-stream';

		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'Referrer-Policy: no-referrer' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a private file, not a local read.
		readfile( $path );
		exit;
	}

	/**
	 * Files attached to a task, newest last.
	 *
	 * @param int $task_id Task id.
	 * @return array
	 */
	public static function for_task( $task_id ) {
		$rows = Attachments::for_task( (int) $task_id );
		foreach ( $rows as $index => $row ) {
			$path = self::path_for( $row );
			$rows[ $index ]['size'] = ( $path && file_exists( $path ) ) ? (int) filesize( $path ) : 0;
			$rows[ $index ]['private'] = (bool) get_post_meta( (int) $row['attachment_id'], self::META_PRIVATE, true );
		}

		return $rows;
	}
}
