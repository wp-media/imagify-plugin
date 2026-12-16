<?php
declare(strict_types=1);

namespace Imagify\Tests\Unit\classes\Optimization\Process;

use Imagify\Media\MediaInterface;
use Imagify\Optimization\Data\DataInterface;
use Imagify\Optimization\Process\AbstractProcess;
use Imagify\Tests\Unit\TestCase;
use Mockery;
use ReflectionClass;

/**
 * Tests for \Imagify\Optimization\Process\AbstractProcess::is_identical_copy().
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::is_identical_copy
 *
 * @group  Optimization
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class IsIdenticalCopyTest extends TestCase {

	/**
	 * Tests that the sizes are compared first, then the hashes.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnExpected( $config, $expected ): void {
		$dir         = sys_get_temp_dir();
		$source_path = tempnam( $dir, 'src' );
		$copy_path   = tempnam( $dir, 'cpy' );

		file_put_contents( $source_path, $config['source'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		if ( null === $config['copy'] ) {
			unlink( $copy_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		} else {
			file_put_contents( $copy_path, $config['copy'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$filesystem = Mockery::mock();
		$filesystem->shouldReceive( 'exists' )->andReturnUsing( 'file_exists' );
		$filesystem->shouldReceive( 'size' )->andReturnUsing( 'filesize' );

		$data = Mockery::mock( DataInterface::class );
		$data->shouldReceive( 'get_media' )->andReturn( Mockery::mock( MediaInterface::class ) );

		$process = ( new ReflectionClass( ConcreteProcessDouble::class ) )->newInstanceWithoutConstructor();

		$this->setPropertyValue( 'data', $process, $data );
		$this->setPropertyValue( 'filesystem', $process, $filesystem );

		$result = $this->get_reflective_method( 'is_identical_copy', AbstractProcess::class )->invoke( $process, $copy_path, $source_path );

		unlink( $source_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		if ( file_exists( $copy_path ) ) {
			unlink( $copy_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		$this->assertSame( $expected['result'], $result );
	}
}
