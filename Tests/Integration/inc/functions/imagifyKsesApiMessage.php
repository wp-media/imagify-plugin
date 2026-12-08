<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\Functions;

use Imagify\Tests\Integration\TestCase;

/**
 * Tests imagify_kses_api_message().
 *
 * @covers imagify_kses_api_message
 * @group  ApiMessageEscaping
 */
class Test_ImagifyKsesApiMessage extends TestCase {
	/**
	 * This test does not call the API.
	 *
	 * @var bool
	 */
	protected $useApi = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase

	/**
	 * Test: only the markup used by our own messages is kept.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$this->assertSame( $expected, imagify_kses_api_message( $config['message'] ) );
	}
}
