<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Tests\Integration\classes\Backup\SubscriberStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Subscriber::run_upkeep().
 *
 * @covers \Imagify\Backup\Subscriber::run_upkeep
 *
 * @group  Backup
 */
class RunUpkeepTest extends TestCase {
	use SubscriberStateTrait;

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

		$this->reset_subscriber_state();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->reset_subscriber_state();

		parent::tear_down();
	}

	/**
	 * Tests that the scheduled action and the upgrade hooks run the storage.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldRunTheStorage( $config, $expected ) {
		list( $subscriber, $storage ) = $this->make_subscriber();

		$subscriber->run_upkeep();

		$this->assertSame( $expected['runs'], $storage->runs );
	}
}
