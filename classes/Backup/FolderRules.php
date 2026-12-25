<?php
declare(strict_types=1);

namespace Imagify\Backup;

/**
 * Writes the server rules that keep the backup folders from being served directly.
 *
 * Apache reads the `.htaccess` block, IIS reads `web.config`. Other servers need their own rules.
 */
class FolderRules {

	/**
	 * First line of the block written in `.htaccess`.
	 *
	 * @var string
	 */
	const MARKER_BEGIN = '# BEGIN Imagify: backup folder';

	/**
	 * Last line of the block written in `.htaccess`.
	 *
	 * @var string
	 */
	const MARKER_END = '# END Imagify: backup folder';

	/**
	 * Comment identifying a `web.config` file written by Imagify.
	 *
	 * @var string
	 */
	const WEB_CONFIG_MARKER = '<!-- Imagify: backup folder -->';

	/**
	 * Write the rules in a folder.
	 *
	 * @param string $dir Absolute path to the folder.
	 *
	 * @return bool True when the folder carries the rules afterwards.
	 */
	public function write( string $dir ): bool {
		$filesystem = imagify_get_filesystem();
		$dir        = trailingslashit( $dir );

		// No writability pre-check: is_writable() can be wrong on some mounts, a failed write is reported anyway.
		if ( ! $filesystem->is_dir( $dir ) ) {
			return false;
		}

		$written = $this->write_htaccess( $dir );

		$this->write_web_config( $dir );

		if ( ! $filesystem->exists( $dir . 'index.php' ) ) {
			$filesystem->put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}

		return $written && $this->has_rules( $dir );
	}

	/**
	 * Tell if a folder carries the deny rules.
	 *
	 * @param string $dir Absolute path to the folder.
	 *
	 * @return bool
	 */
	public function has_rules( string $dir ): bool {
		$filesystem = imagify_get_filesystem();
		$file       = trailingslashit( $dir ) . '.htaccess';

		if ( ! $filesystem->exists( $file ) ) {
			return false;
		}

		$contents = (string) $filesystem->get_contents( $file );

		return false !== strpos( $contents, self::MARKER_BEGIN )
			&& false !== strpos( $contents, 'Require all denied' )
			&& false !== strpos( $contents, 'Deny from all' );
	}

	/**
	 * Get the lines of the block written in `.htaccess`.
	 *
	 * @return string[]
	 */
	private function get_htaccess_lines(): array {
		$lines = [
			'<IfModule mod_authz_core.c>',
			'Require all denied',
			'</IfModule>',
			'<IfModule !mod_authz_core.c>',
			'Order deny,allow',
			'Deny from all',
			'</IfModule>',
		];

		/**
		 * Filter the extra lines added after the deny rules of a backup folder.
		 * The deny rules are always kept.
		 *
		 * @param string[] $extra_lines Lines to append. Empty by default.
		 */
		$extra = wpm_apply_filters_typed( 'array', 'imagify_backup_folder_rules', [] );

		foreach ( $extra as $line ) {
			if ( is_string( $line ) && '' !== trim( $line ) ) {
				$lines[] = str_replace( [ "\r", "\n" ], '', $line );
			}
		}

		return $lines;
	}

	/**
	 * Add or refresh the Imagify block in `.htaccess`, keeping what is outside of it.
	 *
	 * @param string $dir Absolute path to the folder, with a trailing slash.
	 *
	 * @return bool
	 */
	private function write_htaccess( string $dir ): bool {
		$filesystem = imagify_get_filesystem();
		$file       = $dir . '.htaccess';
		$existing   = $filesystem->exists( $file ) ? (string) $filesystem->get_contents( $file ) : '';
		$block      = self::MARKER_BEGIN . "\n" . implode( "\n", $this->get_htaccess_lines() ) . "\n" . self::MARKER_END;
		$pattern    = '/' . preg_quote( self::MARKER_BEGIN, '/' ) . '.*?' . preg_quote( self::MARKER_END, '/' ) . '/s';

		if ( preg_match( $pattern, $existing ) ) {
			$contents = (string) preg_replace_callback(
				$pattern,
				function () use ( $block ) {
					return $block;
				},
				$existing,
				1
			);
		} else {
			$contents = '' === trim( $existing ) ? $block . "\n" : rtrim( $existing ) . "\n\n" . $block . "\n";
		}

		if ( $contents === $existing ) {
			return true;
		}

		return (bool) $filesystem->put_contents( $file, $contents, FS_CHMOD_FILE );
	}

	/**
	 * Write `web.config` unless the file belongs to someone else.
	 *
	 * IIS answers such requests with a 404.7 status.
	 *
	 * @param string $dir Absolute path to the folder, with a trailing slash.
	 *
	 * @return bool True when the file is Imagify's after the call.
	 */
	private function write_web_config( string $dir ): bool {
		$filesystem = imagify_get_filesystem();
		$file       = $dir . 'web.config';

		if ( $filesystem->exists( $file ) && false === strpos( (string) $filesystem->get_contents( $file ), self::WEB_CONFIG_MARKER ) ) {
			return false;
		}

		$contents = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. self::WEB_CONFIG_MARKER . "\n"
			. "<configuration>\n"
			. "\t<system.webServer>\n"
			. "\t\t<security>\n"
			. "\t\t\t<requestFiltering>\n"
			. "\t\t\t\t<fileExtensions allowUnlisted=\"false\">\n"
			. "\t\t\t\t\t<clear />\n"
			. "\t\t\t\t</fileExtensions>\n"
			. "\t\t\t</requestFiltering>\n"
			. "\t\t</security>\n"
			. "\t</system.webServer>\n"
			. "</configuration>\n";

		if ( $filesystem->exists( $file ) && (string) $filesystem->get_contents( $file ) === $contents ) {
			return true;
		}

		return (bool) $filesystem->put_contents( $file, $contents, FS_CHMOD_FILE );
	}
}
