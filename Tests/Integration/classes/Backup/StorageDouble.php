<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\FolderRules;
use Imagify\Backup\Storage;

/**
 * Storage working in folders chosen by the test, so the real uploads directory is left alone.
 */
class StorageDouble extends Storage {

	/**
	 * Folder standing for the uploads directory.
	 *
	 * @var string
	 */
	private $uploads;

	/**
	 * Folder standing for the custom folders root.
	 *
	 * @var string
	 */
	private $custom;

	/**
	 * Whether the folder rename must fail.
	 *
	 * @var bool
	 */
	public $rename_fails = false;

	/**
	 * Constructor.
	 *
	 * @param string $uploads Uploads folder, with a trailing slash.
	 * @param string $custom  Custom folders root, with a trailing slash.
	 */
	public function __construct( string $uploads, string $custom ) {
		parent::__construct( new FolderRules() );

		$this->uploads = $uploads;
		$this->custom  = $custom;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_uploads_root(): string {
		return $this->uploads;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_custom_folders_root(): string {
		return $this->custom;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $from Source folder.
	 * @param string $to   Destination folder.
	 */
	protected function rename_dir( string $from, string $to ): bool {
		return ! $this->rename_fails && parent::rename_dir( $from, $to );
	}

	/**
	 * Expose the real rename.
	 *
	 * @param string $from Source folder.
	 * @param string $to   Destination folder.
	 *
	 * @return bool
	 */
	public function real_rename( string $from, string $to ): bool {
		return parent::rename_dir( $from, $to );
	}
}
