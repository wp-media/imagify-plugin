<?php

$defaults = [
	'site'       => 'any',
	'dir_option' => null,
	'filters'    => [],
	'new_site'   => false,
	'source'     => '{basedir}2026/11/x.jpg',
	'steps'      => [],
];

return [
	'test_data' => [
		// Without a dedicated folder the legacy folder is used, and nothing is written.
		'shouldUseTheLegacyFolderByDefault' => [
			'config'   => $defaults,
			'expected' => [
				'dir_path'        => '{basedir}backup/',
				'attachment_path' => '{basedir}backup/2026/11/x.jpg',
			],
		],

		// With a dedicated folder, the path moves and falls back to the legacy file when only that one exists.
		'shouldFallBackToTheLegacyFileWhenOnlyThatOneExists' => [
			'config'   => array_merge(
				$defaults,
				[
					'dir_option' => 'imagify-backup-labfallback',
					'source'     => '{basedir}lab-restricted/x.jpg',
					'steps'      => [
						// The legacy root is the real "backup" folder: the file is removed after the test.
						[ 'files' => [ '{basedir}backup/lab-restricted/x.jpg' => 'legacy' ] ],
						[ 'files' => [ '{basedir}imagify-backup-labfallback/lab-restricted/x.jpg' => 'new' ] ],
					],
				]
			),
			'expected' => [
				'dir_path'        => '{basedir}imagify-backup-labfallback/',
				'attachment_path' => '{basedir}imagify-backup-labfallback/lab-restricted/x.jpg',
				'steps'           => [
					[ 'attachment_path' => '{basedir}backup/lab-restricted/x.jpg' ],
					[ 'attachment_path' => '{basedir}imagify-backup-labfallback/lab-restricted/x.jpg' ],
				],
			],
		],

		// A customized folder wins over the dedicated one.
		'shouldPreferTheCustomizedFolderToTheDedicatedOne' => [
			'config'   => array_merge(
				$defaults,
				[
					'dir_option' => 'imagify-backup-labfiltered',
					'filters'    => [ 'imagify_backup_directory' => '{basedir}lab-custom/' ],
					'source'     => '{basedir}a.jpg',
				]
			),
			'expected' => [
				'dir_path'        => '{basedir}lab-custom/',
				'attachment_path' => '{basedir}lab-custom/a.jpg',
			],
		],

		// Each site of a multisite has its own backup folder.
		'shouldGiveEachSiteItsOwnFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'     => 'multisite',
					'new_site' => true,
				]
			),
			'expected' => [],
		],
	],
];
