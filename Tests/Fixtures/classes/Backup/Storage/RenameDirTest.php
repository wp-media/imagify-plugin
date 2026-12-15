<?php

return [
	'test_data' => [
		// The real rename fails quietly.
		'shouldFailQuietlyWhenTheFolderIsMissing' => [
			'config'   => [
				'from' => 'missing',
				'to'   => 'target',
			],
			'expected' => [
				'result' => false,
			],
		],
	],
];
