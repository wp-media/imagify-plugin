<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Optimization\File;

use Imagify\Backup\FolderRules;
use Imagify\Optimization\File;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Optimization\File::backup(): the folder rules go in the backup root.
 *
 * @covers \Imagify\Optimization\File::backup
 *
 * @group  Backup
 */
class BackupTest extends TestCase {
	use AttachmentFixtureTrait;
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Remembers the state of the backup folders.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->set_up_backup_state();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests that the backup of a file writes the folder rules in the backup root, before the copy.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldBackupTheFileAndWriteFolderRules( $config, $expected ) {
		$id     = $this->create_image_attachment();
		$media  = ( new WP( $id ) )->get_media();
		$source = $media->get_raw_original_path();
		$backup = $media->get_raw_backup_path();
		$result = ( new File( $source ) )->backup( $backup, $source );
		$root   = (string) get_imagify_backup_dir_path();

		$this->assertSame( $expected['result'], $result );
		$this->assertSame( $expected['backup_exists'], file_exists( $backup ) );
		$this->assertSame( $expected['root_has_rules'], ( new FolderRules() )->has_rules( $root ) );
	}
}
