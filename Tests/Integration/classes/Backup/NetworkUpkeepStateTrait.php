<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\NetworkUpkeep;

/**
 * Clears what the network upkeep leaves behind: its marker, its transient and its actions.
 */
trait NetworkUpkeepStateTrait {

	/**
	 * Clears the marker, the transient and the pending actions.
	 *
	 * @return void
	 */
	private function reset_network_upkeep_state(): void {
		delete_site_option( NetworkUpkeep::OPTION );
		delete_site_transient( NetworkUpkeep::QUEUED_TRANSIENT );

		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( NetworkUpkeep::SCHEDULER_HOOK );
		}
	}

	/**
	 * Gets the arguments of the pending batch actions.
	 *
	 * @return array[]
	 */
	private function get_pending_batches(): array {
		$batches = [];

		foreach ( as_get_scheduled_actions( [ 'hook' => NetworkUpkeep::SCHEDULER_HOOK, 'status' => \ActionScheduler_Store::STATUS_PENDING ] ) as $action ) {
			$batches[] = $action->get_args();
		}

		return $batches;
	}
}
