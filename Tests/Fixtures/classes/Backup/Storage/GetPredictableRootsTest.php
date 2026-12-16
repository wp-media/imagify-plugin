<?php

$defaults = [
	'dirs'          => [],
	'dir_option'    => null,
	'move_disabled' => false,
	'filtered'      => null,
];

return [
	'test_data' => [
		// The legacy folder while it exists, and the custom folders root always.
		'shouldGiveTheLegacyFolderWhileItExists' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'backup' ] ] ),
			'expected' => [ 'roots' => [ 'backup/', 'custom/' ] ],
		],

		// Once moved, only the custom folders root remains.
		'shouldGiveOnlyTheCustomFoldersRootOnceMoved' => [
			'config'   => array_merge( $defaults, [ 'dir_option' => 'imagify-backup-0123abcd' ] ),
			'expected' => [ 'roots' => [ 'custom/' ] ],
		],

		// The dedicated folder is never given.
		'shouldNeverGiveTheDedicatedFolder' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'imagify-backup-0123abcd' ], 'dir_option' => 'imagify-backup-0123abcd' ] ),
			'expected' => [ 'roots' => [ 'custom/' ] ],
		],

		// A host that opted out of the move still receives backups in the legacy folder, which does not exist yet.
		'shouldGiveTheLegacyFolderWhenBackupsStillGoThere' => [
			'config'   => array_merge( $defaults, [ 'move_disabled' => true ] ),
			'expected' => [ 'roots' => [ 'backup/', 'custom/' ] ],
		],

		// A customized folder is given in place of the legacy one that does not exist.
		'shouldGiveACustomizedFolder' => [
			'config'   => array_merge( $defaults, [ 'filtered' => 'filtered/' ] ),
			'expected' => [ 'roots' => [ 'filtered/', 'custom/' ] ],
		],

		// The legacy folder is still given while it exists next to a customized one.
		'shouldGiveBothWhenTheLegacyFolderStillExists' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'backup' ], 'filtered' => 'filtered/' ] ),
			'expected' => [ 'roots' => [ 'backup/', 'filtered/', 'custom/' ] ],
		],
	],
];
