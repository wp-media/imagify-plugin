<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::rename_dir().
 *
 * @covers \Imagify\Backup\Storage::rename_dir
 *
 * @group  Backup
 */
class RenameDirTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Tests that a rename is quiet whatever its outcome.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldRenameTheFolderQuietly( $config, $expected ) {
		$base    = trailingslashit( wp_upload_dir()['basedir'] ) . 'storage-fixture-' . uniqid() . '/';
		$storage = new StorageDouble( $base, $base . 'custom/' );

		$this->assertSame( $expected['result'], $storage->real_rename( $base . $config['from'], $base . $config['to'] ) );
	}
}
