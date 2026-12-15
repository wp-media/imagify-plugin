<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::get_neutral_path().
 *
 * @covers \Imagify\Backup\Storage::get_neutral_path
 *
 * @group  Backup
 */
class GetNeutralPathTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Tests that error paths are relative to their root behind a neutral label.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnANeutralPath( $config, $expected ) {
		$base    = trailingslashit( wp_upload_dir()['basedir'] ) . 'storage-fixture-' . uniqid() . '/';
		$storage = new StorageDouble( $base, $base . 'custom/' );

		foreach ( $config['paths'] as $index => $path ) {
			$this->assertSame( $expected['paths'][ $index ], $storage->get_neutral_path( str_replace( '{base}', $base, $path ) ) );
		}
	}
}
