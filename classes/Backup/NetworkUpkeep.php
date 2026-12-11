<?php
declare(strict_types=1);

namespace Imagify\Backup;

/**
 * Runs the folder upkeep of every site of a network from the main site.
 *
 * The actions of a site live in its own tables and only run when that site is requested, so a site nobody
 * visits would keep its folders as they were. The main site walks the sites in batches instead.
 * Archived, spam and deleted sites are included: their files are still on disk.
 */
class NetworkUpkeep {

	/**
	 * Name of the network option holding the version and the outcome of the last pass.
	 *
	 * @var string
	 */
	const OPTION = 'imagify_backup_network_storage';

	/**
	 * Hook of the ActionScheduler action processing a batch of sites.
	 *
	 * @var string
	 */
	const SCHEDULER_HOOK = 'imagify_backup_network_upkeep';

	/**
	 * Network transient set once the first batch has been enqueued.
	 *
	 * @var string
	 */
	const QUEUED_TRANSIENT = 'imagify_backup_network_queued';

	/**
	 * Default number of sites processed by one action.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 20;

	/**
	 * Storage service.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Rules check service.
	 *
	 * @var RulesCheck
	 */
	private $rules_check;

	/**
	 * Constructor.
	 *
	 * @param Storage    $storage     Storage service.
	 * @param RulesCheck $rules_check Rules check service.
	 */
	public function __construct( Storage $storage, RulesCheck $rules_check ) {
		$this->storage     = $storage;
		$this->rules_check = $rules_check;
	}

	/**
	 * Tell if the last pass completed for the current storage version.
	 *
	 * @return bool
	 */
	public function is_done(): bool {
		$marker = get_site_option( self::OPTION, [] );

		return is_array( $marker ) && ! empty( $marker['done'] ) && isset( $marker['version'] ) && (int) $marker['version'] >= Storage::VERSION;
	}

	/**
	 * Enqueue the pass from the main site while it is not done. This never does the work itself.
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		if ( ! $this->can_run() || $this->is_done() || get_site_transient( self::QUEUED_TRANSIENT ) ) {
			return;
		}

		if ( ! $this->can_enqueue() ) {
			return;
		}

		set_site_transient( self::QUEUED_TRANSIENT, 1, HOUR_IN_SECONDS );

		if ( as_has_scheduled_action( self::SCHEDULER_HOOK, null, 'imagify' ) ) {
			return;
		}

		as_enqueue_async_action( self::SCHEDULER_HOOK, [ 'offset' => 0 ], 'imagify' );
	}

	/**
	 * Start a new pass, from the main site.
	 *
	 * @return void
	 */
	public function restart(): void {
		if ( ! $this->can_run() ) {
			return;
		}

		$this->store_marker( false );
		delete_site_transient( self::QUEUED_TRANSIENT );
		$this->maybe_enqueue();
	}

	/**
	 * Process a batch of sites, then enqueue the next batch or record the pass as done.
	 *
	 * @param int|string $offset Number of sites already processed.
	 *
	 * @return void
	 */
	public function run_batch( $offset = 0 ): void {
		if ( ! $this->can_run() ) {
			return;
		}

		$offset = max( 0, (int) $offset );

		/**
		 * Filter the number of sites the folder upkeep processes in one action.
		 *
		 * @param int $size Number of sites. Default 20.
		 */
		$size = max( 1, wpm_apply_filters_typed( 'integer', 'imagify_backup_network_batch_size', self::BATCH_SIZE ) );

		$site_ids = get_sites(
			[
				'fields'  => 'ids',
				'number'  => $size,
				'offset'  => $offset,
				'orderby' => 'id',
				'order'   => 'ASC',
			]
		);

		foreach ( $site_ids as $site_id ) {
			$this->process_site( (int) $site_id );
		}

		if ( count( $site_ids ) < $size ) {
			$this->store_marker( true );

			return;
		}

		if ( $this->can_enqueue() ) {
			as_enqueue_async_action( self::SCHEDULER_HOOK, [ 'offset' => $offset + $size ], 'imagify' );
		}
	}

	/**
	 * Tell if Imagify is active for the whole network.
	 *
	 * @return bool
	 */
	protected function is_network_active(): bool {
		return imagify_is_active_for_network();
	}

	/**
	 * Tell if this request is the one allowed to run the pass: the main site of a network.
	 *
	 * @return bool
	 */
	private function can_run(): bool {
		return is_multisite() && is_main_site();
	}

	/**
	 * Tell if ActionScheduler can take an action.
	 *
	 * @return bool
	 */
	private function can_enqueue(): bool {
		return did_action( 'action_scheduler_init' ) && function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}

	/**
	 * Record the outcome of the pass.
	 *
	 * @param bool $done Whether every site was processed.
	 *
	 * @return void
	 */
	private function store_marker( bool $done ): void {
		update_site_option(
			self::OPTION,
			[
				'version' => Storage::VERSION,
				'done'    => $done,
				'time'    => time(),
			]
		);
	}

	/**
	 * Run the upkeep of a site that is not up to date.
	 *
	 * @param int $site_id Site ID.
	 *
	 * @return void
	 */
	private function process_site( int $site_id ): void {
		switch_to_blog( $site_id );

		try {
			$this->storage->reset();

			if ( $this->is_active_on_site() && ! $this->storage->is_current() ) {
				$this->storage->migrate();

				// Run in place: the actions of a site nobody requests cannot be relied on, and this action is already in the background.
				$this->rules_check->run();
			}
		} finally {
			restore_current_blog();
			$this->storage->reset();
		}
	}

	/**
	 * Tell if Imagify is active on the current site.
	 *
	 * @return bool
	 */
	private function is_active_on_site(): bool {
		return $this->is_network_active() || in_array( plugin_basename( IMAGIFY_FILE ), (array) get_option( 'active_plugins', [] ), true );
	}
}
