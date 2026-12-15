<?php

$defaults = [
	'role'       => 'administrator',
	'attachment' => 'image',
	'owner'      => 'default',
	'backup'     => 'copy',
	'request'    => [],
	'filters'    => [],
];

return [
	'test_data' => [
		// Administrators and editors get the file.
		'shouldServeTheBackupToAnAdministrator' => [
			'config'   => $defaults,
			'expected' => [ 'refused_with' => null ],
		],

		'shouldServeTheBackupToAnEditor' => [
			'config'   => array_merge( $defaults, [ 'role' => 'editor' ] ),
			'expected' => [ 'refused_with' => null ],
		],

		// An author previews the backup of their own attachment.
		'shouldServeTheBackupToTheAuthorOfTheAttachment' => [
			'config'   => array_merge(
				$defaults,
				[
					'role'  => 'author',
					'owner' => 'current',
				]
			),
			'expected' => [ 'refused_with' => null ],
		],

		// An author cannot preview another user's attachment, nor one without author.
		'shouldRefuseAnAuthorForTheAttachmentOfAnotherAuthor' => [
			'config'   => array_merge(
				$defaults,
				[
					'role'  => 'author',
					'owner' => 'other',
				]
			),
			'expected' => [ 'refused_with' => 403 ],
		],

		'shouldRefuseAnAuthorForAnAttachmentWithoutAuthor' => [
			'config'   => array_merge(
				$defaults,
				[
					'role'  => 'author',
					'owner' => 'nobody',
				]
			),
			'expected' => [ 'refused_with' => 403 ],
		],

		// A user without the capability is refused.
		'shouldRefuseASubscriber' => [
			'config'   => array_merge( $defaults, [ 'role' => 'subscriber' ] ),
			'expected' => [ 'refused_with' => 403 ],
		],

		// A logged-out visitor is refused, even with a nonce.
		'shouldRefuseALoggedOutVisitor' => [
			'config'   => array_merge( $defaults, [ 'role' => '' ] ),
			'expected' => [ 'refused_with' => 403 ],
		],

		// A bad nonce is refused.
		'shouldRefuseABadNonce' => [
			'config'   => array_merge( $defaults, [ 'request' => [ '_wpnonce' => 'nope' ] ] ),
			'expected' => [ 'refused_with' => 403 ],
		],

		// Contexts outside the allow-list are refused.
		'shouldRefuseAnUnknownContext' => [
			'config'   => array_merge( $defaults, [ 'request' => [ 'context' => 'ngg' ] ] ),
			'expected' => [ 'refused_with' => 400 ],
		],

		// The custom folders context is refused for a user who is not an administrator.
		'shouldRefuseTheCustomFoldersContextForAnEditor' => [
			'config'   => array_merge(
				$defaults,
				[
					'role'    => 'editor',
					'request' => [ 'context' => 'custom-folders' ],
				]
			),
			'expected' => [ 'refused_with' => 403 ],
		],

		// A media without backup is a 404.
		'shouldReturnNotFoundWhenThereIsNoBackup' => [
			'config'   => array_merge( $defaults, [ 'backup' => 'none' ] ),
			'expected' => [ 'refused_with' => 404 ],
		],

		// A backup that is not an allowed image type is refused.
		'shouldRefuseABackupThatIsNotAnAllowedImageType' => [
			'config'   => array_merge(
				$defaults,
				[
					'attachment' => 'svg',
					'backup'     => 'svg',
				]
			),
			'expected' => [ 'refused_with' => 403 ],
		],

		// A backup that is a symlink leaving the backup roots is refused.
		'shouldRefuseASymlinkLeavingTheRoots' => [
			'config'   => array_merge( $defaults, [ 'backup' => 'symlink' ] ),
			'expected' => [ 'refused_with' => 403 ],
		],

		// A file above the size cap is refused.
		'shouldRefuseAFileAboveTheSizeCap' => [
			'config'   => array_merge( $defaults, [ 'filters' => [ 'imagify_backup_preview_max_size' => 1 ] ] ),
			'expected' => [ 'refused_with' => 413 ],
		],

		// No path parameter is honoured.
		'shouldIgnorePathParameters' => [
			'config'   => array_merge(
				$defaults,
				[
					'request' => [
						'path' => '/etc/hostname',
						'file' => '/etc/hostname',
					],
				]
			),
			'expected' => [ 'refused_with' => null ],
		],
	],
];
