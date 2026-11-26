<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Storage;
use Imagify\Optimization\File;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for the dedicated backup folder, against the real uploads directory and attachments.
 *
 * @covers \Imagify\Backup\Storage
 * @covers ::get_imagify_attachment_backup_path
 * @group  Backup
 */
class MoveFolderTest extends TestCase {
	use AttachmentFixtureTrait;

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
	 * Skips when the uploads directory already holds backup folders, and resets the state.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->storage = apply_filters( 'imagify_container', null )->get( Storage::class );

		// Other tests leave backup folders in the uploads directory of the test site.
		$this->remove_backup_folders();
		$this->clean_state();
	}

	/**
	 * Removes the folders created by the test.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		$this->clean_state();

		$this->remove_backup_folders();

		remove_all_filters( 'imagify_backup_folder_move' );
		remove_all_filters( 'imagify_backup_directory' );

		$this->storage->reset();

		parent::tear_down();
	}

	/**
	 * Removes the legacy and dedicated backup folders of the test site.
	 */
	private function remove_backup_folders(): void {
		$filesystem = imagify_get_filesystem();

		$filesystem->delete( $this->storage->get_legacy_root(), true );

		foreach ( (array) glob( $this->storage->get_uploads_root() . 'imagify-backup-*' ) as $dir ) {
			$filesystem->delete( $dir, true );
		}
	}

	/**
	 * Clears the options, the lock and the caches.
	 */
	private function clean_state(): void {
		delete_option( Storage::STATE_OPTION );
		delete_option( Storage::DIR_OPTION );
		delete_transient( Storage::LOCK_TRANSIENT );
		$this->storage->reset();
	}

	/**
	 * Creates an attachment whose backup sits in the legacy folder, with a replaced (optimized) file.
	 *
	 * @return array{0:int,1:string} The attachment ID and the SHA-256 of the original.
	 */
	private function create_legacy_attachment(): array {
		$id     = $this->create_image_attachment();
		$media  = ( new WP( $id ) )->get_media();
		$hash   = hash_file( 'sha256', $media->get_raw_original_path() );
		$backup = $this->create_backup_copy( $id );

		$this->assertStringStartsWith( $this->storage->get_legacy_root(), $backup );

		file_put_contents( $media->get_raw_original_path(), 'optimized' );

		return [ $id, $hash ];
	}

	/**
	 * Asserts that a restore gives back the original file.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $hash SHA-256 of the original.
	 */
	private function assertRestoreWorks( int $id, string $hash ): void {
		$process = new WP( $id );

		$this->assertTrue( $process->get_media()->has_backup() );
		$this->assertTrue( $process->restore() );
		$this->assertSame( $hash, hash_file( 'sha256', $process->get_media()->get_raw_original_path() ) );
	}

	/**
	 * The legacy tree is moved, stays traversable, and an attachment optimized before the move restores.
	 */
	public function testMoveKeepsBackupsReachable() {
		list( $id, $hash ) = $this->create_legacy_attachment();

		$legacy_path = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		$this->assertSame( 'moved', $this->storage->migrate() );

		$name   = $this->storage->get_dir_name();
		$root   = $this->storage->get_uploads_root() . $name . '/';
		$moved  = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		$this->assertDirectoryDoesNotExist( $this->storage->get_legacy_root() );
		$this->assertNotSame( 0, fileperms( $root ) & 0111, 'The folder must stay traversable.' );
		$this->assertStringStartsWith( $root, $moved );
		$this->assertNotSame( $legacy_path, $moved );
		$this->assertTrue( is_readable( $moved ) );
		$this->assertTrue( ( new FolderRules() )->has_rules( $root ) );
		$this->assertRestoreWorks( $id, $hash );
	}

	/**
	 * A write before the first migration leaves the legacy folder alone, so the move still happens afterwards.
	 */
	public function testWriteBeforeMigrationDoesNotBlockTheMove() {
		list( $id, $hash ) = $this->create_legacy_attachment();

		$legacy_path = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		$this->storage->prepare_for_write();
		imagify_backup_dir_is_writable();

		$this->assertFalse( get_option( Storage::DIR_OPTION ) );
		$this->assertSame( [], glob( $this->storage->get_uploads_root() . 'imagify-backup-*' ) );
		$this->assertSame( $legacy_path, ( new WP( $id ) )->get_media()->get_raw_backup_path() );

		$this->assertSame( 'moved', $this->storage->migrate() );
		$this->assertStringContainsString( $this->storage->get_dir_name(), ( new WP( $id ) )->get_media()->get_raw_backup_path() );
		$this->assertDirectoryDoesNotExist( $this->storage->get_legacy_root() );
		$this->assertRestoreWorks( $id, $hash );
	}

	/**
	 * The path is resolved against the new folder in the request that moved it.
	 */
	public function testPathChangesInTheSameRequest() {
		list( $id ) = $this->create_legacy_attachment();

		$before = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		$this->storage->migrate();

		$after = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		$this->assertStringStartsWith( $this->storage->get_legacy_root(), $before );
		$this->assertStringStartsNotWith( $this->storage->get_legacy_root(), $after );
		$this->assertStringContainsString( $this->storage->get_dir_name(), $after );
	}

	/**
	 * When the folder cannot be moved, old backups are read from the legacy folder and new ones go to the dedicated folder.
	 */
	public function testNewBackupsGoToDedicatedFolderWhenMoveFails() {
		list( $old_id, $hash ) = $this->create_legacy_attachment();

		// A dedicated folder holding files blocks the rename.
		$name = Storage::DIR_PREFIX . 'blockedfolder';

		wp_mkdir_p( $this->storage->get_uploads_root() . $name );
		file_put_contents( $this->storage->get_uploads_root() . $name . '/keep.txt', 'x' );
		update_option( Storage::DIR_OPTION, $name );
		$this->storage->reset();

		$this->assertSame( 'fallback', $this->storage->migrate() );
		$this->assertSame( 'target_exists', $this->storage->get_state()['code'] );
		$this->assertDirectoryExists( $this->storage->get_legacy_root() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $this->storage->get_legacy_root() ) );

		$new_id     = $this->create_image_attachment();
		$new_media  = ( new WP( $new_id ) )->get_media();
		$source     = $new_media->get_raw_original_path();
		$new_backup = $new_media->get_raw_backup_path();

		$this->assertStringStartsWith( $this->storage->get_uploads_root() . $name . '/', $new_backup );
		$this->assertTrue( ( new File( $source ) )->backup( $new_backup, $source ) );
		$this->assertFileExists( $new_backup );
		$this->assertTrue( $new_media->has_backup() );
		$this->assertStringStartsWith( $this->storage->get_legacy_root(), ( new WP( $old_id ) )->get_media()->get_backup_path() );
		$this->assertRestoreWorks( $old_id, $hash );
	}

	/**
	 * The legacy folder is only read when the new path has no file.
	 */
	public function testNewPathWinsWhenBothFilesExist() {
		list( $id ) = $this->create_legacy_attachment();

		$legacy_path = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		// A failed move is what allows a dedicated folder next to the legacy one.
		update_option( Storage::STATE_OPTION, [ 'state' => 'fallback', 'code' => 'rename_failed' ] );
		$this->storage->prepare_for_write();

		$media = ( new WP( $id ) )->get_media();

		// Reads fall back to the legacy folder while the new one has no such file.
		$this->assertSame( $legacy_path, $media->get_raw_backup_path() );

		$new_path = str_replace( $this->storage->get_legacy_root(), $this->storage->get_root(), $legacy_path );

		wp_mkdir_p( dirname( $new_path ) );
		copy( $legacy_path, $new_path );

		$this->assertSame( $new_path, $media->get_raw_backup_path() );
	}

	/**
	 * On a fresh install nothing is created before the first write.
	 */
	public function testFreshInstallGetsDedicatedFolderOnFirstWrite() {
		$id = $this->create_image_attachment();

		$this->assertSame( 'fresh', $this->storage->migrate() );
		$this->assertFalse( get_option( Storage::DIR_OPTION ) );
		$this->assertStringStartsWith( $this->storage->get_legacy_root(), ( new WP( $id ) )->get_media()->get_raw_backup_path() );
		$this->assertDirectoryDoesNotExist( $this->storage->get_legacy_root() );

		$this->storage->prepare_for_write();

		$name = $this->storage->get_dir_name();

		$this->assertNotSame( '', $name );
		$this->assertDirectoryExists( $this->storage->get_uploads_root() . $name );
		$this->assertStringStartsWith( $this->storage->get_uploads_root() . $name . '/', ( new WP( $id ) )->get_media()->get_raw_backup_path() );
	}

	/**
	 * Reinstalling keeps the folder name option: the backups stay reachable and nothing is moved again.
	 */
	public function testReinstallKeepsBackupsReachable() {
		list( $id, $hash ) = $this->create_legacy_attachment();

		$this->storage->migrate();

		$name = $this->storage->get_dir_name();

		// The uninstall removes the state option and keeps the folder name option.
		delete_option( Storage::STATE_OPTION );
		delete_transient( Storage::LOCK_TRANSIENT );
		$this->storage->reset();

		$this->assertFalse( $this->storage->is_current() );
		$this->assertSame( 'moved', $this->storage->migrate() );
		$this->assertSame( $name, $this->storage->get_dir_name() );
		$this->assertRestoreWorks( $id, $hash );
	}

	/**
	 * Without the options, the folder is found again and stored explicitly.
	 */
	public function testLostOptionsAreRediscovered() {
		list( $id, $hash ) = $this->create_legacy_attachment();

		$this->storage->migrate();

		$name = $this->storage->get_dir_name();

		$this->clean_state();

		$this->assertSame( '', $this->storage->get_dir_name() );
		$this->assertSame( 'moved', $this->storage->migrate() );
		$this->assertSame( $name, get_option( Storage::DIR_OPTION ) );
		$this->assertRestoreWorks( $id, $hash );
	}

	/**
	 * A customized folder keeps being used for writes.
	 */
	public function testFilteredFolderKeepsBeingUsed() {
		$filtered = $this->storage->get_uploads_root() . 'imagify-lab-filtered/';

		add_filter(
			'imagify_backup_directory',
			function () use ( $filtered ) {
				return $filtered;
			}
		);

		$this->storage->prepare_for_write();

		$id = $this->create_image_attachment();

		$this->assertFalse( get_option( Storage::DIR_OPTION ) );
		$this->assertStringStartsWith( $filtered, ( new WP( $id ) )->get_media()->get_raw_backup_path() );
	}

	/**
	 * The kill switch keeps writes in the legacy folder.
	 */
	public function testKillSwitchKeepsLegacyFolder() {
		add_filter( 'imagify_backup_folder_move', '__return_false' );

		$this->storage->prepare_for_write();

		$id = $this->create_image_attachment();

		$this->assertFalse( get_option( Storage::DIR_OPTION ) );
		$this->assertStringStartsWith( $this->storage->get_legacy_root(), ( new WP( $id ) )->get_media()->get_raw_backup_path() );
	}
}
