<?php

$defaults = [
	'nginx'         => true,
	'role'          => 'administrator',
	'dismissed'     => false,
	'legacy_folder' => true,
];

return [
	'test_data' => [
		// On nginx, the notice gives prefix rules that regex locations cannot override.
		'shouldGivePrefixRulesOnNginx' => [
			'config'   => $defaults,
			'expected' => [
				'empty'        => false,
				'contains'     => [
					'imagify-backup-folder-rules-notice',
					'location ^~ {uploads_path}backup/ { deny all; }',
					'location ^~ {site_root_path}imagify-backup/ { deny all; }',
				],
				'not_contains' => [ 'location ~' ],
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
			'config'   => array_merge( $defaults, [ 'dismissed' => true ] ),
			'expected' => [ 'empty' => true ],
		],

		// No notice once the legacy folder is gone and the backups sit in the dedicated folder.
		'shouldNotDisplayWithoutLegacyFolder' => [
			'config'   => array_merge( $defaults, [ 'legacy_folder' => false ] ),
			'expected' => [ 'empty' => true ],
		],
	],
];
