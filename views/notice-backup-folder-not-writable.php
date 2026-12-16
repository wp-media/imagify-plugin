<?php
defined( 'ABSPATH' ) || die( 'Cheatin’ uh?' );

$this->print_template(
	'notice-header',
	[
		'classes' => [ 'error' ],
	]
);

$uploads_path = $this->filesystem->make_path_relative( get_imagify_upload_basedir( true ) );

if ( $this->filesystem->exists( get_imagify_backup_dir_path() ) ) {
	/* translators: %s is a file path. */
	$message = esc_html__( 'The Imagify backup folder in %s is not writable by the server, original images cannot be saved!', 'imagify' );
} else {
	/* translators: %s is a file path. */
	$message = esc_html__( 'The Imagify backup folder in %s cannot be created. Is its parent directory writable by the server? Original images cannot be saved!', 'imagify' );
}

echo '<p>' . sprintf( $message, '<code>' . esc_html( $uploads_path ) . '</code>' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $message is escaped above, the path is escaped here.

$this->print_template( 'notice-footer' );
