<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Backup\RulesCheck;
use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\RulesCheck::is_stale.
 *
 * @covers \Imagify\Backup\RulesCheck::is_stale
 *
 * @group  Backup
 */
class IsStaleTest extends TestCase {
	use RulesCheckStateTrait;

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
		$this->tear_down_rules_check();

		parent::tear_down();
	}

	/**
	 * Tests the age after which a result is checked again, and the folders it must cover.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldTellWhenTheResultIsOldEnough( $config, $expected ) {
		list( $rules_check ) = $this->set_up_rules_check( $config['dirs'] );

		if ( null !== $config['age'] ) {
			update_option(
				RulesCheck::OPTION,
				[
					'time'    => time() - $config['age'],
					'served'  => $config['served'],
					'unknown' => $config['unknown'],
					'checked' => array_map(
						function ( $path ) {
							return $this->rules_base . $path;
						},
						$config['checked']
					),
				]
			);
		}

		$this->assertSame( $expected['stale'], $rules_check->is_stale() );
	}
}
