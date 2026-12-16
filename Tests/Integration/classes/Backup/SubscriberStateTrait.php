<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\Preview;
use Imagify\Backup\RulesCheck;
use Imagify\Backup\Storage;
use Imagify\Backup\Subscriber;

/**
 * Builds a subscriber on a storage counting the runs, and clears what its hooks leave behind.
 */
trait SubscriberStateTrait {

	/**
	 * Clears the state and the actions left by previous runs.
	 *
	 * @return void
	 */
	private function reset_subscriber_state(): void {
		delete_option( Storage::STATE_OPTION );
		delete_transient( Subscriber::QUEUED_TRANSIENT );
		delete_transient( Storage::LOCK_TRANSIENT );

		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( Subscriber::SCHEDULER_HOOK );
		}
	}

	/**
	 * Builds a subscriber on a storage counting the runs.
	 *
	 * @return array{0:Subscriber,1:CountingStorageDouble} The subscriber and the storage.
	 */
	private function make_subscriber(): array {
		$storage = new CountingStorageDouble();

		return [ new Subscriber( $storage, new Preview( $storage ), new RulesCheck( $storage ) ), $storage ];
	}
}
