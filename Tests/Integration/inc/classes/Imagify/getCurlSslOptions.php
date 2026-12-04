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
	 * URL received by the `https_ssl_verify` filter.
	 *
	 * @var string|null
	 */
	private $filtered_url;

	/**
	 * Removes the filters added by the test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'https_ssl_verify' );

		parent::tear_down();
	}

	/**
	 * Test: the TLS options verify the peer and host against the WordPress CA bundle, unless the core filter turns them off.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$this->filtered_url = null;

		add_filter(
			'https_ssl_verify',
			function ( $verify, $url = '' ) use ( $config ) {
				$this->filtered_url = $url;

				return null === $config['filter_value'] ? $verify : $config['filter_value'];
			},
			10,
			2
		);

		$url     = Imagify::API_ENDPOINT . $config['endpoint'];
		$options = $this->get_reflective_method( 'get_curl_ssl_options', Imagify::class )->invoke( Imagify::get_instance(), $url );

		if ( $expected['ca_bundle'] ) {
			$expected['options'][ CURLOPT_CAINFO ] = ABSPATH . WPINC . '/certificates/ca-bundle.crt';

			$this->assertFileExists( $expected['options'][ CURLOPT_CAINFO ] );
		}

		$this->assertSame( $expected['options'], $options );
		$this->assertSame( $url, $this->filtered_url );
	}
}
