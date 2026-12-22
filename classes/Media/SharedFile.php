<?php
declare(strict_types=1);

namespace Imagify\Media;

/**
 * Detects attachments that point to a physical file also used by another attachment.
 */
class SharedFile {

	/**
	 * Database connection.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|null $wpdb Database connection, defaults to the global one.
	 */
	public function __construct( ?\wpdb $wpdb = null ) {
		$this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
	}

	/**
	 * Whether another attachment references the same file as the given one.
	 *
	 * A trashed sibling counts as a reference, so the files linger until the last sibling is permanently deleted.
	 * The meta value comparison follows the table collation (case-insensitive), which errs on the safe side.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return bool
	 */
	public function is_used_by_other_attachment( int $attachment_id ): bool {
		$file = get_post_meta( $attachment_id, '_wp_attached_file', true );

		if ( ! is_string( $file ) || '' === $file ) {
			return false;
		}

		// Read-only existence check, run once per permanent deletion.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$other_id = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT pm.post_id FROM {$this->wpdb->postmeta} pm INNER JOIN {$this->wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_attached_file' AND pm.meta_value = %s AND pm.post_id <> %d AND p.post_type = 'attachment' LIMIT 1",
				$file,
				$attachment_id
			)
		);

		return null !== $other_id;
	}
}
