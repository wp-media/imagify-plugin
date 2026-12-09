<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\Functions;

use Imagify\Tests\Integration\TestCase;

/**
 * Tests get_imagify_attachment_optimization_text(): the API message stored with a media is never printed as markup.
 *
 * @covers get_imagify_attachment_optimization_text
 * @group  ApiMessageEscaping
 */
class Test_GetImagifyAttachmentOptimizationText extends TestCase {
	/**
	 * This test does not call the API.
	 *
	 * @var bool
	 */
	protected $useApi = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase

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

	/**
	 * Creates a real image attachment and simulates the Media Library list view.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		global $pagenow;

		$this->pagenow = $pagenow;
		$pagenow       = 'upload.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$file = get_temp_dir() . 'imagify-message-escaping.jpg';
		$img  = imagecreatetruecolor( 20, 20 );

		imagejpeg( $img, $file );
		unset( $img ); // imagedestroy() is deprecated since PHP 8.5 and has no effect since PHP 8.0.

		$this->attachment_id = self::factory()->attachment->create_upload_object( $file );
	}

	/**
	 * Restores the globals and deletes the attachment.
	 *
	 * @return void
	 */
	public function tear_down() {
		global $pagenow;

		$pagenow = $this->pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		wp_delete_attachment( $this->attachment_id, true );

		parent::tear_down();
	}

	/**
	 * Test: the stored message is printed with only the allowed markup.
	 *
	 * The message is written straight into `_imagify_data`, as earlier versions stored it.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		update_post_meta(
			$this->attachment_id,
			'_imagify_data',
			[
				'message' => $config['message'],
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

		foreach ( $expected['contains'] as $needle ) {
			$this->assertStringContainsString( $needle, $output );
		}

		foreach ( $expected['not_contains'] as $needle ) {
			$this->assertStringNotContainsString( $needle, $output );
		}
	}
}
