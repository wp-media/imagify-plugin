<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Media\SharedFile;

use Imagify\Media\SharedFile;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Media\SharedFile::is_used_by_other_attachment().
 *
 * @covers \Imagify\Media\SharedFile::is_used_by_other_attachment
 *
 * @group  Media
 */
class IsUsedByOtherAttachmentTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Create an attachment pointing to the given file.
	 *
	 * @param string $file Relative file path.
	 *
	 * @return int
	 */
	private function create_attachment( string $file ): int {
		$id = $this->factory()->attachment->create_object(
			[
				'file'           => $file,
				'post_mime_type' => 'image/jpeg',
				'post_status'    => 'inherit',
			]
		);

		update_post_meta( $id, '_wp_attached_file', $file );

		return $id;
	}

	public function testSharedFileReturnsTrue() {
		$first  = $this->create_attachment( '2026/01/shared.jpg' );
		$second = $this->create_attachment( '2026/01/shared.jpg' );
		$shared = new SharedFile();

		$this->assertTrue( $shared->is_used_by_other_attachment( $first ) );
		$this->assertTrue( $shared->is_used_by_other_attachment( $second ) );
	}

	public function testUniqueFileReturnsFalseAndExcludesSelf() {
		$this->create_attachment( '2026/01/other.jpg' );
		$id = $this->create_attachment( '2026/01/unique.jpg' );

		$this->assertFalse( ( new SharedFile() )->is_used_by_other_attachment( $id ) );
	}

	public function testNonAttachmentPostWithSameMetaIsIgnored() {
		$id      = $this->create_attachment( '2026/01/page-meta.jpg' );
		$post_id = $this->factory()->post->create();

		update_post_meta( $post_id, '_wp_attached_file', '2026/01/page-meta.jpg' );

		$this->assertFalse( ( new SharedFile() )->is_used_by_other_attachment( $id ) );
	}

	public function testTrashedSiblingCounts() {
		$first  = $this->create_attachment( '2026/01/trashed.jpg' );
		$second = $this->create_attachment( '2026/01/trashed.jpg' );

		wp_update_post(
			[
				'ID'          => $second,
				'post_status' => 'trash',
			]
		);

		$this->assertTrue( ( new SharedFile() )->is_used_by_other_attachment( $first ) );
	}

	public function testEmptyMetaReturnsFalse() {
		$first  = $this->create_attachment( '2026/01/empty.jpg' );
		$second = $this->create_attachment( '2026/01/empty.jpg' );

		update_post_meta( $first, '_wp_attached_file', '' );
		update_post_meta( $second, '_wp_attached_file', '' );

		$this->assertFalse( ( new SharedFile() )->is_used_by_other_attachment( $first ) );
	}
}
