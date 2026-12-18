<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\inc\classes\ImagifyDB;

use Imagify_DB;
use Imagify\Tests\Integration\TestCase;

/**
 * Tests for Imagify_DB::prepare_values_list().
 *
 * @covers Imagify_DB::prepare_values_list
 *
 * @group  ImagifyDB
 */
class Test_PrepareValuesList extends TestCase {
	/**
	 * No API calls needed.
	 *
	 * @var bool
	 */
	protected $useApi = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase

	/**
	 * Test that a path with special characters matches itself in a `IN ()` clause.
	 *
	 * @dataProvider providePaths
	 *
	 * @param string $path The file path.
	 */
	public function testShouldKeepQueryValidForSpecialCharacters( $path ) {
		global $wpdb;

		$list   = Imagify_DB::prepare_values_list( [ $path, 'other.jpg' ] );
		$result = $wpdb->get_col( "SELECT t.path FROM ( SELECT '" . esc_sql( $path ) . "' AS path ) AS t WHERE t.path IN ( $list )" );

		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( [ $path ], $result );
	}

	/**
	 * Test that quote_string() escapes a value passed directly.
	 *
	 * @dataProvider providePaths
	 *
	 * @covers Imagify_DB::quote_string
	 *
	 * @param string $path The value to quote.
	 */
	public function testShouldEscapeValueWhenCalledDirectly( $path ) {
		global $wpdb;

		$quoted = Imagify_DB::quote_string( $path );
		$result = $wpdb->get_col( "SELECT t.path FROM ( SELECT '" . esc_sql( $path ) . "' AS path ) AS t WHERE t.path = $quoted" );

		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( [ $path ], $result );
	}

	/**
	 * Paths to test.
	 *
	 * @return array
	 */
	public function providePaths() {
		return [
			'single quote'               => [ "{{CONTENT}}/images/high'.jpg" ],
			'backslash and single quote' => [ "{{CONTENT}}/images/high\\'.jpg" ],
			'double quote and percent'   => [ '{{CONTENT}}/images/50% "high".jpg' ],
		];
	}
}
