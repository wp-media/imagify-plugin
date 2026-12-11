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
			'expected' => [ 'pending' => 1 ],
		],

		// Without the transient, the pending action still prevents a duplicate.
		'shouldNotDuplicateAPendingAction' => [
			'config'   => array_merge( $defaults, [ 'calls' => 2, 'forget_transient' => true ] ),
			'expected' => [ 'pending' => 1 ],
		],

		// No folder with a predictable name, nothing to check.
		'shouldNotEnqueueWithoutAFolderToCheck' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [] ] ),
			'expected' => [ 'pending' => 0 ],
		],
	],
];
