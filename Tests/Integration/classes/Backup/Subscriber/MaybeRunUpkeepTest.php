<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\SubscriberStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Subscriber::maybe_run_upkeep().
 *
 * @covers \Imagify\Backup\Subscriber::maybe_run_upkeep
 *
 * @group  Backup
 */
class MaybeRunUpkeepTest extends TestCase {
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
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'imagify_backup_folder_move' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Tests the number of runs triggered by the admin requests of a scenario.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldRunTheUpkeepOnlyWhenNeeded( $config, $expected ) {
		list( $subscriber, $storage ) = $this->make_subscriber();

		if ( $config['version_is_current'] ) {
			update_option(
				Storage::STATE_OPTION,
				[
					'version' => Storage::VERSION,
					'state'   => $config['state'],
				]
			);
		}

		add_filter( 'imagify_backup_folder_move', $config['folder_move'] ? '__return_true' : '__return_false' );

		foreach ( $config['requests'] as $request ) {
			wp_set_current_user( $request['role'] ? self::factory()->user->create( [ 'role' => $request['role'] ] ) : 0 );

			if ( $request['ajax'] ) {
				add_filter( 'wp_doing_ajax', '__return_true' );
			}

			$subscriber->maybe_run_upkeep();
		}

		$this->assertSame( $expected['runs'], $storage->runs );
	}
}
