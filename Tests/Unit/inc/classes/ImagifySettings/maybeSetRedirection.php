<?php
declare(strict_types=1);

namespace Imagify\Tests\Unit\inc\classes\ImagifySettings;

use Brain\Monkey\Functions;
use Imagify\Context\ContextInterface;
use Imagify_Settings;
use Imagify\Tests\Unit\TestCase;
use Mockery;

/**
 * @covers Imagify_Settings::maybe_set_redirection
 *
 * @group  ImagifySettings
 */
class Test_MaybeSetRedirection extends TestCase {
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'IMAGIFY_SLUG' ) ) {
			define( 'IMAGIFY_SLUG', 'imagify' );
		}

		$_POST = [
			'_wpnonce'         => 'nonce',
			'submit-goto-bulk' => '1',
		];

		$_REQUEST = [];

		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_key' )->returnArg();
		Functions\when( 'wp_verify_nonce' )->justReturn( true );
	}

	public function tearDown(): void {
		$_POST    = [];
		$_REQUEST = [];

		parent::tearDown();
	}

	/**
	 * Network-activated, custom folders tables not usable: the network bulk page is not registered.
	 */
	public function testShouldNotRedirectWhenCustomFoldersCanNotBeOptimized(): void {
		Functions\when( 'imagify_is_active_for_network' )->justReturn( true );
		Functions\when( 'imagify_can_optimize_custom_folders' )->justReturn( false );
		Functions\expect( 'imagify_get_context' )->never();
		Functions\expect( 'get_imagify_admin_url' )->never();

		$this->assertSame( [ 'new' ], Imagify_Settings::get_instance()->maybe_set_redirection( [ 'new' ], [ 'old' ] ) );
		$this->assertArrayNotHasKey( '_wp_http_referer', $_REQUEST );
	}

	/**
	 * Network-activated, custom folders can be optimized but the user cannot bulk-optimize them.
	 */
	public function testShouldNotRedirectWhenUserCanNotBulkOptimizeCustomFolders(): void {
		$context = Mockery::mock( ContextInterface::class );
		$context->shouldReceive( 'current_user_can' )->once()->with( 'bulk-optimize' )->andReturn( false );

		Functions\when( 'imagify_is_active_for_network' )->justReturn( true );
		Functions\when( 'imagify_can_optimize_custom_folders' )->justReturn( true );
		Functions\when( 'imagify_get_context' )->justReturn( $context );
		Functions\expect( 'get_imagify_admin_url' )->never();

		$this->assertSame( [ 'new' ], Imagify_Settings::get_instance()->maybe_set_redirection( [ 'new' ], [ 'old' ] ) );
		$this->assertArrayNotHasKey( '_wp_http_referer', $_REQUEST );
	}

	/**
	 * Network-activated and the network bulk page is available: redirect to it.
	 */
	public function testShouldRedirectToNetworkBulkPageWhenAvailable(): void {
		$context = Mockery::mock( ContextInterface::class );
		$context->shouldReceive( 'current_user_can' )->once()->with( 'bulk-optimize' )->andReturn( true );

		Functions\when( 'imagify_is_active_for_network' )->justReturn( true );
		Functions\when( 'imagify_can_optimize_custom_folders' )->justReturn( true );
		Functions\when( 'imagify_get_context' )->justReturn( $context );
		Functions\when( 'esc_url_raw' )->returnArg();
		Functions\expect( 'get_imagify_admin_url' )
			->once()
			->with( 'files-bulk-optimization' )
			->andReturn( 'https://example.org/wp-admin/network/admin.php?page=imagify-bulk-optimization' );

		$this->assertSame( [ 'new' ], Imagify_Settings::get_instance()->maybe_set_redirection( [ 'new' ], [ 'old' ] ) );
		$this->assertSame( 'https://example.org/wp-admin/network/admin.php?page=imagify-bulk-optimization', $_REQUEST['_wp_http_referer'] );
	}
}
