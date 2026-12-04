<?php

return [
	'test_data' => [
		// A manager of Imagify triggers the run once, while the flag is stale.
		'shouldRunForAManagerWithAStaleFlag' => [
			'config'   => [
				'version_is_current' => false,
				'requests'           => [
					[
						'role' => 'administrator',
						'ajax' => false,
					],
				],
			],
			'expected' => [ 'runs' => 1 ],
		],

		// No run when the version is current.
		'shouldSkipWhenTheVersionIsCurrent' => [
			'config'   => [
				'version_is_current' => true,
				'requests'           => [
					[
						'role' => 'administrator',
						'ajax' => false,
					],
				],
			],
			'expected' => [ 'runs' => 0 ],
		],

		// No run for visitors, users who do not manage Imagify, nor AJAX requests.
		'shouldSkipVisitorsOtherUsersAndAjaxRequests' => [
			'config'   => [
				'version_is_current' => false,
				'requests'           => [
					[
						'role' => '',
						'ajax' => false,
					],
					[
						'role' => 'subscriber',
						'ajax' => false,
					],
					[
						'role' => 'administrator',
						'ajax' => true,
					],
				],
			],
			'expected' => [ 'runs' => 0 ],
		],
	],
];
