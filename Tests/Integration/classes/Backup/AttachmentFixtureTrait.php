<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\Storage;
use Imagify\Optimization\Process\WP;

/**
 * Creates image attachments with a backup copy, and cleans them up.
 */
trait AttachmentFixtureTrait {

	/**
	 * Attachment IDs created by the test.
	 *
	 * @var int[]
	 */
	private $fixture_ids = [];

	/**
	 * Create an image attachment, without going through the upload hooks.
	 *
	 * @param int $author_id Post author, 0 to keep the default.
	 *
	 * @return int
	 */
	private function create_image_attachment( int $author_id = 0 ): int {
		$uploads  = wp_upload_dir();
		$filename = trailingslashit( $uploads['subdir'] ? ltrim( $uploads['subdir'], '/' ) : '' ) . 'fixture-' . uniqid() . '.jpg';
		$path     = trailingslashit( $uploads['basedir'] ) . $filename;
		$image    = imagecreatetruecolor( 120, 80 );

		wp_mkdir_p( dirname( $path ) );
		imagejpeg( $image, $path );
		imagedestroy( $image );

		$args = [
			'file'           => $filename,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
		];

		if ( $author_id ) {
			$args['post_author'] = $author_id;
		}

		$attachment_id = $this->factory()->attachment->create_object( $args );

		update_post_meta( $attachment_id, '_wp_attached_file', $filename );
		update_post_meta(
			$attachment_id,
			'_wp_attachment_metadata',
			[
				'file'   => $filename,
				'width'  => 120,
				'height' => 80,
				'sizes'  => [],
			]
		);

		$this->fixture_ids[] = $attachment_id;

		return $attachment_id;
	}

	/**
	 * Copy the original of an attachment to its backup path.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return string The backup path.
	 */
	private function create_backup_copy( int $attachment_id ): string {
		$media  = ( new WP( $attachment_id ) )->get_media();
		$backup = $media->get_raw_backup_path();

		wp_mkdir_p( dirname( $backup ) );
		copy( $media->get_raw_original_path(), $backup );

		return $backup;
	}

	/**
	 * Create an attachment whose backup sits in the legacy folder, with a replaced (optimized) file.
	 *
	 * @return array{0:int,1:string} The attachment ID and the SHA-256 of the original.
	 */
	private function create_legacy_attachment(): array {
		$id     = $this->create_image_attachment();
		$media  = ( new WP( $id ) )->get_media();
		$hash   = hash_file( 'sha256', $media->get_raw_original_path() );
		$backup = $this->create_backup_copy( $id );

		$this->assertStringStartsWith( apply_filters( 'imagify_container', null )->get( Storage::class )->get_legacy_root(), $backup );

		file_put_contents( $media->get_raw_original_path(), 'optimized' );

		return [ $id, $hash ];
	}

	/**
	 * Assert that a restore gives back the original file.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $hash SHA-256 of the original.
	 *
	 * @return void
	 */
	private function assertRestoreWorks( int $id, string $hash ): void {
		$process = new WP( $id );

		$this->assertTrue( $process->get_media()->has_backup() );
		$this->assertTrue( $process->restore() );
		$this->assertSame( $hash, hash_file( 'sha256', $process->get_media()->get_raw_original_path() ) );
	}

	/**
	 * Delete the attachments and their backups.
	 *
	 * @return void
	 */
	private function delete_fixtures(): void {
		foreach ( $this->fixture_ids as $attachment_id ) {
			( new WP( $attachment_id ) )->delete_backup();
			wp_delete_attachment( $attachment_id, true );
		}

		$this->fixture_ids = [];
	}
}
