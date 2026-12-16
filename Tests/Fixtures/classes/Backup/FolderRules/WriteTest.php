<?php

use Imagify\Backup\FolderRules;

return [
	'test_data' => [
		// Both directive families are written, with the markers.
		'shouldWriteBothDirectiveFamilies' => [
			'config'   => [
				'runs' => [ [] ],
			],
			'expected' => [
				'runs' => [
					[
						'has_rules_before' => false,
						'result'           => true,
						'contains'         => [
							'.htaccess' => [
								'Require all denied',
								'Order deny,allow',
								'Deny from all',
								FolderRules::MARKER_BEGIN,
								FolderRules::MARKER_END,
							],
						],
						'has_rules_after'  => true,
					],
				],
			],
		],

		// Writing twice gives the same file.
		'shouldGiveTheSameFileWhenWrittenTwice' => [
			'config'   => [
				'runs' => [ [], [] ],
			],
			'expected' => [
				'runs' => [
					[
						'result'       => true,
						'marker_count' => [ '.htaccess' => 1 ],
						'track'        => [ '.htaccess' ],
					],
					[
						'result'    => true,
						'unchanged' => [ '.htaccess' ],
					],
				],
			],
		],

		// What sits outside of the markers is kept, and a stale block is refreshed.
		'shouldPreserveContentOutsideTheMarkers' => [
			'config'   => [
				'runs' => [
					[
						'files' => [
							'.htaccess' => "# Owner rule\nOptions -Indexes\n\n" . FolderRules::MARKER_BEGIN . "\nstale\n" . FolderRules::MARKER_END . "\n# Trailing rule\n",
						],
					],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result'       => true,
						'contains'     => [
							'.htaccess' => [
								"# Owner rule\nOptions -Indexes",
								'# Trailing rule',
								'Require all denied',
							],
						],
						'not_contains' => [ '.htaccess' => [ 'stale' ] ],
					],
				],
			],
		],

		// The block is appended to an existing file that has none.
		'shouldAppendTheBlockToAnExistingFileWithoutBlock' => [
			'config'   => [
				'runs' => [
					[ 'files' => [ '.htaccess' => "# Owner rule\n" ] ],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result'      => true,
						'starts_with' => [ '.htaccess' => '# Owner rule' ],
						'contains'    => [ '.htaccess' => [ 'Require all denied' ] ],
					],
				],
			],
		],

		// The IIS file is written when absent, with the full document.
		'shouldWriteTheWebConfigWhenAbsent' => [
			'config'   => [
				'runs' => [ [] ],
			],
			'expected' => [
				'runs' => [
					[
						'result'   => true,
						'contains' => [
							'web.config' => [
								'<configuration>',
								'<system.webServer>',
								'<fileExtensions allowUnlisted="false">',
								'<clear />',
								FolderRules::WEB_CONFIG_MARKER,
							],
						],
					],
				],
			],
		],

		// The IIS file is refreshed when it is Imagify's.
		'shouldRefreshTheWebConfigOwnedByImagify' => [
			'config'   => [
				'runs' => [
					[
						'files' => [
							'web.config' => '<?xml version="1.0"?>' . FolderRules::WEB_CONFIG_MARKER . '<configuration />',
						],
					],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result'   => true,
						'contains' => [ 'web.config' => [ '<clear />' ] ],
					],
				],
			],
		],

		// The IIS file is left alone when it is not Imagify's.
		'shouldLeaveAForeignWebConfigUntouched' => [
			'config'   => [
				'runs' => [
					[
						'files' => [
							'web.config' => '<?xml version="1.0"?><configuration><system.web /></configuration>',
						],
					],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result' => true,
						'equals' => [
							'web.config' => '<?xml version="1.0"?><configuration><system.web /></configuration>',
						],
					],
				],
			],
		],

		// The index file is created when absent and kept when present.
		'shouldCreateTheIndexOnlyWhenAbsent' => [
			'config'   => [
				'runs' => [
					[],
					[ 'files' => [ 'index.php' => 'custom' ] ],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result' => true,
						'exists' => [ 'index.php' ],
					],
					[
						'result' => true,
						'equals' => [ 'index.php' => 'custom' ],
					],
				],
			],
		],

		// The filters of the site-root writers have no effect.
		'shouldIgnoreTheSiteRootFilters' => [
			'config'   => [
				'runs' => [
					[
						'filters' => [
							'imagify_dir_conf_path'           => '',
							'imagify_disable_dir_conf_edition' => true,
						],
					],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result' => true,
						'exists' => [ '.htaccess' ],
					],
				],
			],
		],

		// The filter can append lines but not remove the deny rules.
		'shouldLetTheFilterAppendButNotRemoveDenyRules' => [
			'config'   => [
				'runs' => [
					[ 'filters' => [ 'imagify_backup_folder_rules' => [] ] ],
					[ 'filters' => [ 'imagify_backup_folder_rules' => [ '# extra line' ] ] ],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result'   => true,
						'contains' => [ '.htaccess' => [ 'Require all denied' ] ],
					],
					[
						'result'   => true,
						'contains' => [ '.htaccess' => [ '# extra line', 'Deny from all' ] ],
					],
				],
			],
		],

		// A folder that does not exist is refused, without creating it.
		'shouldRefuseAMissingFolder' => [
			'config'   => [
				'target' => 'missing/',
				'runs'   => [ [] ],
			],
			'expected' => [
				'runs'          => [
					[ 'result' => false ],
				],
				'folder_exists' => false,
			],
		],

		// A failed write is reported.
		'shouldReportAFailedWrite' => [
			'config'   => [
				'runs' => [
					[ 'folders' => [ '.htaccess' ] ],
				],
			],
			'expected' => [
				'runs' => [
					[
						'result'          => false,
						'has_rules_after' => false,
					],
				],
			],
		],
	],
];
