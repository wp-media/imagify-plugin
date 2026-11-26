<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Backup\Preview;
use Imagify\Backup\Storage;
use Imagify\Backup\Subscriber;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for the hooks of \Imagify\Backup\Subscriber.
 *
 * @covers \Imagify\Backup\Subscriber
 * @group  Backup
 */
class StorageTriggersTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Clears actions left by previous runs.
	 */
	public function set_up() {
		parent::set_up();

		delete_option( Storage::STATE_OPTION );
		delete_transient( Subscriber::QUEUED_TRANSIENT );

		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( Subscriber::SCHEDULER_HOOK );
		}
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		delete_option( Storage::STATE_OPTION );
		delete_transient( Subscriber::QUEUED_TRANSIENT );
		delete_transient( Storage::LOCK_TRANSIENT );
		remove_all_filters( 'wp_doing_ajax' );
		wp_set_current_user( 0 );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Subscriber::SCHEDULER_HOOK );
		}

		parent::tear_down();
	}

	/**
	 * Builds a subscriber on a storage counting the runs.
	 *
	 * @return array{0:Subscriber,1:object} The subscriber and the storage.
	 */
	private function make_subscriber(): array {
		$storage = new class( '/nonexistent-a/', '/nonexistent-b/' ) extends StorageDouble {
			/**
			 * Number of runs.
			 *
			 * @var int
			 */
			public $runs = 0;

			/**
			 * Count the run instead of doing it.
			 *
			 * @return string
			 */
			public function migrate(): string {
				++$this->runs;

				return 'fresh';
			}
		};

		$preview = new Preview( $storage );

		return [ new Subscriber( $storage, $preview ), $storage ];
	}

	/**
	 * The hooks are registered.
	 */
	public function testHooksAreRegistered() {
		$subscriber = apply_filters( 'imagify_container', null )->get( Subscriber::class );

		$this->assertSame( 20, has_action( 'admin_init', [ $subscriber, 'maybe_run_upkeep' ] ) );
		$this->assertSame( 20, has_action( 'init', [ $subscriber, 'maybe_enqueue_upkeep' ] ) );
		$this->assertNotFalse( has_action( 'imagify_upgrade', [ $subscriber, 'run_upkeep' ] ) );
		$this->assertNotFalse( has_action( 'imagify_activation', [ $subscriber, 'run_upkeep' ] ) );
		$this->assertNotFalse( has_action( Subscriber::SCHEDULER_HOOK, [ $subscriber, 'run_upkeep' ] ) );
		$this->assertNotFalse( has_action( 'wp_ajax_imagify_backup_preview', [ $subscriber, 'serve_preview' ] ) );
		$this->assertFalse( has_action( 'wp_ajax_nopriv_imagify_backup_preview' ) );
	}

	/**
	 * Nothing is removed on deactivation.
	 */
	public function testNothingHappensOnDeactivation() {
		$this->assertArrayNotHasKey( 'imagify_deactivation', Subscriber::get_subscribed_events() );
	}

	/**
	 * A manager of Imagify triggers the run once, while the flag is stale.
	 */
	public function testAdminInitRunsForManagerWithStaleFlag() {
		list( $subscriber, $storage ) = $this->make_subscriber();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$subscriber->maybe_run_upkeep();

		$this->assertSame( 1, $storage->runs );
	}

	/**
	 * No run when the version is current.
	 */
	public function testAdminInitSkipsWhenVersionIsCurrent() {
		list( $subscriber, $storage ) = $this->make_subscriber();

		update_option( Storage::STATE_OPTION, [ 'version' => Storage::VERSION ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$subscriber->maybe_run_upkeep();

		$this->assertSame( 0, $storage->runs );
	}

	/**
	 * No run for visitors, users who do not manage Imagify, nor AJAX requests.
	 */
	public function testAdminInitSkipsOthers() {
		list( $subscriber, $storage ) = $this->make_subscriber();

		$subscriber->maybe_run_upkeep();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$subscriber->maybe_run_upkeep();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$subscriber->maybe_run_upkeep();

		$this->assertSame( 0, $storage->runs );
	}

	/**
	 * The init trigger only enqueues the action, once.
	 */
	public function testInitOnlyEnqueuesTheAction() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		list( $subscriber, $storage ) = $this->make_subscriber();

		$subscriber->maybe_enqueue_upkeep();

		$this->assertTrue( (bool) as_has_scheduled_action( Subscriber::SCHEDULER_HOOK, [], 'imagify' ) );

		delete_transient( Subscriber::QUEUED_TRANSIENT );
		$subscriber->maybe_enqueue_upkeep();

		$this->assertCount( 1, as_get_scheduled_actions(
			[
				'hook'   => Subscriber::SCHEDULER_HOOK,
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			],
			'ids'
		) );
		$this->assertSame( 0, $storage->runs );
		$this->assertFalse( get_option( Storage::STATE_OPTION ) );
	}

	/**
	 * The init trigger does nothing when the version is current.
	 */
	public function testInitSkipsWhenVersionIsCurrent() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'ActionScheduler is not ready.' );
		}

		list( $subscriber ) = $this->make_subscriber();

		update_option( Storage::STATE_OPTION, [ 'version' => Storage::VERSION ] );
		$subscriber->maybe_enqueue_upkeep();

		$this->assertFalse( as_has_scheduled_action( Subscriber::SCHEDULER_HOOK, [], 'imagify' ) );
	}

	/**
	 * The scheduled action and the upgrade hooks run the storage.
	 */
	public function testUpkeepRunsTheStorage() {
		list( $subscriber, $storage ) = $this->make_subscriber();

		$subscriber->run_upkeep();

		$this->assertSame( 1, $storage->runs );
	}

	/**
	 * The notice is registered as dismissible.
	 */
	public function testNoticeIsRegisteredAsDismissible() {
		$this->assertContains( Subscriber::NOTICE_ID, apply_filters( 'imagify_notices', [] ) );
	}
}
