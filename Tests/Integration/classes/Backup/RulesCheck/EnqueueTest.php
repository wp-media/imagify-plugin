<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\RulesCheck::enqueue().
 *
 * @covers \Imagify\Backup\RulesCheck::enqueue
 *
 * @group  Backup
 */
class EnqueueTest extends TestCase {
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
	 * Tests that the check is only enqueued, once, and only when there is a folder to check.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldOnlyEnqueueTheCheck( $config, $expected ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		list( $rules_check ) = $this->set_up_rules_check( $config['dirs'] );

		$runs = 0;

		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$runs ) {
				++$runs;

				return $pre;
			}
		);

		for ( $i = 0; $i < $config['calls']; $i++ ) {
			if ( $i > 0 && $config['forget_transient'] ) {
				delete_transient( \Imagify\Backup\RulesCheck::QUEUED_TRANSIENT );
			}

			$rules_check->enqueue();
		}

		$this->assertSame( $expected['pending'], $this->count_pending_rules_checks() );
		$this->assertSame( 0, $runs, 'The check never runs while enqueuing.' );
		$this->assertSame( $expected['stored'], false !== get_option( \Imagify\Backup\RulesCheck::OPTION ) );
	}
}
