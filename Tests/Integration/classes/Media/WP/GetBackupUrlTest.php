<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Media\WP;

use Imagify\Media\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Media\WP::get_backup_url().
 *
 * @covers \Imagify\Media\WP::get_backup_url
 *
 * @group  Backup
 */
class GetBackupUrlTest extends TestCase {
	use AttachmentFixtureTrait;
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Clears the backup state.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_backup_state();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		$this->tear_down_backup_state();
		wp_set_current_user( 0 );

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests the URL of the backup of a media.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnThePreviewUrl( $config, $expected ) {
		if ( $config['role'] ) {
			wp_set_current_user( self::factory()->user->create( [ 'role' => $config['role'] ] ) );
		}

		$attachment_id = $config['attachment'] ? $this->create_image_attachment() : 0;
		$url           = ( new WP( $attachment_id ) )->get_backup_url();

		if ( false === $expected['url'] ) {
			$this->assertFalse( $url );
			return;
		}

		$backup_root = (string) get_imagify_backup_dir_path( true );

		$this->assertStringStartsWith( admin_url( 'admin-ajax.php' ), $url );

		foreach ( $expected['contains'] as $needle ) {
			$this->assertStringContainsString( str_replace( '{media_id}', (string) $attachment_id, $needle ), $url );
		}

		$this->assertStringNotContainsString( basename( rtrim( $backup_root, '/' ) ) . '/', $url );
		$this->assertStringNotContainsString( 'wp-content', $url );
	}
}
