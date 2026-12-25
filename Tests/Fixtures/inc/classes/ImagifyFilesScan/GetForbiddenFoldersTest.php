<?php

return [
	'test_data' => [
		// Both uploads backup folders are forbidden on a single site.
		'shouldForbidBothBackupFolders' => [
			'config'   => [ 'site' => 'single' ],
			'expected' => [
				'forbidden' => [ 'legacy_root', 'backup_folder' ],
			],
		],
	],
];
