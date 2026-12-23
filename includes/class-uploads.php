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
 * Stores files a client sends from the portal in a protected uploads folder.
 */
final class Uploads {

	/**
	 * Uploads one link may send per hour.
	 */
	const RATE_LIMIT = 10;

	/**
	 * Folder inside the uploads directory, named after the plugin slug.
	 */
	const FOLDER = 'masar-client-portal';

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
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'hide_url' ), 10, 2 );
	}

	/**
	 * File types a client may send.
	 *
	 * @return array
	 */
	public static function mimes() {
		return array(
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'pdf'      => 'application/pdf',
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'gif'      => 'image/gif',
			'csv'      => 'text/csv',
			'txt'      => 'text/plain',
		);
	}

	/**
	 * Require content matching the allowed extension, including on upgrades.
	 * Unknown binary formats and archives are never moved.
	 */
	private static function accepted_file( $path, $name, $office = false ) {
		if ( ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) || ! filesize( $path ) || filesize( $path ) > 50 * MB_IN_BYTES ) {
			return false;
		}

		$type = wp_check_filetype_and_ext( $path, $name, self::mimes() );
		if ( empty( $type['ext'] ) || empty( $type['type'] ) || ! empty( $type['proper_filename'] ) ) {
			return false;
		}

		if ( 0 === strpos( $type['type'], 'image/' ) ) {
			return wp_get_image_mime( $path ) === $type['type'];
		}

		if ( in_array( $type['ext'], array( 'docx', 'xlsx' ), true ) ) {
			// Never migrate archives. Only inspect newly submitted Office documents.
			return $office && self::office_document( $path, $type['ext'] );
		}

		if ( ! class_exists( 'finfo' ) ) {
			return false;
		}
		$info = new \finfo( FILEINFO_MIME_TYPE );
		$mime = $info->file( $path );
		if ( 'pdf' === $type['ext'] ) {
			return 'application/pdf' === $mime;
		}

		return in_array( $type['ext'], array( 'txt', 'csv' ), true )
			&& in_array( $mime, array( 'text/plain', 'text/csv', 'application/csv' ), true );
	}

	/** Accept a conservative, macro-free subset of Office Open XML. */
	private static function office_document( $path, $ext ) {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) ) {
			return false;
		}
		$archive = new \ZipArchive();
		if ( true !== $archive->open( $path, \ZipArchive::CHECKCONS ) ) {
			return false;
		}
		$word = 'docx' === $ext;
		$main = $word ? 'word/document.xml' : 'xl/workbook.xml';
		$expected = $word ? 'document' : 'workbook';
		$namespace = $word ? 'wordprocessingml' : 'spreadsheetml';
		$size = 0;
		$seen = array();
		try {
			if ( $archive->numFiles > 512 ) {
				return false;
			}
			for ( $i = 0; $i < $archive->numFiles; ++$i ) {
				$stat = $archive->statIndex( $i );
				$name = $stat['name'] ?? '';
				$key = strtolower( $name );
				if ( ! $name || isset( $seen[ $key ] ) || ! empty( $stat['encryption_method'] ) || false !== strpos( $name, '..' ) || ! preg_match( '~^(?:\[Content_Types\]\.xml|(?:_rels|docProps|word|xl)/(?:[a-zA-Z0-9_-]+/)*(?:[a-zA-Z0-9_.-]*\.(?:xml|rels|png|jpg|jpeg|gif))?)$~D', $name ) ) {
					return false;
				}
				$seen[ $key ] = true;
				$size += $stat['size'];
				if ( $size > 32 * MB_IN_BYTES || $stat['size'] > 8 * MB_IN_BYTES ) {
					return false;
				}
				if ( '/' === substr( $name, -1 ) ) {
					continue;
				}
				$body = $archive->getFromIndex( $i, 8 * MB_IN_BYTES + 1 );
				if ( ! is_string( $body ) || strlen( $body ) !== $stat['size'] || false !== stripos( $body, '<?php' ) ) {
					return false;
				}
				if ( preg_match( '/\.(png|jpe?g|gif)$/D', $name, $match ) ) {
					$info = getimagesizefromstring( $body );
					if ( ( $info['mime'] ?? '' ) !== 'image/' . ( 'jpg' === $match[1] ? 'jpeg' : $match[1] ) ) {
						return false;
					}
					continue;
				}
				if ( ! $body || preg_match( '/\x00|<!DOCTYPE|<!ENTITY|macroEnabled|vbaProject|oleObject|activeX|DDEAUTO|<\?=|<(?:\w+:)?script\b/i', $body ) ) {
					return false;
				}
				$xml = new \DOMDocument();
				if ( ! $xml->loadXML( $body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) || $xml->doctype ) {
					return false;
				}
				if ( $main === $name && ( $xml->documentElement->localName !== $expected || $xml->documentElement->namespaceURI !== 'http://schemas.openxmlformats.org/' . $namespace . '/2006/main' ) ) {
					return false;
				}
				if ( '[Content_Types].xml' === $name && false === strpos( $body, 'application/vnd.openxmlformats-officedocument.' . $namespace . '.' . ( $word ? 'document' : 'sheet' ) . '.main+xml' ) ) {
					return false;
				}
			}
			return isset( $seen['[content_types].xml'], $seen['_rels/.rels'], $seen[ $main ] );
		} finally {
			$archive->close();
		}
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
	 * Always the plugin's own folder inside the uploads directory, resolved at
	 * runtime so custom and multisite upload locations are respected.
	 *
	 * @return string Absolute path without a trailing slash.
	 */
	public static function base() {
		$uploads = wp_upload_dir( null, false );

		return untrailingslashit( wp_normalize_path( $uploads['basedir'] ) ) . '/' . self::FOLDER;
	}

	/**
	 * Create the storage base and its guards.
	 *
	 * Runs on the first client upload, never on activation.
	 *
	 * @return bool
	 */
	public static function ensure_base() {
		$base = self::base();

		if ( ( ! is_dir( $base ) && ! wp_mkdir_p( $base ) ) || ! wp_is_writable( $base ) ) {
			update_option( self::OPTION_ERROR, $base );

			return false;
		}

		delete_option( self::OPTION_ERROR );
		self::guard( $base );

		return true;
	}

	/**
	 * Whether a path sits inside the plugin's storage folder.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function in_storage( $path ) {
		$path = wp_normalize_path( (string) $path );

		return false === strpos( $path, '..' ) && 0 === strpos( $path, self::base() . '/' );
	}

	/**
	 * Never hand out a direct URL for a private client file.
	 *
	 * @param string $url           Attachment URL.
	 * @param int    $attachment_id Attachment id.
	 * @return string
	 */
	public static function hide_url( $url, $attachment_id ) {
		return get_post_meta( (int) $attachment_id, self::META_PRIVATE, true ) ? '' : $url;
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
	 * Write a probe file to the storage folder and request it by URL.
	 *
	 * Runs only when a manager presses the button in Tools. A probe that comes
	 * back with its token means the web server ignores the deny rules.
	 *
	 * @return array
	 */
	public static function probe() {
		$result = array(
			'exposed' => false,
			'checked' => false,
			'code'    => 0,
			'url'     => '',
			'time'    => time(),
		);

		if ( ! self::ensure_base() ) {
			update_option( self::OPTION_PROBE, $result );

			return $result;
		}

		$uploads = wp_upload_dir( null, false );
		$token   = wp_generate_password( 24, false, false );
		$name    = 'probe-' . strtolower( wp_generate_password( 16, false, false ) ) . '.txt';
		$path    = self::base() . '/' . $name;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temporary probe file in the plugin's uploads folder.
		if ( false !== file_put_contents( $path, $token ) ) {
			$result['url'] = trailingslashit( $uploads['baseurl'] ) . self::FOLDER . '/' . $name;

			$response = wp_remote_get(
				$result['url'],
				array(
					'timeout'     => 5,
					'redirection' => 3,
					/** This filter is documented in wp-includes/class-wp-http-streams.php */
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter for requests to the site itself.
				)
			);

			$result['code']    = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$result['exposed'] = 200 === $result['code'] && false !== strpos( (string) wp_remote_retrieve_body( $response ), $token );
			$result['checked'] = $result['exposed'] || in_array( $result['code'], array( 401, 403, 404, 410 ), true );

			wp_delete_file( $path );
		}

		update_option( self::OPTION_PROBE, $result );

		return $result;
	}

	/**
	 * Storage status for the admin screens.
	 *
	 * @return array
	 */
	public static function status() {
		$probe = get_option( self::OPTION_PROBE, array() );
		$probe = is_array( $probe ) ? $probe : array();
		$base  = self::base();

		if ( '' !== (string) get_option( self::OPTION_ERROR, '' ) ) {
			$state   = 'error';
			$summary = sprintf(
				/* translators: %s: folder path. */
				__( 'The storage folder could not be created at %s, so client uploads are refused until the uploads folder is writable.', 'masar-client-portal' ),
				$base
			);
		} elseif ( ! empty( $probe['exposed'] ) ) {
			$state   = 'exposed';
			$summary = sprintf(
				/* translators: %s: folder path. */
				__( 'The web server ignores the deny rules in %s. File and folder names are random and never published, but ask your host to block direct requests to this folder. The plugin FAQ has the Nginx rule.', 'masar-client-portal' ),
				$base
			);
		} elseif ( ! empty( $probe['checked'] ) ) {
			$state   = 'ok';
			$summary = sprintf(
				/* translators: %s: folder path. */
				__( 'Private: a direct request to a file in %s was refused.', 'masar-client-portal' ),
				$base
			);
		} else {
			$state   = 'unchecked';
			$summary = __( 'Client files are kept in a protected folder with random names and are served only after an access check. Run the check to confirm that this server blocks direct requests.', 'masar-client-portal' );
		}

		return array(
			'state'   => $state,
			'base'    => $base,
			'code'    => isset( $probe['code'] ) ? (int) $probe['code'] : 0,
			'time'    => isset( $probe['time'] ) ? (int) $probe['time'] : 0,
			'summary' => $summary,
		);
	}

	/**
	 * Bring files stored by a version before 1.5.3 into the uploads folder.
	 *
	 * Works only from the plugin's own attachment records: a file is touched
	 * when it is flagged private and sits in the random folder of the client
	 * that owns it. Nothing else is scanned, moved or deleted.
	 *
	 * @return int Number of files moved.
	 */
	public static function migrate_legacy() {
		$ids = get_posts(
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

		foreach ( $ids as $attachment_id ) {
			$attachment_id = (int) $attachment_id;

			// A private status keeps the record out of the public REST media list.
			if ( 'private' !== get_post_status( $attachment_id ) ) {
				wp_update_post(
					array(
						'ID'          => $attachment_id,
						'post_status' => 'private',
					)
				);
			}

			if ( self::migrate_file( $attachment_id ) ) {
				++$moved;
			}
		}

		return $moved;
	}

	/**
	 * Move one private file, with its image sizes, into the storage folder.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return bool
	 */
	private static function migrate_file( $attachment_id ) {
		$file = wp_normalize_path( (string) get_post_meta( $attachment_id, self::META_PATH, true ) );
		if ( '' === $file || self::in_storage( $file ) || false !== strpos( $file, '..' ) || ! is_file( $file ) ) {
			return false;
		}

		$client = Clients::get( (int) get_post_meta( $attachment_id, self::META_CLIENT, true ) );
		$token  = $client && isset( $client['upload_dir'] ) ? (string) $client['upload_dir'] : '';
		$source = dirname( $file );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) || wp_basename( $source ) !== $token ) {
			return false;
		}

		$dir = self::client_dir( (int) $client['id'] );
		if ( '' === $dir ) {
			return false;
		}

		$attached = (string) get_attached_file( $attachment_id );
		$meta     = wp_get_attachment_metadata( $attachment_id );
		$names    = array( wp_basename( $file ), wp_basename( $attached ) );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			$names = array_merge( $names, wp_list_pluck( $meta['sizes'], 'file' ) );
		}

		$pending = array();
		foreach ( array_unique( array_filter( array_map( 'wp_basename', $names ) ) ) as $name ) {
			$from = $source . '/' . $name;
			$to   = $dir . '/' . $name;
			if ( ! is_file( $from ) ) {
				continue;
			}
			if ( ! self::accepted_file( $from, $name ) || is_link( $to ) || sanitize_file_name( $name ) !== $name ) {
				return false;
			}
			$pending[ $from ] = $to;
		}

		if ( ! isset( $pending[ $file ] ) ) {
			return false;
		}
		foreach ( $pending as $from => $to ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- one time move into the plugin's uploads folder.
			if ( ! file_exists( $to ) && ! copy( $from, $to ) ) {
				return false;
			}
			if ( md5_file( $from ) !== md5_file( $to ) ) {
				return false;
			}
		}

		update_post_meta( $attachment_id, self::META_PATH, wp_slash( $dir . '/' . wp_basename( $file ) ) );
		if ( '' !== $attached && is_file( $dir . '/' . wp_basename( $attached ) ) ) {
			update_attached_file( $attachment_id, $dir . '/' . wp_basename( $attached ) );
		}

		// Every copy above matched its original, so the originals can go.
		array_map( 'wp_delete_file', array_keys( $pending ) );

		return true;
	}

	/**
	 * Drop the index and deny files into a private directory.
	 *
	 * @param string $path Directory inside the storage folder.
	 * @return void
	 */
	private static function guard( $path ) {
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);

		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $path . '/' . $name ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- static guard file in the plugin's uploads folder.
				file_put_contents( $path . '/' . $name, $content );
			}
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

		if ( ! self::accepted_file( $file['tmp_name'], $file['name'], true ) ) {
			return new \WP_Error( 'masar_upload_type', __( 'That file type is not accepted.', 'masar-client-portal' ) );
		}

		$dir = self::client_dir( $client_id );
		if ( '' === $dir ) {
			return new \WP_Error( 'masar_upload_dir', __( 'The file could not be stored.', 'masar-client-portal' ) );
		}

		$to_dir = static function ( $dirs ) use ( $dir ) {
			$dirs['path']   = $dir;
			$dirs['url']    = '';
			$dirs['subdir'] = '';
			$dirs['basedir'] = $dir;
			$dirs['baseurl'] = '';
			return $dirs;
		};

		// A random name on disk, the original one is kept in the database.
		$random_name = static function ( $folder, $name, $ext ) {
			return bin2hex( random_bytes( 16 ) ) . strtolower( $ext );
		};

		add_filter( 'upload_dir', $to_dir );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$moved = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => self::mimes(),
				'unique_filename_callback' => $random_name,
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
				'post_status'    => 'private',
			),
			$moved['file']
		);

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return new \WP_Error( 'masar_upload_save', __( 'The file could not be stored.', 'masar-client-portal' ) );
		}

		update_post_meta( (int) $attachment_id, self::META_CLIENT, $client_id );
		update_post_meta( (int) $attachment_id, self::META_PRIVATE, 1 );
		if ( ! $link_id ) {
			update_post_meta( (int) $attachment_id, '_masar_staff_only', 1 );
		}
		update_post_meta( (int) $attachment_id, self::META_PATH, wp_normalize_path( $moved['file'] ) );

		require_once ABSPATH . 'wp-admin/includes/image.php';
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
					'source'        => $link_id ? 'portal' : 'web',
				),
				$link_id ? 'portal' : 'web'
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
		if ( ! empty( $row['attachment_id'] ) && get_post_meta( (int) $row['attachment_id'], '_masar_staff_only', true ) ) {
			return false;
		}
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
