<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::get_site_relative_path.
 *
 * @covers \Imagify\Backup\Storage::get_site_relative_path
 *
 * @group  Backup
 */
class GetSiteRelativePathTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Tests the path of a folder relative to the site root.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldGiveThePathRelativeToTheSiteRoot( $config, $expected ) {
		$storage   = new StorageDouble( '/nonexistent-a/', '/nonexistent-b/' );
		$site_root = wp_normalize_path( imagify_get_filesystem()->get_site_root() );
		$folder    = str_replace( [ '{site_root}', '{outside}' ], [ $site_root, '/imagify-outside-root/' ], $config['folder'] );

		$this->assertSame( $expected['path'], $storage->get_site_relative_path( $folder ) );
	}
}
