<?php

$defaults = [
	'dirs'         => [],
	'files'        => [],
	'obstacles'    => [],
	'rules'        => [],
	'dir_option'   => null,
	'state_option' => null,
	'lock'         => null,
	'filters'      => [],
	'storage'      => [],
	'steps'        => [ [ 'action' => 'migrate' ] ],
];

return [
	'test_data' => [
		// The legacy folder is renamed to the dedicated one, which stays traversable and keeps its files.
		'shouldMoveTheLegacyRootToTheDedicatedFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'  => [ 'backup' ],
					'files' => [ 'backup/2026/11/x.jpg' => 'original' ],
				]
			),
			'expected' => [
				'steps' => [
					[
						'before'          => [ 'is_current' => false ],
						'result'          => 'moved',
						'dir_name_prefix' => 'imagify-backup-',
						'missing'         => [ '{base}backup/' ],
						'traversable'     => '{target}',
						'contents'        => [ '{target}2026/11/x.jpg' => 'original' ],
						'has_rules'       => [ '{target}' => true ],
						'root'            => '{target}',
						'is_current'      => true,
						'state'           => 'moved',
					],
				],
			],
		],

		// A failed rename keeps the legacy tree with its rules, and new backups get a dedicated folder.
		'shouldKeepTheLegacyRootAndCreateADedicatedFolderWhenTheRenameFails' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'    => [ 'backup', 'custom' ],
					'storage' => [ 'rename_fails' => true ],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'          => 'fallback',
						'state_code'      => 'rename_failed',
						'move_failed'     => [ 'rename_failed' ],
						'has_rules'       => [
							'{base}backup/' => true,
							'{base}custom/' => true,
							'{dedicated}'   => true,
						],
						'dedicated_count' => 1,
						'dir_name'        => '{dedicated_name}',
						'legacy_fallback' => true,
						'is_current'      => true,
					],
				],
			],
		],

		// An existing dedicated folder with content is never merged nor overwritten.
		'shouldNotMergeAnExistingDedicatedFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'       => [ 'backup', 'imagify-backup-abc123' ],
					'files'      => [
						'backup/old.jpg'                => 'old',
						'imagify-backup-abc123/new.jpg' => 'new',
					],
					'dir_option' => 'imagify-backup-abc123',
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'     => 'fallback',
						'state_code' => 'target_exists',
						'contents'   => [
							'{base}backup/old.jpg'                => 'old',
							'{base}imagify-backup-abc123/new.jpg' => 'new',
						],
						'has_rules'  => [ '{base}backup/' => true ],
					],
				],
			],
		],

		// A dedicated folder holding only the files Imagify puts in a new one is replaced by the move.
		'shouldReplaceAPlaceholderDedicatedFolderByTheMove' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'       => [ 'backup', 'imagify-backup-abc123' ],
					'files'      => [ 'backup/old.jpg' => 'old' ],
					'rules'      => [ 'imagify-backup-abc123' ],
					'dir_option' => 'imagify-backup-abc123',
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'   => 'moved',
						'contents' => [ '{base}imagify-backup-abc123/old.jpg' => 'old' ],
						'missing'  => [ '{base}backup/' ],
					],
				],
			],
		],

		// A stream wrapper location is never renamed.
		'shouldNeverMoveAStreamLocation' => [
			'config'   => array_merge(
				$defaults,
				[
					'storage' => [
						'uploads'            => 'php://memory/',
						'legacy_root_exists' => true,
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'     => 'fallback',
						'state_code' => 'stream',
						'dir_name'   => '',
					],
				],
			],
		],

		// With no folder to protect, the run is terminal and nothing is created.
		'shouldCreateNothingOnAFreshInstall' => [
			'config'   => $defaults,
			'expected' => [
				'steps' => [
					[
						'result'          => 'fresh',
						'is_current'      => true,
						'missing'         => [ '{base}backup', '{base}custom' ],
						'dedicated_count' => 0,
						'dir_option'      => false,
						'root'            => '{base}backup/',
					],
				],
			],
		],

		// The dedicated folder is only created by the first write.
		'shouldCreateTheDedicatedFolderOnTheFirstWrite' => [
			'config'   => array_merge(
				$defaults,
				[
					'steps' => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'prepare_for_write' ],
						[ 'action' => 'prepare_for_write' ],
					],
				]
			),
			'expected' => [
				'steps' => [
					[ 'root' => '{base}backup/' ],
					[
						'dedicated_count' => 1,
						'root'            => '{dedicated}/',
						'has_rules'       => [ '{dedicated}' => true ],
					],
					[
						'dir_name_unchanged' => true,
						'dedicated_count'    => 1,
					],
				],
			],
		],

		// The kill switch skips any reorganization but keeps the rules, and writes stay in the legacy folder.
		'shouldStillWriteTheRulesWhenTheKillSwitchIsOn' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'    => [ 'backup' ],
					'filters' => [ 'imagify_backup_folder_move' => false ],
					'steps'   => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'prepare_for_write' ],
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'     => 'disabled',
						'has_rules'  => [ '{base}backup/' => true ],
						'is_current' => true,
					],
					[
						'dedicated_count' => 0,
						'root'            => '{base}backup/',
					],
				],
			],
		],

		// A customized folder only gets the rules, and writes stay there.
		'shouldOnlyWriteTheRulesInACustomizedFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'    => [ 'backup', 'elsewhere' ],
					'filters' => [ 'imagify_backup_directory' => '{base}elsewhere/' ],
					'steps'   => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'prepare_for_write' ],
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'    => 'filtered',
						'has_rules' => [
							'{base}elsewhere/' => true,
							'{base}backup/'    => false,
						],
						'exists'    => [ '{base}backup/' ],
					],
					[ 'dedicated_count' => 0 ],
				],
			],
		],

		// When the rules cannot be written, the version does not advance and the lock delays the retry.
		'shouldNotAdvanceTheVersionWhenTheRulesCannotBeWritten' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'      => [ 'backup' ],
					'obstacles' => [ 'backup/.htaccess' ],
					'storage'   => [ 'rename_fails' => true ],
					'steps'     => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'migrate' ],
						// Once the obstacle is gone and the lock expired, the run completes.
						[
							'action'       => 'migrate',
							'remove'       => [ 'backup/.htaccess' ],
							'release_lock' => true,
						],
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'     => 'fallback',
						'is_current' => false,
						'state_code' => 'rules_failed',
					],
					[
						'result'     => 'pending',
						'is_current' => false,
					],
					[
						'result'     => 'fallback',
						'is_current' => true,
					],
				],
			],
		],

		// A held lock gives a pending outcome, with no write and no version change.
		'shouldBePendingWhenTheLockIsHeld' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs' => [ 'backup' ],
					'lock' => 'held',
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'       => 'pending',
						'has_rules'    => [ '{base}backup/' => false ],
						'is_current'   => false,
						'state_option' => false,
						'exists'       => [ '{base}backup/' ],
					],
				],
			],
		],

		// An expired lock does not block.
		'shouldNotBeBlockedByAnExpiredLock' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs' => [ 'backup' ],
					'lock' => 'expired',
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'     => 'moved',
						'is_current' => true,
					],
				],
			],
		],

		// A folder left by a previous install is found again and stored explicitly, rules first, then lexical order.
		'shouldRediscoverTheDedicatedFolderWithRulesFirst' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'  => [ 'imagify-backup-bbb', 'imagify-backup-ccc', 'imagify-backup-aaa' ],
					'rules' => [ 'imagify-backup-ccc' ],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'     => 'moved',
						'dir_option' => 'imagify-backup-ccc',
					],
				],
			],
		],

		// Without the rules marker anywhere, the lexical order decides.
		'shouldRediscoverTheDedicatedFolderInLexicalOrderWithoutRules' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs' => [ 'imagify-backup-bbb', 'imagify-backup-aaa' ],
				]
			),
			'expected' => [
				'steps' => [
					[ 'dir_option' => 'imagify-backup-aaa' ],
				],
			],
		],

		// The stored folder keeps being the root, with the legacy fallback and the rules, when an opt-out comes later.
		'shouldKeepTheStoredFolderAsRootAfterAnOptOut' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'       => [ 'backup', 'imagify-backup-abc123' ],
					'dir_option' => 'imagify-backup-abc123',
					'filters'    => [ 'imagify_backup_folder_move' => false ],
					'steps'      => [
						[ 'action' => 'migrate' ],
						[ 'action' => 'prepare_for_write' ],
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'result'          => 'disabled',
						'root'            => '{base}imagify-backup-abc123/',
						'legacy_fallback' => true,
						'has_rules'       => [
							'{base}backup/'                => true,
							'{base}imagify-backup-abc123/' => true,
						],
					],
					[
						'root'               => '{base}imagify-backup-abc123/',
						'dir_name_unchanged' => true,
						'dedicated_count'    => 1,
					],
				],
			],
		],

		// Requests racing on a fresh state, which cannot see each other's option, end up with the same folder.
		'shouldGiveConcurrentFirstWritesTheSameFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'steps' => [
						[ 'action' => 'prepare_for_write' ],
						[
							'action'           => 'prepare_for_write',
							'new_storage'      => true,
							'forget_dedicated' => true,
						],
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'dir_name_pattern' => '/^imagify-backup-[0-9a-f]{32}$/',
						'dedicated_count' => 1,
					],
					[
						'dir_name_pattern'   => '/^imagify-backup-[0-9a-f]{32}$/',
						'dir_name_unchanged' => true,
						'dedicated_count'    => 1,
					],
				],
			],
		],

		// The name depends on the uploads folder.
		'shouldDeriveTheFolderNameFromTheUploadsRoot' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'  => [ 'other' ],
					'steps' => [
						[ 'action' => 'prepare_for_write' ],
						[
							'action'           => 'prepare_for_write',
							'new_storage'      => true,
							'storage'          => [ 'uploads' => '{base}other/' ],
							'forget_dedicated' => true,
						],
					],
				]
			),
			'expected' => [
				'steps' => [
					[ 'dir_name_pattern' => '/^imagify-backup-[0-9a-f]{32}$/' ],
					[ 'dir_name_changed' => true ],
				],
			],
		],

		// A legacy folder that comes back after the move ran does not capture the new writes.
		'shouldNotWriteInARecreatedLegacyRootAfterAFreshMigration' => [
			'config'   => array_merge(
				$defaults,
				[
					'steps' => [
						[ 'action' => 'migrate' ],
						[
							'action' => 'prepare_for_write',
							'create' => [ 'backup' ],
						],
					],
				]
			),
			'expected' => [
				'steps' => [
					[ 'result' => 'fresh' ],
					[
						'dedicated_count' => 1,
						'root'            => '{dedicated}/',
						'has_rules'       => [ '{dedicated}' => true ],
					],
				],
			],
		],

		// A write made before the first move keeps the legacy root, so the move can still happen.
		'shouldLetTheFirstMoveHappenAfterAWriteBeforeIt' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'  => [ 'backup' ],
					'steps' => [
						[ 'action' => 'prepare_for_write' ],
						[ 'action' => 'migrate' ],
					],
				]
			),
			'expected' => [
				'steps' => [
					[
						'dedicated_count' => 0,
						'root'            => '{base}backup/',
					],
					[
						'result'          => 'moved',
						'dedicated_count' => 1,
						'missing'         => [ '{base}backup/' ],
					],
				],
			],
		],

		// Once the opt-out that recorded the run is lifted, the upkeep of the admin moves the legacy folder.
		'shouldMoveTheLegacyRootOnceTheOptOutIsLifted' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'         => [ 'backup' ],
					'state_option' => [
						'version' => 2,
						'state'   => 'disabled',
						'code'    => 'filter',
						'time'    => 1,
					],
					'steps'        => [ [ 'action' => 'upkeep' ] ],
				]
			),
			'expected' => [
				'steps' => [
					[
						'before'     => [ 'is_current' => false ],
						'state'      => 'moved',
						'missing'    => [ '{base}backup/' ],
						'is_current' => true,
					],
				],
			],
		],
	],
];
