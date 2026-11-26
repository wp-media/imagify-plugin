<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\functions;

use Imagify\Backup\Storage;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for get_imagify_attachment_backup_path() and get_imagify_backup_dir_path().
 *
 * @covers ::get_imagify_attachment_backup_path
 * @covers ::get_imagify_backup_dir_path
 * @group  Backup
 */
class GetImagifyAttachmentBackupPathTest extends TestCase {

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
	 * Resets the state.
	 */
	public function set_up() {
		parent::set_up();

		$this->storage = apply_filters( 'imagify_container', null )->get( Storage::class );

		delete_option( Storage::DIR_OPTION );
		$this->storage->reset();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		delete_option( Storage::DIR_OPTION );
		remove_all_filters( 'imagify_backup_directory' );
		$this->storage->reset();

		parent::tear_down();
	}

	/**
	 * Without a dedicated folder the legacy folder is used, and nothing is written.
	 */
	public function testDefaultPathIsLegacyFolder() {
		$basedir = get_imagify_upload_basedir();

		$this->assertSame( $basedir . 'backup/', get_imagify_backup_dir_path() );
		$this->assertSame( $basedir . 'backup/2026/11/x.jpg', get_imagify_attachment_backup_path( $basedir . '2026/11/x.jpg' ) );
	}

	/**
	 * With a dedicated folder, the path moves and falls back to the legacy file when only that one exists.
	 */
	public function testLegacyFallback() {
		$basedir = get_imagify_upload_basedir();
		$legacy  = $basedir . 'backup-lab-legacy/';
		$name    = Storage::DIR_PREFIX . 'labfallback';
		$source  = $basedir . 'lab-restricted/x.jpg';

		// The legacy root is the real "backup" folder: use a file inside it, removed afterwards.
		$legacy_file = $basedir . 'backup/lab-restricted/x.jpg';
		$existing    = is_dir( $basedir . 'backup' );

		update_option( Storage::DIR_OPTION, $name );
		$this->storage->reset();

		$this->assertSame( $basedir . $name . '/', get_imagify_backup_dir_path() );
		$this->assertSame( $basedir . $name . '/lab-restricted/x.jpg', get_imagify_attachment_backup_path( $source ) );

		wp_mkdir_p( dirname( $legacy_file ) );
		file_put_contents( $legacy_file, 'legacy' );
		$this->storage->reset();

		$this->assertSame( $legacy_file, get_imagify_attachment_backup_path( $source ) );

		wp_mkdir_p( $basedir . $name . '/lab-restricted' );
		file_put_contents( $basedir . $name . '/lab-restricted/x.jpg', 'new' );

		$this->assertSame( $basedir . $name . '/lab-restricted/x.jpg', get_imagify_attachment_backup_path( $source ) );

		imagify_get_filesystem()->delete( $basedir . $name, true );

		if ( $existing ) {
			imagify_get_filesystem()->delete( dirname( $legacy_file ), true );
		} else {
			imagify_get_filesystem()->delete( $basedir . 'backup', true );
		}

		unset( $legacy );
	}

	/**
	 * A customized folder wins over the dedicated one.
	 */
	public function testFilteredFolderWins() {
		$basedir = get_imagify_upload_basedir();

		update_option( Storage::DIR_OPTION, Storage::DIR_PREFIX . 'labfiltered' );
		add_filter(
			'imagify_backup_directory',
			function () use ( $basedir ) {
				return $basedir . 'lab-custom/';
			}
		);
		$this->storage->reset();

		$this->assertSame( $basedir . 'lab-custom/', get_imagify_backup_dir_path() );
		$this->assertSame( $basedir . 'lab-custom/a.jpg', get_imagify_attachment_backup_path( $basedir . 'a.jpg' ) );
	}

	/**
	 * Each site of a multisite has its own backup folder.
	 */
	public function testEachSiteHasItsOwnFolder() {
		$this->skipUnlessSite( 'multisite' );

		$main_dir = get_imagify_backup_dir_path();
		$blog_id  = self::factory()->blog->create();

		switch_to_blog( $blog_id );
		$this->storage->reset();

		$site_basedir = get_imagify_upload_basedir();

		$this->assertNotSame( get_imagify_upload_basedir(), '' );
		$this->assertSame( $site_basedir . 'backup/', get_imagify_backup_dir_path() );
		$this->assertNotSame( $main_dir, get_imagify_backup_dir_path() );

		restore_current_blog();
		$this->storage->reset();

		$this->assertSame( $main_dir, get_imagify_backup_dir_path() );
		$this->assertNotSame( $site_basedir, get_imagify_upload_basedir() );
	}
}
