<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Backup\RulesCheck;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\RulesCheck::is_stale.
 *
 * @covers \Imagify\Backup\RulesCheck::is_stale
 *
 * @group  Backup
 */
class IsStaleTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		delete_option( RulesCheck::OPTION );

		parent::tear_down();
	}

	/**
	 * Tests the age after which a result is checked again.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldTellWhenTheResultIsOldEnough( $config, $expected ) {
		$rules_check = new RulesCheck( new StorageDouble( '/nonexistent-a/', '/nonexistent-b/' ) );

		if ( null !== $config['age'] ) {
			update_option(
				RulesCheck::OPTION,
				[
					'time'    => time() - $config['age'],
					'served'  => $config['served'],
					'unknown' => $config['unknown'],
				]
			);
		}

		$this->assertSame( $expected['stale'], $rules_check->is_stale() );
	}
}
