<?php

return [
	'test_data' => [
		// A manager of Imagify triggers the run once, while the flag is stale.
		'shouldRunForAManagerWithAStaleFlag' => [
			'config'   => [
				'version_is_current' => false,
				'state'              => '',
				'folder_move'        => true,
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
				'state'              => 'moved',
				'folder_move'        => true,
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
				'state'              => '',
				'folder_move'        => true,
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

		// A run recorded while the opt-out was active is stale once the opt-out is lifted.
		'shouldRunOnceTheOptOutIsLifted' => [
			'config'   => [
				'version_is_current' => true,
				'state'              => 'disabled',
				'folder_move'        => true,
				'requests'           => [
					[
						'role' => 'administrator',
						'ajax' => false,
					],
				],
			],
			'expected' => [ 'runs' => 1 ],
		],

		// While the opt-out is active, the recorded run stays current.
		'shouldSkipWhileTheOptOutIsActive' => [
			'config'   => [
				'version_is_current' => true,
				'state'              => 'disabled',
				'folder_move'        => false,
				'requests'           => [
					[
						'role' => 'administrator',
						'ajax' => false,
					],
				],
			],
			'expected' => [ 'runs' => 0 ],
		],
	],
];
