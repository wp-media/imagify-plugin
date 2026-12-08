<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\Imagify;

use Exception;
use Imagify;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests Imagify::curl_http_call().
 *
 * @covers \Imagify::curl_http_call
 * @uses   \Imagify::get_curl_ssl_options
 * @group  ApiSslVerification
 */
class Test_CurlHttpCall extends TestCase {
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
	 * Test: the TLS options are set on the cURL handle before the request is sent.
	 *
	 * The `https_ssl_verify` callback throws, so no request is ever sent: curl_http_call() turns the exception into
	 * a WP_Error. Reaching the callback proves the options are fetched for the requested URL.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$filtered_url = null;

		add_filter(
			'https_ssl_verify',
			function ( $verify, $url = '' ) use ( &$filtered_url, $expected ) {
				$filtered_url = $url;

				throw new Exception( $expected['error_message'] );
			},
			10,
			2
		);

		$file = get_temp_dir() . 'imagify-curl-http-call.jpg';

		file_put_contents( $file, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$result = $this->get_reflective_method( 'curl_http_call', Imagify::class )->invoke(
			Imagify::get_instance(),
			$config['endpoint'],
			[
				'method'    => 'POST',
				'timeout'   => 5,
				'post_data' => [ 'image' => $file ],
			]
		);

		wp_delete_file( $file );

		$this->assertSame( Imagify::API_ENDPOINT . $config['endpoint'], $filtered_url );
		$this->assertWPError( $result );
		$this->assertStringContainsString( $expected['error_message'], $result->get_error_message() );
	}
}
