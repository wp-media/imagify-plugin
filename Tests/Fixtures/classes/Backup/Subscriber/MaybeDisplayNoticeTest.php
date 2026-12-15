<?php

$defaults = [
	'site'          => 'any',
	'nginx'         => true,
	'role'          => 'administrator',
	'dismissed'     => false,
	'legacy_folder' => true,
	'filtered_root' => null,
	'blog_path'     => null,
	'rules_check'   => null,
	'screen'        => 'upload',
	'super_admin'   => false,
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

		// Other servers get no notice while nothing shows they ignore the folder rules files.
		'shouldNotDisplayOnOtherServers' => [
			'config'   => array_merge( $defaults, [ 'nginx' => false ] ),
			'expected' => [ 'empty' => true ],
		],

		// A server that delivers a folder despite its rules files gets the Apache rule of that folder, and the nginx one for a front server.
		'shouldGiveTheApacheRuleOfAServedFolder' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'        => 'single',
					'nginx'       => false,
					'rules_check' => [
						'served'  => [ '{uploads}backup/' ],
						'unknown' => false,
					],
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'imagify-backup-folder-rules-notice',
					'Your server does not apply the rules files Imagify writes in its backup folders.',
					'&lt;Directory &quot;{uploads}backup/&quot;&gt;',
					'Require all denied',
					'# Apache 2.2: Order allow,deny / Deny from all',
					'location ^~ {uploads_path}backup/ { deny all; }',
				],
				'not_contains' => [ 'For best results on nginx', 'imagify-backup/', '/imagify-backup-' ],
			],
		],

		// Only the folders the server delivers get a rule.
		'shouldOnlyGiveTheRulesOfTheServedFolders' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'          => 'single',
					'nginx'         => false,
					'filtered_root' => '{uploads}custom-backups/',
					'rules_check'   => [
						'served'  => [ '{uploads}custom-backups/' ],
						'unknown' => false,
					],
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'&lt;Directory &quot;{uploads}custom-backups/&quot;&gt;',
					'location ^~ {uploads_path}custom-backups/ { deny all; }',
				],
				'not_contains' => [ '{uploads}backup/', '{uploads_path}backup/', '/imagify-backup-' ],
			],
		],

		// A check that could not tell gives no notice on other servers.
		'shouldNotDisplayWhenTheCheckCouldNotTell' => [
			'config'   => array_merge(
				$defaults,
				[
					'nginx'       => false,
					'rules_check' => [
						'served'  => [],
						'unknown' => true,
					],
				]
			),
			'expected' => [ 'empty' => true ],
		],

		// A folder reported as delivered that no longer exists needs no rule.
		'shouldNotDisplayForAServedFolderThatIsGone' => [
			'config'   => array_merge(
				$defaults,
				[
					'nginx'         => false,
					'legacy_folder' => false,
					'rules_check'   => [
						'served'  => [ '{uploads}backup/' ],
						'unknown' => false,
					],
				]
			),
			'expected' => [ 'empty' => true ],
		],

		// The notice for a server ignoring the rules files can be dismissed.
		'shouldNotDisplayTheServedFoldersNoticeOnceDismissed' => [
			'config'   => array_merge(
				$defaults,
				[
					'nginx'       => false,
					'dismissed'   => 'site',
					'rules_check' => [
						'served'  => [ '{uploads}backup/' ],
						'unknown' => false,
					],
				]
			),
			'expected' => [ 'empty' => true ],
		],

		// Users who do not manage Imagify get no notice about the served folders either.
		'shouldNotDisplayTheServedFoldersNoticeForOtherUsers' => [
			'config'   => array_merge(
				$defaults,
				[
					'nginx'       => false,
					'role'        => 'subscriber',
					'rules_check' => [
						'served'  => [ '{uploads}backup/' ],
						'unknown' => false,
					],
				]
			),
			'expected' => [ 'empty' => true ],
		],

		// On nginx the notice does not depend on the check.
		'shouldKeepTheNginxNoticeWhateverTheCheckSays' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'        => 'single',
					'rules_check' => [
						'served'  => [],
						'unknown' => true,
					],
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [ 'For best results on nginx', 'location ^~ {uploads_path}backup/ { deny all; }' ],
				'not_contains' => [ 'Your server does not apply', 'Require all denied' ],
			],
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

		// The notice also shows on the Imagify settings page of the network admin.
		'shouldDisplayOnTheNetworkSettingsPage' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'        => 'multisite',
					'screen'      => 'toplevel_page_imagify-network',
					'super_admin' => true,
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'imagify-backup-folder-rules-notice',
					'location ~* ^{network_uploads_path}sites/[0-9]+/backup/ { deny all; }',
				],
				'not_contains' => [ '/imagify-backup-' ],
			],
		],

		// The notice also shows on the custom folders files list of the network admin.
		'shouldDisplayOnTheNetworkFilesList' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'        => 'multisite',
					'screen'      => 'imagify_page_imagify-files-network',
					'super_admin' => true,
				]
			),
			'expected' => [
				'empty'        => false,
				'contains'     => [ 'imagify-backup-folder-rules-notice' ],
				'not_contains' => [],
			],
		],

		// Other screens of the network admin get no notice.
		'shouldNotDisplayOnOtherNetworkScreens' => [
			'config'   => array_merge(
				$defaults,
				[
					'site'        => 'multisite',
					'screen'      => 'sites-network',
					'super_admin' => true,
				]
			),
			'expected' => [ 'empty' => true ],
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
