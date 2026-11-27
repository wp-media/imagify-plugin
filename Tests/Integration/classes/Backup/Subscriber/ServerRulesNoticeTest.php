<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Backup\Preview;
use Imagify\Backup\Subscriber;
use Imagify\Notices\Notices;
use Imagify\Tests\Integration\classes\Backup\StorageDouble;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for the nginx rules notice of \Imagify\Backup\Subscriber.
 *
 * @covers \Imagify\Backup\Subscriber::maybe_display_notice
 * @covers \Imagify\Backup\Subscriber::should_display_notice
 * @group  Backup
 */
class ServerRulesNoticeTest extends TestCase {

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
	 * Prepares a legacy backup folder, an admin user and the Media Library screen.
	 */
	public function set_up() {
		global $is_nginx;

		parent::set_up();

		$this->is_nginx = $is_nginx;
		$this->uploads  = trailingslashit( get_temp_dir() ) . 'imagify-rules-notice-' . wp_generate_password( 8, false ) . '/';

		wp_mkdir_p( $this->uploads . 'backup' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		set_current_screen( 'upload' );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		global $is_nginx;

		$is_nginx = $this->is_nginx;

		imagify_get_filesystem()->delete( $this->uploads, true );
		set_current_screen( 'front' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Builds a subscriber on the test folders.
	 *
	 * @return Subscriber
	 */
	private function make_subscriber(): Subscriber {
		$storage = new StorageDouble( $this->uploads, $this->uploads . 'no-custom-folders/' );

		return new Subscriber( $storage, new Preview( $storage ) );
	}

	/**
	 * Prints the notice.
	 *
	 * @return string
	 */
	private function get_notice(): string {
		ob_start();
		$this->make_subscriber()->maybe_display_notice();

		return (string) ob_get_clean();
	}

	/**
	 * On nginx, the notice gives prefix rules that regex locations cannot override.
	 */
	public function testNoticeGivesPrefixRulesOnNginx() {
		global $is_nginx;

		$is_nginx = true;

		$uploads   = trailingslashit( '/' . trim( (string) wp_parse_url( wp_upload_dir()['baseurl'], PHP_URL_PATH ), '/' ) );
		$site_root = trailingslashit( '/' . trim( (string) wp_parse_url( imagify_get_filesystem()->get_site_root_url(), PHP_URL_PATH ), '/' ) );
		$notice    = $this->get_notice();

		$this->assertStringContainsString( 'imagify-backup-folder-rules-notice', $notice );
		$this->assertStringContainsString( 'location ^~ ' . $uploads . 'backup/ { deny all; }', $notice );
		$this->assertStringContainsString( 'location ^~ ' . $site_root . 'imagify-backup/ { deny all; }', $notice );
		$this->assertStringNotContainsString( 'location ~', $notice );
	}

	/**
	 * Other servers get no notice: the folder rules files cover them.
	 */
	public function testNoNoticeOnOtherServers() {
		global $is_nginx;

		$is_nginx = false;

		$this->assertSame( '', $this->get_notice() );
	}

	/**
	 * Users who do not manage Imagify get no notice.
	 */
	public function testNoNoticeForOtherUsers() {
		global $is_nginx;

		$is_nginx = true;
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$this->assertSame( '', $this->get_notice() );
	}

	/**
	 * A dismissed notice stays hidden.
	 */
	public function testNoNoticeOnceDismissed() {
		global $is_nginx;

		$is_nginx = true;
		update_user_meta( get_current_user_id(), Notices::DISMISS_META_NAME, [ Subscriber::NOTICE_ID ] );

		$this->assertSame( '', $this->get_notice() );
	}

	/**
	 * No notice once the legacy folder is gone and the backups sit in the dedicated folder.
	 */
	public function testNoNoticeWithoutLegacyFolder() {
		global $is_nginx;

		$is_nginx = true;
		imagify_get_filesystem()->delete( $this->uploads . 'backup', true );
		$notice = $this->get_notice();
		wp_mkdir_p( $this->uploads . 'backup' );

		$this->assertSame( '', $notice );
	}
}
