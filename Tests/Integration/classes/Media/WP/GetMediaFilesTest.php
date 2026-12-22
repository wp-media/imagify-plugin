<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Media\WP;

use Imagify\Media\WP;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Media\WP::get_media_files(), with incomplete thumbnail metadata.
 *
 * @covers \Imagify\Media\WP::get_media_files
 * @group  MediaFiles
 */
class GetMediaFilesTest extends TestCase {
	/**
	 * Creates an attachment with the given thumbnail metadata.
	 *
	 * @param array $sizes Value of the 'sizes' metadata.
	 *
	 * @return int
	 */
	private function create_attachment( array $sizes ): int {
		$id = $this->factory()->attachment->create_object(
			[
				'file'           => 'imagify-media-files.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			]
		);

		update_post_meta( $id, '_wp_attached_file', 'imagify-media-files.jpg' );
		update_post_meta(
			$id,
			'_wp_attachment_metadata',
			[
				'file'   => 'imagify-media-files.jpg',
				'width'  => 1000,
				'height' => 800,
				'sizes'  => $sizes,
			]
		);

		return $id;
	}

	/**
	 * Tests that a missing mime-type is inferred from the file name, and a present one is kept.
	 */
	public function testShouldInferMissingMimeType() {
		$id = $this->create_attachment(
			[
				'thumbnail' => [
					'file'   => 'imagify-media-files-150x150.jpg',
					'width'  => 150,
					'height' => 150,
				],
				'medium'    => [
					'file'      => 'imagify-media-files-300x240.webp',
					'width'     => 300,
					'height'    => 240,
					'mime-type' => 'image/webp',
				],
			]
		);

		$files = ( new WP( $id ) )->get_media_files();

		$this->assertSame( 'image/jpeg', $files['thumbnail']['mime-type'] );
		$this->assertSame( 'image/webp', $files['medium']['mime-type'] );
	}

	/**
	 * Tests that an unknown extension gives an empty string, and missing dimensions default to 0.
	 */
	public function testShouldReturnEmptyStringForUnknownType() {
		$id = $this->create_attachment( [ 'thumbnail' => [ 'file' => 'imagify-media-files-150x150.unknownext' ] ] );

		$files = ( new WP( $id ) )->get_media_files();

		$this->assertArrayHasKey( 'thumbnail', $files );
		$this->assertSame( '', $files['thumbnail']['mime-type'] );
		$this->assertSame( 0, $files['thumbnail']['width'] );
		$this->assertSame( 0, $files['thumbnail']['height'] );
	}

	/**
	 * Tests that malformed size entries are skipped.
	 */
	public function testShouldSkipMalformedSizes() {
		$id = $this->create_attachment(
			[
				'thumbnail' => 'garbage',
				'medium'    => [ 'width' => 300 ],
			]
		);

		$files = ( new WP( $id ) )->get_media_files();

		$this->assertSame( [ 'full' ], array_keys( $files ) );
	}
}
