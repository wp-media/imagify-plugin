<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\common;

use Imagify\Optimization\File;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for imagify_cleanup_after_media_deletion(), through the real attachment deletion.
 *
 * @covers ::imagify_cleanup_after_media_deletion
 *
 * @group  Media
 */
class CleanupAfterMediaDeletionTest extends TestCase {
	use AttachmentFixtureTrait;
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Starts from a clean slate.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->set_up_backup_state();
	}

	/**
	 * Cleans the files and the caches.
	 */
	public function tear_down() {
		$this->delete_fixtures();
		$this->tear_down_backup_state();

		parent::tear_down();
		$this->reset_backup_caches();
	}

	/**
	 * Create a second attachment sharing the file and the metadata of the given one.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return int
	 */
	private function create_sibling( int $id ): int {
		$file    = get_post_meta( $id, '_wp_attached_file', true );
		$sibling = $this->factory()->attachment->create_object(
			[
				'file'           => $file,
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			]
		);

		update_post_meta( $sibling, '_wp_attached_file', $file );
		update_post_meta( $sibling, '_wp_attachment_metadata', wp_get_attachment_metadata( $id ) );
		update_post_meta( $sibling, '_imagify_data', get_post_meta( $id, '_imagify_data', true ) );

		$this->fixture_ids[] = $sibling;

		return $sibling;
	}

	/**
	 * Create the WebP and AVIF versions of an attachment's full size.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return string[]
	 */
	private function create_nextgen_files( int $id ): array {
		$path  = ( new WP( $id ) )->get_media()->get_raw_original_path();
		$file  = new File( $path );
		$files = [];

		foreach ( [ 'webp', 'avif' ] as $format ) {
			$nextgen = $file->get_path_to_nextgen( $format );
			file_put_contents( $nextgen, 'nextgen' );
			$files[] = $nextgen;
		}

		return $files;
	}

	/**
	 * Assert that every file exists or none does.
	 *
	 * @param string[] $files  Paths.
	 * @param bool     $exists Expected state.
	 *
	 * @return void
	 */
	private function assertFilesExist( array $files, bool $exists ): void {
		foreach ( $files as $file ) {
			$this->assertSame( $exists, file_exists( $file ), $file );
		}
	}

	public function testUniqueAttachmentIsCleaned() {
		$id      = $this->create_image_attachment();
		$files   = $this->create_nextgen_files( $id );
		$files[] = $this->create_backup_copy( $id );

		wp_delete_attachment( $id, true );

		$this->assertFilesExist( $files, false );
	}

	public function testSharedFileIsKeptThenCleanedWithTheLastSibling() {
		$first = $this->create_image_attachment();
		update_post_meta( $first, '_imagify_data', [ 'status' => 'success' ] );
		$second  = $this->create_sibling( $first );
		$files   = $this->create_nextgen_files( $first );
		$files[] = $this->create_backup_copy( $first );
		$events  = 0;

		add_action(
			'imagify_delete_media',
			static function () use ( &$events ) {
				++$events;
			}
		);

		wp_delete_attachment( $first, true );

		$this->assertSame( 1, $events, 'The deletion hook still fires.' );
		$this->assertFilesExist( $files, true );
		$this->assertNotEmpty( get_post_meta( $second, '_imagify_data', true ) );
		$this->assertTrue( ( new WP( $second ) )->get_media()->has_backup() );

		wp_delete_attachment( $second, true );

		$this->assertFilesExist( $files, false );
	}

	public function testScaledBackupsAreKeptThenCleaned() {
		$first = $this->create_image_attachment();
		$meta  = wp_get_attachment_metadata( $first );
		$file  = get_post_meta( $first, '_wp_attached_file', true );

		$meta['original_image'] = basename( $file );
		$scaled                 = preg_replace( '/\.jpg$/', '-scaled.jpg', $file );

		update_post_meta( $first, '_wp_attached_file', $scaled );
		update_post_meta( $first, '_wp_attachment_metadata', $meta );

		$second = $this->create_sibling( $first );
		$backup = $this->create_backup_copy( $first );
		$files  = [ $backup, preg_replace( '/\.jpg$/', '-scaled.jpg', $backup ) ];

		copy( $backup, $files[1] );

		wp_delete_attachment( $first, true );
		$this->assertFilesExist( $files, true );

		wp_delete_attachment( $second, true );
		$this->assertFilesExist( $files, false );
	}

	public function testTrashedSiblingKeepsFiles() {
		$first   = $this->create_image_attachment();
		$second  = $this->create_sibling( $first );
		$files   = $this->create_nextgen_files( $first );
		$files[] = $this->create_backup_copy( $first );

		wp_trash_post( $second );
		wp_delete_attachment( $first, true );

		$this->assertFilesExist( $files, true );
	}

	public function testSurvivorCanStillBeRestored() {
		$first  = $this->create_image_attachment();
		$second = $this->create_sibling( $first );
		$path   = ( new WP( $first ) )->get_media()->get_raw_original_path();
		$hash   = hash_file( 'sha256', $path );

		$this->create_backup_copy( $first );
		file_put_contents( $path, 'optimized' );

		// The original file itself is protected by the translation plugin in real life.
		$keep_file = static function () {
			return '';
		};
		add_filter( 'wp_delete_file', $keep_file );
		wp_delete_attachment( $first, true );
		remove_filter( 'wp_delete_file', $keep_file );

		$this->assertRestoreWorks( $second, $hash );
	}
}
