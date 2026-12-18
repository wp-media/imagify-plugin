<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\ImagifyViews;

use Imagify_Views;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for the payment modal template.
 *
 * @covers Imagify_Views::get_template
 *
 * @group  ImagifyViews
 */
class Test_ModalPayment extends TestCase {
	/**
	 * Whether the test uses the API.
	 *
	 * @var bool
	 */
	protected $useApi = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase

	/**
	 * The API key must not be printed in the payment modal markup.
	 */
	public function testShouldNotExposeApiKeyInPaymentIframe() {
		$api_key = 'secret-api-key-1379';

		add_filter(
			'pre_option_imagify_settings',
			static function () use ( $api_key ) {
				return [ 'api_key' => $api_key ];
			}
		);

		$output = Imagify_Views::get_instance()->get_template( 'modal-payment', [ 'attachments_number' => 0 ] );

		remove_all_filters( 'pre_option_imagify_settings' );

		$this->assertStringContainsString( 'id="imagify-payment-iframe"', $output );
		$this->assertStringContainsString( 'data-src="', $output );
		$this->assertStringNotContainsString( 'data-imagify-api', $output );
		$this->assertStringNotContainsString( $api_key, $output );
	}
}
