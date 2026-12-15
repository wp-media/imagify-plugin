<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\FolderRules;

use Imagify\Backup\FolderRules;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\FolderRules::write().
 *
 * @covers \Imagify\Backup\FolderRules::write
 * @covers \Imagify\Backup\FolderRules::has_rules
 *
 * @group  Backup
 */
class WriteTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Folder used by the test.
	 *
	 * @var string
	 */
	private $dir;

	/**
	 * Filters added by the test, as hook and callback pairs.
	 *
	 * @var array[]
	 */
	private $filters = [];

	/**
	 * Creates the folder.
	 */
	public function set_up() {
		parent::set_up();

		$this->dir = trailingslashit( get_temp_dir() ) . 'rules-fixture-' . uniqid() . '/';

		wp_mkdir_p( $this->dir );
	}

	/**
	 * Removes the folder and the filters.
	 */
	public function tear_down() {
		imagify_get_filesystem()->delete( $this->dir, true );

		foreach ( $this->filters as list( $hook, $callback ) ) {
			remove_filter( $hook, $callback );
		}

		$this->filters = [];

		parent::tear_down();
	}

	/**
	 * Tests the files written in a folder by one or several runs of write().
	 *
	 * Each run of the configuration is followed by the checks of the same position in the expected results.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldWriteTheFolderRules( $config, $expected ) {
		$rules    = new FolderRules();
		$target   = $this->dir . ( $config['target'] ?? '' );
		$previous = [];

		foreach ( $config['runs'] as $index => $run ) {
			$checks = $expected['runs'][ $index ];

			$this->arrange( $run );

			if ( isset( $checks['has_rules_before'] ) ) {
				$this->assertSame( $checks['has_rules_before'], $rules->has_rules( $target ) );
			}

			$this->assertSame( $checks['result'], $rules->write( $target ) );

			$this->assertWrittenFiles( $checks, $previous );

			if ( isset( $checks['has_rules_after'] ) ) {
				$this->assertSame( $checks['has_rules_after'], $rules->has_rules( $target ) );
			}

			$previous = array_merge( $previous, $this->read_files( $checks['track'] ?? [] ) );
		}

		if ( isset( $expected['folder_exists'] ) ) {
			$this->assertSame( $expected['folder_exists'], is_dir( $target ) );
		}
	}

	/**
	 * Prepares the folder and the filters of a run.
	 *
	 * @param array $run Run configuration.
	 */
	private function arrange( array $run ): void {
		foreach ( $run['files'] ?? [] as $name => $contents ) {
			file_put_contents( $this->dir . $name, $contents );
		}

		foreach ( $run['folders'] ?? [] as $name ) {
			mkdir( $this->dir . $name ); // A folder where a file should be.
		}

		foreach ( $run['filters'] ?? [] as $hook => $value ) {
			$callback = function () use ( $value ) {
				return $value;
			};

			add_filter( $hook, $callback );

			$this->filters[] = [ $hook, $callback ];
		}
	}

	/**
	 * Asserts the files after a run.
	 *
	 * @param array $checks   Expected results of the run.
	 * @param array $previous Contents of the files after the previous run, by file name.
	 */
	private function assertWrittenFiles( array $checks, array $previous ): void {
		foreach ( $checks['contains'] ?? [] as $name => $needles ) {
			foreach ( $needles as $needle ) {
				$this->assertStringContainsString( $needle, file_get_contents( $this->dir . $name ) );
			}
		}

		foreach ( $checks['not_contains'] ?? [] as $name => $needles ) {
			foreach ( $needles as $needle ) {
				$this->assertStringNotContainsString( $needle, file_get_contents( $this->dir . $name ) );
			}
		}

		foreach ( $checks['starts_with'] ?? [] as $name => $prefix ) {
			$this->assertStringStartsWith( $prefix, file_get_contents( $this->dir . $name ) );
		}

		foreach ( $checks['equals'] ?? [] as $name => $contents ) {
			$this->assertSame( $contents, file_get_contents( $this->dir . $name ) );
		}

		foreach ( $checks['unchanged'] ?? [] as $name ) {
			$this->assertSame( $previous[ $name ], file_get_contents( $this->dir . $name ) );
		}

		foreach ( $checks['marker_count'] ?? [] as $name => $count ) {
			$this->assertSame( $count, substr_count( file_get_contents( $this->dir . $name ), FolderRules::MARKER_BEGIN ) );
		}

		foreach ( $checks['exists'] ?? [] as $name ) {
			$this->assertFileExists( $this->dir . $name );
		}
	}

	/**
	 * Reads files of the folder.
	 *
	 * @param string[] $names File names.
	 *
	 * @return array Contents by file name.
	 */
	private function read_files( array $names ): array {
		$files = [];

		foreach ( $names as $name ) {
			$files[ $name ] = file_get_contents( $this->dir . $name );
		}

		return $files;
	}
}
