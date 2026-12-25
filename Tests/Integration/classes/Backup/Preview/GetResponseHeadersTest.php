<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\Preview;

use Imagify\Backup\Preview;
use Imagify\Backup\Storage;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for \Imagify\Backup\Preview::get_response_headers().
 *
 * @covers \Imagify\Backup\Preview::get_response_headers
 *
 * @group  Backup
 */
class GetResponseHeadersTest extends TestCase {

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Tests that the headers describe a private, non-sniffable image.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldReturnTheExpectedHeaders( $config, $expected ) {
		$preview = new Preview( apply_filters( 'imagify_container', null )->get( Storage::class ) );
		$headers = $preview->get_response_headers( $config['path'], $config['mime'], $config['size'] );

		foreach ( $expected['headers'] as $name => $value ) {
			$this->assertSame( $value, $headers[ $name ] );
		}
	}
}
