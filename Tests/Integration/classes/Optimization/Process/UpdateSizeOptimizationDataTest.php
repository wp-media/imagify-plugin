<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Optimization\Process;

use Imagify\Tests\Integration\TestCase;
use WP_Error;

/**
 * Tests for \Imagify\Optimization\Process\AbstractProcess::update_size_optimization_data().
 *
 * Runs against a real attachment and checks what ends up in its `_imagify_data` meta: the API response is untrusted,
 * so no markup from it may be stored.
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::update_size_optimization_data
 * @group  ApiMessageEscaping
 */
class UpdateSizeOptimizationDataTest extends TestCase {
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
	 * Creates a real image attachment.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$file = get_temp_dir() . 'imagify-update-size-optimization-data.jpg';
		$img  = imagecreatetruecolor( 20, 20 );

		imagejpeg( $img, $file );
		unset( $img ); // imagedestroy() is deprecated since PHP 8.5 and has no effect since PHP 8.0.

		$this->attachment_id = self::factory()->attachment->create_upload_object( $file );
	}

	/**
	 * Deletes the attachment and its files.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_delete_attachment( $this->attachment_id, true );

		parent::tear_down();
	}

	/**
	 * Test: the stored message and error never contain markup, and an empty message is not stored.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 *
	 * @return void
	 */
	public function testShouldReturnExpected( $config, $expected ) {
		$process = imagify_get_optimization_process( $this->attachment_id, 'wp' );

		$this->assertTrue( $process->is_valid() );

		$response = isset( $config['wp_error'] )
			? new WP_Error( 'error 400', $config['wp_error'] )
			: (object) $config['response'];

		$process->update_size_optimization_data( $response, $config['size'], 1 );

		$data = get_post_meta( $this->attachment_id, '_imagify_data', true );

		if ( null === $expected['message'] ) {
			$this->assertArrayNotHasKey( 'message', $data );
		} else {
			$this->assertSame( $expected['message'], $data['message'] );
		}

		foreach ( $expected['size_data'] as $key => $value ) {
			$this->assertSame( $value, $data['sizes'][ $config['size'] ][ $key ] );
		}
	}
}
