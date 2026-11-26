<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Storage;

/**
 * Storage pointing at folders chosen by the test, so the real uploads directory is left alone.
 */
class StorageDouble extends Storage {

	/**
	 * Folder standing for the legacy root.
	 *
	 * @var string
	 */
	private $legacy;

	/**
	 * Folder standing for the custom folders root.
	 *
	 * @var string
	 */
	private $custom;

	/**
	 * Constructor.
	 *
	 * @param string $legacy Legacy root, with a trailing slash.
	 * @param string $custom Custom folders root, with a trailing slash.
	 */
	public function __construct( string $legacy, string $custom ) {
		parent::__construct( new FolderRules() );

		$this->legacy = $legacy;
		$this->custom = $custom;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_legacy_root(): string {
		return $this->legacy;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_custom_folders_root(): string {
		return $this->custom;
	}
}
