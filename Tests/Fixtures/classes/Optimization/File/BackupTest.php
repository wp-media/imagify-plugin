<?php

return [
	'test_data' => [
		// The first backup puts the rules in the root, before the copy.
		'shouldWriteFolderRulesOnTheFirstBackup' => [
			'config'   => [],
			'expected' => [
				'result'         => true,
				'backup_exists'  => true,
				'root_has_rules' => true,
			],
		],
	],
];
