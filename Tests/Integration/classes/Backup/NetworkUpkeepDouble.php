<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\NetworkUpkeep;

/**
 * Network upkeep whose "active for the network" answer is chosen by the test.
 */
class NetworkUpkeepDouble extends NetworkUpkeep {

	/**
	 * Whether Imagify counts as active for the network.
	 *
	 * @var bool
	 */
	public $network_active = false;

	/**
	 * {@inheritDoc}
	 */
	protected function is_network_active(): bool {
		return $this->network_active;
	}
}
