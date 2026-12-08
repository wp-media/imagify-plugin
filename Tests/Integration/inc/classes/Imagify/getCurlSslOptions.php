<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\Imagify;

use Imagify;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests Imagify::get_curl_ssl_options().
 *
 * @covers \Imagify::get_curl_ssl_options
 * @group  ApiSslVerification
 */
class Test_GetCurlSslOptions extends TestCase {
	/**
	 * Value and URL received by the `https_ssl_verify` filter.
	 *
	 * @var array|null
	 */
	private $filtered;

	/**
	 * Removes the filters added by the test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'http_request_args' );
		remove_all_filters( 'https_ssl_verify' );

		parent::tear_down();
	}

	/**
	 * Test: the TLS options follow the same settings as WordPress' own HTTP requests.
	 *
	 * In the fixture, `'default'` stands for the CA bundle shipped with WordPress.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$default_ca_file = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		$this->filtered  = null;

		if ( $config['request_args'] ) {
			add_filter(
				'http_request_args',
				function ( $args ) use ( $config ) {
					return array_merge( $args, $config['request_args'] );
				}
			);
		}

		add_filter(
			'https_ssl_verify',
			function ( $verify, $url = '' ) use ( $config ) {
				$this->filtered = [
					'value' => $verify,
					'url'   => $url,
				];

				return null === $config['ssl_verify_filter'] ? $verify : $config['ssl_verify_filter'];
			},
			10,
			2
		);

		$url     = Imagify::API_ENDPOINT . 'upload/';
		$options = $this->get_reflective_method( 'get_curl_ssl_options', Imagify::class )->invoke( Imagify::get_instance(), $url );

		$expected_options = [
			CURLOPT_SSL_VERIFYPEER => $expected['verify'],
			CURLOPT_SSL_VERIFYHOST => $expected['verify'] ? 2 : 0,
		];

		if ( $expected['verify'] ) {
			$expected_options[ CURLOPT_CAINFO ] = 'default' === $expected['ca_file'] ? $default_ca_file : $expected['ca_file'];
		}

		$this->assertSame( $expected_options, $options );
		$this->assertSame(
			[
				'value' => 'default' === $expected['filter_value'] ? $default_ca_file : $expected['filter_value'],
				'url'   => $url,
			],
			$this->filtered
		);
	}
}
