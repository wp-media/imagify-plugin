<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\Functions;

use Imagify\Tests\Integration\TestCase;

/**
 * Tests that the API message stored with a media is never printed as markup in the Media Library.
 *
 * @covers get_imagify_attachment_optimization_text
 * @covers \Imagify\Optimization\Process\AbstractProcess::update_size_optimization_data
 * @group  ApiMessageEscaping
 */
class Test_GetImagifyAttachmentOptimizationText extends TestCase {
	protected $useApi = false;

	/**
	 * Attachment ID.
	 *
	 * @var int
	 */
	private $attachment_id;

	/**
	 * Previous value of the $pagenow global.
	 *
	 * @var string|null
	 */
	private $pagenow;

	public function set_up() {
		parent::set_up();

		global $pagenow;

		$this->pagenow = $pagenow;
		$pagenow       = 'upload.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$file = get_temp_dir() . 'imagify-message-escaping.jpg';
		$img  = imagecreatetruecolor( 20, 20 );

		imagejpeg( $img, $file );
		imagedestroy( $img );

		$this->attachment_id = self::factory()->attachment->create_upload_object( $file );
	}

	public function tear_down() {
		global $pagenow;

		$pagenow = $this->pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		wp_delete_attachment( $this->attachment_id, true );

		parent::tear_down();
	}

	/**
	 * Test: markup in the API message is dropped before the message is stored.
	 */
	public function testShouldNotStoreMarkupFromTheApiMessage() {
		$process = imagify_get_optimization_process( $this->attachment_id, 'wp' );

		$this->assertTrue( $process->is_valid() );

		$process->update_size_optimization_data(
			(object) [
				'message'       => 'Done<img src=x onerror="alert(document.domain)">',
				'original_size' => 1000,
				'new_size'      => 800,
			],
			'full',
			1
		);

		$data = get_post_meta( $this->attachment_id, '_imagify_data', true );

		$this->assertSame( 'Done', $data['message'] );
	}

	/**
	 * Test: a message stored before the fix is filtered when it is printed.
	 */
	public function testShouldNotPrintMarkupFromAStoredMessage() {
		update_post_meta(
			$this->attachment_id,
			'_imagify_data',
			[
				'message' => 'Done<img src=x onerror="alert(document.domain)"><script>alert(1)</script>',
				'sizes'   => [
					'full' => [
						'success'        => true,
						'original_size'  => 1000,
						'optimized_size' => 800,
						'percent'        => 20,
					],
				],
				'stats'   => [
					'original_size'  => 1000,
					'optimized_size' => 800,
					'percent'        => 20,
				],
			]
		);
		update_post_meta( $this->attachment_id, '_imagify_status', 'success' );
		update_post_meta( $this->attachment_id, '_imagify_optimization_level', 1 );

		$output = get_imagify_attachment_optimization_text( imagify_get_optimization_process( $this->attachment_id, 'wp' ) );

		$this->assertStringContainsString( '<strong class="big">Done', $output );
		$this->assertStringNotContainsString( 'onerror', $output );
		$this->assertStringNotContainsString( '<script>', $output );
	}
}
