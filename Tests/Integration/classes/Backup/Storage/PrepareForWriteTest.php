<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\Storage;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::prepare_for_write(), against the real uploads directory and attachments.
 *
 * @covers \Imagify\Backup\Storage::prepare_for_write
 * @covers ::get_imagify_attachment_backup_path
 *
 * @group  Backup
 */
class PrepareForWriteTest extends TestCase {
	use AttachmentFixtureTrait;
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Storage service.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Filters added by the test, as hook and callback pairs.
	 *
	 * @var array[]
	 */
	private $filters = [];

	/**
	 * Starts from a clean slate.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->set_up_backup_state();

		$this->storage = $this->get_storage();

		// Other tests leave backup folders in the uploads directory of the test site.
		$this->remove_backup_folders();
	}

	/**
	 * Removes the filters created by the test, and the backup folders.
	 */
	public function tear_down() {
		$this->delete_fixtures();

		foreach ( $this->filters as list( $hook, $callback ) ) {
			remove_filter( $hook, $callback );
		}

		$this->filters = [];

		$this->remove_backup_folders();
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests where the backups of a new attachment go after the folder is prepared for a write.
	 *
	 * Each step of the configuration is followed by the checks of the same position in the expected results.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldChooseTheFolderOfTheNewBackups( $config, $expected ) {
		foreach ( $config['filters'] as $hook => $value ) {
			$value    = is_string( $value ) ? str_replace( '{uploads}', $this->storage->get_uploads_root(), $value ) : $value;
			$callback = function () use ( $value ) {
				return $value;
			};

			add_filter( $hook, $callback );

			$this->filters[] = [ $hook, $callback ];
		}

		if ( ! empty( $config['stored_folder'] ) ) {
			wp_mkdir_p( $this->storage->get_uploads_root() . $config['stored_folder'] );
			update_option( Storage::DIR_OPTION, $config['stored_folder'] );
			$this->reset_backup_caches();
		}

		$id = $this->create_image_attachment();

		foreach ( $config['steps'] as $index => $step ) {
			$checks = $expected['steps'][ $index ];

			if ( 'migrate' === $step ) {
				$result = $this->storage->migrate();
			} else {
				$result = null;

				$this->storage->prepare_for_write();
			}

			$this->assertFolder( $checks, ( new WP( $id ) )->get_media()->get_raw_backup_path(), $result );
		}
	}

	/**
	 * Asserts the state of the storage and where a backup path points.
	 *
	 * @param array       $checks Expected results.
	 * @param string      $path   Backup path of the attachment.
	 * @param string|null $result Outcome of migrate(), null when it did not run.
	 */
	private function assertFolder( array $checks, string $path, ?string $result ): void {
		if ( isset( $checks['result'] ) ) {
			$this->assertSame( $checks['result'], $result );
		}

		if ( isset( $checks['dir_option'] ) ) {
			$this->assertSame( $checks['dir_option'], get_option( Storage::DIR_OPTION ) );
		}

		if ( isset( $checks['legacy_root_exists'] ) ) {
			$this->assertSame( $checks['legacy_root_exists'], is_dir( $this->storage->get_legacy_root() ) );
		}

		if ( ! empty( $checks['dedicated_folder_exists'] ) ) {
			$name = $this->storage->get_dir_name();

			$this->assertNotSame( '', $name );
			$this->assertDirectoryExists( $this->storage->get_uploads_root() . $name );
		}

		if ( isset( $checks['path_in'] ) ) {
			$roots = [
				'legacy'    => $this->storage->get_legacy_root(),
				'dedicated' => $this->storage->get_uploads_root() . $this->storage->get_dir_name() . '/',
				'filtered'  => $this->storage->get_uploads_root() . 'imagify-lab-filtered/',
			];

			$this->assertStringStartsWith( $roots[ $checks['path_in'] ], $path );
		}
	}
}
