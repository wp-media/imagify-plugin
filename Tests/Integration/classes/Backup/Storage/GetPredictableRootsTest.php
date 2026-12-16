<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::get_predictable_roots.
 *
 * @covers \Imagify\Backup\Storage::get_predictable_roots
 *
 * @group  Backup
 */
class GetPredictableRootsTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Folder standing for the uploads directory.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Creates the folder of the test.
	 */
	public function set_up() {
		parent::set_up();

		$this->base = trailingslashit( wp_upload_dir()['basedir'] ) . 'predictable-roots-' . wp_generate_password( 8, false ) . '/';

		wp_mkdir_p( $this->base );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		imagify_get_filesystem()->delete( $this->base, true );
		remove_all_filters( 'imagify_backup_directory' );
		remove_all_filters( 'imagify_backup_folder_move' );
		delete_option( Storage::DIR_OPTION );

		parent::tear_down();
	}

	/**
	 * Tests the folders a server can serve because their name is known.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldGiveTheFoldersWithAKnownName( $config, $expected ) {
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		foreach ( $config['dirs'] as $dir ) {
			wp_mkdir_p( $this->base . $dir );
		}

		if ( $config['dir_option'] ) {
			update_option( Storage::DIR_OPTION, $config['dir_option'] );
		}

		if ( $config['move_disabled'] ) {
			add_filter( 'imagify_backup_folder_move', '__return_false' );
		}

		if ( $config['filtered'] ) {
			$filtered = $this->base . $config['filtered'];

			add_filter(
				'imagify_backup_directory',
				static function () use ( $filtered ) {
					return $filtered;
				}
			);
		}

		$storage->reset();

		$roots = array_map(
			function ( $root ) {
				return str_replace( $this->base, '', $root );
			},
			$storage->get_predictable_roots()
		);

		$this->assertSame( $expected['roots'], $roots );
	}
}
