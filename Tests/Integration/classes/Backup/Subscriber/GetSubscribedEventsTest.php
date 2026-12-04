<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Backup\Subscriber;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Subscriber::get_subscribed_events().
 *
 * @covers \Imagify\Backup\Subscriber::get_subscribed_events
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
	 * Tests the hooks the subscriber registers, and the events it does not listen to.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldSubscribeToTheExpectedEvents( $config, $expected ) {
		$subscriber = apply_filters( 'imagify_container', null )->get( Subscriber::class );

		foreach ( $expected['registered'] ?? [] as $action ) {
			$priority = has_action( $action['hook'], [ $subscriber, $action['method'] ] );

			if ( null === $action['priority'] ) {
				$this->assertNotFalse( $priority );
			} else {
				$this->assertSame( $action['priority'], $priority );
			}
		}

		foreach ( $expected['unregistered'] ?? [] as $hook ) {
			$this->assertFalse( has_action( $hook ) );
		}

		foreach ( $expected['unsubscribed'] ?? [] as $event ) {
			$this->assertArrayNotHasKey( $event, Subscriber::get_subscribed_events() );
		}
	}
}
