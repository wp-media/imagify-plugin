<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\FolderRules;

use Imagify\Backup\FolderRules;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\FolderRules.
 *
 * @covers \Imagify\Backup\FolderRules::write
 * @covers \Imagify\Backup\FolderRules::has_rules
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
	 * Creates the folder.
	 */
	public function set_up() {
		parent::set_up();

		$this->dir    = trailingslashit( get_temp_dir() ) . 'rules-fixture-' . uniqid() . '/';

		wp_mkdir_p( $this->dir );
	}

	/**
	 * Removes the folder and the filters.
	 */
	public function tear_down() {
		imagify_get_filesystem()->delete( $this->dir, true );

		remove_all_filters( 'imagify_dir_conf_path' );
		remove_all_filters( 'imagify_disable_dir_conf_edition' );
		remove_all_filters( 'imagify_backup_folder_rules' );

		parent::tear_down();
	}

	/**
	 * Both directive families are written, with the markers.
	 */
	public function testWritesBothDirectiveFamilies() {
		$this->assertFalse( ( new FolderRules() )->has_rules( $this->dir ) );
		$this->assertTrue( ( new FolderRules() )->write( $this->dir ) );

		$contents = file_get_contents( $this->dir . '.htaccess' );

		$this->assertStringContainsString( 'Require all denied', $contents );
		$this->assertStringContainsString( 'Order deny,allow', $contents );
		$this->assertStringContainsString( 'Deny from all', $contents );
		$this->assertStringContainsString( FolderRules::MARKER_BEGIN, $contents );
		$this->assertStringContainsString( FolderRules::MARKER_END, $contents );
		$this->assertTrue( ( new FolderRules() )->has_rules( $this->dir ) );
	}

	/**
	 * Writing twice gives the same file.
	 */
	public function testIsIdempotent() {
		$rules = new FolderRules();

		$rules->write( $this->dir );
		$first = file_get_contents( $this->dir . '.htaccess' );
		$rules->write( $this->dir );

		$this->assertSame( $first, file_get_contents( $this->dir . '.htaccess' ) );
		$this->assertSame( 1, substr_count( $first, FolderRules::MARKER_BEGIN ) );
	}

	/**
	 * What sits outside of the markers is kept, and a stale block is refreshed.
	 */
	public function testPreservesContentOutsideTheMarkers() {
		$stale = "# Owner rule\nOptions -Indexes\n\n" . FolderRules::MARKER_BEGIN . "\nstale\n" . FolderRules::MARKER_END . "\n# Trailing rule\n";

		file_put_contents( $this->dir . '.htaccess', $stale );

		( new FolderRules() )->write( $this->dir );

		$contents = file_get_contents( $this->dir . '.htaccess' );

		$this->assertStringContainsString( "# Owner rule\nOptions -Indexes", $contents );
		$this->assertStringContainsString( '# Trailing rule', $contents );
		$this->assertStringNotContainsString( 'stale', $contents );
		$this->assertStringContainsString( 'Require all denied', $contents );
	}

	/**
	 * The block is appended to an existing file that has none.
	 */
	public function testAppendsToExistingFileWithoutBlock() {
		file_put_contents( $this->dir . '.htaccess', "# Owner rule\n" );

		( new FolderRules() )->write( $this->dir );

		$contents = file_get_contents( $this->dir . '.htaccess' );

		$this->assertStringStartsWith( '# Owner rule', $contents );
		$this->assertStringContainsString( 'Require all denied', $contents );
	}

	/**
	 * The IIS file is written when absent, with the full document.
	 */
	public function testWritesWebConfigWhenAbsent() {
		( new FolderRules() )->write( $this->dir );

		$contents = file_get_contents( $this->dir . 'web.config' );

		$this->assertStringContainsString( '<configuration>', $contents );
		$this->assertStringContainsString( '<system.webServer>', $contents );
		$this->assertStringContainsString( '<fileExtensions allowUnlisted="false">', $contents );
		$this->assertStringContainsString( '<clear />', $contents );
		$this->assertStringContainsString( FolderRules::WEB_CONFIG_MARKER, $contents );
	}

	/**
	 * The IIS file is refreshed when it is Imagify's.
	 */
	public function testRefreshesWebConfigOwnedByImagify() {
		file_put_contents( $this->dir . 'web.config', '<?xml version="1.0"?>' . FolderRules::WEB_CONFIG_MARKER . '<configuration />' );

		( new FolderRules() )->write( $this->dir );

		$this->assertStringContainsString( '<clear />', file_get_contents( $this->dir . 'web.config' ) );
	}

	/**
	 * The IIS file is left alone when it is not Imagify's.
	 */
	public function testLeavesForeignWebConfigUntouched() {
		$foreign = '<?xml version="1.0"?><configuration><system.web /></configuration>';

		file_put_contents( $this->dir . 'web.config', $foreign );

		( new FolderRules() )->write( $this->dir );

		$this->assertSame( $foreign, file_get_contents( $this->dir . 'web.config' ) );
	}

	/**
	 * The index file is created when absent and kept when present.
	 */
	public function testCreatesIndexOnlyWhenAbsent() {
		( new FolderRules() )->write( $this->dir );
		$this->assertFileExists( $this->dir . 'index.php' );

		file_put_contents( $this->dir . 'index.php', 'custom' );
		( new FolderRules() )->write( $this->dir );

		$this->assertSame( 'custom', file_get_contents( $this->dir . 'index.php' ) );
	}

	/**
	 * The filters of the site-root writers have no effect.
	 */
	public function testSiteRootFiltersHaveNoEffect() {
		add_filter( 'imagify_dir_conf_path', '__return_empty_string' );
		add_filter( 'imagify_disable_dir_conf_edition', '__return_true' );

		$this->assertTrue( ( new FolderRules() )->write( $this->dir ) );
		$this->assertFileExists( $this->dir . '.htaccess' );
	}

	/**
	 * The filter can append lines but not remove the deny rules.
	 */
	public function testFilterCanAppendButNotRemoveDenyRules() {
		add_filter( 'imagify_backup_folder_rules', '__return_empty_array' );
		( new FolderRules() )->write( $this->dir );
		$this->assertStringContainsString( 'Require all denied', file_get_contents( $this->dir . '.htaccess' ) );

		add_filter(
			'imagify_backup_folder_rules',
			function () {
				return [ '# extra line' ];
			}
		);
		( new FolderRules() )->write( $this->dir );

		$contents = file_get_contents( $this->dir . '.htaccess' );

		$this->assertStringContainsString( '# extra line', $contents );
		$this->assertStringContainsString( 'Deny from all', $contents );
	}

	/**
	 * A folder that does not exist is refused, without creating it.
	 */
	public function testRefusesMissingFolder() {
		$missing = $this->dir . 'missing/';

		$this->assertFalse( ( new FolderRules() )->write( $missing ) );
		$this->assertDirectoryDoesNotExist( $missing );
	}

	/**
	 * A failed write is reported.
	 */
	public function testReportsFailedWrite() {
		mkdir( $this->dir . '.htaccess' ); // A folder where the file should be.

		$this->assertFalse( ( new FolderRules() )->write( $this->dir ) );
		$this->assertFalse( ( new FolderRules() )->has_rules( $this->dir ) );
	}
}
