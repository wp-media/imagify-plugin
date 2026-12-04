<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\Functions;

use Imagify\Tests\Integration\TestCase;
use WP_Error;
use WPDieException;

/**
 * Tests for imagify_kses_api_message() and its use in imagify_die().
 *
 * @covers imagify_kses_api_message
 * @covers imagify_die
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
	 * A hostile message, as a tampered API response could send it.
	 *
	 * @var string
	 */
	const HOSTILE = 'Failed<img src=x onerror="alert(1)"><script>alert(2)</script><svg onload="alert(3)"></svg> <a href="javascript:alert(4)">x</a>';

	/**
	 * Test: script and event handlers are removed, the markup used by our own messages is kept.
	 *
	 * @return void
	 */
	public function testShouldKeepOnlyAllowedMarkup() {
		$filtered = imagify_kses_api_message( self::HOSTILE );

		$this->assertStringStartsWith( 'Failed', $filtered );
		$this->assertStringNotContainsString( '<img', $filtered );
		$this->assertStringNotContainsString( '<script', $filtered );
		$this->assertStringNotContainsString( '<svg', $filtered );
		$this->assertStringNotContainsString( 'javascript:', $filtered );

		// The "unknown error" message links to the documentation: that link must survive.
		$unknown = imagify_translate_api_message( '' );

		$this->assertSame( $unknown, imagify_kses_api_message( $unknown ) );
		$this->assertSame( '<code>x</code> <em>y</em> <strong>z</strong>', imagify_kses_api_message( '<code>x</code> <em>y</em> <strong>z</strong>' ) );
	}

	/**
	 * Test: a value that is not a string gives an empty string.
	 *
	 * @return void
	 */
	public function testShouldReturnEmptyStringForNonStrings() {
		$this->assertSame( '', imagify_kses_api_message( [ '<script>' ] ) );
		$this->assertSame( '', imagify_kses_api_message( null ) );
	}

	/**
	 * Test: imagify_die() filters an API error before printing it.
	 *
	 * @dataProvider provideDieMessages
	 *
	 * @param mixed $message Message given to imagify_die().
	 *
	 * @return void
	 */
	public function testShouldFilterTheMessageWhenDying( $message ) {
		try {
			imagify_die( $message );
			$this->fail( 'imagify_die() should have stopped the request.' );
		} catch ( WPDieException $e ) {
			$output = $e->getMessage();
		}

		$this->assertStringContainsString( 'Failed', $output );
		$this->assertStringNotContainsString( '<img', $output );
		$this->assertStringNotContainsString( '<script', $output );
		$this->assertStringNotContainsString( '<svg', $output );
	}

	/**
	 * Messages imagify_die() receives from the API.
	 *
	 * @return array
	 */
	public function provideDieMessages() {
		return [
			'WP_Error'          => [ new WP_Error( 'error 400', self::HOSTILE ) ],
			'string'            => [ self::HOSTILE ],
			'array with error'  => [ [ 'error' => self::HOSTILE ] ],
			'array with detail' => [ [ 'detail' => self::HOSTILE ] ],
			'other array'       => [ [ 'foo' => self::HOSTILE ] ],
		];
	}
}
