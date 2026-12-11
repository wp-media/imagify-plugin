<?php

$defaults = [
	'age'     => null,
	'served'  => [],
	'unknown' => false,
];

return [
	'test_data' => [
		// No result yet.
		'shouldBeStaleWithoutAResult' => [
			'config'   => $defaults,
			'expected' => [ 'stale' => true ],
		],

		// A complete result is kept a week.
		'shouldKeepACompleteResultForAWeek' => [
			'config'   => array_merge( $defaults, [ 'age' => 3 * DAY_IN_SECONDS ] ),
			'expected' => [ 'stale' => false ],
		],
		'shouldExpireACompleteResultAfterAWeek' => [
			'config'   => array_merge( $defaults, [ 'age' => WEEK_IN_SECONDS + 60 ] ),
			'expected' => [ 'stale' => true ],
		],

		// A result that could not tell anything is checked again after a day.
		'shouldKeepAnUnknownResultForADay' => [
			'config'   => array_merge( $defaults, [ 'age' => HOUR_IN_SECONDS, 'unknown' => true ] ),
			'expected' => [ 'stale' => false ],
		],
		'shouldExpireAnUnknownResultAfterADay' => [
			'config'   => array_merge( $defaults, [ 'age' => DAY_IN_SECONDS + 60, 'unknown' => true ] ),
			'expected' => [ 'stale' => true ],
		],

		// A result that found a served folder is complete enough to be kept a week.
		'shouldKeepAServedResultForAWeek' => [
			'config'   => array_merge( $defaults, [ 'age' => 3 * DAY_IN_SECONDS, 'unknown' => true, 'served' => [ '/some/folder/' ] ] ),
			'expected' => [ 'stale' => false ],
		],
	],
];
