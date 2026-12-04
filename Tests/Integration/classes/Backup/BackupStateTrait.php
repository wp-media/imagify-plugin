<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\Storage;

/**
 * Keeps the backup storage state of a test from carrying over to the next one.
 *
 * The storage caches its roots in memory while the options it reads are rolled back with the database
 * transaction of each test, so the caches must be cleared around every test, after the rollback too.
 * The dedicated backup folders a test creates are removed with it.
 */
trait BackupStateTrait {

	/**
	 * Dedicated backup folders of the uploads directory when the test started.
	 *
	 * @var string[]
	 */
	private $dedicated_folders_before = [];

	/**
	 * Get the storage service of the container.
	 *
	 * @return Storage
	 */
	private function get_storage(): Storage {
		return apply_filters( 'imagify_container', null )->get( Storage::class );
	}

	/**
	 * Clear the storage options, the lock and the in-memory caches, and remember the dedicated folders.
	 *
	 * @return void
	 */
	private function set_up_backup_state(): void {
		$this->dedicated_folders_before = $this->list_dedicated_folders();

		delete_option( Storage::STATE_OPTION );
		delete_option( Storage::DIR_OPTION );
		delete_transient( Storage::LOCK_TRANSIENT );
		$this->reset_backup_caches();
	}

	/**
	 * Remove the dedicated folders created by the test and clear the caches.
	 *
	 * Call it before the parent tear down, then `reset_backup_caches()` after it: the database rollback of the
	 * parent restores the options the caches were built from.
	 *
	 * @return void
	 */
	private function tear_down_backup_state(): void {
		foreach ( array_diff( $this->list_dedicated_folders(), $this->dedicated_folders_before ) as $dir ) {
			imagify_get_filesystem()->delete( $dir, true );
		}

		$this->reset_backup_caches();
	}

	/**
	 * Clear the in-memory caches of the storage.
	 *
	 * @return void
	 */
	private function reset_backup_caches(): void {
		$this->get_storage()->reset();
	}

	/**
	 * Remove the legacy and the dedicated backup folders of the uploads directory.
	 *
	 * @return void
	 */
	private function remove_backup_folders(): void {
		$filesystem = imagify_get_filesystem();

		$filesystem->delete( $this->get_storage()->get_legacy_root(), true );

		foreach ( $this->list_dedicated_folders() as $dir ) {
			$filesystem->delete( $dir, true );
		}
	}

	/**
	 * List the dedicated backup folders of the uploads directory.
	 *
	 * @return string[]
	 */
	private function list_dedicated_folders(): array {
		return (array) glob( $this->get_storage()->get_uploads_root() . Storage::DIR_PREFIX . '*', GLOB_ONLYDIR );
	}
}
