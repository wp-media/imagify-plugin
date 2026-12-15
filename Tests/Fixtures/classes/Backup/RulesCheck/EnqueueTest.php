<?php

$defaults = [
	'dirs'             => [ 'backup' ],
	'calls'            => 1,
	'forget_transient' => false,
];

return [
	'test_data' => [
		// A folder to check gets one action, however many times the trigger fires.
		'shouldEnqueueOnce' => [
			'config'   => array_merge( $defaults, [ 'calls' => 3 ] ),
			'expected' => [ 'pending' => 1, 'stored' => false ],
		],

		// Without the transient, the pending action still prevents a duplicate.
		'shouldNotDuplicateAPendingAction' => [
			'config'   => array_merge( $defaults, [ 'calls' => 2, 'forget_transient' => true ] ),
			'expected' => [ 'pending' => 1, 'stored' => false ],
		],

		// No folder with a predictable name: nothing to check, and the empty result is stored so the folders are not looked up again at each admin request.
		'shouldNotEnqueueWithoutAFolderToCheck' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [] ] ),
			'expected' => [ 'pending' => 0, 'stored' => true ],
		],
	],
];
