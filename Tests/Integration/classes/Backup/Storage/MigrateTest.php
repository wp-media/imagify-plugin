<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::migrate().
 *
 * @covers \Imagify\Backup\Storage
 * @group  Backup
 */
class MigrateTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Parent folder of the fixtures.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Creates the fixtures folder.
	 */
	public function set_up() {
		parent::set_up();

		$this->base   = trailingslashit( wp_upload_dir()['basedir'] ) . 'storage-fixture-' . uniqid() . '/';

		wp_mkdir_p( $this->base );
		delete_option( Storage::STATE_OPTION );
		delete_transient( Storage::LOCK_TRANSIENT );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		imagify_get_filesystem()->delete( $this->base, true );
		delete_option( Storage::STATE_OPTION );
		delete_transient( Storage::LOCK_TRANSIENT );
		remove_all_filters( 'imagify_backup_folder_move' );
		remove_all_filters( 'imagify_backup_directory' );

		parent::tear_down();
	}

	/**
	 * Creates a root folder.
	 *
	 * @param string $name Folder name.
	 *
	 * @return string Path with a trailing slash.
	 */
	private function make_root( string $name ): string {
		wp_mkdir_p( $this->base . $name );

		return $this->base . $name . '/';
	}

	/**
	 * Lists the dedicated folders in the fixtures.
	 *
	 * @return string[]
	 */
	private function dedicated_dirs(): array {
		return glob( $this->base . 'imagify-backup-*', GLOB_ONLYDIR );
	}

	/**
	 * The legacy folder is renamed to the dedicated one, which stays traversable and keeps its files.
	 */
	public function testMovesLegacyRootToDedicatedFolder() {
		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		wp_mkdir_p( $legacy . '2026/11' );
		file_put_contents( $legacy . '2026/11/x.jpg', 'original' );

		$this->assertFalse( $storage->is_current() );
		$this->assertSame( 'moved', $storage->migrate() );

		$name   = $storage->get_dir_name();
		$target = $this->base . $name . '/';

		$this->assertStringStartsWith( 'imagify-backup-', $name );
		$this->assertDirectoryDoesNotExist( $legacy );
		$this->assertNotSame( 0, fileperms( $target ) & 0111, 'The folder must stay traversable.' );
		$this->assertSame( 'original', file_get_contents( $target . '2026/11/x.jpg' ) );
		$this->assertTrue( ( new FolderRules() )->has_rules( $target ) );
		$this->assertSame( $target, $storage->get_root() );
		$this->assertTrue( $storage->is_current() );
		$this->assertSame( 'moved', $storage->get_state()['state'] );
	}

	/**
	 * A failed rename keeps the legacy tree with its rules, and new backups get a dedicated folder.
	 */
	public function testFailedRenameKeepsLegacyAndCreatesDedicatedFolder() {
		$legacy                = $this->make_root( 'backup' );
		$custom                = $this->make_root( 'custom' );
		$storage               = new StorageDouble( $this->base, $custom );
		$storage->rename_fails = true;
		$failures              = 0;

		add_action(
			'imagify_backup_folder_move_failed',
			function ( $code ) use ( &$failures ) {
				$this->assertSame( 'rename_failed', $code );
				++$failures;
			}
		);

		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertSame( 'rename_failed', $storage->get_state()['code'] );
		$this->assertSame( 1, $failures );
		$this->assertTrue( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertTrue( ( new FolderRules() )->has_rules( $custom ) );
		$this->assertCount( 1, $this->dedicated_dirs() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $this->dedicated_dirs()[0] ) );
		$this->assertSame( basename( $this->dedicated_dirs()[0] ), $storage->get_dir_name() );
		$this->assertTrue( $storage->has_legacy_fallback() );
		$this->assertTrue( $storage->is_current() );

		remove_all_actions( 'imagify_backup_folder_move_failed' );
	}

	/**
	 * An existing dedicated folder with content is never merged nor overwritten.
	 */
	public function testExistingDedicatedFolderIsNotMerged() {
		$legacy = $this->make_root( 'backup' );
		$target = $this->make_root( 'imagify-backup-abc123' );

		file_put_contents( $legacy . 'old.jpg', 'old' );
		file_put_contents( $target . 'new.jpg', 'new' );
		update_option( Storage::DIR_OPTION, 'imagify-backup-abc123' );

		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertSame( 'target_exists', $storage->get_state()['code'] );
		$this->assertSame( 'old', file_get_contents( $legacy . 'old.jpg' ) );
		$this->assertSame( 'new', file_get_contents( $target . 'new.jpg' ) );
		$this->assertTrue( ( new FolderRules() )->has_rules( $legacy ) );
	}

	/**
	 * A dedicated folder holding only the files Imagify puts in a new one is replaced by the move.
	 */
	public function testPlaceholderDedicatedFolderIsReplacedByTheMove() {
		$legacy = $this->make_root( 'backup' );
		$target = $this->make_root( 'imagify-backup-abc123' );

		file_put_contents( $legacy . 'old.jpg', 'old' );
		( new FolderRules() )->write( $target );
		update_option( Storage::DIR_OPTION, 'imagify-backup-abc123' );

		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$this->assertSame( 'moved', $storage->migrate() );
		$this->assertSame( 'old', file_get_contents( $target . 'old.jpg' ) );
		$this->assertDirectoryDoesNotExist( $legacy );
	}

	/**
	 * A stream wrapper location is never renamed.
	 */
	public function testStreamLocationIsNotMoved() {
		$storage = new class( 'php://memory/', $this->base . 'custom/' ) extends StorageDouble {
			/**
			 * Pretend the legacy folder exists.
			 *
			 * @return bool
			 */
			public function has_legacy_root(): bool {
				return true;
			}
		};

		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertSame( 'stream', $storage->get_state()['code'] );
		$this->assertSame( '', $storage->get_dir_name() );
	}

	/**
	 * The real rename fails quietly.
	 */
	public function testRealRenameFailureIsQuiet() {
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$this->assertFalse( $storage->real_rename( $this->base . 'missing', $this->base . 'target' ) );
	}

	/**
	 * With no folder to protect, the run is terminal and nothing is created.
	 */
	public function testFreshInstallCreatesNothing() {
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$this->assertSame( 'fresh', $storage->migrate() );
		$this->assertTrue( $storage->is_current() );
		$this->assertDirectoryDoesNotExist( $this->base . 'backup' );
		$this->assertDirectoryDoesNotExist( $this->base . 'custom' );
		$this->assertSame( [], $this->dedicated_dirs() );
		$this->assertFalse( get_option( Storage::DIR_OPTION ) );
		$this->assertSame( $this->base . 'backup/', $storage->get_root() );
	}

	/**
	 * The dedicated folder is only created by the first write.
	 */
	public function testDedicatedFolderIsCreatedByTheFirstWrite() {
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$storage->migrate();
		$this->assertSame( $this->base . 'backup/', $storage->get_root() );

		$storage->prepare_for_write();

		$this->assertCount( 1, $this->dedicated_dirs() );
		$this->assertSame( $this->dedicated_dirs()[0] . '/', $storage->get_root() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $this->dedicated_dirs()[0] ) );

		$name = $storage->get_dir_name();
		$storage->prepare_for_write();

		$this->assertSame( $name, $storage->get_dir_name() );
		$this->assertCount( 1, $this->dedicated_dirs() );
	}

	/**
	 * The kill switch skips any reorganization but keeps the rules, and writes stay in the legacy folder.
	 */
	public function testKillSwitchStillWritesRules() {
		add_filter( 'imagify_backup_folder_move', '__return_false' );

		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$this->assertSame( 'disabled', $storage->migrate() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertTrue( $storage->is_current() );

		$storage->prepare_for_write();

		$this->assertSame( [], $this->dedicated_dirs() );
		$this->assertSame( $legacy, $storage->get_root() );
	}

	/**
	 * A customized folder only gets the rules, and writes stay there.
	 */
	public function testFilteredFolderGetsRules() {
		$legacy   = $this->make_root( 'backup' );
		$filtered = $this->make_root( 'elsewhere' );
		$storage  = new StorageDouble( $this->base, $this->base . 'custom/' );

		add_filter(
			'imagify_backup_directory',
			function () use ( $filtered ) {
				return $filtered;
			}
		);

		$this->assertSame( 'filtered', $storage->migrate() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $filtered ) );
		$this->assertFalse( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertDirectoryExists( $legacy );

		$storage->prepare_for_write();

		$this->assertSame( [], $this->dedicated_dirs() );
	}

	/**
	 * When the rules cannot be written, the version does not advance and the lock delays the retry.
	 */
	public function testVersionDoesNotAdvanceWhenRulesCannotBeWritten() {
		$legacy = $this->make_root( 'backup' );

		mkdir( $legacy . '.htaccess' ); // A folder where the file should be.

		$storage               = new StorageDouble( $this->base, $this->base . 'custom/' );
		$storage->rename_fails = true;

		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertFalse( $storage->is_current() );
		$this->assertSame( 'rules_failed', $storage->get_state()['code'] );

		$this->assertSame( 'pending', $storage->migrate() );
		$this->assertFalse( $storage->is_current() );

		// Once the obstacle is gone and the lock expired, the run completes.
		rmdir( $legacy . '.htaccess' );
		delete_transient( Storage::LOCK_TRANSIENT );

		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertTrue( $storage->is_current() );
	}

	/**
	 * A held lock gives a pending outcome, with no write and no version change.
	 */
	public function testHeldLockIsPending() {
		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		set_transient( Storage::LOCK_TRANSIENT, time(), Storage::LOCK_TTL );

		$this->assertSame( 'pending', $storage->migrate() );
		$this->assertFalse( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertFalse( $storage->is_current() );
		$this->assertFalse( get_option( Storage::STATE_OPTION ) );
		$this->assertDirectoryExists( $legacy );
	}

	/**
	 * An expired lock does not block.
	 */
	public function testExpiredLockDoesNotBlock() {
		$this->make_root( 'backup' );

		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		set_transient( Storage::LOCK_TRANSIENT, time() - Storage::LOCK_TTL - 1, Storage::LOCK_TTL );

		$this->assertSame( 'moved', $storage->migrate() );
		$this->assertTrue( $storage->is_current() );
	}

	/**
	 * A folder left by a previous install is found again and stored explicitly, rules first, then lexical order.
	 */
	public function testRediscoversDedicatedFolder() {
		$this->make_root( 'imagify-backup-bbb' );
		$ruled = $this->make_root( 'imagify-backup-ccc' );
		$this->make_root( 'imagify-backup-aaa' );

		( new FolderRules() )->write( $ruled );

		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$this->assertSame( 'moved', $storage->migrate() );
		$this->assertSame( 'imagify-backup-ccc', get_option( Storage::DIR_OPTION ) );
	}

	/**
	 * Without the rules marker anywhere, the lexical order decides.
	 */
	public function testRediscoveryFallsBackToLexicalOrder() {
		$this->make_root( 'imagify-backup-bbb' );
		$this->make_root( 'imagify-backup-aaa' );

		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		$storage->migrate();

		$this->assertSame( 'imagify-backup-aaa', get_option( Storage::DIR_OPTION ) );
	}

	/**
	 * The rules are ensured for the root containing a path, and error paths are neutral.
	 */
	public function testEnsuresRulesForPathAndBuildsNeutralPath() {
		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		wp_mkdir_p( $legacy . '2026/11' );

		$storage->ensure_rules_for_path( $legacy . '2026/11/x.jpg' );

		$this->assertTrue( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertSame( 'backup/2026/11/x.jpg', $storage->get_neutral_path( $legacy . '2026/11/x.jpg' ) );
		$this->assertSame( 'backup/y.jpg', $storage->get_neutral_path( '/somewhere/else/y.jpg' ) );
	}
}
