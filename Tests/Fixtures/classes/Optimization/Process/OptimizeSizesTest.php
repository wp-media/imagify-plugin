<?php

return [
	'test_data' => [
		// The temporary backup of a next-gen conversion, with backups off, goes to the dedicated folder.
		'shouldMakeTheTemporaryBackupInTheDedicatedFolder' => [
			'config'   => [
				'backup'  => 0,
				'formats' => [ 'webp' => 'webp' ],
			],
			'expected' => [
				'legacy_root_exists' => false,
			],
		],
	],
];
