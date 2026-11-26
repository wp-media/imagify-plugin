<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\ImagifyFilesScan;

use Imagify\Backup\Storage;
use Imagify\Tests\Integration\TestCase;
use Imagify_Files_Scan;

/**
 * Tests for Imagify_Files_Scan::get_forbidden_folders().
 *
 * @covers Imagify_Files_Scan::get_forbidden_folders
 * @group  Backup
 */
class GetForbiddenFoldersTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Both uploads backup folders are forbidden on a single site.
	 */
	public function testBackupFoldersAreForbidden() {
		$this->skipUnlessSite( 'single' );

		$storage   = apply_filters( 'imagify_container', null )->get( Storage::class );
		$forbidden = Imagify_Files_Scan::get_forbidden_folders();
		$filesystem = imagify_get_filesystem();

		$this->assertContains( $filesystem->normalize_dir_path( $storage->get_legacy_root() ), $forbidden );
		$this->assertContains( $filesystem->normalize_dir_path( (string) get_imagify_backup_dir_path( true ) ), $forbidden );
	}
}
