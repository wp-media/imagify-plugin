<?php

$defaults = [
	'dirs'   => [ 'backup' ],
	'method' => 'maybe_enqueue_rules_check',
	'role'   => 'administrator',
	'ajax'   => false,
];

return [
	'test_data' => [
		// A manager in the admin triggers the check when there is no result.
		'shouldEnqueueForAManager' => [
			'config'   => $defaults,
			'expected' => [ 'pending' => 1 ],
		],

		// Users who do not manage Imagify do not trigger it.
		'shouldNotEnqueueForOtherUsers' => [
			'config'   => array_merge( $defaults, [ 'role' => 'subscriber' ] ),
			'expected' => [ 'pending' => 0 ],
		],

		// Visitors do not trigger it.
		'shouldNotEnqueueForVisitors' => [
			'config'   => array_merge( $defaults, [ 'role' => null ] ),
			'expected' => [ 'pending' => 0 ],
		],

		// AJAX requests do not trigger it.
		'shouldNotEnqueueDuringAjax' => [
			'config'   => array_merge( $defaults, [ 'ajax' => true ] ),
			'expected' => [ 'pending' => 0 ],
		],

		// The upkeep triggers it right after the folders are in order, whoever runs it: the legacy folder is moved away, the custom folders root remains.
		'shouldEnqueueAfterTheUpkeep' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'backup', 'custom' ], 'method' => 'run_upkeep', 'role' => null ] ),
			'expected' => [ 'pending' => 1 ],
		],
	],
];
