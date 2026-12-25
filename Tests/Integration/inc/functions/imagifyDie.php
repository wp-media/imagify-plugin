<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\Functions;

use Imagify\Tests\Integration\TestCase;
use WP_Error;
use WPDieException;

/**
 * Tests imagify_die() outside AJAX: the message is printed by wp_die().
 *
 * @covers imagify_die
 * @uses   imagify_kses_api_message
 * @group  ApiMessageEscaping
 */
class Test_ImagifyDie extends TestCase {
	/**
	 * This test does not call the API.
	 *
	 * @var bool
	 */
	protected $useApi = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase

	/**
	 * Test: the message printed by wp_die() only keeps the allowed markup.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$message = 'wp_error' === $config['type']
			? new WP_Error( 'error 400', $config['message'] )
			: $config['message'];

		$output = null;

		try {
			imagify_die( $message );
		} catch ( WPDieException $e ) {
			$output = $e->getMessage();
		}

		$this->assertSame( $expected, $output );
	}
}
