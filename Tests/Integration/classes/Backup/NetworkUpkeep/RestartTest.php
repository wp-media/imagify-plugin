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
 * Tests for \Imagify\Backup\NetworkUpkeep::restart().
 *
 * @covers \Imagify\Backup\NetworkUpkeep::restart
 *
 * @group  Backup
 */
class RestartTest extends TestCase {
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
	 * Tests that the pass starts over from the main site only.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldStartANewPassFromTheMainSiteOnly( $config, $expected ) {
		if ( 'single' === $config['site'] ) {
			$this->skipUnlessSite( 'single' );
		} elseif ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite site only.' );
		}

		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		update_site_option( NetworkUpkeep::OPTION, [ 'version' => Storage::VERSION, 'done' => true, 'time' => 1 ] );
		set_site_transient( NetworkUpkeep::QUEUED_TRANSIENT, 1, HOUR_IN_SECONDS );

		$storage = new StorageDouble( '/nonexistent-a/', '/nonexistent-b/' );
		$upkeep  = new NetworkUpkeep( $storage, new RulesCheck( $storage ) );

		if ( $config['on_sub_site'] ) {
			switch_to_blog( self::factory()->blog->create() );
		}

		$upkeep->restart();

		if ( $config['on_sub_site'] ) {
			restore_current_blog();
		}

		$this->assertSame( $expected['done'], $upkeep->is_done() );
		$this->assertSame( $expected['batches'], $this->get_pending_batches() );
	}
}
