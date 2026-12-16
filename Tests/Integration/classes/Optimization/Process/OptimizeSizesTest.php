<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Optimization\Process;

use Imagify\Backup\Storage;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests where the temporary backup of a next-gen conversion is written.
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::optimize_sizes
 *
 * @group  Backup
 * @group  Optimization
 */
class OptimizeSizesTest extends TestCase {
	use AttachmentFixtureTrait;
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Original value of the backup setting.
	 *
	 * @var mixed
	 */
	private $original_backup;

	/**
	 * Callback of the formats filter.
	 *
	 * @var callable|null
	 */
	private $formats_callback;

	/**
	 * Starts from a clean slate.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->set_up_backup_state();
		$this->original_backup = get_imagify_option( 'backup' );

		// Other tests leave backup folders in the uploads directory of the test site.
		$this->remove_backup_folders();
		add_filter( 'imagify_auto_optimize_attachment', '__return_false' );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		update_imagify_option( 'backup', $this->original_backup );
		remove_all_filters( 'imagify_auto_optimize_attachment' );

		if ( $this->formats_callback ) {
			remove_filter( 'imagify_nextgen_images_formats', $this->formats_callback );
		}

		$this->remove_backup_folders();
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests the folder receiving the temporary backup.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldChooseTheFolderOfTheTemporaryBackup( $config, $expected ) {
		$formats = $config['formats'];

		$this->formats_callback = function () use ( $formats ) {
			return $formats;
		};

		add_filter( 'imagify_nextgen_images_formats', $this->formats_callback );
		update_imagify_option( 'backup', $config['backup'] );

		$storage = $this->get_storage();
		$id      = $this->create_image_attachment();
		$process = new WP( $id );

		// A site whose first run found nothing to move: no folder name is stored yet, the legacy folder is gone.
		update_option(
			Storage::STATE_OPTION,
			[
				'version' => Storage::VERSION,
				'state'   => 'fresh',
				'code'    => '',
				'time'    => time(),
			]
		);
		$storage->reset();

		$this->assertTrue( $process->optimize_sizes( [ 'full' ], 0 ) );
		$this->assertSame( $expected['legacy_root_exists'], is_dir( $storage->get_legacy_root() ) );

		$dedicated = $storage->get_uploads_root() . $storage->get_dir_name() . '/';

		$this->assertNotSame( '', $storage->get_dir_name() );
		$this->assertStringStartsWith( $dedicated, $process->get_media()->get_raw_backup_path() );

		$process->unlock();
	}
}
