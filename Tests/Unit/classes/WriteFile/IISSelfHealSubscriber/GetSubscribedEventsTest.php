<?php
declare( strict_types=1 );

namespace Imagify\Tests\Unit\classes\WriteFile\IISSelfHealSubscriber;

use Imagify\Tests\Unit\TestCase;
use Imagify\WriteFile\IISSelfHealSubscriber;

/**
 * Tests for \Imagify\WriteFile\IISSelfHealSubscriber::get_subscribed_events().
 *
 * @covers \Imagify\WriteFile\IISSelfHealSubscriber::get_subscribed_events
 * @group  WriteFile
 */
class GetSubscribedEventsTest extends TestCase {

	/**
	 * Maybe_self_heal_static_content() reads $site_version, the hook's second argument.
	 * Registering with the default accepted_args (1) would drop it and crash every
	 * upgrade with a missing-argument error, so this must stay explicit at 2.
	 */
	public function testRegistersImagifyUpgradeWithTwoAcceptedArgs() {
		$events = IISSelfHealSubscriber::get_subscribed_events();

		$this->assertSame( [ 'maybe_self_heal_static_content', 10, 2 ], $events['imagify_upgrade'] );
	}
}
