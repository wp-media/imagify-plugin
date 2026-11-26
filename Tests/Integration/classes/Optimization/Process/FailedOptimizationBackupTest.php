<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Optimization\Process;

use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\TestCase;
use WP_Error;

/**
 * Tests that a failed optimization does not leave a redundant backup behind.
 *
 * Runs against real attachments and real files. The API call is mocked through `pre_imagify_request`.
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::optimize_size
 * @covers \Imagify\Optimization\Process\AbstractProcess::maybe_delete_failed_backup
 * @group  Backup
 * @group  Optimization
 */
class FailedOptimizationBackupTest extends TestCase {
	/**
	 * Attachment IDs created by the test.
	 *
	 * @var int[]
	 */
	private $attachment_ids = [];

	/**
	 * Settings changed by the test, with their original values.
	 *
	 * @var array
	 */
	private $original_options = [];

	/**
	 * Prepares the settings: backup on, resizing off.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		foreach ( [ 'backup', 'resize_larger', 'resize_larger_w' ] as $option ) {
			$this->original_options[ $option ] = get_imagify_option( $option );
		}

		update_imagify_option( 'backup', 1 );
		// Uploads must not be optimized by the auto-optimization: the settings themselves stay untouched.
		add_filter( 'imagify_auto_optimize_attachment', '__return_false' );
		update_imagify_option( 'resize_larger', 0 );
	}

	/**
	 * Cleans up the attachments and the filters.
	 */
	public function tear_down() {
		foreach ( $this->attachment_ids as $attachment_id ) {
			( new WP( $attachment_id ) )->delete_backup();
			wp_delete_attachment( $attachment_id, true );
		}

		$this->attachment_ids = [];

		foreach ( $this->original_options as $option => $value ) {
			update_imagify_option( $option, $value );
		}

		remove_all_filters( 'pre_imagify_request' );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'imagify_contexts_owning_backups' );
		remove_all_filters( 'imagify_auto_optimize_attachment' );

		parent::tear_down();
	}

	/**
	 * A backup created by a run that fails is deleted.
	 */
	public function testBackupCreatedByFailedRunIsDeleted() {
		$this->mock_api_error( 'Invalid token' );

		$process = new WP( $this->create_attachment( 800, 600 ) );
		$backup  = $process->get_media()->get_raw_backup_path();
		$result  = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'error', $result['status'] );
		$this->assertFileDoesNotExist( $backup );
	}

	/**
	 * A backup that existed before the run is kept.
	 */
	public function testBackupExistingBeforeRunIsKept() {
		$this->mock_api_error( 'Invalid token' );

		$process = new WP( $this->create_attachment( 800, 600 ) );
		$media   = $process->get_media();
		$backup  = $media->get_raw_backup_path();

		wp_mkdir_p( dirname( $backup ) );
		copy( $media->get_original_path(), $backup );

		$result = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'error', $result['status'] );
		$this->assertFileExists( $backup );
	}

	/**
	 * The "already compressed" answer is not a failure: the backup is kept.
	 */
	public function testAlreadyOptimizedResponseKeepsBackup() {
		$this->mock_api_error( 'This image is already compressed' );

		$process = new WP( $this->create_attachment( 800, 600 ) );
		$backup  = $process->get_media()->get_raw_backup_path();
		$result  = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'already_optimized', $result['status'], (string) ( $result['error'] ?? '' ) );
		$this->assertFileExists( $backup );
	}

	/**
	 * A successful run keeps the backup.
	 */
	public function testSuccessKeepsBackup() {
		$this->mock_api_success();

		$process = new WP( $this->create_attachment( 800, 600 ) );
		$backup  = $process->get_media()->get_raw_backup_path();
		$result  = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'success', $result['status'] );
		$this->assertFileExists( $backup );
	}

	/**
	 * A failed run that resized the file (no '-scaled' file) keeps the backup, the only full-resolution copy.
	 */
	public function testFailedRunAfterResizeWithoutScaledFileKeepsBackup() {
		$this->mock_api_error( 'Invalid token' );

		$process = new WP( $this->create_attachment( 2500, 1500 ) );
		$backup  = $process->get_media()->get_raw_backup_path();

		update_imagify_option( 'resize_larger', 1 );
		update_imagify_option( 'resize_larger_w', 1000 );

		$result = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'error', $result['status'], (string) ( $result['error'] ?? '' ) );
		$this->assertStringNotContainsString( 'Resizing failed', (string) $result['error'] );
		$this->assertFileExists( $backup );
	}

	/**
	 * A failed run that resized the '-scaled' file keeps both backups.
	 */
	public function testFailedRunAfterResizeWithScaledFileKeepsBackups() {
		$this->mock_api_error( 'Invalid token' );

		$process = new WP( $this->create_scaled_attachment() );
		$media   = $process->get_media();
		$backup  = $media->get_raw_backup_path();

		$this->assertNotSame( $media->get_raw_original_path(), $media->get_raw_fullsize_path(), 'The fixture must have a -scaled file.' );

		update_imagify_option( 'resize_larger', 1 );
		update_imagify_option( 'resize_larger_w', 1000 );

		$result = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'error', $result['status'] );
		$this->assertFileExists( $backup );
		$this->assertFileExists( preg_replace( '/(\.)([^\.]+)$/', '-scaled.$2', $backup ) );
	}

	/**
	 * A failed run on a '-scaled' fixture, with no resizing, deletes both copies it made.
	 */
	public function testFailedRunWithScaledFileDeletesBothCopies() {
		$this->mock_api_error( 'Invalid token' );

		$process = new WP( $this->create_scaled_attachment() );
		$backup  = $process->get_media()->get_raw_backup_path();
		$result  = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'error', $result['status'] );
		$this->assertFileDoesNotExist( $backup );
		$this->assertFileDoesNotExist( preg_replace( '/(\.)([^\.]+)$/', '-scaled.$2', $backup ) );
	}

	/**
	 * A context that does not own its backups is never touched.
	 */
	public function testContextNotOwningBackupsIsNeverTouched() {
		$this->mock_api_error( 'Invalid token' );
		add_filter( 'imagify_contexts_owning_backups', '__return_empty_array' );

		$process = new WP( $this->create_attachment( 800, 600 ) );
		$backup  = $process->get_media()->get_raw_backup_path();
		$result  = $process->optimize_size( 'full', 0 );

		$this->assertSame( 'error', $result['status'] );
		$this->assertFileExists( $backup );
	}

	/**
	 * Makes the API answer with an error.
	 *
	 * @param string $message The error message.
	 */
	private function mock_api_error( string $message ): void {
		add_filter(
			'pre_imagify_request',
			function () use ( $message ) {
				return new WP_Error( 'api', $message );
			}
		);
	}

	/**
	 * Makes the API answer with a successful optimization, the downloaded file being a valid image.
	 */
	private function mock_api_success(): void {
		add_filter(
			'pre_imagify_request',
			function () {
				return (object) [
					'image'         => 'https://example.org/optimized.jpg',
					'original_size' => 100,
					'new_size'      => 50,
					'percent'       => 50,
				];
			}
		);

		add_filter(
			'pre_http_request',
			function ( $response, $args ) {
				if ( empty( $args['filename'] ) ) {
					return $response;
				}

				$this->write_jpeg( $args['filename'], 400, 300 );

				return [
					'headers'  => [],
					'body'     => '',
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
					'cookies'  => [],
					'filename' => $args['filename'],
				];
			},
			10,
			2
		);
	}

	/**
	 * Creates an image attachment for which WordPress generated a '-scaled' file.
	 *
	 * Imagify drives the big image threshold from its resizing setting, so it is enabled for the upload only.
	 *
	 * @return int
	 */
	private function create_scaled_attachment(): int {
		update_imagify_option( 'resize_larger', 1 );
		update_imagify_option( 'resize_larger_w', 2560 );

		$attachment_id = $this->create_attachment( 3000, 2000 );

		update_imagify_option( 'resize_larger', 0 );

		return $attachment_id;
	}

	/**
	 * Creates an image attachment.
	 *
	 * @param int $width  Width in pixels.
	 * @param int $height Height in pixels.
	 *
	 * @return int
	 */
	private function create_attachment( int $width, int $height ): int {
		$file = trailingslashit( get_temp_dir() ) . 'fixture-' . uniqid() . '.jpg';

		$this->write_jpeg( $file, $width, $height );

		$attachment_id = $this->factory()->attachment->create_upload_object( $file );

		wp_delete_file( $file );

		$this->attachment_ids[] = $attachment_id;

		return $attachment_id;
	}

	/**
	 * Writes a JPEG image.
	 *
	 * @param string $path   Destination path.
	 * @param int    $width  Width in pixels.
	 * @param int    $height Height in pixels.
	 */
	private function write_jpeg( string $path, int $width, int $height ): void {
		$image = imagecreatetruecolor( $width, $height );

		imagefilledrectangle( $image, 0, 0, intdiv( $width, 2 ), $height, imagecolorallocate( $image, 200, 30, 30 ) );
		imagejpeg( $image, $path );
		imagedestroy( $image );
	}
}
