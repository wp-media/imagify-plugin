<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup\RulesCheck;

use Imagify\Backup\RulesCheck;
use Imagify\Backup\Storage;
use Imagify\Tests\Integration\classes\Backup\RulesCheckStateTrait;
use Imagify\Tests\Integration\TestCase;
use WP_Error;

/**
 * Tests for \Imagify\Backup\RulesCheck::run(), with the loopback request answered by the test.
 *
 * @covers \Imagify\Backup\RulesCheck::run
 *
 * @group  Backup
 */
class RunTest extends TestCase {
	use RulesCheckStateTrait;

	/**
	 * No API call is involved.
	 *
	 * @var bool
	 */
	protected $useApi = false;

	/**
	 * Requests made by the service, as URL and arguments pairs.
	 *
	 * @var array[]
	 */
	private $requests = [];

	/**
	 * Cleans up.
	 */
	public function tear_down() {
		$this->tear_down_rules_check();
		$this->requests = [];

		parent::tear_down();
	}

	/**
	 * Tests the probe, the result and the clean up for the folders of a scenario.
	 *
	 * @dataProvider configTestData
	 *
	 * @param array $config   Test configuration.
	 * @param array $expected Expected results.
	 */
	public function testShouldCheckThatTheServerAppliesTheRules( $config, $expected ) {
		list( $rules_check, $storage ) = $this->set_up_rules_check( $config['dirs'] );

		if ( $config['dedicated'] ) {
			wp_mkdir_p( $this->rules_base . 'imagify-backup-0123abcd/' );
			update_option( Storage::DIR_OPTION, 'imagify-backup-0123abcd' );
		}

		foreach ( $config['leftovers'] as $name => $age ) {
			$file = $this->rules_base . 'backup/' . RulesCheck::PROBE_PREFIX . $name . '.txt';

			file_put_contents( $file, 'left behind' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			touch( $file, time() - $age );
		}

		if ( $config['ssl_verify'] ) {
			add_filter( 'https_local_ssl_verify', '__return_true' );
		}

		$files = [];

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $config, &$files ) {
				$this->requests[] = [ $url, $args ];

				foreach ( [ 'backup' => '/backup/', 'custom' => '/custom/' ] as $key => $segment ) {
					if ( false === strpos( $url, $segment ) ) {
						continue;
					}

					$path    = $this->rules_base . $key . '/' . basename( $url );
					$files[] = $path;

					return $this->make_response( $config['responses'][ $key ], $path );
				}

				return $pre;
			},
			10,
			3
		);

		$result = $rules_check->run();

		$this->assertCount( $expected['requests'], $this->requests );

		foreach ( $this->requests as list( $url, $args ) ) {
			$this->assertStringStartsWith( trailingslashit( imagify_get_filesystem()->get_site_root_url() ), $url );
			$this->assertStringContainsString( imagify_get_filesystem()->make_path_relative( $this->rules_base ), $url );
			$this->assertMatchesRegularExpression( '/imagify-rules-check-[a-zA-Z0-9]+\.txt$/', $url );
			$this->assertStringNotContainsString( 'imagify-backup-', $url );
			$this->assertSame( 0, $args['redirection'] );
			$this->assertSame( 5, $args['timeout'] );
			$this->assertSame( $config['ssl_verify'], $args['sslverify'] );
		}

		$this->assertSame(
			array_map(
				function ( $key ) {
					return $this->rules_base . $key . '/';
				},
				$expected['served']
			),
			$result['served']
		);
		$this->assertSame( $expected['unknown'], $result['unknown'] );
		$this->assertSame( $expected['stored'], false !== get_option( RulesCheck::OPTION ) );

		$remaining = [];

		foreach ( $config['dirs'] as $dir ) {
			foreach ( glob( $this->rules_base . $dir . '/' . RulesCheck::PROBE_PREFIX . '*' ) as $file ) {
				$remaining[] = basename( $file );
			}
		}

		$leftovers = array_map(
			static function ( $name ) {
				return RulesCheck::PROBE_PREFIX . $name . '.txt';
			},
			$expected['leftovers']
		);

		$this->assertSame( $leftovers, $remaining );
	}

	/**
	 * Builds the answer of the loopback request.
	 *
	 * @param string $kind 'serve' to deliver the probe file, 'status:<code>', 'other_body' or 'error'.
	 * @param string $path Path of the probe file.
	 *
	 * @return array|WP_Error
	 */
	private function make_response( string $kind, string $path ) {
		if ( 'error' === $kind ) {
			return new WP_Error( 'http_request_failed', 'Loopback failed.' );
		}

		$code = 200;
		$body = 'serve' === $kind ? (string) file_get_contents( $path ) : 'Something else';

		if ( 0 === strpos( $kind, 'status:' ) ) {
			$code = (int) substr( $kind, 7 );
			$body = 'Forbidden';
		}

		return [
			'headers'  => [],
			'body'     => $body,
			'response' => [
				'code'    => $code,
				'message' => '',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}
}
