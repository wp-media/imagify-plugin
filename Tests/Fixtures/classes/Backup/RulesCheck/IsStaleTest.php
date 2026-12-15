<?php

$defaults = [
	'age'     => null,
	'served'  => [],
	'unknown' => false,
	'dirs'    => [],
	'checked' => [],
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

		// A folder created after an empty result was stored has not been checked.
		'shouldBeStaleWhenAFolderAppearsAfterAnEmptyResult' => [
			'config'   => array_merge( $defaults, [ 'age' => HOUR_IN_SECONDS, 'dirs' => [ 'backup' ] ] ),
			'expected' => [ 'stale' => true ],
		],

		// A folder created after a result that covered others has not been checked either.
		'shouldBeStaleWhenAFolderAppearsAfterAResultWithFolders' => [
			'config'   => array_merge( $defaults, [ 'age' => HOUR_IN_SECONDS, 'dirs' => [ 'backup', 'custom' ], 'checked' => [ 'backup/' ], 'served' => [ 'backup/' ] ] ),
			'expected' => [ 'stale' => true ],
		],

		// A result covering the existing folders is kept.
		'shouldBeFreshWhenTheFoldersAreTheSame' => [
			'config'   => array_merge( $defaults, [ 'age' => HOUR_IN_SECONDS, 'dirs' => [ 'backup', 'custom' ], 'checked' => [ 'backup/', 'custom/' ] ] ),
			'expected' => [ 'stale' => false ],
		],
	],
];
