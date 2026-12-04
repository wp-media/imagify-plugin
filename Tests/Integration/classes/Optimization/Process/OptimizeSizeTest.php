<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Optimization\Process;

use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;
use WP_Error;

/**
 * Tests that a failed optimization does not leave a redundant backup behind.
 *
 * Runs against real attachments and real files. The API call is mocked through `pre_imagify_request`.
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::optimize_size
 * @covers \Imagify\Optimization\Process\AbstractProcess::maybe_delete_failed_backup
 *
 * @group  Backup
 * @group  Optimization
 */
class OptimizeSizeTest extends TestCase {
	use BackupStateTrait;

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
	 * Prepares the settings (backup on, resizing off) and the backup state.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->set_up_backup_state();

		foreach ( [ 'backup', 'resize_larger', 'resize_larger_w' ] as $option ) {
			$this->original_options[ $option ] = get_imagify_option( $option );
		}

		update_imagify_option( 'backup', 1 );
		// Uploads must not be optimized by the auto-optimization: the settings themselves stay untouched.
		add_filter( 'imagify_auto_optimize_attachment', '__return_false' );
		update_imagify_option( 'resize_larger', 0 );
	}

	/**
	 * Cleans up the attachments, the files they left, the filters and the backup state.
	 */
	public function tear_down() {
		foreach ( $this->attachment_ids as $attachment_id ) {
			$this->delete_resized_copies( $attachment_id );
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

		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests the backup left by optimize_size() for the outcomes of the API call.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldKeepOrDeleteTheBackup( $config, $expected ) {
		foreach ( $config['filters'] as $hook => $value ) {
			add_filter(
				$hook,
				function () use ( $value ) {
					return $value;
				}
			);
		}

		if ( 'success' === $config['api']['type'] ) {
			$this->mock_api_success();
		} else {
			$this->mock_api_error( $config['api']['message'] );
		}

		$process = new WP( $config['scaled'] ? $this->create_scaled_attachment() : $this->create_attachment( $config['width'], $config['height'] ) );
		$media   = $process->get_media();
		$backup  = $media->get_raw_backup_path();

		if ( $config['scaled'] ) {
			$this->assertNotSame( $media->get_raw_original_path(), $media->get_raw_fullsize_path(), 'The fixture must have a -scaled file.' );
		}

		// The backup folder exists, as on a site that already has backups.
		wp_mkdir_p( dirname( $backup ) );

		if ( $config['preexisting_backup'] ) {
			copy( $media->get_original_path(), $backup );
		}

		if ( $config['resize'] ) {
			update_imagify_option( 'resize_larger', 1 );
			update_imagify_option( 'resize_larger_w', 1000 );
		}

		$result = $process->optimize_size( 'full', 0 );

		$this->assertSame( $expected['status'], $result['status'], (string) ( $result['error'] ?? '' ) );

		if ( $expected['resizing_succeeded'] ) {
			$this->assertStringNotContainsString( 'Resizing failed', (string) $result['error'] );
		}

		$this->assertBackupExists( $expected['backup_exists'], $backup );

		if ( null !== $expected['scaled_backup_exists'] ) {
			$this->assertBackupExists( $expected['scaled_backup_exists'], preg_replace( '/(\.)([^\.]+)$/', '-scaled.$2', $backup ) );
		}
	}

	/**
	 * Asserts that a backup file exists or not.
	 *
	 * @param bool   $exists Whether the file must exist.
	 * @param string $path   File path.
	 */
	private function assertBackupExists( bool $exists, string $path ): void {
		if ( $exists ) {
			$this->assertFileExists( $path );
			return;
		}

		$this->assertFileDoesNotExist( $path );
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
	 * Deletes the copies the resizing wrote next to the files of an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	private function delete_resized_copies( int $attachment_id ): void {
		$media = ( new WP( $attachment_id ) )->get_media();

		foreach ( [ $media->get_raw_original_path(), $media->get_raw_fullsize_path() ] as $path ) {
			$info = pathinfo( (string) $path );

			foreach ( (array) glob( $info['dirname'] . '/' . $info['filename'] . '-imagifyresized.*' ) as $copy ) {
				wp_delete_file( $copy );
			}
		}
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
