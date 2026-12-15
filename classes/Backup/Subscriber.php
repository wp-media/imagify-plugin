<?php
declare(strict_types=1);

namespace Imagify\Backup;

use Imagify\EventManagement\SubscriberInterface;
use Imagify\Notices\Notices;

/**
 * Hooks of the Backup module: folder rules upkeep, backup preview and the server rules notice.
 */
class Subscriber implements SubscriberInterface {

	/**
	 * ID of the dismissible notice.
	 *
	 * @var string
	 */
	const NOTICE_ID = 'backup-folder-rules';

	/**
	 * Hook of the ActionScheduler action running the upkeep.
	 *
	 * @var string
	 */
	const SCHEDULER_HOOK = 'imagify_backup_storage_upgrade';

	/**
	 * Transient set once the upkeep has been enqueued.
	 *
	 * @var string
	 */
	const QUEUED_TRANSIENT = 'imagify_backup_storage_queued';

	/**
	 * Storage service.
	 *
	 * @var Storage
	 */
	private $storage;

	/**
	 * Preview service.
	 *
	 * @var Preview
	 */
	private $preview;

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
	 * @param Preview    $preview     Preview service.
	 * @param RulesCheck $rules_check Rules check service.
	 */
	public function __construct( Storage $storage, Preview $preview, RulesCheck $rules_check ) {
		$this->storage     = $storage;
		$this->preview     = $preview;
		$this->rules_check = $rules_check;
	}

	/**
	 * Returns an array of events that this subscriber wants to listen to.
	 *
	 * @return array
	 */
	public static function get_subscribed_events(): array {
		return [
			// @action
			'admin_init'                     => [
				[ 'maybe_run_upkeep', 20 ],
				[ 'maybe_enqueue_rules_check', 30 ],
			],
			// @action
			'init'                           => [ 'maybe_enqueue_upkeep', 20 ],
			// @action
			'imagify_upgrade'                => [ 'run_upkeep', 10, 0 ],
			// @action
			'imagify_activation'             => 'run_upkeep',
			// @action
			self::SCHEDULER_HOOK             => 'run_upkeep',
			// @action
			RulesCheck::SCHEDULER_HOOK       => 'run_rules_check',
			// @action
			'wp_ajax_imagify_backup_preview' => 'serve_preview',
			// @action
			'admin_notices'                  => 'maybe_display_notice',
			// @action
			'network_admin_notices'          => 'maybe_display_notice',
			// @filter
			'imagify_notices'                => 'register_notice',
		];
	}

	/**
	 * Run the upkeep from the admin, for users managing Imagify, when the stored version is stale.
	 *
	 * @return void
	 */
	public function maybe_run_upkeep(): void {
		if ( wp_doing_ajax() || ! is_user_logged_in() || $this->storage->is_current() ) {
			return;
		}

		if ( ! imagify_get_context( 'wp' )->current_user_can( 'manage' ) ) {
			return;
		}

		$this->storage->migrate();
	}

	/**
	 * Enqueue the upkeep for sites where nobody logs in. This never does the work itself.
	 *
	 * @return void
	 */
	public function maybe_enqueue_upkeep(): void {
		if ( $this->storage->is_current() || ! did_action( 'action_scheduler_init' ) ) {
			return;
		}

		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}

		if ( get_transient( self::QUEUED_TRANSIENT ) ) {
			return;
		}

		set_transient( self::QUEUED_TRANSIENT, 1, HOUR_IN_SECONDS );

		if ( as_has_scheduled_action( self::SCHEDULER_HOOK, [], 'imagify' ) ) {
			return;
		}

		as_enqueue_async_action( self::SCHEDULER_HOOK, [], 'imagify' );
	}

	/**
	 * Run the upkeep.
	 *
	 * @return void
	 */
	public function run_upkeep(): void {
		$this->storage->migrate();
		$this->rules_check->enqueue();
	}

	/**
	 * Enqueue the check of the server rules for users managing Imagify, when the stored result is stale.
	 *
	 * @return void
	 */
	public function maybe_enqueue_rules_check(): void {
		if ( wp_doing_ajax() || ! is_user_logged_in() || ! $this->rules_check->is_stale() ) {
			return;
		}

		if ( ! imagify_get_context( 'wp' )->current_user_can( 'manage' ) ) {
			return;
		}

		$this->rules_check->enqueue();
	}

	/**
	 * Check that the server applies the rules of the folders with a predictable name.
	 *
	 * @return void
	 */
	public function run_rules_check(): void {
		$this->rules_check->run();
	}

	/**
	 * Serve the backup preview.
	 *
	 * @return void
	 */
	public function serve_preview(): void {
		$this->preview->serve();
	}

	/**
	 * Make the notice dismissible through the regular dismiss mechanism.
	 *
	 * @param array $notice_ids Notice IDs.
	 *
	 * @return array
	 */
	public function register_notice( $notice_ids ): array {
		$notice_ids   = (array) $notice_ids;
		$notice_ids[] = $this->get_notice_id();

		return $notice_ids;
	}

	/**
	 * Get the ID of the notice for the current site: the rules cover one site, so the dismissal is per site too.
	 *
	 * @return string
	 */
	public function get_notice_id(): string {
		return is_multisite() ? self::NOTICE_ID . '-' . get_current_blog_id() : self::NOTICE_ID;
	}

	/**
	 * Print the recommended server rules on nginx, for the folders the Apache and IIS rules cannot cover.
	 *
	 * @return void
	 */
	public function maybe_display_notice(): void {
		if ( ! $this->should_display_notice() ) {
			return;
		}

		global $is_nginx;

		if ( $is_nginx ) {
			$rules   = $this->get_server_rules();
			$message = esc_html__( 'For best results on nginx, add these rules to your server configuration. This is recommended hardening for the Imagify backup folders:', 'imagify' );
		} else {
			$served  = $this->rules_check->get_served_roots();
			$rules   = $this->get_apache_rules( $served );
			$nginx   = $this->get_server_rules( $served );
			$rules  .= '' !== $nginx ? "\n\n# If nginx runs in front of your server:\n" . $nginx : '';
			$message = esc_html__( 'Your server does not apply the rules files Imagify writes in its backup folders. Add these rules to your server configuration:', 'imagify' );
		}

		if ( '' === trim( $rules ) ) {
			return;
		}

		$dismiss_url = get_imagify_admin_url( 'dismiss-notice', $this->get_notice_id() );

		echo '<div class="notice notice-info imagify-backup-folder-rules-notice"><p>';
		echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
		echo '</p><pre><code>' . esc_html( $rules ) . '</code></pre>';
		printf(
			'<p><a href="%1$s">%2$s</a></p></div>',
			esc_url( $dismiss_url ),
			esc_html__( 'Dismiss this notice', 'imagify' )
		);
	}

	/**
	 * Tell if the notice applies to the current screen and user.
	 *
	 * @return bool
	 */
	public function should_display_notice(): bool {
		global $is_nginx;

		if ( ! imagify_get_context( 'wp' )->current_user_can( 'manage' ) ) {
			return false;
		}

		if ( Notices::notice_is_dismissed( $this->get_notice_id() ) ) {
			return false;
		}

		if ( ! imagify_is_screen( 'imagify-settings' ) && ! imagify_is_screen( 'library' ) && ! imagify_is_screen( 'files-list' ) ) {
			return false;
		}

		if ( ! $is_nginx && ! $this->rules_check->get_served_roots() ) {
			return false;
		}

		$state = $this->storage->get_state()['state'];

		if ( get_imagify_option( 'backup' ) && in_array( $state, [ 'fallback', 'disabled', 'filtered' ], true ) ) {
			return true;
		}

		// The legacy folder stays reachable by the server as long as it exists.
		if ( $this->storage->has_legacy_root() ) {
			return true;
		}

		return is_dir( $this->storage->get_custom_folders_root() );
	}

	/**
	 * Get the nginx rules matching the backup folders of this site.
	 *
	 * @param string[]|null $only Folders to cover, null for all the folders with a predictable name.
	 *
	 * @return string One rule per line, empty when no folder is reachable from the site root.
	 */
	private function get_server_rules( ?array $only = null ): string {
		$filesystem = imagify_get_filesystem();
		$site_root  = wp_normalize_path( $filesystem->get_site_root() );
		$url_path   = trailingslashit( '/' . trim( (string) wp_parse_url( $filesystem->get_site_root_url(), PHP_URL_PATH ), '/' ) );
		$lines      = [];

		foreach ( $only ?? $this->storage->get_predictable_roots() as $root ) {
			$relative = $this->storage->get_site_relative_path( $root );

			if ( '' === $relative ) {
				continue;
			}

			// A ^~ prefix location wins over the regex locations of the server configuration, whatever their order.
			$lines[] = 'location ^~ ' . $url_path . $relative . ' { deny all; }';
		}

		// Built from the network's uploads folder on disk: on a subdirectory network, the upload URLs of a site carry its path, the served files do not.
		$main_uploads = trailingslashit( wp_normalize_path( (string) $filesystem->get_main_upload_basedir() ) );

		if ( $lines && is_multisite() && 0 === strpos( $main_uploads, $site_root ) ) {
			$lines[] = '# All sites of the network (place it before any other regex location):';
			$lines[] = 'location ~* ^' . $url_path . substr( $main_uploads, strlen( $site_root ) ) . 'sites/[0-9]+/backup/ { deny all; }';
		}

		return implode( "\n", array_unique( $lines ) );
	}

	/**
	 * Get the Apache rules denying access to folders.
	 *
	 * @param string[] $roots Absolute paths of the folders.
	 *
	 * @return string
	 */
	private function get_apache_rules( array $roots ): string {
		$blocks = [];

		foreach ( $roots as $root ) {
			$blocks[] = '<Directory "' . trailingslashit( wp_normalize_path( $root ) ) . "\">\n\tRequire all denied\n\t# Apache 2.2: Order allow,deny / Deny from all\n</Directory>";
		}

		return implode( "\n", $blocks );
	}
}
