<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Preview;
use Imagify\Backup\RulesCheck;
use Imagify\Backup\Storage;
use Imagify\Backup\Subscriber;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::migrate(), on folders of the test.
 *
 * @covers \Imagify\Backup\Storage::migrate
 *
 * @group  Backup
 */
class MigrateTest extends TestCase {
	use BackupStateTrait;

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
	 * Filters added by the test, as hook and callback pairs.
	 *
	 * @var array[]
	 */
	private $filters = [];

	/**
	 * Codes given to the move failure action.
	 *
	 * @var string[]
	 */
	private $failures = [];

	/**
	 * Creates the fixtures folder and clears the state.
	 */
	public function set_up() {
		parent::set_up();

		$this->base = trailingslashit( wp_upload_dir()['basedir'] ) . 'storage-fixture-' . uniqid() . '/';

		wp_mkdir_p( $this->base );
		$this->set_up_backup_state();

		add_action( 'imagify_backup_folder_move_failed', [ $this, 'record_failure' ] );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		imagify_get_filesystem()->delete( $this->base, true );
		remove_action( 'imagify_backup_folder_move_failed', [ $this, 'record_failure' ] );

		foreach ( $this->filters as list( $hook, $callback ) ) {
			remove_filter( $hook, $callback );
		}

		$this->filters  = [];
		$this->failures = [];

		wp_set_current_user( 0 );
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Records the code of a failed move.
	 *
	 * @param string $code Why the move failed.
	 */
	public function record_failure( $code ): void {
		$this->failures[] = $code;
	}

	/**
	 * Tests the outcome of migrate(), and of the calls that follow it, on the folders of the scenario.
	 *
	 * Each step of the configuration is followed by the checks of the same position in the expected results.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldMigrateTheBackupFolders( $config, $expected ) {
		$this->arrange( $config );

		$storage = $this->make_storage( $config['storage'] );
		$names   = [];

		foreach ( $config['steps'] as $index => $step ) {
			$checks = $expected['steps'][ $index ];

			if ( isset( $checks['before'] ) ) {
				$this->assertStorage( $checks['before'], $storage, $names );
			}

			$this->arrange_step( $step, $storage );

			if ( ! empty( $step['new_storage'] ) ) {
				$storage = $this->make_storage( array_merge( $config['storage'], $step['storage'] ?? [] ) );
			}

			if ( 'upkeep' === $step['action'] ) {
				$result = null;

				wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
				( new Subscriber( $storage, new Preview( $storage ), new RulesCheck( $storage ) ) )->maybe_run_upkeep();
			} elseif ( 'migrate' === $step['action'] ) {
				$result = $storage->migrate();

				if ( isset( $checks['result'] ) ) {
					$this->assertSame( $checks['result'], $result );
				}
			} else {
				$storage->prepare_for_write();
			}

			$this->assertStorage( $checks, $storage, $names );

			$names[] = $storage->get_dir_name();
		}
	}

	/**
	 * Creates the folders, files, options, lock and filters of a scenario.
	 *
	 * @param array $config Test configuration.
	 */
	private function arrange( array $config ): void {
		foreach ( $config['dirs'] as $dir ) {
			wp_mkdir_p( $this->base . $dir );
		}

		foreach ( $config['files'] as $path => $contents ) {
			wp_mkdir_p( dirname( $this->base . $path ) );
			file_put_contents( $this->base . $path, $contents );
		}

		foreach ( $config['obstacles'] as $path ) {
			mkdir( $this->base . $path ); // A folder where a file should be.
		}

		foreach ( $config['rules'] as $dir ) {
			( new FolderRules() )->write( $this->base . $dir . '/' );
		}

		if ( null !== $config['state_option'] ) {
			update_option( Storage::STATE_OPTION, $config['state_option'] );
		}

		if ( null !== $config['dir_option'] ) {
			update_option( Storage::DIR_OPTION, $config['dir_option'] );
		}

		if ( 'held' === $config['lock'] ) {
			set_transient( Storage::LOCK_TRANSIENT, time(), Storage::LOCK_TTL );
		} elseif ( 'expired' === $config['lock'] ) {
			set_transient( Storage::LOCK_TRANSIENT, time() - Storage::LOCK_TTL - 1, Storage::LOCK_TTL );
		}

		foreach ( $config['filters'] as $hook => $value ) {
			$value    = is_string( $value ) ? $this->resolve( $value ) : $value;
			$callback = function () use ( $value ) {
				return $value;
			};

			add_filter( $hook, $callback );

			$this->filters[] = [ $hook, $callback ];
		}
	}

	/**
	 * Applies what a step changes before it runs.
	 *
	 * @param array         $step    Step configuration.
	 * @param StorageDouble $storage The storage.
	 */
	private function arrange_step( array $step, StorageDouble $storage ): void {
		foreach ( $step['remove'] ?? [] as $path ) {
			rmdir( $this->base . $path );
		}

		foreach ( $step['create'] ?? [] as $path ) {
			wp_mkdir_p( $this->base . $path );
		}

		if ( ! empty( $step['create'] ) ) {
			$storage->reset();
		}

		if ( ! empty( $step['forget_dedicated'] ) ) {
			delete_option( Storage::DIR_OPTION );
			wp_cache_delete( 'notoptions', 'options' );

			foreach ( $this->dedicated_dirs() as $dir ) {
				imagify_get_filesystem()->delete( $dir, true );
			}
		}

		if ( ! empty( $step['release_lock'] ) ) {
			delete_transient( Storage::LOCK_TRANSIENT );
		}
	}

	/**
	 * Builds a storage on the folders of the test.
	 *
	 * @param array $options Storage configuration.
	 *
	 * @return StorageDouble
	 */
	private function make_storage( array $options ): StorageDouble {
		$uploads = isset( $options['uploads'] ) ? $this->resolve( $options['uploads'] ) : $this->base;
		$custom  = $this->base . 'custom/';

		if ( ! empty( $options['legacy_root_exists'] ) ) {
			$storage = new class( $uploads, $custom ) extends StorageDouble {
				/**
				 * Pretend the legacy folder exists.
				 *
				 * @return bool
				 */
				public function has_legacy_root(): bool {
					return true;
				}
			};
		} else {
			$storage = new StorageDouble( $uploads, $custom );
		}

		$storage->rename_fails = ! empty( $options['rename_fails'] );

		return $storage;
	}

	/**
	 * Replaces the placeholders of a path or a name.
	 *
	 * `{base}` is the fixtures folder, `{target}` the dedicated folder named by the storage, `{dedicated}` the
	 * dedicated folder found on disk and `{dedicated_name}` its name.
	 *
	 * @param string $value Value with placeholders.
	 *
	 * @return string
	 */
	private function resolve( string $value ): string {
		$dedicated = $this->dedicated_dirs()[0] ?? '';

		return str_replace(
			[ '{base}', '{target}', '{dedicated}', '{dedicated_name}' ],
			[
				$this->base,
				$this->base . get_option( Storage::DIR_OPTION, '' ) . '/',
				$dedicated,
				basename( $dedicated ),
			],
			$value
		);
	}

	/**
	 * Asserts the state of the storage and of the folders.
	 *
	 * @param array          $checks  Expected results.
	 * @param StorageDouble  $storage The storage.
	 * @param string[]       $names   Names of the dedicated folder after the previous steps.
	 */
	private function assertStorage( array $checks, StorageDouble $storage, array $names ): void {
		$rules = new FolderRules();

		if ( isset( $checks['is_current'] ) ) {
			$this->assertSame( $checks['is_current'], $storage->is_current() );
		}

		if ( isset( $checks['state'] ) ) {
			$this->assertSame( $checks['state'], $storage->get_state()['state'] );
		}

		if ( isset( $checks['state_code'] ) ) {
			$this->assertSame( $checks['state_code'], $storage->get_state()['code'] );
		}

		if ( isset( $checks['state_option'] ) ) {
			$this->assertSame( $checks['state_option'], get_option( Storage::STATE_OPTION ) );
		}

		if ( isset( $checks['dir_option'] ) ) {
			$this->assertSame( $checks['dir_option'], get_option( Storage::DIR_OPTION ) );
		}

		if ( isset( $checks['dir_name'] ) ) {
			$this->assertSame( $this->resolve( $checks['dir_name'] ), $storage->get_dir_name() );
		}

		if ( isset( $checks['dir_name_pattern'] ) ) {
			$this->assertMatchesRegularExpression( $checks['dir_name_pattern'], $storage->get_dir_name() );
		}

		if ( isset( $checks['dir_name_prefix'] ) ) {
			$this->assertStringStartsWith( $checks['dir_name_prefix'], $storage->get_dir_name() );
		}

		if ( ! empty( $checks['dir_name_unchanged'] ) ) {
			$this->assertSame( end( $names ), $storage->get_dir_name() );
		}

		if ( ! empty( $checks['dir_name_changed'] ) ) {
			$this->assertNotSame( end( $names ), $storage->get_dir_name() );
		}

		if ( isset( $checks['root'] ) ) {
			$this->assertSame( $this->resolve( $checks['root'] ), $storage->get_root() );
		}

		if ( isset( $checks['legacy_fallback'] ) ) {
			$this->assertSame( $checks['legacy_fallback'], $storage->has_legacy_fallback() );
		}

		if ( isset( $checks['move_failed'] ) ) {
			$this->assertSame( $checks['move_failed'], $this->failures );
		}

		if ( isset( $checks['dedicated_count'] ) ) {
			$this->assertCount( $checks['dedicated_count'], $this->dedicated_dirs() );
		}

		foreach ( $checks['has_rules'] ?? [] as $path => $has_rules ) {
			$this->assertSame( $has_rules, $rules->has_rules( $this->resolve( $path ) ) );
		}

		foreach ( $checks['exists'] ?? [] as $path ) {
			$this->assertFileExists( $this->resolve( $path ) );
		}

		foreach ( $checks['missing'] ?? [] as $path ) {
			$this->assertFileDoesNotExist( $this->resolve( $path ) );
		}

		foreach ( $checks['contents'] ?? [] as $path => $contents ) {
			$this->assertSame( $contents, file_get_contents( $this->resolve( $path ) ) );
		}

		if ( isset( $checks['traversable'] ) ) {
			$this->assertNotSame( 0, fileperms( $this->resolve( $checks['traversable'] ) ) & 0111, 'The folder must stay traversable.' );
		}
	}

	/**
	 * Lists the dedicated folders in the fixtures.
	 *
	 * @return string[]
	 */
	private function dedicated_dirs(): array {
		return glob( $this->base . 'imagify-backup-*', GLOB_ONLYDIR );
	}
}
