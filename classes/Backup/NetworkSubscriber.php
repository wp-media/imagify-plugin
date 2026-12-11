<?php
declare(strict_types=1);

namespace Imagify\Backup;

use Imagify\EventManagement\SubscriberInterface;

/**
 * Hooks of the folder upkeep of a network. They do nothing outside the main site of a multisite.
 */
class NetworkSubscriber implements SubscriberInterface {

	/**
	 * Network upkeep service.
	 *
	 * @var NetworkUpkeep
	 */
	private $upkeep;

	/**
	 * Constructor.
	 *
	 * @param NetworkUpkeep $upkeep Network upkeep service.
	 */
	public function __construct( NetworkUpkeep $upkeep ) {
		$this->upkeep = $upkeep;
	}

	/**
	 * Returns an array of events that this subscriber wants to listen to.
	 *
	 * @return array
	 */
	public static function get_subscribed_events(): array {
		return [
			// @action
			'init'                        => [ 'maybe_enqueue', 20 ],
			// @action
			'imagify_upgrade'             => [ 'restart', 10, 0 ],
			// @action
			'imagify_activation'          => 'restart',
			// @action
			NetworkUpkeep::SCHEDULER_HOOK => [ 'run_batch', 10, 2 ],
		];
	}

	/**
	 * Enqueue the pass while it is not done.
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		$this->upkeep->maybe_enqueue();
	}

	/**
	 * Start a new pass.
	 *
	 * @return void
	 */
	public function restart(): void {
		$this->upkeep->restart();
	}

	/**
	 * Process a batch of sites.
	 *
	 * @param int|string $last_id    ID of the last site processed by the previous batch.
	 * @param int|string $unfinished Number of sites still not up to date.
	 *
	 * @return void
	 */
	public function run_batch( $last_id = 0, $unfinished = 0 ): void {
		$this->upkeep->run_batch( $last_id, $unfinished );
	}
}
