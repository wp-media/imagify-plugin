<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Backup\Preview;
use Imagify\Backup\Storage;
use Imagify\Backup\Subscriber;
use Imagify\Notices\Notices;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for the nginx rules notice of \Imagify\Backup\Subscriber.
 *
 * @covers \Imagify\Backup\Subscriber::maybe_display_notice
 * @covers \Imagify\Backup\Subscriber::should_display_notice
 *
 * @group  Backup
 */
class MaybeDisplayNoticeTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Value of the $is_nginx global before the test.
	 *
	 * @var bool
	 */
	private $is_nginx;

	/**
	 * Folder standing for the uploads directory.
	 *
	 * @var string
	 */
	private $uploads;

	/**
	 * Prepares an admin user and the Media Library screen.
	 */
	public function set_up() {
		global $is_nginx;

		parent::set_up();

		$this->is_nginx = $is_nginx;
		$this->uploads  = trailingslashit( wp_upload_dir()['basedir'] ) . 'imagify-rules-notice-' . wp_generate_password( 8, false ) . '/';

		wp_mkdir_p( $this->uploads );
		set_current_screen( 'upload' );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		global $is_nginx;

		$is_nginx = $this->is_nginx;

		imagify_get_filesystem()->delete( $this->uploads, true );
		remove_all_filters( 'imagify_backup_directory' );
		delete_option( Storage::STATE_OPTION );
		set_current_screen( 'front' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Tests the notice printed for a server, a user and a state of the backup folders.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldDisplayTheNoticeOnlyWhenNeeded( $config, $expected ) {
		global $is_nginx;

		if ( 'single' === $config['site'] ) {
			$this->skipUnlessSite( 'single' );
		} elseif ( 'multisite' === $config['site'] && ! is_multisite() ) {
			$this->markTestSkipped( 'Runs on a multisite site only.' );
		}

		$is_nginx = $config['nginx'];

		if ( $config['legacy_folder'] ) {
			wp_mkdir_p( $this->uploads . 'backup' );
		}

		if ( $config['filtered_root'] ) {
			$filtered = $this->resolve( $config['filtered_root'] );

			add_filter(
				'imagify_backup_directory',
				function () use ( $filtered ) {
					return $filtered;
				}
			);
			update_option( Storage::STATE_OPTION, [ 'state' => 'filtered' ] );
		}

		wp_set_current_user( self::factory()->user->create( [ 'role' => $config['role'] ] ) );

		$storage    = new StorageDouble( $this->uploads, imagify_get_filesystem()->get_site_root() . 'imagify-backup/' );
		$subscriber = new Subscriber( $storage, new Preview( $storage ) );

		if ( 'site' === $config['dismissed'] ) {
			Notices::dismiss_notice( $subscriber->get_notice_id() );
		} elseif ( 'other_site' === $config['dismissed'] ) {
			Notices::dismiss_notice( Subscriber::NOTICE_ID . '-' . self::factory()->blog->create() );
		}

		$notice = $this->get_notice( $subscriber );

		if ( $expected['empty'] ) {
			$this->assertSame( '', $notice );
			return;
		}

		foreach ( $expected['contains'] as $needle ) {
			$this->assertStringContainsString( $this->resolve( $needle ), $notice );
		}

		foreach ( $expected['not_contains'] as $needle ) {
			$this->assertStringNotContainsString( $this->resolve( $needle ), $notice );
		}
	}

	/**
	 * Prints the notice.
	 *
	 * @param Subscriber $subscriber The subscriber.
	 *
	 * @return string
	 */
	private function get_notice( Subscriber $subscriber ): string {
		ob_start();
		$subscriber->maybe_display_notice();

		return (string) ob_get_clean();
	}

	/**
	 * Replaces the placeholders of an expected string.
	 *
	 * `{uploads}` is the folder standing for the uploads directory, `{outside}` a folder outside the site root,
	 * `{uploads_path}` and `{site_root_path}` the URL paths of that folder and of the site root, and
	 * `{main_uploads_path}` the URL path of the uploads directory of the main site.
	 *
	 * @param string $value Value with placeholders.
	 *
	 * @return string
	 */
	private function resolve( string $value ): string {
		$filesystem = imagify_get_filesystem();
		$site_root  = trailingslashit( '/' . trim( (string) wp_parse_url( $filesystem->get_site_root_url(), PHP_URL_PATH ), '/' ) );
		$uploads    = $site_root . $filesystem->make_path_relative( $this->uploads );

		$main = trailingslashit( '/' . trim( (string) wp_parse_url( (string) $filesystem->get_main_upload_baseurl(), PHP_URL_PATH ), '/' ) );

		return str_replace(
			[ '{uploads_path}', '{site_root_path}', '{main_uploads_path}', '{uploads}', '{outside}' ],
			[ $uploads, $site_root, $main, $this->uploads, trailingslashit( get_temp_dir() ) . 'imagify-outside/' ],
			$value
		);
	}
}
