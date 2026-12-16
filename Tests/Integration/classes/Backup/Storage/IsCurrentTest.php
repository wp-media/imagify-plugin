<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::is_current().
 *
 * @covers \Imagify\Backup\Storage::is_current
 *
 * @group  Backup
 */
class IsCurrentTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Removes what the test stored and the filters it added.
	 */
	public function tear_down() {
		delete_option( Storage::STATE_OPTION );
		remove_all_filters( 'imagify_backup_folder_move' );
		remove_all_filters( 'imagify_backup_directory' );

		parent::tear_down();
	}

	/**
	 * Tests if the stored run is current for a state and the filters in place.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldTellIfTheStoredRunIsCurrent( $config, $expected ) {
		$storage = new StorageDouble( '/nonexistent-a/', '/nonexistent-b/' );

		if ( null !== $config['version'] ) {
			update_option(
				Storage::STATE_OPTION,
				[
					'version' => $config['version'],
					'state'   => $config['state'],
				]
			);
		}

		if ( ! $config['folder_move'] ) {
			add_filter( 'imagify_backup_folder_move', '__return_false' );
		}

		if ( $config['custom_folder'] ) {
			add_filter(
				'imagify_backup_directory',
				function () {
					return '/nonexistent-a/custom/';
				}
			);
		}

		$this->assertSame( $expected['is_current'], $storage->is_current() );
	}
}
