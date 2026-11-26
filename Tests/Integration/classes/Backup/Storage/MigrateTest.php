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

		$this->base   = trailingslashit( get_temp_dir() ) . 'storage-fixture-' . uniqid() . '/';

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
	 * Both roots get the rules, and the version advances.
	 */
	public function testAppliesRulesToBothRootsAndAdvancesVersion() {
		$legacy  = $this->make_root( 'backup' );
		$custom  = $this->make_root( 'custom' );
		$storage = new StorageDouble( $legacy, $custom );
		$rules   = new FolderRules();

		$this->assertFalse( $storage->is_current() );
		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertTrue( $rules->has_rules( $legacy ) );
		$this->assertTrue( $rules->has_rules( $custom ) );
		$this->assertTrue( $storage->is_current() );
		$this->assertSame( 'not_moved', $storage->get_state()['code'] );
	}

	/**
	 * With no folder to protect, the run is terminal and nothing is created.
	 */
	public function testFreshInstallCreatesNothing() {
		$storage = new StorageDouble( $this->base . 'backup/', $this->base . 'custom/' );

		$this->assertSame( 'fresh', $storage->migrate() );
		$this->assertTrue( $storage->is_current() );
		$this->assertDirectoryDoesNotExist( $this->base . 'backup' );
		$this->assertDirectoryDoesNotExist( $this->base . 'custom' );
	}

	/**
	 * The kill switch skips any reorganization but keeps the rules.
	 */
	public function testKillSwitchStillWritesRules() {
		add_filter( 'imagify_backup_folder_move', '__return_false' );

		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $legacy, $this->base . 'custom/' );

		$this->assertSame( 'disabled', $storage->migrate() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertTrue( $storage->is_current() );
	}

	/**
	 * A customized folder only gets the rules.
	 */
	public function testFilteredFolderGetsRules() {
		$legacy   = $this->make_root( 'backup' );
		$filtered = $this->make_root( 'elsewhere' );
		$storage  = new StorageDouble( $legacy, $this->base . 'custom/' );

		add_filter(
			'imagify_backup_directory',
			function () use ( $filtered ) {
				return $filtered;
			}
		);

		$this->assertSame( 'filtered', $storage->migrate() );
		$this->assertTrue( ( new FolderRules() )->has_rules( $filtered ) );
		$this->assertFalse( ( new FolderRules() )->has_rules( $legacy ) );
	}

	/**
	 * When the rules cannot be written, the version does not advance and the lock delays the retry.
	 */
	public function testVersionDoesNotAdvanceWhenRulesCannotBeWritten() {
		$legacy = $this->make_root( 'backup' );

		mkdir( $legacy . '.htaccess' ); // A folder where the file should be.

		$storage = new StorageDouble( $legacy, $this->base . 'custom/' );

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
		$storage = new StorageDouble( $legacy, $this->base . 'custom/' );

		set_transient( Storage::LOCK_TRANSIENT, time(), Storage::LOCK_TTL );

		$this->assertSame( 'pending', $storage->migrate() );
		$this->assertFalse( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertFalse( $storage->is_current() );
		$this->assertFalse( get_option( Storage::STATE_OPTION ) );
	}

	/**
	 * An expired lock does not block.
	 */
	public function testExpiredLockDoesNotBlock() {
		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $legacy, $this->base . 'custom/' );

		set_transient( Storage::LOCK_TRANSIENT, time() - Storage::LOCK_TTL - 1, Storage::LOCK_TTL );

		$this->assertSame( 'fallback', $storage->migrate() );
		$this->assertTrue( $storage->is_current() );
	}

	/**
	 * The rules are ensured for the root containing a path, and error paths are neutral.
	 */
	public function testEnsuresRulesForPathAndBuildsNeutralPath() {
		$legacy  = $this->make_root( 'backup' );
		$storage = new StorageDouble( $legacy, $this->base . 'custom/' );

		wp_mkdir_p( $legacy . '2026/11' );

		$storage->ensure_rules_for_path( $legacy . '2026/11/x.jpg' );

		$this->assertTrue( ( new FolderRules() )->has_rules( $legacy ) );
		$this->assertSame( 'backup/2026/11/x.jpg', $storage->get_neutral_path( $legacy . '2026/11/x.jpg' ) );
		$this->assertSame( 'backup/y.jpg', $storage->get_neutral_path( '/somewhere/else/y.jpg' ) );
	}
}
