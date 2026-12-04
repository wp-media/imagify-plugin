<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\ImagifyFilesScan;

use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;
use Imagify_Files_Scan;

/**
 * Tests for Imagify_Files_Scan::get_forbidden_folders().
 *
 * @covers Imagify_Files_Scan::get_forbidden_folders
 *
 * @group  Backup
 */
class GetForbiddenFoldersTest extends TestCase {
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Clears the backup state.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_backup_state();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();

		$this->reset_backup_caches();
	}

	/**
	 * Tests the folders the scan must skip.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnTheForbiddenFolders( $config, $expected ) {
		$this->skipUnlessSite( $config['site'] );

		$storage    = $this->get_storage();
		$forbidden  = Imagify_Files_Scan::get_forbidden_folders();
		$filesystem = imagify_get_filesystem();
		$folders    = [
			'legacy_root'   => $storage->get_legacy_root(),
			'backup_folder' => (string) get_imagify_backup_dir_path( true ),
		];

		foreach ( $expected['forbidden'] as $folder ) {
			$this->assertContains( $filesystem->normalize_dir_path( $folders[ $folder ] ), $forbidden );
		}
	}
}
