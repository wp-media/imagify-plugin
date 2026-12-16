<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use ActionScheduler_Store;
use Imagify\Backup\Storage;
use Imagify\Backup\Subscriber;
use Imagify\Tests\Integration\classes\Backup\SubscriberStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Subscriber::maybe_enqueue_upkeep().
 *
 * @covers \Imagify\Backup\Subscriber::maybe_enqueue_upkeep
 *
 * @group  Backup
 */
class MaybeEnqueueUpkeepTest extends TestCase {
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
	 * Tests that the init trigger only enqueues the action, once, and not when the version is current.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldOnlyEnqueueTheAction( $config, $expected ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		list( $subscriber, $storage ) = $this->make_subscriber();

		if ( $config['version_is_current'] ) {
			update_option( Storage::STATE_OPTION, [ 'version' => Storage::VERSION ] );
		}

		$subscriber->maybe_enqueue_upkeep();

		$this->assertSame( $expected['scheduled'], (bool) as_has_scheduled_action( Subscriber::SCHEDULER_HOOK, [], 'imagify' ) );

		if ( $config['trigger_again'] ) {
			delete_transient( Subscriber::QUEUED_TRANSIENT );
			$subscriber->maybe_enqueue_upkeep();
		}

		if ( isset( $expected['pending_actions'] ) ) {
			$this->assertCount(
				$expected['pending_actions'],
				as_get_scheduled_actions(
					[
						'hook'   => Subscriber::SCHEDULER_HOOK,
						'status' => ActionScheduler_Store::STATUS_PENDING,
					],
					'ids'
				)
			);
		}

		if ( isset( $expected['runs'] ) ) {
			$this->assertSame( $expected['runs'], $storage->runs );
		}

		if ( isset( $expected['state_option'] ) ) {
			$this->assertSame( $expected['state_option'], get_option( Storage::STATE_OPTION ) );
		}
	}
}
