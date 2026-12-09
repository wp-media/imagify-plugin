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
	 * @param array       $config            Test configuration.
	 * @param string      $expected          Expected result with the legacy KSES parser.
	 * @param string|null $expected_html_api Expected result with the WordPress 7.2+ KSES (HTML API), when it differs.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected, $expected_html_api = null ) {
		if ( null !== $expected_html_api && $this->kses_uses_html_api() ) {
			$expected = $expected_html_api;
		}

		$this->assertSame( $expected, imagify_kses_api_message( $config['message'] ) );
	}
}
