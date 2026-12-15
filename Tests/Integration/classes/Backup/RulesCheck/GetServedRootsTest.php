<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Backup\RulesCheck;
use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\RulesCheck::get_served_roots.
 *
 * @covers \Imagify\Backup\RulesCheck::get_served_roots
 *
 * @group  Backup
 */
class GetServedRootsTest extends TestCase {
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
	 * Tests that the stored folders are only given while they still need a rule.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldGiveTheServedFoldersThatStillExist( $config, $expected ) {
		list( $rules_check ) = $this->set_up_rules_check( $config['dirs'] );

		if ( null !== $config['stored'] ) {
			update_option(
				RulesCheck::OPTION,
				[
					'time'    => time(),
					'served'  => array_map(
						function ( $path ) {
							return $this->rules_base . $path;
						},
						$config['stored']
					),
					'unknown' => false,
				]
			);
		}

		$roots = array_map(
			function ( $root ) {
				return str_replace( $this->rules_base, '', $root );
			},
			$rules_check->get_served_roots()
		);

		$this->assertSame( $expected['roots'], $roots );
	}
}
