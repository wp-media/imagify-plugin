<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Preview;

use Imagify\Backup\Preview;
use Imagify\Backup\Storage;
use Imagify\Optimization\Process\WP;
use Imagify\Tests\Integration\classes\Backup\AttachmentFixtureTrait;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;
use RuntimeException;

/**
 * Tests for \Imagify\Backup\Preview::serve().
 *
 * @covers \Imagify\Backup\Preview::serve
 *
 * @group  Backup
 */
class ServeTest extends TestCase {
	use AttachmentFixtureTrait;
	use BackupStateTrait;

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
	 * Filters added by the test, as hook and callback pairs.
	 *
	 * @var array[]
	 */
	private $filters = [];

	/**
	 * Prepares the die handler and the backup state.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required to generate the fixtures.' );
		}

		$this->set_up_backup_state();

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

		foreach ( $this->filters as list( $hook, $callback ) ) {
			remove_filter( $hook, $callback );
		}

		$this->files   = [];
		$this->filters = [];
		$_GET          = $_REQUEST = [];

		wp_set_current_user( 0 );
		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests the answer of serve() for a user, a request and a backup.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldServeOrRefuseTheBackup( $config, $expected ) {
		$user_id = $config['role'] ? self::factory()->user->create( [ 'role' => $config['role'] ] ) : 0;
		$id      = $this->create_attachment( $config['attachment'], $config['owner'], $user_id );
		$backup  = $this->create_backup( $config['backup'], $id );

		foreach ( $config['filters'] as $hook => $value ) {
			$callback = function () use ( $value ) {
				return $value;
			};

			add_filter( $hook, $callback );

			$this->filters[] = [ $hook, $callback ];
		}

		wp_set_current_user( $user_id );

		$_GET = $_REQUEST = array_merge(
			[
				'action'   => 'imagify_backup_preview',
				'context'  => 'wp',
				'media_id' => $id,
				'_wpnonce' => wp_create_nonce( 'imagify_backup_preview' ),
			],
			$config['request']
		);

		$output = $this->run_serve( $this->make_preview() );

		if ( null === $expected['refused_with'] ) {
			$this->assertSame( file_get_contents( $backup ), $output );
			return;
		}

		$this->assertSame( -1 * $expected['refused_with'], $output );
	}

	/**
	 * Creates the attachment of a scenario.
	 *
	 * @param string $type    'image' or 'svg'.
	 * @param string $owner   'default', 'current' (the user of the request), 'other' (another author) or 'nobody'.
	 * @param int    $user_id User of the request.
	 *
	 * @return int
	 */
	private function create_attachment( string $type, string $owner, int $user_id ): int {
		if ( 'svg' === $type ) {
			$id = $this->factory()->attachment->create_object(
				[
					'file'           => 'lab-vector.svg',
					'post_mime_type' => 'image/svg+xml',
					'post_status'    => 'inherit',
				]
			);

			$this->fixture_ids[] = $id;

			update_post_meta( $id, '_wp_attached_file', 'lab-vector.svg' );

			return $id;
		}

		$author_id = [
			'default' => 0,
			'current' => $user_id,
			'other'   => 'other' === $owner ? self::factory()->user->create( [ 'role' => 'author' ] ) : 0,
			'nobody'  => 0,
		][ $owner ];

		$id = $this->create_image_attachment( $author_id );

		if ( 'nobody' === $owner ) {
			wp_update_post(
				[
					'ID'          => $id,
					'post_author' => 0,
				]
			);
		}

		return $id;
	}

	/**
	 * Creates the backup of a scenario.
	 *
	 * @param string $type 'copy', 'none', 'svg' or 'symlink'.
	 * @param int    $id   Attachment ID.
	 *
	 * @return string The backup path, empty when there is none.
	 */
	private function create_backup( string $type, int $id ): string {
		if ( 'none' === $type ) {
			return '';
		}

		if ( 'copy' === $type ) {
			return $this->create_backup_copy( $id );
		}

		$media  = ( new WP( $id ) )->get_media();
		$backup = $media->get_raw_backup_path();

		wp_mkdir_p( dirname( $backup ) );

		if ( 'svg' === $type ) {
			file_put_contents( $backup, '<svg xmlns="http://www.w3.org/2000/svg"/>' );
			$this->files[] = $backup;

			return $backup;
		}

		if ( 'WIN' === strtoupper( substr( PHP_OS, 0, 3 ) ) ) {
			$this->markTestSkipped( 'Symlinks are not reliable on Windows.' );
		}

		$outside = trailingslashit( get_temp_dir() ) . 'outside-' . uniqid() . '.jpg';

		copy( $media->get_raw_original_path(), $outside );

		if ( ! @symlink( $outside, $backup ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$this->markTestSkipped( 'Could not create a symlink.' );
		}

		$this->files[] = $backup;
		$this->files[] = $outside;

		return $backup;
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
}
