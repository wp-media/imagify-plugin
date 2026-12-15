<?php
declare(strict_types=1);

namespace Imagify\Tests\Unit\classes\Optimization\Process;

use Brain\Monkey\Functions;
use Imagify\Media\MediaInterface;
use Imagify\Optimization\Data\DataInterface;
use Imagify\Optimization\Process\AbstractProcess;
use Imagify\Tests\Unit\TestCase;
use Mockery;
use ReflectionClass;

/**
 * Tests for \Imagify\Optimization\Process\AbstractProcess::maybe_delete_failed_backup().
 *
 * @covers \Imagify\Optimization\Process\AbstractProcess::maybe_delete_failed_backup
 *
 * @group  Optimization
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MaybeDeleteFailedBackupTest extends TestCase {

	/**
	 * Tests that nothing is deleted for a context that does not own its backups, nor when the files were altered
	 * or the backup already existed.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldKeepTheBackup( $config, $expected ): void {
		if ( $config['stub_filters'] ) {
			Functions\when( 'apply_filters' )->returnArg( 2 );
		}

		$media = Mockery::mock( MediaInterface::class );

		if ( null === $config['media_context'] ) {
			$media->shouldNotReceive( 'get_context' );
		} else {
			$media->shouldReceive( 'get_context' )->andReturn( $config['media_context'] );
			$media->shouldNotReceive( 'get_raw_backup_path' );
		}

		$filesystem = Mockery::mock();
		$filesystem->shouldNotReceive( 'delete' );

		$data = Mockery::mock( DataInterface::class );
		$data->shouldReceive( 'get_media' )->andReturn( $media );

		$process = ( new ReflectionClass( ConcreteProcessDouble::class ) )->newInstanceWithoutConstructor();

		$this->setPropertyValue( 'data', $process, $data );
		$this->setPropertyValue( 'filesystem', $process, $filesystem );

		$result = $this->get_reflective_method( 'maybe_delete_failed_backup', AbstractProcess::class )->invoke( $process, $config['backup_preexisted'], $config['files_altered'] );

		$this->assertSame( $expected['result'], $result );
	}
}
