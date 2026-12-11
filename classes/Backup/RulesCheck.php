<?php
declare(strict_types=1);

namespace Imagify\Backup;

use WP_Error;

/**
 * Checks, with a request to the site itself, that the server applies the rules files of the folders with a predictable name.
 *
 * The check runs in an ActionScheduler action, never during a page load.
 */
class RulesCheck {

	/**
	 * Name of the per-site option holding the last result.
	 *
	 * @var string
	 */
	const OPTION = 'imagify_backup_rules_check';

	/**
	 * Hook of the ActionScheduler action running the check.
	 *
	 * @var string
	 */
	const SCHEDULER_HOOK = 'imagify_backup_rules_check';

	/**
	 * Transient set once the check has been enqueued.
	 *
	 * @var string
	 */
	const QUEUED_TRANSIENT = 'imagify_backup_rules_check_queued';

	/**
	 * Age after which the stored result is checked again, in seconds.
	 *
	 * @var int
	 */
	const MAX_AGE = WEEK_IN_SECONDS;

	/**
	 * Prefix of the name of the probe files.
	 *
	 * @var string
	 */
	const PROBE_PREFIX = 'imagify-rules-check-';

	/**
	 * Storage service.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @param Storage $storage Storage service.
	 */
	public function __construct( Storage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Get the stored result.
	 *
	 * @return array{time:int,served:string[],unknown:bool}
	 */
	public function get_result(): array {
		$result = get_option( self::OPTION, [] );
		$result = is_array( $result ) ? $result : [];

		return [
			'time'    => isset( $result['time'] ) ? (int) $result['time'] : 0,
			'served'  => isset( $result['served'] ) ? array_values( array_filter( (array) $result['served'], 'is_string' ) ) : [],
			'unknown' => ! empty( $result['unknown'] ),
		];
	}

	/**
	 * Get the folders of the stored result the server serves, and that still need a rule.
	 *
	 * @return string[]
	 */
	public function get_served_roots(): array {
		return array_values( array_intersect( $this->get_result()['served'], $this->get_roots() ) );
	}

	/**
	 * Get the folders to check: those with a predictable name that exist and sit under the site root.
	 *
	 * @return string[] Folders with a trailing slash.
	 */
	public function get_roots(): array {
		$roots = [];

		foreach ( $this->storage->get_predictable_roots() as $root ) {
			$root = trailingslashit( wp_normalize_path( $root ) );

			if ( is_dir( $root ) && '' !== $this->storage->get_site_relative_path( $root ) ) {
				$roots[] = $root;
			}
		}

		return array_values( array_unique( $roots ) );
	}

	/**
	 * Tell if there is no result, or if it is older than the maximum age.
	 *
	 * @return bool
	 */
	public function is_stale(): bool {
		$time = $this->get_result()['time'];

		return 0 === $time || ( time() - $time ) > self::MAX_AGE;
	}

	/**
	 * Enqueue the check when the stored result is stale and there is a folder to check.
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		if ( $this->is_stale() ) {
			$this->enqueue();
		}
	}

	/**
	 * Enqueue the check once, when there is a folder to check. This never does the check itself.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! did_action( 'action_scheduler_init' ) || ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}

		if ( get_transient( self::QUEUED_TRANSIENT ) || ! $this->get_roots() ) {
			return;
		}

		set_transient( self::QUEUED_TRANSIENT, 1, HOUR_IN_SECONDS );

		if ( as_has_scheduled_action( self::SCHEDULER_HOOK, [], 'imagify' ) ) {
			return;
		}

		as_enqueue_async_action( self::SCHEDULER_HOOK, [], 'imagify' );
	}

	/**
	 * Check the folders and store the result.
	 *
	 * @return array{time:int,served:string[],unknown:bool} The stored result. Nothing is stored when there is no folder to check.
	 */
	public function run(): array {
		$roots = $this->get_roots();

		if ( ! $roots ) {
			return $this->get_result();
		}

		$served  = [];
		$unknown = false;

		foreach ( $roots as $root ) {
			$status = $this->probe( $root );

			if ( 'served' === $status ) {
				$served[] = $root;
			} elseif ( 'unknown' === $status ) {
				$unknown = true;
			}
		}

		$result = [
			'time'    => time(),
			'served'  => $served,
			'unknown' => $unknown,
		];

		update_option( self::OPTION, $result, false );

		return $result;
	}

	/**
	 * Request a file written in a folder, and tell if the server delivers it.
	 *
	 * @param string $root Folder with a trailing slash.
	 *
	 * @return string 'served' when the file is delivered, 'blocked' for any other response, 'unknown' when the request failed.
	 */
	private function probe( string $root ): string {
		$name    = self::PROBE_PREFIX . wp_generate_password( 16, false ) . '.txt';
		$content = wp_generate_password( 32, false );
		$path    = $root . $name;
		$url     = trailingslashit( imagify_get_filesystem()->get_site_root_url() ) . $this->storage->get_site_relative_path( $root ) . $name;

		try {
			if ( ! imagify_get_filesystem()->put_contents( $path, $content, FS_CHMOD_FILE ) ) {
				return 'unknown';
			}

			$response = wp_remote_get(
				$url,
				[
					'timeout'     => 5,
					'redirection' => 0,
					// Same as the loopback requests of Site Health.
					'sslverify'   => wpm_apply_filters_typed( 'boolean', 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				]
			);

			if ( $response instanceof WP_Error ) {
				return 'unknown';
			}

			if ( 200 === (int) wp_remote_retrieve_response_code( $response ) && wp_remote_retrieve_body( $response ) === $content ) {
				return 'served';
			}

			return 'blocked';
		} finally {
			imagify_get_filesystem()->delete( $path );
		}
	}
}
