<?php

$defaults = [
	'site'          => 'any',
	'nginx'         => true,
	'role'          => 'administrator',
	'dismissed'     => false,
	'legacy_folder' => true,
	'filtered_root' => null,
	'blog_path'     => null,
];

return [
	'test_data' => [
		// On nginx, the notice gives prefix rules that regex locations cannot override.
		'shouldGivePrefixRulesOnNginx' => [
			'config'   => array_merge( $defaults, [ 'site' => 'single' ] ),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'imagify-backup-folder-rules-notice',
					'location ^~ {uploads_path}backup/ { deny all; }',
					'location ^~ {site_root_path}imagify-backup/ { deny all; }',
				],
				'not_contains' => [ 'location ~', '/imagify-backup-' ],
			],
		],

		// Other servers get no notice: the folder rules files cover them.
		'shouldNotDisplayOnOtherServers' => [
			'config'   => array_merge( $defaults, [ 'nginx' => false ] ),
			'expected' => [ 'empty' => true ],
		],

		// Users who do not manage Imagify get no notice.
		'shouldNotDisplayForOtherUsers' => [
			'config'   => array_merge( $defaults, [ 'role' => 'subscriber' ] ),
			'expected' => [ 'empty' => true ],
		],

		// A dismissed notice stays hidden.
		'shouldNotDisplayOnceDismissed' => [
			'config'   => array_merge( $defaults, [ 'dismissed' => 'site' ] ),
			'expected' => [ 'empty' => true ],
		],

		// No notice once the legacy folder is gone and the backups sit in the dedicated folder.
		'shouldNotDisplayWithoutLegacyFolder' => [
			'config'   => array_merge( $defaults, [ 'legacy_folder' => false ] ),
			'expected' => [ 'empty' => true ],
		],

		// A customized folder under the site root gets its own rule, and the default folder only while it exists.
		'shouldGiveTheRuleOfACustomizedFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'legacy_folder' => false,
					'filtered_root' => '{uploads}custom-backups/',
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'location ^~ {uploads_path}custom-backups/ { deny all; }',
					'location ^~ {site_root_path}imagify-backup/ { deny all; }',
				],
				'not_contains' => [ '{uploads_path}backup/', '/imagify-backup-' ],
			],
		],

		// A customized folder outside the site root cannot be matched by a URL and is skipped.
		'shouldSkipACustomizedFolderOutsideTheSiteRoot' => [
			'config'   => array_merge( $defaults, [ 'filtered_root' => '{outside}' ] ),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'location ^~ {uploads_path}backup/ { deny all; }',
				],
				'not_contains' => [ 'imagify-outside' ],
			],
		],

		// Dismissing the notice on another site of the network does not hide it here.
		'shouldStayVisibleWhenAnotherSiteDismissedIt' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'      => 'multisite',
					'dismissed' => 'other_site',
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [ 'imagify-backup-folder-rules-notice' ],
				'not_contains' => [],
			],
		],

		// On multisite, the notice also gives a rule covering every site of the network.
		'shouldGiveTheNetworkRuleOnMultisite' => [
			'config'   => array_merge( $defaults, [ 'site' => 'multisite' ] ),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'# All sites of the network (place it before any other regex location):',
					'location ~* ^{network_uploads_path}sites/[0-9]+/backup/ { deny all; }',
				],
				'not_contains' => [],
			],
		],

		// On a site of a subdirectory network, the network rule uses the path the files are served at, without the site path.
		'shouldGiveTheNetworkRuleWithoutTheSitePath' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'      => 'multisite',
					'blog_path' => '/test1/',
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'location ~* ^{network_uploads_path}sites/[0-9]+/backup/ { deny all; }',
				],
				'not_contains' => [ '^/test1/' ],
			],
		],

		// A single site has no network rule.
		'shouldNotGiveTheNetworkRuleOnASingleSite' => [
			'config'   => array_merge( $defaults, [ 'site' => 'single' ] ),
			'expected' => [
				'empty'        => false,
				'contains'     => [ 'location ^~ {uploads_path}backup/ { deny all; }' ],
				'not_contains' => [ '# All sites of the network', 'sites/[0-9]+' ],
			],
		],
	],
];
