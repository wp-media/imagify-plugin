<?php
declare(strict_types=1);

namespace Imagify\Tests\Unit\classes\Media\SharedFile;

use Brain\Monkey\Functions;
use Imagify\Media\SharedFile;
use Imagify\Tests\Unit\TestCase;
use Mockery;

/**
 * Tests for \Imagify\Media\SharedFile::is_used_by_other_attachment().
 *
 * @covers \Imagify\Media\SharedFile::is_used_by_other_attachment
 * @group  Media
 */
class IsUsedByOtherAttachmentTest extends TestCase {

	/**
	 * Build a wpdb mock with table names.
	 *
	 * @return \wpdb&\Mockery\MockInterface
	 */
	private function wpdb() {
		$wpdb           = Mockery::mock( \wpdb::class );
		$wpdb->postmeta = 'wp_postmeta';
		$wpdb->posts    = 'wp_posts';

		return $wpdb;
	}

	/**
	 * @dataProvider provideInvalidFiles
	 *
	 * @param mixed $meta The meta value.
	 */
	public function testInvalidFileReturnsFalseWithoutQuerying( $meta ): void {
		Functions\when( 'get_post_meta' )->justReturn( $meta );

		$wpdb = $this->wpdb();
		$wpdb->shouldReceive( 'prepare' )->never();
		$wpdb->shouldReceive( 'get_var' )->never();

		$this->assertFalse( ( new SharedFile( $wpdb ) )->is_used_by_other_attachment( 5 ) );
	}

	public function provideInvalidFiles(): array {
		return [
			'empty string' => [ '' ],
			'false'        => [ false ],
			'array'        => [ [ 'a' ] ],
		];
	}

	public function testFoundRowReturnsTrueAndPassesIds(): void {
		Functions\when( 'get_post_meta' )->justReturn( '2026/01/a.jpg' );

		$wpdb = $this->wpdb();
		$wpdb->shouldReceive( 'prepare' )->once()->with( Mockery::type( 'string' ), '2026/01/a.jpg', 5 )->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_var' )->once()->with( 'SQL' )->andReturn( '9' );

		$this->assertTrue( ( new SharedFile( $wpdb ) )->is_used_by_other_attachment( 5 ) );
	}

	public function testNoRowReturnsFalse(): void {
		Functions\when( 'get_post_meta' )->justReturn( '2026/01/a.jpg' );

		$wpdb = $this->wpdb();
		$wpdb->shouldReceive( 'prepare' )->once()->andReturn( 'SQL' );
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( null );

		$this->assertFalse( ( new SharedFile( $wpdb ) )->is_used_by_other_attachment( 5 ) );
	}
}
