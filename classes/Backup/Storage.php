<?php
declare(strict_types=1);

namespace Imagify\Backup;

use Imagify_Custom_Folders;

/**
 * Knows where the backup folders live and keeps them covered by the folder rules.
 */
class Storage {

	/**
	 * Version of the storage layout. The stored version is compared to this one to know if `migrate()` has work to do.
	 *
	 * @var int
	 */
	const VERSION = 2;

	/**
	 * Name of the per-site option holding the version and the outcome of the last run.
	 *
	 * @var string
	 */
	const STATE_OPTION = 'imagify_backup_storage';

	/**
	 * Name of the per-site option holding the name of the folder where new backups are stored.
	 *
	 * @var string
	 */
	const DIR_OPTION = 'imagify_backup_dir';

	/**
	 * Prefix of the folder name.
	 *
	 * @var string
	 */
	const DIR_PREFIX = 'imagify-backup-';

	/**
	 * Name of the transient preventing two concurrent runs.
	 *
	 * @var string
	 */
	const LOCK_TRANSIENT = 'imagify_backup_storage_lock';

	/**
	 * Lifetime of the lock, in seconds.
	 *
	 * @var int
	 */
	const LOCK_TTL = 300;

	/**
	 * Folder rules writer.
	 *
	 * @var FolderRules
	 */
	private $rules;

	/**
	 * Roots whose rules were checked during this request.
	 *
	 * @var array<string,bool>
	 */
	private $covered = [];

	/**
	 * Backup root, keyed by blog ID.
	 *
	 * @var array<int,string>
	 */
	private $roots = [];

	/**
	 * Whether the legacy root exists, keyed by blog ID.
	 *
	 * @var array<int,bool>
	 */
	private $legacy_exists = [];

	/**
	 * Constructor.
	 *
	 * @param FolderRules $rules Folder rules writer.
	 */
	public function __construct( FolderRules $rules ) {
		$this->rules = $rules;
	}

	/**
	 * Clear the per-request caches.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->covered       = [];
		$this->legacy_exists = [];
		$this->roots         = [];

		if ( function_exists( 'get_imagify_backup_dir_path' ) ) {
			get_imagify_backup_dir_path( true, true );
		}
	}

	/**
	 * Get the folder where Media Library backups have always been stored, with a trailing slash.
	 *
	 * @return string Empty when the uploads directory is unavailable.
	 */
	public function get_legacy_root(): string {
		$basedir = $this->get_uploads_root();

		return '' !== $basedir ? $basedir . 'backup/' : '';
	}

	/**
	 * Get the uploads folder of the current site, with a trailing slash.
	 *
	 * @return string Empty when the uploads directory is unavailable.
	 */
	public function get_uploads_root(): string {
		$basedir = get_imagify_upload_basedir( true );

		return $basedir ? trailingslashit( $basedir ) : '';
	}

	/**
	 * Get the name of the folder where new backups are stored.
	 *
	 * @return string Empty when none is stored yet.
	 */
	public function get_dir_name(): string {
		$name = get_option( self::DIR_OPTION, '' );

		return is_string( $name ) && preg_match( '/^' . preg_quote( self::DIR_PREFIX, '/' ) . '[a-z0-9]+$/', $name ) ? $name : '';
	}

	/**
	 * Tell if a host opted out of the reorganization of the backup folders.
	 *
	 * @return bool
	 */
	public function is_move_disabled(): bool {
		/**
		 * Filter whether the backup folders may be reorganized.
		 *
		 * @param bool $allowed True by default.
		 */
		return ! wpm_apply_filters_typed( 'boolean', 'imagify_backup_folder_move', true );
	}

	/**
	 * Get the folder where backups are written, with a trailing slash. This never writes anything.
	 *
	 * It is the dedicated folder once stored, whatever the opt-out, the legacy root otherwise.
	 *
	 * @return string
	 */
	public function get_root(): string {
		$blog_id = get_current_blog_id();

		if ( ! isset( $this->roots[ $blog_id ] ) ) {
			$name = $this->get_dir_name();

			if ( '' !== $name && '' !== $this->get_uploads_root() ) {
				$this->roots[ $blog_id ] = $this->get_uploads_root() . $name . '/';
			} else {
				$this->roots[ $blog_id ] = $this->get_legacy_root();
			}
		}

		return $this->roots[ $blog_id ];
	}

	/**
	 * Tell if backups made before the dedicated folder existed must still be looked up in the legacy root.
	 *
	 * @return bool
	 */
	public function has_legacy_fallback(): bool {
		return '' !== $this->get_dir_name()
			&& '' === $this->get_filtered_root()
			&& $this->has_legacy_root();
	}

	/**
	 * Make sure a dedicated folder exists for new backups. Call it before computing a path to write to.
	 *
	 * Nothing happens when a folder is already stored, when the folders are customized or when a host opted out.
	 * While a legacy root exists and no move was attempted for the current conditions, a folder is not created,
	 * so the move can still happen. Once a move ran, a legacy root that comes back does not receive new backups.
	 *
	 * @return void
	 */
	public function prepare_for_write(): void {
		if ( '' !== $this->get_dir_name() || $this->is_move_disabled() || '' !== $this->get_filtered_root() ) {
			return;
		}

		if ( '' === $this->get_uploads_root() ) {
			return;
		}

		// Until migrate() has tried to move it, the legacy root, which carries the rules, keeps receiving the writes.
		if ( $this->has_legacy_root() && in_array( $this->get_state()['state'], [ '', 'disabled', 'filtered' ], true ) ) {
			return;
		}

		$name = $this->rediscover();

		$this->adopt_root( '' !== $name ? $name : $this->generate_dir_name() );
	}

	/**
	 * Tell if the legacy root exists.
	 *
	 * @return bool
	 */
	public function has_legacy_root(): bool {
		$blog_id = get_current_blog_id();

		if ( ! isset( $this->legacy_exists[ $blog_id ] ) ) {
			$root                            = $this->get_legacy_root();
			$this->legacy_exists[ $blog_id ] = '' !== $root && is_dir( $root );
		}

		return $this->legacy_exists[ $blog_id ];
	}

	/**
	 * Get the stored state.
	 *
	 * @return array{version:int,state:string,code:string,time:int}
	 */
	public function get_state(): array {
		$state = get_option( self::STATE_OPTION, [] );
		$state = is_array( $state ) ? $state : [];

		return [
			'version' => isset( $state['version'] ) ? (int) $state['version'] : 0,
			'state'   => isset( $state['state'] ) ? (string) $state['state'] : '',
			'code'    => isset( $state['code'] ) ? (string) $state['code'] : '',
			'time'    => isset( $state['time'] ) ? (int) $state['time'] : 0,
		];
	}

	/**
	 * Tell if the stored version is the current one, and the conditions of the last run still hold.
	 *
	 * A run recorded as `disabled` or `filtered` is stale once the opt-out or the custom folder is gone.
	 *
	 * @return bool
	 */
	public function is_current(): bool {
		$state = $this->get_state();

		if ( $state['version'] < self::VERSION ) {
			return false;
		}

		if ( 'disabled' === $state['state'] ) {
			return $this->is_move_disabled();
		}

		if ( 'filtered' === $state['state'] ) {
			return '' !== $this->get_filtered_root();
		}

		return true;
	}

	/**
	 * Get the folder holding the custom folders backups, with a trailing slash.
	 *
	 * @return string
	 */
	public function get_custom_folders_root(): string {
		return trailingslashit( (string) Imagify_Custom_Folders::get_backup_dir_path() );
	}

	/**
	 * Get the folder the `imagify_backup_directory` filter points to, when it differs from the default one.
	 *
	 * @return string Empty when the filter does not customize the folder.
	 */
	public function get_filtered_root(): string {
		$default = $this->get_legacy_root();

		if ( '' === $default ) {
			return '';
		}

		/** This filter is documented in inc/functions/attachments.php */
		$filtered = wpm_apply_filters_typed( 'string', 'imagify_backup_directory', $default );
		$filtered = trailingslashit( imagify_get_filesystem()->normalize_dir_path( $filtered ) );

		return $filtered === $default ? '' : $filtered;
	}

	/**
	 * Get the folders a server can serve because their name is known, other than the dedicated one which nobody can guess.
	 *
	 * @return string[] Folders with a trailing slash, whether they exist or not.
	 */
	public function get_predictable_roots(): array {
		$filtered = $this->get_filtered_root();
		$roots    = [];

		// The legacy folder stays reachable as long as it exists, or when backups still go there.
		if ( $this->has_legacy_root() || ( '' === $filtered && $this->is_move_disabled() && '' === $this->get_dir_name() ) ) {
			$roots[] = $this->get_legacy_root();
		}

		if ( '' !== $filtered ) {
			$roots[] = $filtered;
		}

		$roots[] = $this->get_custom_folders_root();

		return array_values( array_filter( $roots ) );
	}

	/**
	 * Get the path of a folder relative to the site root.
	 *
	 * @param string $root Absolute path of the folder.
	 *
	 * @return string Relative path with a trailing slash, empty when the folder is outside the site root.
	 */
	public function get_site_relative_path( string $root ): string {
		$site_root = wp_normalize_path( imagify_get_filesystem()->get_site_root() );
		$root      = trailingslashit( wp_normalize_path( $root ) );

		return 0 === strpos( $root, $site_root ) ? substr( $root, strlen( $site_root ) ) : '';
	}

	/**
	 * Move the legacy root to the dedicated folder when possible, apply the folder rules to the roots, and record the outcome.
	 *
	 * The stored version only advances when every existing root carries the rules and the run was not skipped.
	 *
	 * @return string The state: 'pending', 'moved', 'fallback', 'disabled', 'filtered' or 'fresh'.
	 */
	public function migrate(): string {
		$lock = get_transient( self::LOCK_TRANSIENT );

		if ( $lock && ( time() - (int) $lock ) < self::LOCK_TTL ) {
			return 'pending';
		}

		set_transient( self::LOCK_TRANSIENT, time(), self::LOCK_TTL );
		$this->reset();

		$filtered = $this->get_filtered_root();
		$legacy   = $this->get_legacy_root();
		$code     = '';

		if ( $this->is_move_disabled() ) {
			$state = 'disabled';
			$code  = 'filter';
			$name  = $this->get_dir_name();
			$roots = [ '' !== $filtered ? $filtered : $legacy, '' !== $name ? $this->get_uploads_root() . $name . '/' : '' ];
		} elseif ( '' !== $filtered ) {
			$state = 'filtered';
			$code  = 'filter';
			$roots = [ $filtered ];
		} else {
			$name = $this->get_dir_name();

			if ( '' === $name ) {
				$name = $this->rediscover();

				if ( '' !== $name ) {
					$this->store_dir_name( $name );
				}
			}

			if ( $this->has_legacy_root() ) {
				$this->rules->write( $legacy );

				list( $state, $code ) = $this->move_legacy_root( $name );
			} else {
				$state = '' !== $name ? 'moved' : 'fresh';
			}

			$name  = $this->get_dir_name();
			$roots = [ $legacy, '' !== $name ? $this->get_uploads_root() . $name . '/' : '' ];
		}

		$roots[] = $this->get_custom_folders_root();

		$covered = true;

		foreach ( array_unique( array_filter( $roots, 'is_dir' ) ) as $root ) {
			if ( ! $this->rules->write( $root ) ) {
				$covered = false;
				$code    = 'rules_failed';
			}
		}

		$current = $this->get_state();

		update_option(
			self::STATE_OPTION,
			[
				'version' => $covered ? self::VERSION : $current['version'],
				'state'   => $state,
				'code'    => $code,
				'time'    => time(),
			],
			true
		);

		$this->reset();

		if ( $covered ) {
			delete_transient( self::LOCK_TRANSIENT );
		}

		return $state;
	}

	/**
	 * Rename the legacy root to the dedicated folder. When that fails, new backups still get a dedicated folder.
	 *
	 * @param string $name Name of the dedicated folder, empty to generate one.
	 *
	 * @return array{0:string,1:string} The state and the code.
	 */
	private function move_legacy_root( string $name ): array {
		$legacy = $this->get_legacy_root();
		$name   = '' !== $name ? $name : $this->generate_dir_name();
		$target = $this->get_uploads_root() . $name . '/';
		$code   = '';

		if ( wp_is_stream( $legacy ) ) {
			// A stream wrapper may implement a folder rename as a non-atomic copy.
			$code = 'stream';
		} elseif ( file_exists( rtrim( $target, '/' ) ) && ! $this->remove_placeholder( $target ) ) {
			$code = 'target_exists';
		} elseif ( ! $this->rename_dir( $legacy, $target ) ) {
			$code = 'rename_failed';
		}

		if ( '' === $code ) {
			imagify_get_filesystem()->chmod_dir( $target );
			$this->store_dir_name( $name );
			$this->rules->write( $target );
			$this->reset();

			return [ 'moved', '' ];
		}

		$this->adopt_root( $name );

		if ( 'target_exists' !== $code ) {
			/**
			 * Fires when the legacy backup folder could not be moved. New backups go to the dedicated folder anyway.
			 *
			 * @param string $code Why the move failed: 'stream', 'rename_failed'.
			 */
			do_action( 'imagify_backup_folder_move_failed', $code );
		}

		return [ 'fallback', $code ];
	}

	/**
	 * Rename a folder, without letting PHP warnings reach the output.
	 *
	 * @param string $from Source folder.
	 * @param string $to   Destination folder, which must not exist.
	 *
	 * @return bool
	 */
	protected function rename_dir( string $from, string $to ): bool {
		// A scoped handler keeps the warnings of a failed rename (e.g. across devices) out of the output.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function () {
				return true;
			}
		);

		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic folder move: Imagify_Filesystem::move() would chmod the folder as a file and WP_Filesystem_Direct::move() may copy.
			return rename( untrailingslashit( $from ), untrailingslashit( $to ) );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Remove a folder that only holds the files Imagify puts in a new backup folder.
	 *
	 * @param string $dir Folder path.
	 *
	 * @return bool True when the folder is gone.
	 */
	private function remove_placeholder( string $dir ): bool {
		if ( ! is_dir( $dir ) ) {
			return false;
		}

		$entries = array_diff( (array) scandir( $dir ), [ '.', '..' ] );

		if ( array_diff( $entries, [ 'index.php', '.htaccess', 'web.config' ] ) ) {
			return false;
		}

		$filesystem = imagify_get_filesystem();

		foreach ( $entries as $entry ) {
			$filesystem->delete( $dir . $entry );
		}

		return $filesystem->rmdir( $dir );
	}

	/**
	 * Create a dedicated folder and store its name.
	 *
	 * @param string $name Folder name.
	 *
	 * @return bool False when the folder could not be created.
	 */
	private function adopt_root( string $name ): bool {
		$root = $this->get_uploads_root() . $name . '/';

		// make_dir() refuses folders outside the site root, where the uploads folder can sit.
		if ( ! imagify_get_filesystem()->make_dir( $root ) && ! wp_mkdir_p( $root ) ) {
			return false;
		}

		$this->rules->write( $root );
		$this->store_dir_name( $name );
		$this->reset();

		return true;
	}

	/**
	 * Store the folder name, unless another request stored one first.
	 *
	 * @param string $name Folder name.
	 *
	 * @return void
	 */
	private function store_dir_name( string $name ): void {
		if ( add_option( self::DIR_OPTION, $name ) ) {
			return;
		}

		if ( '' === $this->get_dir_name() ) {
			update_option( self::DIR_OPTION, $name );
		}
	}

	/**
	 * Derive the folder name of the site from the secret keys, so that concurrent requests agree on it.
	 *
	 * The name is a dedicated SHA-256 HMAC, truncated to 32 hexadecimal characters.
	 *
	 * @return string
	 */
	private function generate_dir_name(): string {
		$message = 'imagify_backup_dir|' . get_current_blog_id() . '|' . $this->get_uploads_root();

		return self::DIR_PREFIX . substr( hash_hmac( 'sha256', $message, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Find a dedicated folder left by a previous install.
	 *
	 * A folder carrying the folder rules comes first, then the lexical order decides.
	 *
	 * @return string The folder name, empty when none is found.
	 */
	private function rediscover(): string {
		$uploads = $this->get_uploads_root();

		if ( '' === $uploads || ! is_dir( $uploads ) ) {
			return '';
		}

		$names = [];

		foreach ( (array) scandir( $uploads ) as $entry ) {
			if ( preg_match( '/^' . preg_quote( self::DIR_PREFIX, '/' ) . '[a-z0-9]+$/', (string) $entry ) && is_dir( $uploads . $entry ) ) {
				$names[] = $entry;
			}
		}

		if ( ! $names ) {
			return '';
		}

		sort( $names );

		foreach ( $names as $name ) {
			if ( $this->rules->has_rules( $uploads . $name ) ) {
				return $name;
			}
		}

		return $names[0];
	}

	/**
	 * Make sure the backup root containing a path carries the folder rules.
	 *
	 * @param string $path Absolute path of a file or folder inside a backup root.
	 *
	 * @return void
	 */
	public function ensure_rules_for_path( string $path ): void {
		$path = wp_normalize_path( $path );

		foreach ( $this->get_roots() as $root ) {
			if ( 0 !== strpos( $path, $root ) ) {
				continue;
			}

			if ( empty( $this->covered[ $root ] ) && is_dir( $root ) && $this->rules->write( $root ) ) {
				$this->covered[ $root ] = true;
			}

			return;
		}
	}

	/**
	 * Get a path relative to its backup root, behind a neutral label.
	 *
	 * @param string $path Absolute path of a backup file.
	 *
	 * @return string
	 */
	public function get_neutral_path( string $path ): string {
		$path = wp_normalize_path( $path );

		foreach ( $this->get_roots() as $root ) {
			if ( 0 === strpos( $path, $root ) ) {
				return 'backup/' . substr( $path, strlen( $root ) );
			}
		}

		return 'backup/' . basename( $path );
	}

	/**
	 * Get every folder a backup can live in, with a trailing slash.
	 *
	 * @return string[]
	 */
	public function get_roots(): array {
		$roots = [
			get_imagify_backup_dir_path( true ),
			$this->get_root(),
			$this->get_legacy_root(),
			$this->get_custom_folders_root(),
		];
		$roots = array_filter( array_map( 'strval', $roots ) );

		return array_values( array_unique( array_map( 'trailingslashit', array_map( 'wp_normalize_path', $roots ) ) ) );
	}
}
