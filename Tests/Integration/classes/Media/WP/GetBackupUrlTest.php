<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Media\WP;

use Imagify\Media\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Media\WP::get_backup_url().
 *
 * @covers \Imagify\Media\WP::get_backup_url
 * @group  Backup
 */
class GetBackupUrlTest extends TestCase {
	use AttachmentFixtureTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * The URL goes through the preview endpoint and shows no folder.
	 */
	public function testReturnsPreviewUrlWithoutBackupFolder() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$attachment_id = $this->create_image_attachment();
		$url           = ( new WP( $attachment_id ) )->get_backup_url();
		$backup_root   = (string) get_imagify_backup_dir_path( true );

		$this->assertStringStartsWith( admin_url( 'admin-ajax.php' ), $url );
		$this->assertStringContainsString( 'action=imagify_backup_preview', $url );
		$this->assertStringContainsString( 'context=wp', $url );
		$this->assertStringContainsString( 'media_id=' . $attachment_id, $url );
		$this->assertStringContainsString( '_wpnonce=', $url );
		$this->assertStringNotContainsString( basename( rtrim( $backup_root, '/' ) ) . '/', $url );
		$this->assertStringNotContainsString( 'wp-content', $url );
	}

	/**
	 * An invalid media has no URL.
	 */
	public function testReturnsFalseForInvalidMedia() {
		$this->assertFalse( ( new WP( 0 ) )->get_backup_url() );
	}
}
