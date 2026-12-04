<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\Imagify;

use Imagify;
use Imagify\Tests\Integration\TestCase;
use ReflectionMethod;

/**
 * Tests that requests to the Imagify API validate the server's TLS certificate.
 *
 * @covers \Imagify::get_status
 * @covers \Imagify::get_curl_ssl_options
 * @group  ApiSslVerification
 */
class Test_SslVerification extends TestCase {

	/**
	 * Arguments of the last request sent through the WordPress HTTP API.
	 *
	 * @var array|null
	 */
	private $request_args;

	public function set_up() {
		parent::set_up();

		$this->request_args = null;

		add_filter( 'pre_http_request', [ $this, 'capture_request' ], 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', [ $this, 'capture_request' ] );
		remove_all_filters( 'https_ssl_verify' );

		parent::tear_down();
	}

	/**
	 * Records the request arguments and short-circuits the request.
	 *
	 * @param false|array $response    Short-circuit value.
	 * @param array       $parsed_args Request arguments.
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
	 * Test: API requests sent through the WordPress HTTP API verify the certificate.
	 */
	public function testShouldVerifyCertificateOnHttpApiRequests() {
		Imagify::get_instance()->get_status( 'imagify-ssl-test-' . wp_generate_password( 8, false ) );

		$this->assertIsArray( $this->request_args, 'The API request was not sent.' );
		$this->assertTrue( $this->request_args['sslverify'] );
	}

	/**
	 * Test: image uploads sent through cURL verify the peer and the host name against the WordPress CA bundle.
	 */
	public function testShouldVerifyCertificateOnCurlRequests() {
		$options = $this->get_curl_ssl_options();

		$this->assertTrue( $options[ CURLOPT_SSL_VERIFYPEER ] );
		$this->assertSame( 2, $options[ CURLOPT_SSL_VERIFYHOST ] );
		$this->assertFileExists( $options[ CURLOPT_CAINFO ] );
	}

	/**
	 * Test: image uploads go through get_curl_ssl_options() before any request is sent.
	 *
	 * The filter callback throws so the request is never sent: curl_http_call() turns the exception into a WP_Error.
	 */
	public function testShouldApplyTheTlsOptionsToImageUploads() {
		$checked_url = null;

		add_filter(
			'https_ssl_verify',
			function ( $verify, $url = '' ) use ( &$checked_url ) {
				$checked_url = $url;

				throw new \Exception( 'imagify-tls-options-reached' );
			},
			10,
			2
		);

		$file = get_temp_dir() . 'imagify-tls-upload.jpg';

		file_put_contents( $file, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$result = Imagify::get_instance()->upload_image( [ 'image' => $file ] );

		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$this->assertSame( Imagify::API_ENDPOINT . 'upload/', $checked_url );
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'imagify-tls-options-reached', $result->get_error_message() );
	}

	/**
	 * Test: the core `https_ssl_verify` filter is the only way to turn verification off for cURL requests.
	 */
	public function testShouldHonourCoreFilterOnCurlRequests() {
		add_filter( 'https_ssl_verify', '__return_false' );

		$options = $this->get_curl_ssl_options();

		$this->assertFalse( $options[ CURLOPT_SSL_VERIFYPEER ] );
		$this->assertSame( 0, $options[ CURLOPT_SSL_VERIFYHOST ] );
	}

	/**
	 * Calls Imagify::get_curl_ssl_options() for the upload endpoint.
	 *
	 * @return array
	 */
	private function get_curl_ssl_options(): array {
		$method = new ReflectionMethod( Imagify::class, 'get_curl_ssl_options' );
		$method->setAccessible( true );

		return $method->invoke( Imagify::get_instance(), Imagify::API_ENDPOINT . 'upload/' );
	}
}
