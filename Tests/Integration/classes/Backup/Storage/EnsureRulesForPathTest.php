<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Storage;

use Imagify\Backup\FolderRules;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Storage::ensure_rules_for_path().
 *
 * @covers \Imagify\Backup\Storage::ensure_rules_for_path
 *
 * @group  Backup
 */
class EnsureRulesForPathTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Parent folder of the fixtures.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Creates the fixtures folder.
	 */
	public function set_up() {
		parent::set_up();

		$this->base = trailingslashit( wp_upload_dir()['basedir'] ) . 'storage-fixture-' . uniqid() . '/';

		wp_mkdir_p( $this->base );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		imagify_get_filesystem()->delete( $this->base, true );

		parent::tear_down();
	}

	/**
	 * Tests that the rules are ensured for the root containing a path.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldEnsureTheRulesOfTheRootContainingThePath( $config, $expected ) {
		$storage = new StorageDouble( $this->base, $this->base . 'custom/' );

		wp_mkdir_p( $this->base . $config['dir'] );

		$storage->ensure_rules_for_path( $this->base . $config['path'] );

		foreach ( $expected['has_rules'] as $dir => $has_rules ) {
			$this->assertSame( $has_rules, ( new FolderRules() )->has_rules( $this->base . $dir ) );
		}
	}
}
