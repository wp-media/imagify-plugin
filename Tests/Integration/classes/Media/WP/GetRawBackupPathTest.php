<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Media\WP;

use Imagify\Backup\Storage;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Media\WP::get_raw_backup_path(), against the real uploads directory and attachments.
 *
 * @covers \Imagify\Media\WP::get_raw_backup_path
 * @covers ::get_imagify_attachment_backup_path
 *
 * @group  Backup
 */
class GetRawBackupPathTest extends TestCase {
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
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		$this->remove_backup_folders();
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests that the legacy folder is only read when the new path has no file.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReadTheLegacyFolderOnlyWhenTheNewPathHasNoFile( $config, $expected ) {
		list( $id ) = $this->create_legacy_attachment();

		$legacy_path = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		update_option( Storage::STATE_OPTION, $config['state'] );
		$this->storage->prepare_for_write();

		$media = ( new WP( $id ) )->get_media();

		$new_path = str_replace( $this->storage->get_legacy_root(), $this->storage->get_root(), $legacy_path );
		$paths    = [
			'legacy' => $legacy_path,
			'new'    => $new_path,
		];

		$this->assertSame( $paths[ $expected['without_new_file'] ], $media->get_raw_backup_path() );

		wp_mkdir_p( dirname( $new_path ) );
		copy( $legacy_path, $new_path );

		$this->assertSame( $paths[ $expected['with_new_file'] ], $media->get_raw_backup_path() );
	}
}
