<?php

return [
	'test_data' => [
		// No result yet.
		'shouldEnqueueWhenThereIsNoResult' => [
			'config'   => [ 'age' => null ],
			'expected' => [ 'pending' => 1 ],
		],

		// A result older than a week.
		'shouldEnqueueWhenTheResultIsOlderThanAWeek' => [
			'config'   => [ 'age' => WEEK_IN_SECONDS + 60 ],
			'expected' => [ 'pending' => 1 ],
		],

		// A recent result.
		'shouldNotEnqueueWhenTheResultIsRecent' => [
			'config'   => [ 'age' => DAY_IN_SECONDS ],
			'expected' => [ 'pending' => 0 ],
		],
	],
];
