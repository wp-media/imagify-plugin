<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Abilities\GetNextgenCoverage;

use Imagify\Tests\Integration\TestCase;

/**
 * A site admin of a network-activated install reads the count of their own site only,
 * without the network-wide next-gen format.
 *
 * @covers \Imagify\Abilities\GetNextgenCoverage
 * @group  Abilities
 */
class CheckPermissionsTest extends TestCase {

	protected $useApi = false;

	public function set_up() {
		parent::set_up();

		if ( version_compare( $GLOBALS['wp_version'], '6.9', '<' ) ) {
			$this->markTestSkipped( 'WordPress 6.9+ required for Abilities API.' );
		}
	}

	public function tear_down() {
		delete_transient( 'imagify_stat_without_next_gen' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Test: the ability is denied, or returns the full or the site-only result.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   The site type required (see skipUnlessSite()), the user role, and whether the user is a
	 *                        super admin.
	 * @param array $expected Whether the call is denied, and whether the caller is limited to the current site.
	 */
	public function testShouldReturnExpected( $config, $expected ): void {
		$this->skipUnlessSite( $config['site'] );

		$user_id = self::factory()->user->create( [ 'role' => $config['role'] ] );

		if ( $config['super_admin'] && is_multisite() ) {
			grant_super_admin( $user_id );
		}

		wp_set_current_user( $user_id );

		// A cached network stat that a site-only caller must never see.
		set_transient(
			'imagify_stat_without_next_gen',
			[
				'contexts' => implode( '|', imagify_get_context_names() ),
				'stat'     => 99,
			]
		);

		$ability = wp_get_ability( 'imagify/get-nextgen-coverage' );
		$result  = $ability->execute();

		if ( $expected['is_denied'] ) {
			$this->assertInstanceOf( 'WP_Error', $result );
			return;
		}

		$this->assertIsArray( $result );
		$this->assertTrue( rest_validate_value_from_schema( $result, $ability->get_output_schema() ) );

		if ( $expected['is_site_only'] ) {
			// No optimized media on this site.
			$this->assertSame( [ 'missing_nextgen_count' => 0 ], $result );
			return;
		}

		$this->assertSame( 99, $result['missing_nextgen_count'] );
		$this->assertArrayHasKey( 'nextgen_format', $result );
	}
}
