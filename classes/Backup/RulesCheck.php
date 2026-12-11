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
	 * Age after which a result that could not tell anything is checked again, in seconds.
	 *
	 * @var int
	 */
	const UNKNOWN_MAX_AGE = DAY_IN_SECONDS;

	/**
	 * Age after which a probe file left by an interrupted check is deleted, in seconds.
	 *
	 * @var int
	 */
	const PROBE_MAX_AGE = 600;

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
	 * @return array{time:int,served:string[],unknown:bool,checked:string[]}
	 */
	public function get_result(): array {
		$result = get_option( self::OPTION, [] );
		$result = is_array( $result ) ? $result : [];

		return [
			'time'    => isset( $result['time'] ) ? (int) $result['time'] : 0,
			'served'  => isset( $result['served'] ) ? array_values( array_filter( (array) $result['served'], 'is_string' ) ) : [],
			'unknown' => ! empty( $result['unknown'] ),
			'checked' => isset( $result['checked'] ) ? array_values( array_filter( (array) $result['checked'], 'is_string' ) ) : [],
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
	 * Tell if there is no result, if it is older than the maximum age (a day for a result that could not tell anything, a week otherwise), or if a folder to check was not part of it.
	 *
	 * @return bool
	 */
	public function is_stale(): bool {
		$result = $this->get_result();

		if ( 0 === $result['time'] ) {
			return true;
		}

		$max_age = $result['unknown'] && ! $result['served'] ? self::UNKNOWN_MAX_AGE : self::MAX_AGE;

		if ( ( time() - $result['time'] ) > $max_age ) {
			return true;
		}

		// A folder created since the last check, like the custom folders root after a first backup, has not been checked.
		return (bool) array_diff( $this->get_roots(), $result['checked'] );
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

		if ( get_transient( self::QUEUED_TRANSIENT ) ) {
			return;
		}

		// Nothing to check: record it, so the stored result is not stale and the folders are not looked up again at each admin request.
		if ( ! $this->get_roots() ) {
			$this->store( [], false, [] );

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
	 * @return array{time:int,served:string[],unknown:bool,checked:string[]} The stored result.
	 */
	public function run(): array {
		$served  = [];
		$unknown = false;

		$roots = $this->get_roots();

		foreach ( $roots as $root ) {
			$this->purge_probes( $root );

			$status = $this->probe( $root );

			if ( 'served' === $status ) {
				$served[] = $root;
			} elseif ( 'unknown' === $status ) {
				$unknown = true;
			}
		}

		return $this->store( $served, $unknown, $roots );
	}

	/**
	 * Store a result.
	 *
	 * @param string[] $served  Folders the server delivers.
	 * @param bool     $unknown Whether a folder could not be checked.
	 * @param string[] $checked Folders the result covers.
	 *
	 * @return array{time:int,served:string[],unknown:bool,checked:string[]}
	 */
	private function store( array $served, bool $unknown, array $checked ): array {
		$result = [
			'time'    => time(),
			'served'  => $served,
			'unknown' => $unknown,
			'checked' => $checked,
		];

		update_option( self::OPTION, $result, false );

		return $result;
	}

	/**
	 * Delete the probe files an interrupted check left in a folder.
	 *
	 * @param string $root Folder with a trailing slash.
	 *
	 * @return void
	 */
	private function purge_probes( string $root ): void {
		foreach ( (array) glob( $root . self::PROBE_PREFIX . '*.txt' ) as $file ) {
			if ( ( time() - (int) filemtime( $file ) ) > self::PROBE_MAX_AGE ) {
				imagify_get_filesystem()->delete( $file );
			}
		}
	}

	/**
	 * Request a file written in a folder, and tell if the server delivers it.
	 *
	 * @param string $root Folder with a trailing slash.
	 *
	 * @return string 'served' when the file is delivered, 'blocked' when the server refuses or does not find it, 'unknown' for any other answer.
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

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( 200 === $code ) {
				return wp_remote_retrieve_body( $response ) === $content ? 'served' : 'blocked';
			}

			// Redirects, authentication walls, rate limits and server errors say nothing about the rules.
			return in_array( $code, [ 403, 404, 410 ], true ) ? 'blocked' : 'unknown';
		} finally {
			imagify_get_filesystem()->delete( $path );
		}
	}
}
