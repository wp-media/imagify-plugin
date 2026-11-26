<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\File;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Storage;
use Imagify\Optimization\File;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests that \Imagify\Optimization\File::backup() puts the folder rules in the backup root.
 *
 * @covers \Imagify\Optimization\File::backup
 * @group  Backup
 */
class BackupRulesTest extends TestCase {
	use AttachmentFixtureTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Backup root when the test started, null if it did not exist.
	 *
	 * @var string|null
	 */
	private $preexisting_root;

	/**
	 * Remembers the state of the backup root.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$root                   = (string) get_imagify_backup_dir_path();
		$this->preexisting_root = is_dir( $root ) ? $root : null;

		apply_filters( 'imagify_container', null )->get( Storage::class )->reset();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();

		if ( ! $this->preexisting_root ) {
			imagify_get_filesystem()->delete( (string) get_imagify_backup_dir_path(), true );
		}

		apply_filters( 'imagify_container', null )->get( Storage::class )->reset();

		parent::tear_down();
	}

	/**
	 * The first backup puts the rules in the root, before the copy.
	 */
	public function testFirstBackupWritesFolderRules() {
		$id     = $this->create_image_attachment();
		$media  = ( new WP( $id ) )->get_media();
		$source = $media->get_raw_original_path();
		$backup = $media->get_raw_backup_path();
		$result = ( new File( $source ) )->backup( $backup, $source );
		$root   = (string) get_imagify_backup_dir_path();

		$this->assertTrue( $result );
		$this->assertFileExists( $backup );
		$this->assertTrue( ( new FolderRules() )->has_rules( $root ) );
	}
}
