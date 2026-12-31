<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\Imagify;

use Imagify;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests Imagify::get_user() when the stored API key changes after the client was created.
 *
 * @covers \Imagify::get_user
 * @covers \Imagify::get_all_headers
 * @group  ApiKeyChange
 */
class Test_GetUser extends TestCase {
	/**
	 * Authorization headers of the requests sent to the Imagify API.
	 *
	 * @var string[]
	 */
	private $sent_authorizations = [];

	/**
	 * User data cached before the test.
	 *
	 * @var object|null
	 */
	private $original_user;

	/**
	 * Captures the requests sent to the Imagify API.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->sent_authorizations = [];
		$this->original_user       = $this->resetPropertyValue( 'user', Imagify::class );

		add_filter( 'pre_http_request', [ $this, 'capture_request' ], 10, 3 );
	}

	/**
	 * Restores the cached user and removes the filter added by the test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', [ $this, 'capture_request' ] );
		$this->setPropertyValue( 'user', Imagify::class, $this->original_user );

		parent::tear_down();
	}

	/**
	 * Records the Authorization header and answers the request without sending it.
	 *
	 * @param false|array $response    Short-circuit value.
	 * @param array       $parsed_args Request arguments.
	 * @param string      $url         Request URL.
	 *
	 * @return false|array
	 */
	public function capture_request( $response, $parsed_args, $url ) {
		if ( 0 !== strpos( $url, Imagify::API_ENDPOINT ) ) {
			return $response;
		}

		$this->sent_authorizations[] = $parsed_args['headers']['Authorization'];

		return [
			'headers'  => [],
			'body'     => '{"id":1}',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	/**
	 * Test: the client created before the key changed requests the account with the new key.
	 *
	 * @return void
	 */
	public function testShouldUseNewKeyWhenKeyChangedAfterInstantiation() {
		$client = $this->create_client( 'oldkey' );

		update_imagify_option( 'api_key', 'newkey' );
		$client->get_user();

		$this->assertSame( [ 'token newkey' ], $this->sent_authorizations );
	}

	/**
	 * Test: the account cached for the previous key is fetched again.
	 *
	 * @return void
	 */
	public function testShouldFetchAgainWhenKeyChangedAfterUserWasCached() {
		$client = $this->create_client( 'oldkey' );
		$client->get_user();

		update_imagify_option( 'api_key', 'newkey' );
		$client->get_user();

		$this->assertSame( [ 'token oldkey', 'token newkey' ], $this->sent_authorizations );
	}

	/**
	 * Test: the first key saved after the client was created is used.
	 *
	 * @return void
	 */
	public function testShouldUseFirstKeySavedAfterInstantiation() {
		$client = $this->create_client( '' );

		update_imagify_option( 'api_key', 'newkey' );
		$client->get_user();

		$this->assertSame( [ 'token newkey' ], $this->sent_authorizations );
	}

	/**
	 * Test: no request is sent once the key is removed.
	 *
	 * @return void
	 */
	public function testShouldReturnErrorWhenKeyWasRemoved() {
		$client = $this->create_client( 'oldkey' );

		update_imagify_option( 'api_key', '' );
		$user = $client->get_user();

		$this->assertWPError( $user );
		$this->assertSame( 'api_key_missing', $user->get_error_code() );
		$this->assertSame( [], $this->sent_authorizations );
	}

	/**
	 * Test: the cached account is reused while the key stays the same.
	 *
	 * @return void
	 */
	public function testShouldReuseCachedUserWhenKeyIsUnchanged() {
		$client = $this->create_client( 'oldkey' );
		$client->get_user();
		$client->get_user();

		$this->assertSame( [ 'token oldkey' ], $this->sent_authorizations );
	}

	/**
	 * Test: the other authenticated requests use the new key too.
	 *
	 * @dataProvider authenticatedCalls
	 *
	 * @param string $method Client method.
	 * @param array  $args   Its arguments.
	 *
	 * @return void
	 */
	public function testShouldUseNewKeyInOtherAuthenticatedRequests( string $method, array $args ) {
		$client = $this->create_client( 'oldkey' );

		update_imagify_option( 'api_key', 'newkey' );
		$client->$method( ...$args );

		$this->assertSame( [ 'token newkey' ], $this->sent_authorizations );
	}

	/**
	 * Client methods that send the Authorization header.
	 *
	 * `get_api_version()` is left out: it caches its response in a static variable for the whole process.
	 *
	 * @return array
	 */
	public function authenticatedCalls(): array {
		return [
			'update_user'       => [ 'update_user', [ [] ] ],
			'get_public_info'   => [ 'get_public_info', [] ],
			'upload_image'      => [ 'upload_image', [ [] ] ],
			'fetch_image'       => [ 'fetch_image', [ [] ] ],
			'get_plans_prices'  => [ 'get_plans_prices', [] ],
			'get_all_prices'    => [ 'get_all_prices', [] ],
			'check_coupon_code' => [ 'check_coupon_code', [ 'code' ] ],
			'check_discount'    => [ 'check_discount', [] ],
		];
	}

	/**
	 * Creates the client while the given key is stored.
	 *
	 * @param string $api_key Stored API key.
	 *
	 * @return Imagify
	 */
	private function create_client( string $api_key ): Imagify {
		update_imagify_option( 'api_key', $api_key );

		return Imagify::get_instance();
	}
}
