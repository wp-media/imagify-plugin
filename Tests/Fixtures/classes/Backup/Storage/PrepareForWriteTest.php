<?php

return [
	'test_data' => [
		// On a fresh install nothing is created before the first write.
		'shouldCreateTheDedicatedFolderOnTheFirstWriteOfAFreshInstall' => [
			'config'   => [
				'filters' => [],
				'steps'   => [ 'migrate', 'prepare_for_write' ],
			],
			'expected' => [
				'steps' => [
					[
						'result'             => 'fresh',
						'dir_option'         => false,
						'path_in'            => 'legacy',
						'legacy_root_exists' => false,
					],
					[
						'dedicated_folder_exists' => true,
						'path_in'                 => 'dedicated',
					],
				],
			],
		],

		// A customized folder keeps being used for writes.
		'shouldKeepUsingACustomizedFolder' => [
			'config'   => [
				'filters' => [ 'imagify_backup_directory' => '{uploads}imagify-lab-filtered/' ],
				'steps'   => [ 'prepare_for_write' ],
			],
			'expected' => [
				'steps' => [
					[
						'dir_option' => false,
						'path_in'    => 'filtered',
					],
				],
			],
		],

		// The kill switch keeps writes in the legacy folder.
		'shouldKeepWritingInTheLegacyFolderWhenTheKillSwitchIsOn' => [
			'config'   => [
				'filters' => [ 'imagify_backup_folder_move' => false ],
				'steps'   => [ 'prepare_for_write' ],
			],
			'expected' => [
				'steps' => [
					[
						'dir_option' => false,
						'path_in'    => 'legacy',
					],
				],
			],
		],

		// A folder stored before the opt-out keeps receiving the backups and the new writes.
		'shouldKeepUsingTheStoredFolderAfterAnOptOut' => [
			'config'   => [
				'filters'       => [ 'imagify_backup_folder_move' => false ],
				'stored_folder' => 'imagify-backup-stored1',
				'steps'         => [ 'prepare_for_write' ],
			],
			'expected' => [
				'steps' => [
					[
						'dir_option' => 'imagify-backup-stored1',
						'path_in'    => 'dedicated',
					],
				],
			],
		],
	],
];
