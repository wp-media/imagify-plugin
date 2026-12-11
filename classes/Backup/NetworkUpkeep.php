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
	 * Number of passes after which the sites still not up to date are given up on, until the next version or upgrade.
	 *
	 * @var int
	 */
	const MAX_ATTEMPTS = 3;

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
	 * Tell if the last pass completed for the current storage version.
	 *
	 * @return bool
	 */
	public function is_done(): bool {
		$marker = $this->get_marker();

		return $marker['done'] && $marker['version'] >= Storage::VERSION;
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

		as_enqueue_async_action(
			self::SCHEDULER_HOOK,
			[
				'last_id'    => 0,
				'unfinished' => 0,
			],
			'imagify'
		);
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
	 * Process a batch of sites, then enqueue the next batch or conclude the pass.
	 *
	 * Sites are walked by ID, so a site deleted between two batches does not shift the following ones.
	 *
	 * @param int|string $last_id    ID of the last site processed by the previous batch.
	 * @param int|string $unfinished Number of sites of this pass still not up to date after their run.
	 *
	 * @return void
	 */
	public function run_batch( $last_id = 0, $unfinished = 0 ): void {
		if ( ! $this->can_run() ) {
			return;
		}

		$last_id    = max( 0, (int) $last_id );
		$unfinished = max( 0, (int) $unfinished );

		/**
		 * Filter the number of sites the folder upkeep processes in one action.
		 *
		 * @param int $size Number of sites. Default 20.
		 */
		$size = max( 1, wpm_apply_filters_typed( 'integer', 'imagify_backup_network_batch_size', self::BATCH_SIZE ) );

		$site_ids = $this->get_sites_after( $last_id, $size );

		foreach ( $site_ids as $site_id ) {
			if ( ! $this->process_site( $site_id ) ) {
				++$unfinished;
			}

			$last_id = $site_id;
		}

		if ( count( $site_ids ) < $size ) {
			$this->conclude( $unfinished );

			return;
		}

		if ( $this->can_enqueue() ) {
			as_enqueue_async_action(
				self::SCHEDULER_HOOK,
				[
					'last_id'    => $last_id,
					'unfinished' => $unfinished,
				],
				'imagify'
			);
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
		return did_action( 'action_scheduler_init' ) && function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' );
	}

	/**
	 * Get the IDs of the sites following a given one.
	 *
	 * @param int $last_id Only sites with a greater ID are returned.
	 * @param int $number  Maximum number of sites.
	 *
	 * @return int[]
	 */
	private function get_sites_after( int $last_id, int $number ): array {
		global $wpdb;

		$restrict = static function ( $clauses ) use ( $wpdb, $last_id ) {
			$condition        = $wpdb->prepare( "{$wpdb->blogs}.blog_id > %d", $last_id );
			$clauses['where'] = '' === trim( (string) $clauses['where'] ) ? $condition : $clauses['where'] . ' AND ' . $condition;

			return $clauses;
		};

		add_filter( 'sites_clauses', $restrict );

		try {
			$site_ids = get_sites(
				[
					'fields'  => 'ids',
					'number'  => $number,
					'orderby' => 'id',
					'order'   => 'ASC',
				]
			);
		} finally {
			remove_filter( 'sites_clauses', $restrict );
		}

		return array_map( 'intval', $site_ids );
	}

	/**
	 * Record the outcome of the pass, and schedule another one when sites are still not up to date.
	 *
	 * A site can stay out of date when its run is locked or its rules cannot be written. The pass starts over
	 * once the lock has expired, a limited number of times so a folder that can never be written does not loop.
	 *
	 * @param int $unfinished Number of sites still not up to date.
	 *
	 * @return void
	 */
	private function conclude( int $unfinished ): void {
		if ( 0 === $unfinished ) {
			$this->store_marker( true );

			return;
		}

		$attempts = $this->get_marker()['attempts'] + 1;

		if ( $attempts >= self::MAX_ATTEMPTS ) {
			$this->store_marker( true, $attempts, $unfinished );

			return;
		}

		$this->store_marker( false, $attempts );

		if ( $this->can_enqueue() ) {
			as_schedule_single_action(
				time() + Storage::LOCK_TTL + 60,
				self::SCHEDULER_HOOK,
				[
					'last_id'    => 0,
					'unfinished' => 0,
				],
				'imagify'
			);
		}
	}

	/**
	 * Get the stored marker.
	 *
	 * @return array{version:int,done:bool,time:int,attempts:int,failed:int}
	 */
	public function get_marker(): array {
		$marker = get_site_option( self::OPTION, [] );
		$marker = is_array( $marker ) ? $marker : [];

		return [
			'version'  => isset( $marker['version'] ) ? (int) $marker['version'] : 0,
			'done'     => ! empty( $marker['done'] ),
			'time'     => isset( $marker['time'] ) ? (int) $marker['time'] : 0,
			'attempts' => isset( $marker['attempts'] ) ? (int) $marker['attempts'] : 0,
			'failed'   => isset( $marker['failed'] ) ? (int) $marker['failed'] : 0,
		];
	}

	/**
	 * Record the outcome of the pass.
	 *
	 * @param bool $done     Whether the pass is over.
	 * @param int  $attempts Number of passes that left sites not up to date.
	 * @param int  $failed   Number of sites given up on.
	 *
	 * @return void
	 */
	private function store_marker( bool $done, int $attempts = 0, int $failed = 0 ): void {
		update_site_option(
			self::OPTION,
			[
				'version'  => Storage::VERSION,
				'done'     => $done,
				'time'     => time(),
				'attempts' => $attempts,
				'failed'   => $failed,
			]
		);
	}

	/**
	 * Run the upkeep of a site that is not up to date.
	 *
	 * @param int $site_id Site ID.
	 *
	 * @return bool Whether the site is up to date afterwards.
	 */
	private function process_site( int $site_id ): bool {
		switch_to_blog( $site_id );

		try {
			$this->storage->reset();

			if ( ! $this->is_active_on_site() || $this->storage->is_current() ) {
				return true;
			}

			$this->storage->migrate();

			return $this->storage->is_current();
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
