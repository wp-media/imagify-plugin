<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Abilities\GetStats;

use Imagify\Tests\Integration\TestCase;

/**
 * Custom folders are network-wide: only callers who can use them in the UI get them in the stats.
 *
 * @covers \Imagify\Abilities\GetStats::execute
 * @group  Abilities
 */
class CustomFoldersVisibilityTest extends TestCase {

	protected $useApi = false;

	public function set_up() {
		parent::set_up();

		if ( version_compare( $GLOBALS['wp_version'], '6.9', '<' ) ) {
			$this->markTestSkipped( 'WordPress 6.9+ required for Abilities API.' );
		}
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Test: the custom-folders key is present or absent for the given site type and user.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   The site type required (see skipUnlessSite()) and whether the admin is a super admin.
	 * @param array $expected Whether the custom-folders key is returned.
	 */
	public function testShouldReturnExpected( $config, $expected ): void {
		$this->skipUnlessSite( $config['site'] );

		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );

		if ( $config['super_admin'] && is_multisite() ) {
			grant_super_admin( $user_id );
		}

		wp_set_current_user( $user_id );

		$result = wp_get_ability( 'imagify/get-stats' )->execute();

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'wp', $result );
		$this->assertSame( $expected['has_custom_folders'], array_key_exists( 'custom-folders', $result ) );
	}
}
