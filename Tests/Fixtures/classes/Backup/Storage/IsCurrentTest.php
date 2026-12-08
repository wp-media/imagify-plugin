<?php

return [
	'test_data' => [
		'shouldNotBeCurrentWithoutARun' => [
			'config'   => [
				'version'       => null,
				'state'         => '',
				'folder_move'   => true,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => false ],
		],
		'shouldNotBeCurrentWithAnOlderVersion' => [
			'config'   => [
				'version'       => 1,
				'state'         => 'moved',
				'folder_move'   => true,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => false ],
		],
		'shouldBeCurrentOnceMoved' => [
			'config'   => [
				'version'       => 2,
				'state'         => 'moved',
				'folder_move'   => true,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => true ],
		],
		'shouldBeCurrentOnAFreshInstall' => [
			'config'   => [
				'version'       => 2,
				'state'         => 'fresh',
				'folder_move'   => true,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => true ],
		],
		'shouldBeCurrentWhileTheOptOutIsActive' => [
			'config'   => [
				'version'       => 2,
				'state'         => 'disabled',
				'folder_move'   => false,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => true ],
		],
		'shouldNotBeCurrentOnceTheOptOutIsLifted' => [
			'config'   => [
				'version'       => 2,
				'state'         => 'disabled',
				'folder_move'   => true,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => false ],
		],
		'shouldBeCurrentWhileTheFolderIsCustomized' => [
			'config'   => [
				'version'       => 2,
				'state'         => 'filtered',
				'folder_move'   => true,
				'custom_folder' => true,
			],
			'expected' => [ 'is_current' => true ],
		],
		'shouldNotBeCurrentOnceTheCustomFolderIsGone' => [
			'config'   => [
				'version'       => 2,
				'state'         => 'filtered',
				'folder_move'   => true,
				'custom_folder' => false,
			],
			'expected' => [ 'is_current' => false ],
		],
	],
];
