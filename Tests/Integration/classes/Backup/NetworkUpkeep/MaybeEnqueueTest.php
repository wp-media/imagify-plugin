<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\NetworkUpkeep;

use Imagify\Backup\NetworkUpkeep;
use Imagify\Backup\RulesCheck;
use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\NetworkUpkeepStateTrait;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\NetworkUpkeep::maybe_enqueue().
 *
 * @covers \Imagify\Backup\NetworkUpkeep::maybe_enqueue
 *
 * @group  Backup
 */
class MaybeEnqueueTest extends TestCase {
	use NetworkUpkeepStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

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

		$this->reset_network_upkeep_state();

		parent::tear_down();
	}

	/**
	 * Tests that the pass is enqueued from the main site only, once, and while it is not done.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldEnqueueTheFirstBatchOnTheMainSiteOnly( $config, $expected ) {
		if ( 'single' === $config['site'] ) {
			$this->skipUnlessSite( 'single' );
		} elseif ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite site only.' );
		}

		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		if ( null !== $config['marker'] ) {
			update_site_option( NetworkUpkeep::OPTION, $config['marker'] );
		}

		$storage = new StorageDouble( '/nonexistent-a/', '/nonexistent-b/' );
		$upkeep  = new NetworkUpkeep( $storage, new RulesCheck( $storage ) );

		if ( $config['on_sub_site'] ) {
			switch_to_blog( self::factory()->blog->create() );
		}

		for ( $i = 0; $i < $config['calls']; $i++ ) {
			$upkeep->maybe_enqueue();
		}

		if ( $config['on_sub_site'] ) {
			restore_current_blog();
		}

		$this->assertSame( $expected['batches'], $this->get_pending_batches() );
	}
}
