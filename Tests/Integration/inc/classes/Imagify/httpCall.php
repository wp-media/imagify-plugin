<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\Imagify;

use Imagify;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests Imagify::http_call() for requests sent through the WordPress HTTP API.
 *
 * @covers \Imagify::http_call
 * @group  ApiSslVerification
 */
class Test_HttpCall extends TestCase {
	/**
	 * Arguments of the last request sent to the Imagify API.
	 *
	 * @var array|null
	 */
	private $request_args;

	/**
	 * Captures the requests sent through the WordPress HTTP API.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->request_args = null;

		add_filter( 'pre_http_request', [ $this, 'capture_request' ], 10, 3 );
	}

	/**
	 * Removes the filters added by the test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', [ $this, 'capture_request' ] );

		parent::tear_down();
	}

	/**
	 * Records the request arguments and answers the request without sending it.
	 *
	 * @param false|array $response    Short-circuit value.
	 * @param array       $parsed_args Request arguments, once WordPress filled in its defaults.
	 * @param string      $url         Request URL.
	 *
	 * @return array
	 */
	public function capture_request( $response, $parsed_args, $url ) {
		if ( 0 === strpos( $url, Imagify::API_ENDPOINT ) ) {
			$this->request_args = $parsed_args;
		}

		return [
			'headers'  => [],
			'body'     => '{}',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Test: requests to the API keep WordPress' certificate verification.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$this->get_reflective_method( 'http_call', Imagify::class )->invoke( Imagify::get_instance(), $config['endpoint'], $config['args'] );

		$this->assertIsArray( $this->request_args, 'The API request was not sent.' );
		$this->assertSame( $expected['sslverify'], $this->request_args['sslverify'] );
	}
}
