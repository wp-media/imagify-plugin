<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Abilities\GetMediaStatus;

use Imagify\Optimization\Data\WP;
use Imagify\Tests\Integration\TestCase;

/**
 * @group Abilities
 */
class RegisterAbilityTest extends TestCase {

	protected $useApi = false;

	public function set_up() {
		parent::set_up();

		if ( version_compare( $GLOBALS['wp_version'], '6.9', '<' ) ) {
			$this->markTestSkipped( 'WordPress 6.9+ required for Abilities API.' );
		}
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		remove_all_filters( 'imagify_capacity' );
		parent::tear_down();
	}

	/**
	 * @dataProvider configTestData
	 */
	public function testShouldReturnExpected( array $config, array $expected ): void {
		$this->set_up_user( $config['has_permission'] );

		$ability = wp_get_ability( 'imagify/get-media-status' );

		$this->assertNotNull( $ability, 'Ability should be registered.' );

		$result = $ability->execute( $config['args'] ?? [] );

		if ( $expected['is_error'] ) {
			$this->assertInstanceOf( 'WP_Error', $result, 'Should return WP_Error when user lacks permission.' );
			return;
		}

		$this->assertIsArray( $result, 'Should return array when user has permission.' );

		foreach ( $expected['has_keys'] as $key ) {
			$this->assertArrayHasKey( $key, $result, "Result should contain key '{$key}'." );
		}
	}

	/**
	 * Tests that all response fields have the correct types when an invalid media ID (0) is given.
	 */
	public function testErrorResponseFieldTypesOnInvalidMediaId(): void {
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user_id );

		$ability = wp_get_ability( 'imagify/get-media-status' );
		$result  = $ability->execute( [ 'media_id' => 0 ] );

		$this->assertSame( 'error', $result['status'] );
		$this->assertIsString( $result['error_message'] );
		$this->assertNotEmpty( $result['error_message'] );
		$this->assertNull( $result['optimization_level'] );
		$this->assertIsInt( $result['original_size'] );
		$this->assertIsInt( $result['optimized_size'] );
		$this->assertIsBool( $result['webp_available'] );
		$this->assertIsBool( $result['avif_available'] );
	}

	/**
	 * Tests that all response fields have the correct types for an unoptimized attachment.
	 */
	public function testSuccessResponseFieldTypesForUnoptimizedAttachment(): void {
		$attachment_id = self::factory()->attachment->create();
		$user_id       = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user_id );

		$ability = wp_get_ability( 'imagify/get-media-status' );
		$result  = $ability->execute( [ 'media_id' => $attachment_id ] );

		$this->assertIsString( $result['status'] );
		$this->assertContains( $result['status'], [ 'success', 'error', 'unoptimized' ] );
		$this->assertIsInt( $result['original_size'] );
		$this->assertIsInt( $result['optimized_size'] );
		$this->assertGreaterThanOrEqual( 0, $result['original_size'] );
		$this->assertGreaterThanOrEqual( 0, $result['optimized_size'] );
		$this->assertIsBool( $result['webp_available'] );
		$this->assertIsBool( $result['avif_available'] );
	}

	/**
	 * The sizes must be the full-size figures the media library shows, not the total of all sizes.
	 *
	 * @dataProvider fullSizeFiguresData
	 *
	 * @param array $next_gen Next-gen full sizes, keyed by size name.
	 * @param int   $expected Expected optimized size in bytes.
	 */
	public function testSizesShouldDescribeTheFullSizeFile( array $next_gen, int $expected ): void {
		$attachment_id = self::factory()->attachment->create(
			[
				'file'           => '2026/08/full-size-figures.jpg',
				'post_mime_type' => 'image/jpeg',
			]
		);
		$file          = get_attached_file( $attachment_id );

		// The full-size file on disk: like the media library, it is read when there is no next-gen version.
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, str_repeat( 'a', 150000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$data  = new WP( $attachment_id );
		$sizes = [
			'full'      => 160000,
			'thumbnail' => 40000,
		] + $next_gen;

		foreach ( $sizes as $size => $bytes ) {
			$data->update_size_optimization_data(
				$size,
				[
					'success'        => true,
					'status'         => 'success',
					'level'          => 2,
					'original_size'  => 'thumbnail' === $size ? 50000 : 200000,
					'optimized_size' => $bytes,
				]
			);
		}

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$result = wp_get_ability( 'imagify/get-media-status' )->execute( [ 'media_id' => $attachment_id ] );

		wp_delete_file( $file );

		$this->assertSame( 200000, $result['original_size'] );
		$this->assertSame( $expected, $result['optimized_size'] );
	}

	/**
	 * Next-gen versions of the full size, and the figure to report for each set.
	 */
	public function fullSizeFiguresData(): array {
		return [
			'thumbnails only' => [ [], 150000 ],
			'WebP'            => [ [ 'full@imagify-webp' => 120000 ], 120000 ],
			'WebP and AVIF'   => [
				[
					'full@imagify-webp' => 120000,
					'full@imagify-avif' => 100000,
				],
				100000,
			],
		];
	}

	/**
	 * Test that the imagify_capacity filter is honoured for an administrator.
	 *
	 * An admin user would normally pass the permission check. When a filter
	 * replaces the resolved capacity with 'do_not_allow' (a reserved WordPress
	 * capability no user can be granted), the ability must return a WP_Error.
	 *
	 * @return void
	 */
	public function testShouldDenyAccessWhenCapacityFilterReturnsFalse(): void {
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $user_id );

		add_filter( 'imagify_capacity', static function () { return 'do_not_allow'; } );

		$ability = wp_get_ability( 'imagify/get-media-status' );

		$this->assertNotNull( $ability, 'Ability should be registered.' );

		$result = $ability->execute( [ 'media_id' => 0 ] );

		$this->assertInstanceOf( 'WP_Error', $result, 'Should return WP_Error when imagify_capacity filter denies access.' );
	}

	/**
	 * Creates and sets a current user with or without the manage_options capability.
	 */
	private function set_up_user( bool $has_permission ): void {
		$user_id = self::factory()->user->create( [
			'role' => $has_permission ? 'administrator' : 'subscriber',
		] );
		wp_set_current_user( $user_id );
	}

	/**
	 * The filename and URL inputs must be registered, and no input may be
	 * required on its own since the three identifiers are interchangeable.
	 */
	public function testShouldRegisterFilenameAndUrlInputs(): void {
		$ability = wp_get_ability( 'imagify/get-media-status' );

		$this->assertNotNull( $ability, 'Ability should be registered.' );

		$input_schema = $ability->get_input_schema();

		$this->assertArrayHasKey( 'media_id', $input_schema['properties'] );
		$this->assertArrayHasKey( 'media_filename', $input_schema['properties'] );
		$this->assertArrayHasKey( 'media_url', $input_schema['properties'] );
		$this->assertArrayNotHasKey( 'required', $input_schema );
	}

	/**
	 * End-to-end proof of the feature: an attachment identified only by its file
	 * name returns that attachment's status, not an error.
	 */
	public function testShouldReturnStatusForAttachmentIdentifiedByFilename(): void {
		$attachment_id = self::factory()->attachment->create(
			[
				'file'           => '2026/08/status-by-name.jpg',
				'post_mime_type' => 'image/jpeg',
			]
		);
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$ability = wp_get_ability( 'imagify/get-media-status' );

		$by_id       = $ability->execute( [ 'media_id' => $attachment_id ] );
		$by_filename = $ability->execute( [ 'media_filename' => 'status-by-name.jpg' ] );

		$this->assertSame( $by_id, $by_filename, 'Resolving by file name should match resolving by ID.' );
		$this->assertNotSame( 'error', $by_filename['status'] );
	}

	/**
	 * An unknown file name must fail with an explicit message rather than
	 * silently falling back to another attachment.
	 */
	public function testShouldReturnErrorForUnknownFilename(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$result = wp_get_ability( 'imagify/get-media-status' )->execute( [ 'media_filename' => 'not-in-library.jpg' ] );

		$this->assertSame( 'error', $result['status'] );
		$this->assertStringContainsString( 'not-in-library.jpg', $result['error_message'] );
	}
}
