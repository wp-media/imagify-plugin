<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Backup\RulesCheck;
use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\RulesCheck::maybe_enqueue().
 *
 * @covers \Imagify\Backup\RulesCheck::maybe_enqueue
 *
 * @group  Backup
 */
class MaybeEnqueueTest extends TestCase {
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

		parent::tear_down();
	}

	/**
	 * Tests that a missing or old result is checked again, and a recent one is not.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldEnqueueOnlyWhenTheResultIsStale( $config, $expected ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		list( $rules_check ) = $this->set_up_rules_check( [ 'backup' ] );

		if ( null !== $config['age'] ) {
			update_option(
				RulesCheck::OPTION,
				[
					'time'    => time() - $config['age'],
					'served'  => [],
					'unknown' => false,
					'checked' => [ $this->rules_base . 'backup/' ],
				]
			);
		}

		$rules_check->maybe_enqueue();

		$this->assertSame( $expected['pending'], $this->count_pending_rules_checks() );
	}
}
