<?php

return [
	'test_data' => [
		'shouldWriteTheRulesInTheLegacyRoot' => [
			'config'   => [
				'dir'  => 'backup/2026/11',
				'path' => 'backup/2026/11/x.jpg',
			],
			'expected' => [
				'has_rules' => [ 'backup/' => true ],
			],
		],
	],
];
