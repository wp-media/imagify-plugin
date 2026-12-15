<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\functions;

use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\BackupStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for get_imagify_attachment_backup_path() and get_imagify_backup_dir_path().
 *
 * @covers ::get_imagify_attachment_backup_path
 * @covers ::get_imagify_backup_dir_path
 *
 * @group  Backup
 */
class GetImagifyAttachmentBackupPathTest extends TestCase {
	use BackupStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Filters added by the test, as hook and callback pairs.
	 *
	 * @var array[]
	 */
	private $filters = [];

	/**
	 * Resets the state.
	 */
	public function set_up() {
		parent::set_up();

		$this->set_up_backup_state();
	}

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		foreach ( $this->filters as list( $hook, $callback ) ) {
			remove_filter( $hook, $callback );
		}

		$this->filters = [];

		$this->tear_down_backup_state();

		parent::tear_down();

		$this->reset_backup_caches();
	}

	/**
	 * Tests the backup folder and the backup path of a file.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnTheBackupPaths( $config, $expected ) {
		$this->skipUnlessSite( $config['site'] );

		if ( null !== $config['dir_option'] ) {
			update_option( Storage::DIR_OPTION, $config['dir_option'] );
		}

		foreach ( $config['filters'] as $hook => $value ) {
			$value    = $this->resolve( $value );
			$callback = function () use ( $value ) {
				return $value;
			};

			add_filter( $hook, $callback );

			$this->filters[] = [ $hook, $callback ];
		}

		$this->reset_backup_caches();

		if ( $config['new_site'] ) {
			$this->assertEachSiteHasItsOwnFolder();
			return;
		}

		$this->assertBackupPaths( $config['source'], $expected );

		foreach ( $config['steps'] as $index => $step ) {
			foreach ( $step['files'] as $path => $contents ) {
				wp_mkdir_p( dirname( $this->resolve( $path ) ) );
				file_put_contents( $this->resolve( $path ), $contents );
			}

			$this->reset_backup_caches();
			$this->assertBackupPaths( $config['source'], $expected['steps'][ $index ] );
		}
	}

	/**
	 * Asserts the backup folder and the backup path of a file.
	 *
	 * @param string $source   Path of the file, with placeholders.
	 * @param array  $expected Expected `dir_path` and `attachment_path`, with placeholders.
	 */
	private function assertBackupPaths( string $source, array $expected ): void {
		if ( isset( $expected['dir_path'] ) ) {
			$this->assertSame( $this->resolve( $expected['dir_path'] ), get_imagify_backup_dir_path() );
		}

		$this->assertSame( $this->resolve( $expected['attachment_path'] ), get_imagify_attachment_backup_path( $this->resolve( $source ) ) );
	}

	/**
	 * Asserts that each site of a multisite has its own backup folder.
	 */
	private function assertEachSiteHasItsOwnFolder(): void {
		$main_dir = get_imagify_backup_dir_path();
		$blog_id  = self::factory()->blog->create();

		switch_to_blog( $blog_id );
		$this->reset_backup_caches();

		$site_basedir = get_imagify_upload_basedir();

		$this->assertNotSame( get_imagify_upload_basedir(), '' );
		$this->assertSame( $site_basedir . 'backup/', get_imagify_backup_dir_path() );
		$this->assertNotSame( $main_dir, get_imagify_backup_dir_path() );

		restore_current_blog();
		$this->reset_backup_caches();

		$this->assertSame( $main_dir, get_imagify_backup_dir_path() );
		$this->assertNotSame( $site_basedir, get_imagify_upload_basedir() );
	}

	/**
	 * Replaces the placeholders of a value.
	 *
	 * `{basedir}` is the uploads folder.
	 *
	 * @param mixed $value Value with placeholders.
	 *
	 * @return mixed
	 */
	private function resolve( $value ) {
		return is_string( $value ) ? str_replace( '{basedir}', get_imagify_upload_basedir(), $value ) : $value;
	}
}
