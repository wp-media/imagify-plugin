<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Preview;

use Imagify\Backup\Preview;
use Imagify\Backup\Storage;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\TestCase;
use RuntimeException;

/**
 * Tests for \Imagify\Backup\Preview::serve().
 *
 * @covers \Imagify\Backup\Preview
 * @group  Backup
 */
class ServeTest extends TestCase {
	use AttachmentFixtureTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Files to remove after the test.
	 *
	 * @var string[]
	 */
	private $files = [];

	/**
	 * Prepares the die handler and the request.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		// Report the HTTP status of a refusal as the exception code.
		add_filter(
			'wp_die_handler',
			function () {
				return function ( $message, $title, $args ) {
					throw new RuntimeException( 'refused', (int) $args['response'] );
				};
			},
			99
		);
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->delete_fixtures();

		foreach ( $this->files as $file ) {
			if ( is_link( $file ) || file_exists( $file ) ) {
				unlink( $file );
			}
		}

		$_GET = $_REQUEST = [];

		remove_all_filters( 'imagify_backup_preview_max_size' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Builds a preview whose output handling is safe in a test run.
	 *
	 * @return Preview
	 */
	private function make_preview(): Preview {
		$container = apply_filters( 'imagify_container', null );

		return new class( $container->get( Storage::class ) ) extends Preview {
			/**
			 * Leave the test runner's output buffers alone.
			 */
			protected function prepare_output(): void {}

			/**
			 * Do not end the test run.
			 */
			protected function terminate(): void {}
		};
	}

	/**
	 * Sets the current user and the request.
	 *
	 * @param string $role     Role of the user, empty for a visitor.
	 * @param int    $media_id Media ID.
	 * @param array  $override Request values replacing the default ones.
	 */
	private function prepare_request( string $role, int $media_id, array $override = [] ): void {
		wp_set_current_user( $role ? self::factory()->user->create( [ 'role' => $role ] ) : 0 );

		$_GET = $_REQUEST = array_merge(
			[
				'action'   => 'imagify_backup_preview',
				'context'  => 'wp',
				'media_id' => $media_id,
				'_wpnonce' => wp_create_nonce( 'imagify_backup_preview' ),
			],
			$override
		);
	}

	/**
	 * Runs serve() and returns the body, or the refusal status as a negative number.
	 *
	 * @param Preview $preview The preview.
	 *
	 * @return string|int
	 */
	private function run_serve( Preview $preview ) {
		ob_start();

		try {
			$preview->serve();
			return ob_get_clean();
		} catch ( RuntimeException $exception ) {
			ob_end_clean();
			return -1 * $exception->getCode();
		}
	}

	/**
	 * Administrators and editors get the file.
	 *
	 * @dataProvider provideAllowedRoles
	 *
	 * @param string $role Role of the user.
	 */
	public function testAllowedRolesGetTheBackup( string $role ) {
		$id     = $this->create_image_attachment();
		$backup = $this->create_backup_copy( $id );

		$this->prepare_request( $role, $id );

		$this->assertSame( file_get_contents( $backup ), $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public function provideAllowedRoles(): array {
		return [
			'administrator' => [ 'administrator' ],
			'editor'        => [ 'editor' ],
		];
	}

	/**
	 * An author previews the backup of their own attachment.
	 */
	public function testAuthorCanPreviewOwnAttachment() {
		$author = self::factory()->user->create( [ 'role' => 'author' ] );
		$id     = $this->create_image_attachment( $author );
		$backup = $this->create_backup_copy( $id );

		$this->prepare_request( '', $id );
		wp_set_current_user( $author );
		$_GET['_wpnonce'] = $_REQUEST['_wpnonce'] = wp_create_nonce( 'imagify_backup_preview' );

		$this->assertSame( file_get_contents( $backup ), $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * An author cannot preview another user's attachment, nor one without author.
	 *
	 * @dataProvider provideForeignAuthors
	 *
	 * @param string $owner Who owns the attachment: 'other' or 'nobody'.
	 */
	public function testAuthorCannotPreviewOthersAttachment( string $owner ) {
		$other_id = 'other' === $owner ? self::factory()->user->create( [ 'role' => 'author' ] ) : 0;
		$id       = $this->create_image_attachment( $other_id );

		if ( 'nobody' === $owner ) {
			wp_update_post(
				[
					'ID'          => $id,
					'post_author' => 0,
				]
			);
		}

		$this->create_backup_copy( $id );
		$this->prepare_request( 'author', $id );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public function provideForeignAuthors(): array {
		return [
			'another author'    => [ 'other' ],
			'attachment author 0' => [ 'nobody' ],
		];
	}

	/**
	 * A user without the capability is refused.
	 */
	public function testSubscriberIsRefused() {
		$id = $this->create_image_attachment();

		$this->create_backup_copy( $id );
		$this->prepare_request( 'subscriber', $id );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * A logged-out visitor is refused, even with a nonce.
	 */
	public function testLoggedOutVisitorIsRefused() {
		$id = $this->create_image_attachment();

		$this->create_backup_copy( $id );
		$this->prepare_request( '', $id );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * A bad nonce is refused.
	 */
	public function testBadNonceIsRefused() {
		$id = $this->create_image_attachment();

		$this->create_backup_copy( $id );
		$this->prepare_request( 'administrator', $id, [ '_wpnonce' => 'nope' ] );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * Contexts outside the allow-list are refused.
	 */
	public function testUnknownContextIsRefused() {
		$id = $this->create_image_attachment();

		$this->create_backup_copy( $id );
		$this->prepare_request( 'administrator', $id, [ 'context' => 'ngg' ] );

		$this->assertSame( -400, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * The custom folders context is refused for a user who is not an administrator.
	 */
	public function testCustomFoldersContextIsRefusedForEditor() {
		$id = $this->create_image_attachment();

		$this->create_backup_copy( $id );
		$this->prepare_request( 'editor', $id, [ 'context' => 'custom-folders' ] );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * A media without backup is a 404.
	 */
	public function testMissingBackupIsNotFound() {
		$id = $this->create_image_attachment();

		$this->prepare_request( 'administrator', $id );

		$this->assertSame( -404, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * A backup that is not an allowed image type is refused.
	 */
	public function testSvgIsRefused() {
		$id = $this->factory()->attachment->create_object(
			[
				'file'           => 'lab-vector.svg',
				'post_mime_type' => 'image/svg+xml',
				'post_status'    => 'inherit',
			]
		);

		$this->fixture_ids[] = $id;

		update_post_meta( $id, '_wp_attached_file', 'lab-vector.svg' );

		$backup = ( new WP( $id ) )->get_media()->get_raw_backup_path();

		wp_mkdir_p( dirname( $backup ) );
		file_put_contents( $backup, '<svg xmlns="http://www.w3.org/2000/svg"/>' );
		$this->files[] = $backup;

		$this->prepare_request( 'administrator', $id );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * A backup that is a symlink leaving the backup roots is refused.
	 */
	public function testSymlinkLeavingTheRootIsRefused() {
		if ( 'WIN' === strtoupper( substr( PHP_OS, 0, 3 ) ) ) {
			$this->markTestSkipped( 'Symlinks are not reliable on Windows.' );
		}

		$id      = $this->create_image_attachment();
		$media   = ( new WP( $id ) )->get_media();
		$backup  = $media->get_raw_backup_path();
		$outside = trailingslashit( get_temp_dir() ) . 'outside-' . uniqid() . '.jpg';

		copy( $media->get_raw_original_path(), $outside );
		wp_mkdir_p( dirname( $backup ) );

		if ( ! @symlink( $outside, $backup ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$this->markTestSkipped( 'Could not create a symlink.' );
		}

		$this->files[] = $backup;
		$this->files[] = $outside;

		$this->prepare_request( 'administrator', $id );

		$this->assertSame( -403, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * A file above the size cap is refused.
	 */
	public function testOverSizeCapIsRefused() {
		$id = $this->create_image_attachment();

		$this->create_backup_copy( $id );
		add_filter(
			'imagify_backup_preview_max_size',
			function () {
				return 1;
			}
		);
		$this->prepare_request( 'administrator', $id );

		$this->assertSame( -413, $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * No path parameter is honoured.
	 */
	public function testPathParametersAreIgnored() {
		$id     = $this->create_image_attachment();
		$backup = $this->create_backup_copy( $id );

		$this->prepare_request(
			'administrator',
			$id,
			[
				'path' => '/etc/hostname',
				'file' => '/etc/hostname',
			]
		);

		$this->assertSame( file_get_contents( $backup ), $this->run_serve( $this->make_preview() ) );
	}

	/**
	 * The response headers describe a private, non-sniffable image.
	 */
	public function testResponseHeaders() {
		$headers = $this->make_preview()->get_response_headers( '/x/we"ird.jpg', 'image/jpeg', 12 );

		$this->assertSame( 'image/jpeg', $headers['Content-Type'] );
		$this->assertSame( '12', $headers['Content-Length'] );
		$this->assertSame( 'nosniff', $headers['X-Content-Type-Options'] );
		$this->assertSame( 'private, no-store, max-age=0', $headers['Cache-Control'] );
		$this->assertSame( 'inline; filename="weird.jpg"', $headers['Content-Disposition'] );
	}
}
