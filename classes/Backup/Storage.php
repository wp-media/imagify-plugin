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
	const VERSION = 1;

	/**
	 * Name of the per-site option holding the version and the outcome of the last run.
	 *
	 * @var string
	 */
	const STATE_OPTION = 'imagify_backup_storage';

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
	}

	/**
	 * Get the folder where Media Library backups have always been stored, with a trailing slash.
	 *
	 * @return string Empty when the uploads directory is unavailable.
	 */
	public function get_legacy_root(): string {
		$basedir = get_imagify_upload_basedir( true );

		return $basedir ? $basedir . 'backup/' : '';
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
	 * Tell if the stored version is the current one.
	 *
	 * @return bool
	 */
	public function is_current(): bool {
		return $this->get_state()['version'] >= self::VERSION;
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
	 * Apply the folder rules to the roots that exist, and record the outcome.
	 *
	 * The stored version only advances when every existing root carries the rules and the run was not skipped.
	 *
	 * @return string The state: 'pending', 'disabled', 'filtered', 'fallback' or 'fresh'.
	 */
	public function migrate(): string {
		$lock = get_transient( self::LOCK_TRANSIENT );

		if ( $lock && ( time() - (int) $lock ) < self::LOCK_TTL ) {
			return 'pending';
		}

		set_transient( self::LOCK_TRANSIENT, time(), self::LOCK_TTL );
		$this->reset();

		$filtered = $this->get_filtered_root();
		$code     = '';

		/**
		 * Filter whether the backup folders may be reorganized.
		 *
		 * @param bool $allowed True by default.
		 */
		if ( ! wpm_apply_filters_typed( 'boolean', 'imagify_backup_folder_move', true ) ) {
			$state = 'disabled';
			$code  = 'filter';
		} elseif ( '' !== $filtered ) {
			$state = 'filtered';
			$code  = 'filter';
		} elseif ( $this->has_legacy_root() ) {
			$state = 'fallback';
			$code  = 'not_moved';
		} else {
			$state = 'fresh';
		}

		$roots = array_filter(
			[
				'' !== $filtered ? $filtered : $this->get_legacy_root(),
				$this->get_custom_folders_root(),
			],
			'is_dir'
		);

		$covered = true;

		foreach ( $roots as $root ) {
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

		if ( $covered ) {
			delete_transient( self::LOCK_TRANSIENT );
		}

		return $state;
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
			$this->get_legacy_root(),
			$this->get_custom_folders_root(),
		];
		$roots = array_filter( array_map( 'strval', $roots ) );

		return array_values( array_unique( array_map( 'trailingslashit', array_map( 'wp_normalize_path', $roots ) ) ) );
	}
}
