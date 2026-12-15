<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\NetworkSubscriber;

use Imagify\Backup\NetworkSubscriber;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\NetworkSubscriber::get_subscribed_events().
 *
 * @covers \Imagify\Backup\NetworkSubscriber::get_subscribed_events
 *
 * @group  Backup
 */
class GetSubscribedEventsTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Tests the events the subscriber listens to, with their priority and number of arguments.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldListenToTheExpectedEvents( $config, $expected ) {
		$this->assertSame( $expected['events'], NetworkSubscriber::get_subscribed_events() );
	}
}
