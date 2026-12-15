<?php

return [
	'test_data' => [
		// The URL goes through the preview endpoint and shows no folder.
		'shouldReturnAPreviewUrlWithoutBackupFolder' => [
			'config'   => [
				'role'       => 'administrator',
				'attachment' => true,
			],
			'expected' => [
				'url'      => true,
				'contains' => [
					'action=imagify_backup_preview',
					'context=wp',
					'media_id={media_id}',
					'_wpnonce=',
				],
			],
		],

		// An invalid media has no URL.
		'shouldReturnFalseForAnInvalidMedia' => [
			'config'   => [
				'role'       => '',
				'attachment' => false,
			],
			'expected' => [
				'url' => false,
			],
		],
	],
];
