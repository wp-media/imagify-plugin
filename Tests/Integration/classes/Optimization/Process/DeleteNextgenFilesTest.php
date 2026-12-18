<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Optimization\Process;

use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Optimization\Process\AbstractProcess::delete_nextgen_files().
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::delete_nextgen_files
 * @group  Optimization
 */
class DeleteNextgenFilesTest extends TestCase {
	/**
	 * Absolute paths created by the test, removed in tear_down().
	 *
	 * @var array
	 */
	protected $created_files = [];

	/**
	 * Cleans up the files created by the test.
	 */
	public function tear_down() {
		foreach ( $this->created_files as $path ) {
			wp_delete_file( $path );
		}

		$this->created_files = [];

		parent::tear_down();
	}

	/**
	 * Tests that the next-gen files of a thumbnail without mime-type are deleted.
	 */
	public function testShouldDeleteNextgenFilesOfThumbnailWithoutMimeType() {
		list( $id, $nextgen ) = $this->create_attachment();

		$result = ( new WP( $id ) )->delete_nextgen_files( false, true );

		$this->assertTrue( $result );
		$this->assertFileDoesNotExist( $nextgen );
	}

	/**
	 * Tests that a null mime-type injected by a filter does not trigger a fatal error.
	 */
	public function testShouldNotFailWhenMimeTypeIsNull() {
		list( $id ) = $this->create_attachment();

		add_filter(
			'imagify_media_files',
			static function ( $files ) {
				foreach ( $files as $size => $file ) {
					$files[ $size ]['mime-type'] = null;
				}

				return $files;
			}
		);

		$this->assertTrue( ( new WP( $id ) )->delete_nextgen_files( false, true ) );
	}

	/**
	 * Tests that the next-gen file of a size with an unknown mime type is deleted, and a non-image size is skipped.
	 */
	public function testShouldHandleSizesWithUnknownOrNonImageMimeType() {
		list( $id )   = $this->create_attachment();
		$uploads      = wp_upload_dir();
		$base         = 'imagify-nextgen-unknown-' . uniqid();
		$unknown_next = $uploads['basedir'] . '/' . $base . '-1.tiff.webp';
		$pdf_next     = $uploads['basedir'] . '/' . $base . '-2.tiff.webp';

		$this->write( $uploads['basedir'] . '/' . $base . '-1.tiff' );
		$this->write( $unknown_next );
		$this->write( $pdf_next );

		$meta          = wp_get_attachment_metadata( $id );
		$meta['sizes'] = [
			'thumbnail' => [
				'file'   => $base . '-1.tiff',
				'width'  => 150,
				'height' => 150,
			],
			'medium'    => [
				'file'      => $base . '-2.tiff',
				'width'     => 300,
				'height'    => 300,
				'mime-type' => 'application/pdf',
			],
		];
		update_post_meta( $id, '_wp_attachment_metadata', $meta );

		$this->write( $uploads['basedir'] . '/' . $base . '-2.tiff' );

		$this->assertTrue( ( new WP( $id ) )->delete_nextgen_files( false, true ) );
		$this->assertFileDoesNotExist( $unknown_next );
		$this->assertFileExists( $pdf_next );
	}

	/**
	 * Tests that permanently deleting such an attachment succeeds and cleans up.
	 */
	public function testShouldDeleteAttachmentPermanently() {
		list( $id, $nextgen ) = $this->create_attachment();

		$backup = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		wp_mkdir_p( dirname( $backup ) );
		$this->write( $backup );
		$this->assertFileExists( $backup );

		$this->assertNotEmpty( wp_delete_attachment( $id, true ) );
		$this->assertNull( get_post( $id ) );
		$this->assertFileDoesNotExist( $nextgen );
		$this->assertFileDoesNotExist( $backup );
	}

	/**
	 * Creates an attachment whose thumbnail metadata lacks mime-type, with a next-gen file for it.
	 *
	 * @return array Attachment ID and next-gen thumbnail path.
	 */
	private function create_attachment(): array {
		$uploads = wp_upload_dir();
		$base    = 'imagify-nextgen-' . uniqid();
		$thumb   = $base . '-150x150.jpg';

		foreach ( [ $base . '.jpg', $thumb ] as $name ) {
			$this->write( $uploads['basedir'] . '/' . $name );
		}

		$nextgen = $uploads['basedir'] . '/' . $base . '-150x150.jpg.webp';
		$this->write( $nextgen );

		$id = $this->factory()->attachment->create_object(
			[
				'file'           => $base . '.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			]
		);

		update_post_meta( $id, '_wp_attached_file', $base . '.jpg' );
		update_post_meta(
			$id,
			'_wp_attachment_metadata',
			[
				'file'   => $base . '.jpg',
				'width'  => 1000,
				'height' => 800,
				'sizes'  => [
					'thumbnail' => [
						'file'   => $thumb,
						'width'  => 150,
						'height' => 150,
					],
				],
			]
		);

		return [ $id, $nextgen ];
	}

	/**
	 * Writes a placeholder file and registers it for cleanup.
	 *
	 * @param string $path Absolute path.
	 */
	private function write( string $path ) {
		file_put_contents( $path, 'placeholder' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->created_files[] = $path;
	}
}
