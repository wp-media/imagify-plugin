<?php

return [
	'test_data' => [
		// A failed move is what allows a dedicated folder next to the legacy one.
		'shouldPreferTheNewPathWhenBothFilesExist' => [
			'config'   => [
				'state' => [
					'state' => 'fallback',
					'code'  => 'rename_failed',
				],
			],
			'expected' => [
				// Reads fall back to the legacy folder while the new one has no such file.
				'without_new_file' => 'legacy',
				'with_new_file'    => 'new',
			],
		],
	],
];
