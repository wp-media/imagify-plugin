<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Subscriber;

use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Subscriber::register_notice().
 *
 * @covers \Imagify\Backup\Subscriber::register_notice
 *
 * @group  Backup
 */
class RegisterNoticeTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Tests that the notice is registered as dismissible.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldRegisterTheNoticeAsDismissible( $config, $expected ) {
		$this->assertContains( $expected['notice_id'], apply_filters( 'imagify_notices', $config['notices'] ) );
	}
}
