<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\NetworkUpkeep;

use Imagify\Backup\FolderRules;
use Imagify\Backup\NetworkUpkeep;
use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\NetworkUpkeepDouble;
use Imagify\Tests\Integration\classes\Backup\NetworkUpkeepStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\NetworkUpkeep::run_batch(), on sites of the test network.
 *
 * @covers \Imagify\Backup\NetworkUpkeep::run_batch
 *
 * @group  Backup
 */
class RunBatchTest extends TestCase {
	use NetworkUpkeepStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Uploads folders created for the sites of the test.
	 *
	 * @var string[]
	 */
	private $site_folders = [];

	/**
	 * Clears the state.
	 */
	public function set_up() {
		parent::set_up();

		$this->reset_network_upkeep_state();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		if ( is_multisite() && ms_is_switched() ) {
			restore_current_blog();
		}

		foreach ( $this->site_folders as $folder ) {
			imagify_get_filesystem()->delete( $folder, true );
		}

		$this->site_folders = [];

		remove_all_filters( 'imagify_backup_network_batch_size' );
		$this->reset_network_upkeep_state();

		parent::tear_down();
	}

	/**
	 * Tests that a batch brings the sites up to date, and then enqueues the next batch or records the pass as done.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldRunTheUpkeepOfEverySiteOfTheBatch( $config, $expected ) {
		if ( 'single' === $config['site'] ) {
			$this->skipUnlessSite( 'single' );
		} elseif ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite site only.' );
		}

		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		// The main site is part of every batch: mark it up to date so its real uploads folder is left alone.
		update_option( Storage::STATE_OPTION, [ 'version' => Storage::VERSION, 'state' => 'fresh' ] );

		$sites = [];

		foreach ( $config['sites'] as $site_config ) {
			$sites[] = $this->create_site( $site_config );
		}

		$size = $config['batch_size'];

		if ( null !== $config['marker'] ) {
			update_site_option( NetworkUpkeep::OPTION, $config['marker'] );
		}

		$last_id = 0;

		if ( 'site_0' === $config['last_id'] ) {
			$last_id = $sites[0];
		} elseif ( 'before_site_0' === $config['last_id'] ) {
			$last_id = $sites[0] - 1;
		}

		add_filter(
			'imagify_backup_network_batch_size',
			static function () use ( $size ) {
				return $size;
			}
		);

		$storage                = new Storage( new FolderRules() );
		$upkeep                 = new NetworkUpkeepDouble( $storage );
		$upkeep->network_active = $config['network_active'];

		if ( $config['on_sub_site'] ) {
			switch_to_blog( $sites[0] );
		}

		// A cached site query would give the second batch the IDs of the first one.
		if ( is_multisite() ) {
			get_sites(
				[
					'fields'  => 'ids',
					'number'  => $size,
					'orderby' => 'id',
					'order'   => 'ASC',
				]
			);
		}

		$upkeep->run_batch( $last_id, $config['unfinished'] );

		if ( $config['second_run'] ) {
			$batches = $this->get_pending_batches();

			$this->assertCount( 1, $batches );
			$this->reset_network_upkeep_state();

			$upkeep->run_batch( ...array_values( $batches[0] ) );
		}

		if ( $config['on_sub_site'] ) {
			restore_current_blog();
		}

		foreach ( $sites as $index => $site_id ) {
			$this->assertSiteState( $site_id, $expected['sites'][ $index ] );
		}

		$next = [];

		if ( null !== $expected['next'] ) {
			$next_last_id = $expected['next']['last_id'];

			if ( 'lowest' === $next_last_id ) {
				$next_last_id = min( get_sites( [ 'fields' => 'ids' ] ) );
			} elseif ( 'site_0' === $next_last_id ) {
				$next_last_id = $sites[0];
			} elseif ( 'site_1' === $next_last_id ) {
				$next_last_id = $sites[1];
			}

			$next = [
				[
					'last_id'    => (int) $next_last_id,
					'unfinished' => $expected['next']['unfinished'],
				],
			];
		}

		$this->assertSame( $next, $this->get_pending_batches() );
		$this->assertSame( $expected['done'], $upkeep->is_done() );

		if ( isset( $expected['marker'] ) ) {
			$marker = $upkeep->get_marker();

			$this->assertSame( $expected['marker']['attempts'], $marker['attempts'] );
			$this->assertSame( $expected['marker']['failed'], $marker['failed'] );
		}
	}

	/**
	 * Creates a site, and its folders and options.
	 *
	 * @param array $config Site configuration.
	 *
	 * @return int Site ID.
	 */
	private function create_site( array $config ): int {
		$site_id = (int) self::factory()->blog->create();

		if ( ! empty( $config['archived'] ) ) {
			update_blog_status( $site_id, 'archived', 1 );
		}

		switch_to_blog( $site_id );

		$this->site_folders[] = trailingslashit( imagify_get_filesystem()->get_upload_basedir( true ) );

		if ( $config['active'] ) {
			update_option( 'active_plugins', [ plugin_basename( IMAGIFY_FILE ) ] );
		}

		if ( $config['current'] ) {
			update_option( Storage::STATE_OPTION, [ 'version' => Storage::VERSION, 'state' => 'fresh' ] );
		}

		if ( $config['locked'] ) {
			set_transient( Storage::LOCK_TRANSIENT, time(), Storage::LOCK_TTL );
		}

		if ( $config['legacy'] ) {
			$legacy = trailingslashit( imagify_get_filesystem()->get_upload_basedir( true ) ) . 'backup/';

			wp_mkdir_p( $legacy . '2026/11/' );
			file_put_contents( $legacy . '2026/11/photo.jpg', 'original-' . $site_id ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		restore_current_blog();

		return $site_id;
	}

	/**
	 * Checks the folders and the stored state of a site.
	 *
	 * @param int   $site_id  Site ID.
	 * @param array $expected Expected state: 'state' is the stored outcome, 'moved' tells if the legacy folder went to a dedicated one.
	 */
	private function assertSiteState( int $site_id, array $expected ): void {
		switch_to_blog( $site_id );

		$storage = new Storage( new FolderRules() );
		$uploads = $storage->get_uploads_root();
		$legacy  = $uploads . 'backup/';
		$state   = $storage->get_state()['state'];
		$names   = glob( $uploads . Storage::DIR_PREFIX . '*', GLOB_ONLYDIR );

		$this->assertSame( $expected['state'], $state );

		if ( $expected['moved'] ) {
			$this->assertDirectoryDoesNotExist( $legacy );
			$this->assertCount( 1, $names );
			$this->assertSame( 'original-' . $site_id, file_get_contents( $names[0] . '/2026/11/photo.jpg' ) );
			$this->assertTrue( ( new FolderRules() )->has_rules( $names[0] . '/' ) );
		} else {
			$this->assertSame( [], $names );
			$this->assertSame( $expected['legacy_kept'], is_dir( $legacy ) );
			$this->assertFalse( ( new FolderRules() )->has_rules( $legacy ) );
		}

		restore_current_blog();
	}
}
