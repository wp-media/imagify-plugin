<?php
declare(strict_types=1);

namespace Imagify\Tests\Unit\classes\Optimization\Process;

use Brain\Monkey\Functions;
use Imagify\Job\MediaOptimization;
use Imagify\Optimization\Data\DataInterface;
use Imagify\Optimization\Process\AbstractProcess;
use Imagify\Media\MediaInterface;
use Imagify\Tests\Unit\TestCase;
use Mockery;
use ReflectionClass;

/**
 * Tests for \Imagify\Optimization\Process\AbstractProcess::optimize_sizes() — the priority
 * flag forwarding introduced for issue #704.
 *
 * `MediaOptimization::get_instance()` is a legacy "not-so-single" instance (InstanceGetterTrait,
 * a static property on the class), so it is swapped out for a Mockery duck-typed stub via
 * reflection on the static `$instance` property, and restored in tearDown().
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::optimize_sizes
 * @group  AbstractProcess
 * @since  2.3.2
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AbstractProcessTest extends TestCase {

	/**
	 * Tears down the test fixture: restore MediaOptimization's singleton instance.
	 */
	protected function tearDown(): void {
		$this->resetPropertyValue( 'instance', MediaOptimization::class );
		parent::tearDown();
	}

	/**
	 * Builds a concrete, constructor-bypassed AbstractProcess instance wrapping the given
	 * DataInterface mock, so `is_valid()`/`get_media()`/`get_data()` work without running
	 * through the real constructor (which would touch Imagify_Filesystem and plugin options).
	 *
	 * @param DataInterface $data The (mocked) data instance to wrap.
	 *
	 * @return AbstractProcess
	 */
	private function buildProcess( DataInterface $data ): AbstractProcess {
		$reflection = new ReflectionClass( ConcreteProcessDouble::class );
		$instance   = $reflection->newInstanceWithoutConstructor();

		$property = $this->get_reflective_property( 'data', ConcreteProcessDouble::class );
		$property->setValue( $instance, $data );

		return $instance;
	}

	/**
	 * Builds a MediaInterface mock that is valid, supported, and not an image (so the
	 * Next-Gen conversion branch — which would otherwise touch the filesystem — is skipped).
	 *
	 * @return MediaInterface
	 */
	private function buildMedia(): MediaInterface {
		$media = Mockery::mock( MediaInterface::class );
		$media->shouldReceive( 'is_valid' )->andReturn( true );
		$media->shouldReceive( 'is_supported' )->andReturn( true );
		$media->shouldReceive( 'is_image' )->andReturn( false );
		$media->shouldReceive( 'get_id' )->andReturn( 42 );

		return $media;
	}

	/**
	 * Stubs the WordPress/Imagify functions optimize_sizes() calls through on the way to
	 * push_to_queue(), regardless of the priority flag.
	 */
	private function stubCommonFunctions(): void {
		Functions\when( 'apply_filters' )->returnArg( 1 );
		Functions\when( 'get_imagify_option' )->justReturn( 0 );
		Functions\when( '__' )->returnArg( 1 );
	}

	/**
	 * Replaces MediaOptimization::get_instance() with a duck-typed stub whose push_to_queue()
	 * assertion is provided by the caller, and whose save() is a no-op spy.
	 *
	 * @param callable $push_to_queue_assertion Callback receiving the pushed $item array.
	 */
	private function stubMediaOptimizationPush( callable $push_to_queue_assertion ): void {
		$stub = new class( $push_to_queue_assertion ) {
			/**
			 * The assertion callback.
			 *
			 * @var callable
			 */
			private $assertion;

			/**
			 * Constructor.
			 *
			 * @param callable $assertion Callback receiving the pushed $item array.
			 */
			public function __construct( callable $assertion ) {
				$this->assertion = $assertion;
			}

			/**
			 * Duck-typed push_to_queue(): forwards the item to the assertion callback and
			 * returns $this so ->save() can be chained, exactly like the real method.
			 *
			 * @param array $item The queued item.
			 *
			 * @return self
			 */
			public function push_to_queue( $item ) {
				( $this->assertion )( $item );

				return $this;
			}

			/**
			 * Duck-typed save(): a no-op, since the real DB write is irrelevant here.
			 *
			 * @return self
			 */
			public function save() {
				return $this;
			}
		};

		$this->setPropertyValue( 'instance', MediaOptimization::class, $stub );
	}

	/**
	 * Test: when $args['priority'] is truthy, optimize_sizes() pushes an item that carries
	 * 'priority' => true as a sibling key (not nested inside 'data').
	 */
	public function testOptimizeSizesForwardsPriorityAsSiblingKeyWhenTruthy(): void {
		$this->stubCommonFunctions();

		$media = $this->buildMedia();

		$data = Mockery::mock( DataInterface::class );
		$data->shouldReceive( 'get_media' )->andReturn( $media );

		$process = $this->buildProcess( $data );

		$pushed_item = null;

		$this->stubMediaOptimizationPush(
			function ( $item ) use ( &$pushed_item ) {
				$pushed_item = $item;
			}
		);

		$result = $process->optimize_sizes(
			[ 'full' ],
			null,
			[
				'priority' => true,
				'locked'   => true,
			]
		);

		$this->assertTrue( $result );
		$this->assertIsArray( $pushed_item );
		$this->assertArrayHasKey( 'priority', $pushed_item );
		$this->assertTrue( $pushed_item['priority'] );
		$this->assertArrayNotHasKey( 'priority', $pushed_item['data'] );
	}

	/**
	 * Test: when the 'priority' arg is omitted, optimize_sizes() pushes an item with no
	 * 'priority' key at all (not even 'priority' => false).
	 */
	public function testOptimizeSizesDoesNotAddPriorityKeyWhenOmitted(): void {
		$this->stubCommonFunctions();

		$media = $this->buildMedia();

		$data = Mockery::mock( DataInterface::class );
		$data->shouldReceive( 'get_media' )->andReturn( $media );

		$process = $this->buildProcess( $data );

		$pushed_item = null;

		$this->stubMediaOptimizationPush(
			function ( $item ) use ( &$pushed_item ) {
				$pushed_item = $item;
			}
		);

		$result = $process->optimize_sizes( [ 'full' ], null, [ 'locked' => true ] );

		$this->assertTrue( $result );
		$this->assertIsArray( $pushed_item );
		$this->assertArrayNotHasKey( 'priority', $pushed_item );
	}

	/**
	 * Test: an explicitly falsy 'priority' arg (e.g. false) behaves the same as omission: no
	 * 'priority' key is added to the pushed item.
	 */
	public function testOptimizeSizesDoesNotAddPriorityKeyWhenFalsy(): void {
		$this->stubCommonFunctions();

		$media = $this->buildMedia();

		$data = Mockery::mock( DataInterface::class );
		$data->shouldReceive( 'get_media' )->andReturn( $media );

		$process = $this->buildProcess( $data );

		$pushed_item = null;

		$this->stubMediaOptimizationPush(
			function ( $item ) use ( &$pushed_item ) {
				$pushed_item = $item;
			}
		);

		$result = $process->optimize_sizes(
			[ 'full' ],
			null,
			[
				'priority' => false,
				'locked'   => true,
			]
		);

		$this->assertTrue( $result );
		$this->assertIsArray( $pushed_item );
		$this->assertArrayNotHasKey( 'priority', $pushed_item );
	}

	/**
	 * Builds a process whose filesystem collaborator reads the real disk, with the given media.
	 *
	 * @param MediaInterface         $media      The (mocked) media.
	 * @param \Mockery\MockInterface $filesystem The (mocked) filesystem.
	 *
	 * @return AbstractProcess
	 */
	private function buildProcessWithFilesystem( MediaInterface $media, $filesystem ): AbstractProcess {
		$data = Mockery::mock( DataInterface::class );
		$data->shouldReceive( 'get_media' )->andReturn( $media );

		$process = $this->buildProcess( $data );

		$this->setPropertyValue( 'filesystem', $process, $filesystem );

		return $process;
	}

	/**
	 * Test: a context that does not own its backups (e.g. NextGEN Gallery) is never deleted from.
	 */
	public function testFailedBackupIsNotDeletedForContextNotOwningBackups(): void {
		Functions\when( 'apply_filters' )->returnArg( 2 );

		$media = Mockery::mock( MediaInterface::class );
		$media->shouldReceive( 'get_context' )->andReturn( 'ngg' );
		$media->shouldNotReceive( 'get_raw_backup_path' );

		$filesystem = Mockery::mock();
		$filesystem->shouldNotReceive( 'delete' );

		$process = $this->buildProcessWithFilesystem( $media, $filesystem );

		$result = $this->get_reflective_method( 'maybe_delete_failed_backup', AbstractProcess::class )->invoke( $process, false, false );

		$this->assertNull( $result );
	}

	/**
	 * Test: nothing is deleted when the files were altered or the backup already existed.
	 *
	 * @dataProvider provideGuardedRuns
	 *
	 * @param bool $backup_preexisted Whether the backup existed before the run.
	 * @param bool $files_altered     Whether the run resized the files.
	 */
	public function testFailedBackupIsKeptWhenGuarded( bool $backup_preexisted, bool $files_altered ): void {
		$media = Mockery::mock( MediaInterface::class );
		$media->shouldNotReceive( 'get_context' );

		$filesystem = Mockery::mock();
		$filesystem->shouldNotReceive( 'delete' );

		$process = $this->buildProcessWithFilesystem( $media, $filesystem );

		$result = $this->get_reflective_method( 'maybe_delete_failed_backup', AbstractProcess::class )->invoke( $process, $backup_preexisted, $files_altered );

		$this->assertNull( $result );
	}

	/**
	 * Data provider for testFailedBackupIsKeptWhenGuarded().
	 *
	 * @return array
	 */
	public function provideGuardedRuns(): array {
		return [
			'files altered'     => [ false, true ],
			'backup preexisted' => [ true, false ],
			'both'              => [ true, true ],
		];
	}

	/**
	 * Test: is_identical_copy() compares the sizes first, then the hashes.
	 *
	 * @dataProvider provideCopies
	 *
	 * @param string|null $copy     Content of the copy, null for a missing file.
	 * @param string      $source   Content of the source.
	 * @param bool        $expected Expected result.
	 */
	public function testIsIdenticalCopy( ?string $copy, string $source, bool $expected ): void {
		$dir         = sys_get_temp_dir();
		$source_path = tempnam( $dir, 'src' );
		$copy_path   = tempnam( $dir, 'cpy' );

		file_put_contents( $source_path, $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		if ( null === $copy ) {
			unlink( $copy_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		} else {
			file_put_contents( $copy_path, $copy ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$filesystem = Mockery::mock();
		$filesystem->shouldReceive( 'exists' )->andReturnUsing( 'file_exists' );
		$filesystem->shouldReceive( 'size' )->andReturnUsing( 'filesize' );

		$process = $this->buildProcessWithFilesystem( Mockery::mock( MediaInterface::class ), $filesystem );
		$result  = $this->get_reflective_method( 'is_identical_copy', AbstractProcess::class )->invoke( $process, $copy_path, $source_path );

		unlink( $source_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		if ( file_exists( $copy_path ) ) {
			unlink( $copy_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		$this->assertSame( $expected, $result );
	}

	/**
	 * Data provider for testIsIdenticalCopy().
	 *
	 * @return array
	 */
	public function provideCopies(): array {
		return [
			'identical'      => [ 'abcdef', 'abcdef', true ],
			'different size' => [ 'abc', 'abcdef', false ],
			'same size'      => [ 'abcdeg', 'abcdef', false ],
			'missing copy'   => [ null, 'abcdef', false ],
		];
	}
}
