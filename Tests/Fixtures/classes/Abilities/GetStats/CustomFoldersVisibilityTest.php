<?php

return [
	'test_data' => [
		'shouldIncludeCustomFoldersOnSingleSite' => [
			'config'   => [
				'site'        => 'single',
				'super_admin' => false,
			],
			'expected' => [ 'has_custom_folders' => true ],
		],
		'shouldHideCustomFoldersFromSiteAdminWhenSiteActivated' => [
			'config'   => [
				'site'        => 'multisite',
				'super_admin' => false,
			],
			'expected' => [ 'has_custom_folders' => false ],
		],
		'shouldIncludeCustomFoldersForSuperAdminWhenSiteActivated' => [
			'config'   => [
				'site'        => 'multisite',
				'super_admin' => true,
			],
			'expected' => [ 'has_custom_folders' => true ],
		],
		'shouldIncludeCustomFoldersForSuperAdminWhenNetworkActive' => [
			'config'   => [
				'site'        => 'network-active',
				'super_admin' => true,
			],
			'expected' => [ 'has_custom_folders' => true ],
		],
	],
];
