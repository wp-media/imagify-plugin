<?php

$defaults = [
	'blocked_dedicated_folder' => false,
	'steps'                    => [ [ 'action' => 'migrate' ] ],
];

return [
	'test_data' => [
		// The legacy tree is moved, stays traversable, and an attachment optimized before the move restores.
		'shouldKeepBackupsReachableWhenTheLegacyTreeIsMoved' => [
			'config'   => $defaults,
			'expected' => [
				'steps'                          => [
					[
						'result'             => 'moved',
						'legacy_root_exists' => false,
						'root_traversable'   => true,
						'path_in'            => 'dedicated',
						'path_readable'      => true,
						'root_has_rules'     => true,
						'restore_works'      => true,
					],
				],
				'new_backup_in_dedicated_folder' => false,
			],
		],

		// A write before the first migration leaves the legacy folder alone, so the move still happens afterwards.
		'shouldNotBlockTheMoveWhenAWriteHappensBeforeTheMigration' => [
			'config'   => array_merge(
				$defaults,
				[
					'steps' => [
						[ 'action' => 'write' ],
						[ 'action' => 'migrate' ],
					],
				]
			),
			'expected' => [
				'steps'                          => [
					[
						'dir_option'      => false,
						'dedicated_count' => 0,
						'path_in'         => 'initial',
					],
					[
						'result'             => 'moved',
						'path_in'            => 'dedicated',
						'legacy_root_exists' => false,
						'restore_works'      => true,
					],
				],
				'new_backup_in_dedicated_folder' => false,
			],
		],

		// The path is resolved against the new folder in the request that moved it.
		'shouldResolveThePathAgainstTheNewFolderInTheSameRequest' => [
			'config'   => $defaults,
			'expected' => [
				'steps'                          => [
					[
						'before'  => [ 'path_in' => 'legacy' ],
						'path_in' => 'dedicated',
					],
				],
				'new_backup_in_dedicated_folder' => false,
			],
		],

		// When the folder cannot be moved, old backups are read from the legacy folder and new ones go to the dedicated folder.
		'shouldWriteNewBackupsInTheDedicatedFolderWhenTheMoveFails' => [
			'config'   => array_merge( $defaults, [ 'blocked_dedicated_folder' => true ] ),
			'expected' => [
				'steps'                          => [
					[
						'result'                => 'fallback',
						'state_code'            => 'target_exists',
						'legacy_root_exists'    => true,
						'legacy_root_has_rules' => true,
					],
				],
				'new_backup_in_dedicated_folder' => true,
			],
		],

		// Reinstalling keeps the folder name option: the backups stay reachable and nothing is moved again.
		'shouldKeepBackupsReachableAfterAReinstall' => [
			'config'   => array_merge(
				$defaults,
				[
					'steps' => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'reinstall' ],
						[ 'action' => 'migrate' ],
					],
				]
			),
			'expected' => [
				'steps'                          => [
					[],
					[ 'is_current' => false ],
					[
						'result'             => 'moved',
						'dir_name_unchanged' => true,
						'restore_works'      => true,
					],
				],
				'new_backup_in_dedicated_folder' => false,
			],
		],

		// Without the options, the folder is found again and stored explicitly.
		'shouldRediscoverTheDedicatedFolderWhenTheOptionsAreLost' => [
			'config'   => array_merge(
				$defaults,
				[
					'steps' => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'lose_options' ],
						[ 'action' => 'migrate' ],
					],
				]
			),
			'expected' => [
				'steps'                          => [
					[],
					[ 'dir_name' => '' ],
					[
						'result'               => 'moved',
						'dir_option_unchanged' => true,
						'restore_works'        => true,
					],
				],
				'new_backup_in_dedicated_folder' => false,
			],
		],
	],
];
