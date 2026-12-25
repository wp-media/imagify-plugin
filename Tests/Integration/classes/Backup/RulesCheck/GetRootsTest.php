<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\RulesCheck::get_roots.
 *
 * @covers \Imagify\Backup\RulesCheck::get_roots
 *
 * @group  Backup
 */
class GetRootsTest extends TestCase {
	use RulesCheckStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->tear_down_rules_check();
		imagify_get_filesystem()->delete( trailingslashit( get_temp_dir() ) . 'imagify-outside/', true );

		parent::tear_down();
	}

	/**
	 * Tests which folders are checked: existing ones with a predictable name under the site root.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldGiveTheExistingFoldersUnderTheSiteRoot( $config, $expected ) {
		list( $rules_check ) = $this->set_up_rules_check( $config['dirs'] );

		if ( $config['dedicated'] ) {
			wp_mkdir_p( $this->rules_base . 'imagify-backup-0123abcd/' );
			update_option( \Imagify\Backup\Storage::DIR_OPTION, 'imagify-backup-0123abcd' );
		}

		if ( $config['filtered'] ) {
			$filtered = str_replace( '{outside}', trailingslashit( get_temp_dir() ) . 'imagify-outside/', str_replace( '{base}', $this->rules_base, $config['filtered'] ) );

			wp_mkdir_p( $filtered );
			add_filter(
				'imagify_backup_directory',
				static function () use ( $filtered ) {
					return $filtered;
				}
			);
		}

		$roots = array_map(
			function ( $root ) {
				return str_replace( $this->rules_base, '', $root );
			},
			$rules_check->get_roots()
		);

		$this->assertSame( $expected['roots'], $roots );
	}
}
