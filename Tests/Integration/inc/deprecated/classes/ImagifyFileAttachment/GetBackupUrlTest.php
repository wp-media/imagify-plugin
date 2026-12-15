<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\deprecated\classes\ImagifyFileAttachment;

use Imagify\Tests\Integration\TestCase;
use Imagify_File_Attachment;

/**
 * Tests for Imagify_File_Attachment::get_backup_url().
 *
 * @covers Imagify_File_Attachment::get_backup_url
 *
 * @group  Backup
 */
class GetBackupUrlTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Silences the deprecation error of the class.
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'imagify_deprecated_class_trigger_error', '__return_false' );
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		remove_filter( 'imagify_deprecated_class_trigger_error', '__return_false' );

		parent::tear_down();
	}

	/**
	 * Tests the URL given by the getter.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnThePreviewUrl( $config, $expected ) {
		$url = ( new Imagify_File_Attachment( [ 'file_id' => $config['id'] ] ) )->get_backup_url();

		if ( ! $expected['url'] ) {
			$this->assertFalse( $url );
			return;
		}

		$this->assertStringContainsString( admin_url( 'admin-ajax.php' ), $url );
		$this->assertStringContainsString( 'action=imagify_backup_preview', $url );
		$this->assertStringContainsString( 'context=custom-folders', $url );
		$this->assertStringContainsString( 'media_id=' . $config['id'], $url );
		$this->assertStringNotContainsString( 'imagify-backup-', $url );
	}
}
