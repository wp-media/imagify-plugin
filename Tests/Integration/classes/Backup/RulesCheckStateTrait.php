<?php
declare(strict_types=1);

namespace Imagify\Tests\Integration\classes\Backup;

use Imagify\Backup\RulesCheck;
use Imagify\Backup\Storage;

/**
 * Builds a rules check on folders of the test, and clears what it leaves behind.
 */
trait RulesCheckStateTrait {

	/**
	 * Folder standing for the uploads directory, with a trailing slash.
	 *
	 * @var string
	 */
	private $rules_base = '';

	/**
	 * Creates the folders and clears the option, the transient and the actions.
	 *
	 * @param string[] $dirs Folders to create under the base folder: 'backup' is the legacy root, 'custom' the custom folders root.
	 *
	 * @return array{0:RulesCheck,1:StorageDouble} The service and its storage.
	 */
	private function set_up_rules_check( array $dirs ): array {
		$this->reset_rules_check_state();

		$this->rules_base = trailingslashit( wp_upload_dir()['basedir'] ) . 'imagify-rules-check-test-' . wp_generate_password( 8, false ) . '/';

		wp_mkdir_p( $this->rules_base );

		foreach ( $dirs as $dir ) {
			wp_mkdir_p( $this->rules_base . $dir );
		}

		$storage = new StorageDouble( $this->rules_base, $this->rules_base . 'custom/' );

		return [ new RulesCheck( $storage ), $storage ];
	}

	/**
	 * Removes the folders and clears the option, the transient and the actions.
	 *
	 * @return void
	 */
	private function tear_down_rules_check(): void {
		if ( '' !== $this->rules_base ) {
			imagify_get_filesystem()->delete( $this->rules_base, true );
			$this->rules_base = '';
		}

		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'https_local_ssl_verify' );
		remove_all_filters( 'imagify_backup_folder_move' );
		remove_all_filters( 'imagify_backup_directory' );
		delete_option( Storage::STATE_OPTION );
		delete_option( Storage::DIR_OPTION );
		$this->reset_rules_check_state();
	}

	/**
	 * Clears the option, the transient and the actions.
	 *
	 * @return void
	 */
	private function reset_rules_check_state(): void {
		delete_option( RulesCheck::OPTION );
		delete_transient( RulesCheck::QUEUED_TRANSIENT );

		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( RulesCheck::SCHEDULER_HOOK );
		}
	}

	/**
	 * Counts the pending actions of the check.
	 *
	 * @return int
	 */
	private function count_pending_rules_checks(): int {
		return count( as_get_scheduled_actions( [ 'hook' => RulesCheck::SCHEDULER_HOOK, 'status' => \ActionScheduler_Store::STATUS_PENDING ], 'ids' ) );
	}
}
