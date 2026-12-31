<?php
/**
 * Documents and images uploaded to CRM records.
 *
 * Files are kept out of the media library, in a private folder under uploads
 * with random file names, and are only served to users who can use the CRM.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

/**
 * Files panel, storage, uploads and downloads.
 */
final class Files {

	/**
	 * Folder under wp-content/uploads that holds the files.
	 */
	public const FOLDER = 'be-crm-files';

	/**
	 * Query argument that asks for a file.
	 */
	public const FILE_ARG = 'be_crm_file';

	/**
	 * Longest side of the preview made for images, in pixels.
	 */
	private const PREVIEW_SIZE = 480;

	/**
	 * File types the browser may show instead of downloading.
	 */
	private const INLINE_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'application/pdf' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'too_large' ), 1 );
		add_action( 'template_redirect', array( $this, 'serve' ), 5 );
		add_action( 'be_crm_after_single', array( $this, 'panel' ), 5, 2 );
		add_action( 'be_crm_deleted', array( $this, 'delete_for' ), 10, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Record types that can hold files.
	 *
	 * @return array<int, string> Entity keys.
	 */
	public static function entities(): array {
		/**
		 * Filters the record types that have a Files panel.
		 *
		 * @param array<int, string> $entities Entity keys. Default: projects and interactions.
		 */
		return (array) apply_filters( 'be_crm_file_entities', array( 'projects', 'interactions' ) );
	}

	/**
	 * Whether a record type can hold files.
	 *
	 * @param string $object_type Entity key.
	 * @return bool
	 */
	public static function supports( string $object_type ): bool {
		return in_array( $object_type, self::entities(), true );
	}

	/**
	 * Files for a record, newest first.
	 *
	 * @param string $object_type Entity key.
	 * @param int    $object_id   Record ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_record( string $object_type, int $object_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND object_id = %d ORDER BY created_at DESC, id DESC',
				Schema::table_name( 'files' ),
				$object_type,
				$object_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One file row.
	 *
	 * @param int $file_id File ID.
	 * @return array<string, mixed>|null
	 */
	public static function find( int $file_id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table_name( 'files' ), $file_id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Whether a file is an image the CRM can preview.
	 *
	 * @param array<string, mixed> $file File row.
	 * @return bool
	 */
	public static function is_image( array $file ): bool {
		return str_starts_with( (string) $file['mime_type'], 'image/' ) && in_array( (string) $file['mime_type'], self::INLINE_TYPES, true );
	}

	/**
	 * Link that opens or downloads a file.
	 *
	 * @param array<string, mixed> $file    File row.
	 * @param string               $variant '' for the file, 'preview' for the image preview, 'download' to force a download.
	 * @return string
	 */
	public static function url( array $file, string $variant = '' ): string {
		$args = array( self::FILE_ARG => (int) $file['id'] );
		if ( '' !== $variant ) {
			$args['be_crm_variant'] = $variant;
		}

		return add_query_arg( $args, Router::base_url() );
	}

	/**
	 * Full path of the private folder, created and protected on first use.
	 *
	 * @return string Path with no trailing slash, or '' if it cannot be created.
	 */
	public static function directory(): string {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . self::FOLDER;

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}

		self::protect( $dir );

		return $dir;
	}

	/**
	 * Stop the web server listing or serving the folder directly.
	 *
	 * Apache honours .htaccess. On Nginx (e.g. WP Engine) the random file
	 * names keep files from being guessed; ask the host to deny the folder too.
	 *
	 * @param string $dir Folder path.
	 * @return void
	 */
	private static function protect( string $dir ): void {
		$guards = array(
			'.htaccess'  => "# Business Equip CRM: files are served through the CRM only.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
		);

		foreach ( $guards as $name => $contents ) {
			$path = $dir . '/' . $name;
			if ( ! file_exists( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small guard file in our own folder.
				file_put_contents( $path, $contents );
			}
		}
	}

	/**
	 * Full path of a stored file name, if it is a file in the private folder.
	 *
	 * @param string $name Stored file name.
	 * @return string Path, or '' if missing.
	 */
	private static function path( string $name ): string {
		$dir = self::directory();
		if ( '' === $name || '' === $dir || basename( $name ) !== $name ) {
			return '';
		}

		$path = $dir . '/' . $name;

		return is_file( $path ) ? $path : '';
	}

	/**
	 * Render the files panel under a record.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function panel( Entity $entity, array $record ): void {
		if ( ! self::supports( $entity->key ) ) {
			return;
		}

		$files  = self::for_record( $entity->key, (int) $record['id'] );
		$images = array_values( array_filter( $files, array( self::class, 'is_image' ) ) );

		View::output(
			'files',
			array(
				'entity'    => $entity,
				'record'    => $record,
				'files'     => $files,
				'images'    => $images,
				'documents' => array_values( array_filter( $files, static fn( array $file ): bool => ! self::is_image( $file ) ) ),
				'max_size'  => (int) wp_max_upload_size(),
			)
		);
	}

	/**
	 * Register file operations with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['file_upload'] = array( $this, 'upload' );
		$operations['file_delete'] = array( $this, 'delete' );

		return $operations;
	}

	/**
	 * Upload one or more files (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function upload(): string {
		$type = isset( $_POST['be_crm_entity'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_entity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$id   = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		if ( ! self::supports( $type ) || ! Entities::has( $type ) || ! Entities::get( $type )->repository()->find( $id ) ) {
			return Router::url();
		}

		if ( ! self::attach_posted( $type, $id ) ) {
			Notices::add( 'error', __( 'Please choose one or more files to upload.', 'business-equip-crm' ) );
		}

		return Router::with_from( Router::url( $type, $id ) ) . '#be-crm-files';
	}

	/**
	 * Add the files in the submitted form to a record, and report the result in notices.
	 *
	 * @param string $type Entity key.
	 * @param int    $id   Record ID.
	 * @return bool False when no files were chosen.
	 */
	public static function attach_posted( string $type, int $id ): bool {
		$uploads = self::posted_files();
		if ( ! $uploads ) {
			return false;
		}

		if ( '' === self::directory() ) {
			Notices::add( 'error', __( 'The CRM could not create its files folder in wp-content/uploads. Please check the folder permissions.', 'business-equip-crm' ) );
			return true;
		}

		$saved = 0;
		foreach ( $uploads as $upload ) {
			$result = self::store( $type, $id, $upload );
			if ( '' === $result ) {
				++$saved;
			} else {
				/* translators: 1: file name, 2: reason. */
				Notices::add( 'error', sprintf( __( '%1$s was not uploaded: %2$s', 'business-equip-crm' ), $upload['label'], $result ) );
			}
		}

		if ( $saved ) {
			/* translators: %d: number of files. */
			Notices::add( 'success', sprintf( _n( '%d file uploaded.', '%d files uploaded.', $saved, 'business-equip-crm' ), $saved ) );
		}

		return true;
	}

	/**
	 * The submitted files as a list of single-file arrays.
	 *
	 * @return array<int, array{label: string, name: string, type: string, tmp_name: string, error: int, size: int}>
	 */
	private static function posted_files(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by Controller::handle(); each file is checked by wp_handle_upload().
		$raw = $_FILES['be_crm_files'] ?? null;
		if ( ! is_array( $raw ) || ! isset( $raw['name'] ) ) {
			return array();
		}

		$files = array();
		foreach ( (array) $raw['name'] as $index => $name ) {
			$error = (int) ( ( (array) $raw['error'] )[ $index ] ?? UPLOAD_ERR_NO_FILE );
			if ( UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}

			$files[] = array(
				'label'    => sanitize_text_field( (string) $name ),
				'name'     => sanitize_file_name( (string) $name ),
				'type'     => (string) ( ( (array) $raw['type'] )[ $index ] ?? '' ),
				'tmp_name' => (string) ( ( (array) $raw['tmp_name'] )[ $index ] ?? '' ),
				'error'    => $error,
				'size'     => (int) ( ( (array) $raw['size'] )[ $index ] ?? 0 ),
			);
		}

		return $files;
	}

	/**
	 * Move one uploaded file into the private folder and record it.
	 *
	 * @param string               $object_type Entity key.
	 * @param int                  $object_id   Record ID.
	 * @param array<string, mixed> $upload      Uploaded file, as returned by posted_files().
	 * @return string '' on success, otherwise the reason it failed.
	 */
	private static function store( string $object_type, int $object_id, array $upload ): string {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$original = '' !== $upload['label'] ? (string) $upload['label'] : (string) $upload['name'];
		$dir      = self::directory();
		$to_dir   = static function ( array $paths ) use ( $dir ): array {
			$paths['path']   = $dir;
			$paths['url']    = '';
			$paths['subdir'] = '';
			$paths['error']  = false;
			return $paths;
		};

		// A random prefix keeps names unguessable and unique.
		$upload['name'] = strtolower( wp_generate_password( 20, false ) ) . '-' . $upload['name'];
		unset( $upload['label'] );

		add_filter( 'upload_dir', $to_dir );
		$result = wp_handle_upload(
			$upload,
			array(
				'test_form' => false,
				'action'    => 'be_crm_file_upload',
			)
		);
		remove_filter( 'upload_dir', $to_dir );

		if ( isset( $result['error'] ) ) {
			return (string) $result['error'];
		}

		$path    = (string) $result['file'];
		$mime    = (string) $result['type'];
		$preview = str_starts_with( $mime, 'image/' ) ? self::make_preview( $path ) : '';
		$now     = current_time( 'mysql', true );

		$ok = $wpdb->insert(
			Schema::table_name( 'files' ),
			array(
				'object_type'   => $object_type,
				'object_id'     => $object_id,
				'file_name'     => basename( $path ),
				'preview_name'  => $preview,
				'original_name' => $original,
				'mime_type'     => $mime,
				'file_size'     => (int) filesize( $path ),
				'created_at'    => $now,
				'updated_at'    => $now,
				'created_by'    => get_current_user_id(),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d' )
		);

		if ( ! $ok ) {
			wp_delete_file( $path );
			if ( '' !== $preview ) {
				wp_delete_file( dirname( $path ) . '/' . $preview );
			}
			return __( 'it could not be saved to the database.', 'business-equip-crm' );
		}

		return '';
	}

	/**
	 * Save a smaller copy of an image for the files panel.
	 *
	 * @param string $path Full path of the image.
	 * @return string File name of the preview, or '' if none was needed or possible.
	 */
	private static function make_preview( string $path ): string {
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return '';
		}

		$size = $editor->get_size();
		if ( $size['width'] <= self::PREVIEW_SIZE && $size['height'] <= self::PREVIEW_SIZE ) {
			return '';
		}

		if ( is_wp_error( $editor->resize( self::PREVIEW_SIZE, self::PREVIEW_SIZE, false ) ) ) {
			return '';
		}

		$info  = pathinfo( $path );
		$saved = $editor->save( $info['dirname'] . '/' . $info['filename'] . '-preview.' . ( $info['extension'] ?? 'jpg' ) );

		return is_wp_error( $saved ) ? '' : basename( (string) $saved['path'] );
	}

	/**
	 * Delete a file (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function delete(): string {
		$file_id = isset( $_POST['be_crm_file_id'] ) ? absint( $_POST['be_crm_file_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$file    = self::find( $file_id );

		if ( ! $file ) {
			return Router::url();
		}

		self::remove( $file );

		/* translators: %s: file name. */
		Notices::add( 'success', sprintf( __( '%s deleted.', 'business-equip-crm' ), $file['original_name'] ) );

		return Router::with_from( Router::url( (string) $file['object_type'], (int) $file['object_id'] ) ) . '#be-crm-files';
	}

	/**
	 * Delete a file row and its files on disk.
	 *
	 * @param array<string, mixed> $file File row.
	 * @return void
	 */
	private static function remove( array $file ): void {
		global $wpdb;

		foreach ( array( (string) $file['file_name'], (string) $file['preview_name'] ) as $name ) {
			$path = self::path( $name );
			if ( '' !== $path ) {
				wp_delete_file( $path );
			}
		}

		$wpdb->delete( Schema::table_name( 'files' ), array( 'id' => (int) $file['id'] ), array( '%d' ) );
	}

	/**
	 * Delete all files for a record that has been deleted.
	 *
	 * @param string $object_type Entity key.
	 * @param int    $object_id   Record ID.
	 * @return void
	 */
	public function delete_for( string $object_type, int $object_id ): void {
		foreach ( self::for_record( $object_type, $object_id ) as $file ) {
			self::remove( $file );
		}
	}

	/**
	 * Send a file to a CRM user.
	 *
	 * @return void
	 */
	public function serve(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request, checked against the CRM capability.
		$file_id = isset( $_GET[ self::FILE_ARG ] ) ? absint( $_GET[ self::FILE_ARG ] ) : 0;
		if ( ! $file_id ) {
			return;
		}

		if ( ! Plugin::current_user_can_manage() ) {
			if ( ! is_user_logged_in() ) {
				auth_redirect();
			}
			wp_die( esc_html__( 'Sorry, you do not have permission to see this file.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		$file = self::find( $file_id );
		$path = $file ? self::path( (string) $file['file_name'] ) : '';
		if ( ! $file || '' === $path ) {
			wp_die( esc_html__( 'This file could not be found.', 'business-equip-crm' ), '', array( 'response' => 404 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request.
		$variant = isset( $_GET['be_crm_variant'] ) ? sanitize_key( wp_unslash( $_GET['be_crm_variant'] ) ) : '';
		$mime    = (string) $file['mime_type'];

		if ( 'preview' === $variant && '' !== self::path( (string) $file['preview_name'] ) ) {
			$path = self::path( (string) $file['preview_name'] );
		}

		$inline = 'download' !== $variant && in_array( $mime, self::INLINE_TYPES, true );
		$name   = (string) $file['original_name'];
		$ascii  = preg_replace( '/[^A-Za-z0-9._-]+/', '_', $name );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		status_header( 200 );
		header( 'Content-Type: ' . ( $inline ? $mime : 'application/octet-stream' ) );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=3600' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a private file.
		readfile( $path );
		exit;
	}

	/**
	 * Explain when an upload was larger than the server accepts.
	 *
	 * PHP drops the whole form when a request is over post_max_size, so the
	 * controller never sees it. Spot that and say so instead of reloading silently.
	 *
	 * @return void
	 */
	public function too_large(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? absint( $_SERVER['CONTENT_LENGTH'] ) : 0;
		$limit  = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checks that the form arrived empty.
		if ( 'POST' !== $method || ! empty( $_POST ) || $limit <= 0 || $length <= $limit || ! Plugin::current_user_can_manage() ) {
			return;
		}

		Notices::add(
			'error',
			/* translators: %s: maximum upload size, e.g. 64 MB. */
			sprintf( __( 'Those files are too large to upload together. The limit is %s per upload.', 'business-equip-crm' ), size_format( $limit ) )
		);

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer . '#be-crm-files' : Router::url() );
		exit;
	}
}
