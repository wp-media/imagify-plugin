<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

/**
 * Storage counting the runs of the migration instead of doing them.
 */
class CountingStorageDouble extends StorageDouble {

	/**
	 * Number of runs.
	 *
	 * @var int
	 */
	public $runs = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( '/nonexistent-a/', '/nonexistent-b/' );
	}

	/**
	 * Count the run instead of doing it.
	 *
	 * @return string
	 */
	public function migrate(): string {
		++$this->runs;

		return 'fresh';
	}
}
