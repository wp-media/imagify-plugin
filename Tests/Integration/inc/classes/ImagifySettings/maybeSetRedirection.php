<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\ImagifySettings;

use Imagify_Settings;
use Imagify\Tests\Integration\TestCase;

/**
 * @covers Imagify_Settings::maybe_set_redirection
 *
 * @group  ImagifySettings
 */
class Test_MaybeSetRedirection extends TestCase {
	protected $useApi = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase

	/**
	 * Original $_POST and $_REQUEST, restored after each test.
	 *
	 * @var array
	 */
	private $superglobals = [];

	/**
	 * Callback denying the custom-folders bulk-optimize capability, when set.
	 *
	 * @var callable|null
	 */
	private $deny_custom_folders_bulk_optimize = null;

	public function set_up() {
		parent::set_up();

		$this->superglobals = [ $_POST, $_REQUEST ];

		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );

		if ( is_multisite() ) {
			// Network-activated, only a super admin can reach the network settings and the network bulk page.
			grant_super_admin( $user_id );
		}

		wp_set_current_user( $user_id );
	}

	public function tear_down() {
		[ $_POST, $_REQUEST ] = $this->superglobals;

		if ( $this->deny_custom_folders_bulk_optimize ) {
			remove_filter( 'imagify_current_user_can', $this->deny_custom_folders_bulk_optimize, 10 );
			$this->deny_custom_folders_bulk_optimize = null;
		}

		parent::tear_down();
	}

	/**
	 * @dataProvider configTestData
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$_POST    = [];
		$_REQUEST = [];

		if ( null !== $config['nonce'] ) {
			$_POST['_wpnonce'] = wp_create_nonce( $config['nonce'] );
		}

		if ( $config['submit_goto_bulk'] ) {
			$_POST['submit-goto-bulk'] = '1';
		}

		if ( ! empty( $config['deny_custom_folders_bulk_optimize'] ) ) {
			$this->deny_custom_folders_bulk_optimize = static function ( $user_can, $capacity, $describer, $media_id, $context ) {
				if ( 'custom-folders' === $context && 'bulk-optimize' === $describer ) {
					return false;
				}

				return $user_can;
			};

			add_filter( 'imagify_current_user_can', $this->deny_custom_folders_bulk_optimize, 10, 5 );
		}

		$this->assertSame( [ 'new' ], Imagify_Settings::get_instance()->maybe_set_redirection( [ 'new' ], [ 'old' ] ) );

		if ( imagify_is_active_for_network() ) {
			// Network-activated: the settings live in the network admin, so the bulk page does too.
			$expected_redirect = isset( $expected['network_redirect'] ) ? $expected['network_redirect'] : null;

			if ( null === $expected_redirect ) {
				$this->assertArrayNotHasKey( '_wp_http_referer', $_REQUEST );
			} else {
				$this->assertSame( esc_url_raw( network_admin_url( $expected_redirect ) ), $_REQUEST['_wp_http_referer'] );
			}

			return;
		}

		if ( null === $expected['redirect'] ) {
			$this->assertArrayNotHasKey( '_wp_http_referer', $_REQUEST );
		} else {
			$this->assertSame(
				esc_url_raw( get_admin_url( get_current_blog_id(), $expected['redirect'] ) ),
				$_REQUEST['_wp_http_referer']
			);
		}
	}
}
