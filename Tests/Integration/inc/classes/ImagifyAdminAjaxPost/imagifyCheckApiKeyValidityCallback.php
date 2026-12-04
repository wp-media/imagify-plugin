<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\ImagifyAdminAjaxPost;

use Imagify;
use Imagify_Admin_Ajax_Post;
use WPMedia\PHPUnit\Integration\AjaxTestCase;
use WPMedia\PHPUnit\Integration\HttpRequestTrait;

/**
 * Tests Imagify_Admin_Ajax_Post::imagify_check_api_key_validity_callback().
 *
 * assets/js/options.js inserts the error message as HTML, so text coming from the API must be filtered.
 *
 * @covers Imagify_Admin_Ajax_Post::imagify_check_api_key_validity_callback
 *
 * @uses   imagify_die()
 * @uses   imagify_kses_api_message()
 *
 * @group  ImagifyAdminAjaxPost
 * @group  ApiMessageEscaping
 */
class Test_ImagifyCheckApiKeyValidityCallback extends AjaxTestCase {
	use HttpRequestTrait;

	/**
	 * AJAX action handled by the callback under test.
	 *
	 * @var string
	 */
	protected $action = 'imagify_check_api_key_validity';

	/**
	 * Original API key option.
	 *
	 * @var string
	 */
	private $original_api_key;

	/**
	 * Set up an administrator and HTTP interception.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		// _handleAjax() fires admin_init, which would trigger WordPress' update checks.
		remove_action( 'admin_init', '_maybe_update_core' );
		remove_action( 'admin_init', '_maybe_update_plugins' );
		remove_action( 'admin_init', '_maybe_update_themes' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		Imagify_Admin_Ajax_Post::get_instance()->init();

		$this->original_api_key = get_imagify_option( 'api_key' );

		$this->setup_http();
	}

	/**
	 * Stop mocking HTTP and clean up the request superglobals.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->tear_down_http();

		update_imagify_option( 'api_key', $this->original_api_key );

		unset( $_GET['api_key'], $_GET['imagifycheckapikeynonce'], $_REQUEST['imagifycheckapikeynonce'] );

		parent::tear_down();
	}

	/**
	 * Test: markup and script in the API error are removed before the message is returned.
	 *
	 * @return void
	 */
	public function testShouldFilterTheApiErrorMessage(): void {
		$this->config['http'][ Imagify::API_ENDPOINT . 'status/' ] = [
			'body'     => wp_json_encode(
				[
					'code'   => 'not_authenticated',
					'detail' => 'Invalid key<img src=x onerror="alert(1)"><script>alert(2)</script> <a href="javascript:alert(3)" onclick="alert(4)">help</a>',
				]
			),
			'response' => [
				'code'    => 401,
				'message' => 'Unauthorized',
			],
		];

		$_GET['api_key']                 = 'imagifyxsstest' . strtolower( wp_generate_password( 8, false ) );
		$_GET['imagifycheckapikeynonce'] = wp_create_nonce( 'imagify-check-api-key' );

		$response = $this->callAjaxAction();

		$this->assertFalse( $response->success );
		$this->assertStringStartsWith( 'Invalid key', $response->data );
		$this->assertStringNotContainsString( '<img', $response->data );
		$this->assertStringNotContainsString( '<script', $response->data );
		$this->assertStringNotContainsString( 'onclick', $response->data );
		$this->assertStringNotContainsString( 'javascript:', $response->data );
		$this->assertStringContainsString( '>help</a>', $response->data );
	}
}
