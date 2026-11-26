<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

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
	 * Create an image attachment.
	 *
	 * @param int $author_id Post author, 0 to keep the default.
	 *
	 * @return int
	 */
	private function create_image_attachment( int $author_id = 0 ): int {
		$file  = trailingslashit( get_temp_dir() ) . 'fixture-' . uniqid() . '.jpg';
		$image = imagecreatetruecolor( 120, 80 );

		imagejpeg( $image, $file );
		imagedestroy( $image );

		$attachment_id = $this->factory()->attachment->create_upload_object( $file );

		wp_delete_file( $file );

		if ( $author_id ) {
			wp_update_post(
				[
					'ID'          => $attachment_id,
					'post_author' => $author_id,
				]
			);
		}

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
