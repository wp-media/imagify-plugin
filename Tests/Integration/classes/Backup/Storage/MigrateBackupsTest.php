<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Storage;
use Imagify\Optimization\File;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::migrate(), against the real uploads directory and attachments.
 *
 * @covers \Imagify\Backup\Storage::migrate
 * @covers ::get_imagify_attachment_backup_path
 *
 * @group  Backup
 */
class MigrateBackupsTest extends TestCase {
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
	 * Tests that the backups of an attachment stay reachable through the steps of a scenario.
	 *
	 * Each step of the configuration is followed by the checks of the same position in the expected results.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldKeepTheBackupsReachable( $config, $expected ) {
		list( $id, $hash ) = $this->create_legacy_attachment();

		$initial_path = $this->get_backup_path( $id );
		$names        = [];

		if ( $config['blocked_dedicated_folder'] ) {
			$this->block_dedicated_folder();
		}

		foreach ( $config['steps'] as $index => $step ) {
			$checks = $expected['steps'][ $index ];

			if ( isset( $checks['before'] ) ) {
				$this->assertStep( $checks['before'], $id, $hash, $initial_path, $names );
			}

			$result = $this->run_step( $step );

			if ( isset( $checks['result'] ) ) {
				$this->assertSame( $checks['result'], $result );
			}

			$this->assertStep( $checks, $id, $hash, $initial_path, $names );

			if ( '' !== $this->storage->get_dir_name() ) {
				$names[] = $this->storage->get_dir_name();
			}
		}

		if ( $expected['new_backup_in_dedicated_folder'] ) {
			$this->assertNewBackupInDedicatedFolder( $id, $hash );
		}
	}

	/**
	 * Runs a step.
	 *
	 * @param array $step Step configuration: 'migrate', 'write', 'reinstall' or 'lose_options'.
	 *
	 * @return string|null The outcome of migrate(), null for the other steps.
	 */
	private function run_step( array $step ): ?string {
		switch ( $step['action'] ) {
			case 'migrate':
				return $this->storage->migrate();

			case 'write':
				$this->storage->prepare_for_write();
				imagify_backup_dir_is_writable();
				break;

			case 'reinstall':
				// The uninstall removes the state option and keeps the folder name option.
				delete_option( Storage::STATE_OPTION );
				delete_transient( Storage::LOCK_TRANSIENT );
				$this->storage->reset();
				break;

			case 'lose_options':
				delete_option( Storage::STATE_OPTION );
				delete_option( Storage::DIR_OPTION );
				delete_transient( Storage::LOCK_TRANSIENT );
				$this->storage->reset();
				break;
		}

		return null;
	}

	/**
	 * Makes a dedicated folder holding files block the rename.
	 */
	private function block_dedicated_folder(): void {
		$name = Storage::DIR_PREFIX . 'blockedfolder';

		wp_mkdir_p( $this->storage->get_uploads_root() . $name );
		file_put_contents( $this->storage->get_uploads_root() . $name . '/keep.txt', 'x' );
		update_option( Storage::DIR_OPTION, $name );
		$this->storage->reset();
	}

	/**
	 * Asserts the state of the storage and the backup of the attachment.
	 *
	 * @param array    $checks       Expected results.
	 * @param int      $id           Attachment ID.
	 * @param string   $hash         SHA-256 of the original.
	 * @param string   $initial_path Backup path of the attachment before any step.
	 * @param string[] $names        Names of the dedicated folder after the previous steps.
	 */
	private function assertStep( array $checks, int $id, string $hash, string $initial_path, array $names ): void {
		$path = $this->get_backup_path( $id );

		if ( isset( $checks['state_code'] ) ) {
			$this->assertSame( $checks['state_code'], $this->storage->get_state()['code'] );
		}

		if ( isset( $checks['is_current'] ) ) {
			$this->assertSame( $checks['is_current'], $this->storage->is_current() );
		}

		if ( isset( $checks['legacy_root_exists'] ) ) {
			$this->assertSame( $checks['legacy_root_exists'], is_dir( $this->storage->get_legacy_root() ) );
		}

		if ( isset( $checks['legacy_root_has_rules'] ) ) {
			$this->assertSame( $checks['legacy_root_has_rules'], ( new FolderRules() )->has_rules( $this->storage->get_legacy_root() ) );
		}

		if ( isset( $checks['dir_option'] ) ) {
			$this->assertSame( $checks['dir_option'], get_option( Storage::DIR_OPTION ) );
		}

		if ( isset( $checks['dedicated_count'] ) ) {
			$this->assertCount( $checks['dedicated_count'], (array) glob( $this->storage->get_uploads_root() . 'imagify-backup-*' ) );
		}

		if ( isset( $checks['dir_name'] ) ) {
			$this->assertSame( $checks['dir_name'], $this->storage->get_dir_name() );
		}

		if ( ! empty( $checks['dir_name_unchanged'] ) ) {
			$this->assertSame( $names[0], $this->storage->get_dir_name() );
		}

		if ( ! empty( $checks['dir_option_unchanged'] ) ) {
			$this->assertSame( $names[0], get_option( Storage::DIR_OPTION ) );
		}

		if ( ! empty( $checks['root_traversable'] ) ) {
			$this->assertNotSame( 0, fileperms( $this->get_dedicated_root() ) & 0111, 'The folder must stay traversable.' );
		}

		if ( ! empty( $checks['root_has_rules'] ) ) {
			$this->assertTrue( ( new FolderRules() )->has_rules( $this->get_dedicated_root() ) );
		}

		if ( isset( $checks['path_in'] ) ) {
			$this->assertPathIn( $checks['path_in'], $path, $initial_path );
		}

		if ( ! empty( $checks['path_readable'] ) ) {
			$this->assertTrue( is_readable( $path ) );
		}

		if ( ! empty( $checks['restore_works'] ) ) {
			$this->assertRestoreWorks( $id, $hash );
		}
	}

	/**
	 * Asserts where a backup path points.
	 *
	 * @param string $where        'initial' (unchanged), 'legacy' (legacy folder) or 'dedicated' (dedicated folder).
	 * @param string $path         Backup path.
	 * @param string $initial_path Backup path before any step.
	 */
	private function assertPathIn( string $where, string $path, string $initial_path ): void {
		if ( 'initial' === $where ) {
			$this->assertSame( $initial_path, $path );
		} elseif ( 'legacy' === $where ) {
			$this->assertStringStartsWith( $this->storage->get_legacy_root(), $path );
		} else {
			$this->assertStringStartsWith( $this->get_dedicated_root(), $path );
			$this->assertNotSame( $initial_path, $path );
		}
	}

	/**
	 * Asserts that a new attachment gets its backup in the dedicated folder while the old one is read from the legacy folder.
	 *
	 * @param int    $old_id Attachment ID of the one that has a legacy backup.
	 * @param string $hash   SHA-256 of the original of the old attachment.
	 */
	private function assertNewBackupInDedicatedFolder( int $old_id, string $hash ): void {
		$new_id     = $this->create_image_attachment();
		$new_media  = ( new WP( $new_id ) )->get_media();
		$source     = $new_media->get_raw_original_path();
		$new_backup = $new_media->get_raw_backup_path();

		$this->assertStringStartsWith( $this->get_dedicated_root(), $new_backup );
		$this->assertTrue( ( new File( $source ) )->backup( $new_backup, $source ) );
		$this->assertFileExists( $new_backup );
		$this->assertTrue( $new_media->has_backup() );
		$this->assertStringStartsWith( $this->storage->get_legacy_root(), ( new WP( $old_id ) )->get_media()->get_backup_path() );
		$this->assertRestoreWorks( $old_id, $hash );
	}

	/**
	 * Gets the backup path of an attachment.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return string
	 */
	private function get_backup_path( int $id ): string {
		return ( new WP( $id ) )->get_media()->get_raw_backup_path();
	}

	/**
	 * Gets the dedicated folder named by the storage, with a trailing slash.
	 *
	 * @return string
	 */
	private function get_dedicated_root(): string {
		return $this->storage->get_uploads_root() . $this->storage->get_dir_name() . '/';
	}
}
