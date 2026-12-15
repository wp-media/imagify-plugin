<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Backup\Preview;
use Imagify\Backup\RulesCheck;
use Imagify\Backup\Subscriber;
use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Subscriber::maybe_enqueue_rules_check() and run_upkeep().
 *
 * @covers \Imagify\Backup\Subscriber::maybe_enqueue_rules_check
 * @covers \Imagify\Backup\Subscriber::run_upkeep
 *
 * @group  Backup
 */
class MaybeEnqueueRulesCheckTest extends TestCase {
	use RulesCheckStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->tear_down_rules_check();
		remove_all_filters( 'wp_doing_ajax' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Tests who triggers the check from the admin, and that the upkeep triggers it too.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldEnqueueTheCheckForManagersAndAfterTheUpkeep( $config, $expected ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		list( $rules_check, $storage ) = $this->set_up_rules_check( $config['dirs'] );

		$subscriber = new Subscriber( $storage, new Preview( $storage ), $rules_check );

		wp_set_current_user( $config['role'] ? self::factory()->user->create( [ 'role' => $config['role'] ] ) : 0 );

		if ( $config['ajax'] ) {
			add_filter( 'wp_doing_ajax', '__return_true' );
		}

		$subscriber->{$config['method']}();

		$this->assertSame( $expected['pending'], $this->count_pending_rules_checks() );
	}
}
