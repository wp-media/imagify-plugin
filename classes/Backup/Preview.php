<?php
declare(strict_types=1);

namespace Imagify\Backup;

/**
 * Authenticated preview of a backup image, used by the comparison screen.
 *
 * The request only carries a context and a media ID: the file is always resolved server-side.
 */
class Preview {

	/**
	 * Action name of the AJAX request, also used as the nonce action.
	 *
	 * @var string
	 */
	const ACTION = 'imagify_backup_preview';

	/**
	 * Contexts a preview can be served for.
	 *
	 * @var string[]
	 */
	const CONTEXTS = [ 'wp', 'custom-folders' ];

	/**
	 * Extensions that can be previewed, with their MIME type.
	 *
	 * @var array<string,string>
	 */
	const MIME_TYPES = [
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'jpe'  => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
	];

	/**
	 * Storage service.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @param Storage $storage Storage service.
	 */
	public function __construct( Storage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Get the URL of the preview of a media backup, bound to the current user's nonce.
	 *
	 * @param string $context  The context.
	 * @param int    $media_id The media ID.
	 *
	 * @return string
	 */
	public function get_url( string $context, int $media_id ): string {
		return add_query_arg(
			[
				'action'   => self::ACTION,
				'context'  => $context,
				'media_id' => $media_id,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			],
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Check the request and send the backup image.
	 *
	 * @return void
	 */
	public function serve(): void {
		if ( ! is_user_logged_in() || ! check_ajax_referer( self::ACTION, '_wpnonce', false ) ) {
			$this->refuse( 403 );
			return;
		}

		$context  = isset( $_GET['context'] ) ? sanitize_key( wp_unslash( $_GET['context'] ) ) : '';
		$media_id = isset( $_GET['media_id'] ) ? absint( wp_unslash( $_GET['media_id'] ) ) : 0;

		if ( ! in_array( $context, self::CONTEXTS, true ) ) {
			$this->refuse( 400 );
			return;
		}

		$process = imagify_get_optimization_process( $media_id, $context );

		if ( ! $process->is_valid() || ! $process->current_user_can( 'manual-restore' ) ) {
			$this->refuse( 403 );
			return;
		}

		$path = $process->get_media()->get_backup_path();

		if ( ! $path ) {
			$this->refuse( 404 );
			return;
		}

		$real = realpath( $path );

		if ( false === $real || ! is_file( $real ) || ! $this->is_inside_a_root( $real ) ) {
			$this->refuse( 403 );
			return;
		}

		$extension = strtolower( pathinfo( $real, PATHINFO_EXTENSION ) );

		if ( ! isset( self::MIME_TYPES[ $extension ] ) ) {
			$this->refuse( 403 );
			return;
		}

		$size = (int) filesize( $real );

		/**
		 * Filter the maximum size, in bytes, of a backup image served by the preview.
		 *
		 * @param int $max_size Maximum size. Default 64 MB.
		 */
		if ( $size > wpm_apply_filters_typed( 'integer', 'imagify_backup_preview_max_size', 64 * MB_IN_BYTES ) ) {
			$this->refuse( 413 );
			return;
		}

		$this->stream( $real, self::MIME_TYPES[ $extension ], $size );
		$this->terminate();
	}

	/**
	 * Get the headers of the response.
	 *
	 * @param string $path Absolute path of the file.
	 * @param string $mime MIME type.
	 * @param int    $size File size in bytes.
	 *
	 * @return array<string,string>
	 */
	public function get_response_headers( string $path, string $mime, int $size ): array {
		$filename = str_replace( [ '"', '\\', "\r", "\n" ], '', basename( $path ) );

		return [
			'Content-Type'           => $mime,
			'Content-Length'         => (string) $size,
			'X-Content-Type-Options' => 'nosniff',
			'Cache-Control'          => 'private, no-store, max-age=0',
			'Content-Disposition'    => 'inline; filename="' . $filename . '"',
		];
	}

	/**
	 * Stop the request with an error status, without revealing anything about the file.
	 *
	 * @param int $status HTTP status code.
	 *
	 * @return void
	 */
	protected function refuse( int $status ): void {
		wp_die( '', '', [ 'response' => absint( $status ) ] );
	}

	/**
	 * Send the file.
	 *
	 * @param string $path Real path of the file.
	 * @param string $mime MIME type.
	 * @param int    $size File size in bytes.
	 *
	 * @return void
	 */
	protected function stream( string $path, string $mime, int $size ): void {
		$this->prepare_output();

		if ( ! headers_sent() ) {
			nocache_headers();

			foreach ( $this->get_response_headers( $path, $mime, $size ) as $name => $value ) {
				header( $name . ': ' . $value );
			}
		}

		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a binary image; WP_Filesystem has no streaming API.
	}

	/**
	 * Get PHP ready to send a binary body: no output buffers, no compression, no time limit.
	 *
	 * @return void
	 */
	protected function prepare_output(): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		// A compressed body would not match the Content-Length header.
		@ini_set( 'zlib.output_compression', 'Off' ); // phpcs:ignore WordPress.PHP.IniSet.Risky, WordPress.PHP.NoSilencedErrors.Discouraged

		@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		ignore_user_abort( true );
	}

	/**
	 * End the request.
	 *
	 * @return void
	 */
	protected function terminate(): void {
		exit;
	}

	/**
	 * Tell if a real path sits inside one of the backup roots, once symlinks are resolved.
	 *
	 * @param string $real Real path of the file.
	 *
	 * @return bool
	 */
	private function is_inside_a_root( string $real ): bool {
		foreach ( $this->storage->get_roots() as $root ) {
			$real_root = realpath( $root );

			if ( false !== $real_root && 0 === strpos( $real, rtrim( $real_root, '/\\' ) . DIRECTORY_SEPARATOR ) ) {
				return true;
			}
		}

		return false;
	}
}
