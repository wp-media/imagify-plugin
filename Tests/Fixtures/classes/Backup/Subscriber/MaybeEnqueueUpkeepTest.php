<?php

return [
	'test_data' => [
		// The init trigger only enqueues the action, once.
		'shouldOnlyEnqueueTheActionOnce' => [
			'config'   => [
				'version_is_current' => false,
				'trigger_again'      => true,
			],
			'expected' => [
				'scheduled'       => true,
				'pending_actions' => 1,
				'runs'            => 0,
				'state_option'    => false,
			],
		],

		// The init trigger does nothing when the version is current.
		'shouldDoNothingWhenTheVersionIsCurrent' => [
			'config'   => [
				'version_is_current' => true,
				'trigger_again'      => false,
			],
			'expected' => [
				'scheduled' => false,
			],
		],
	],
];
