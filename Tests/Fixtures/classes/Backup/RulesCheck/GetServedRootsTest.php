<?php

$defaults = [
	'dirs'   => [ 'backup', 'custom' ],
	'stored' => null,
];

return [
	'test_data' => [
		// No result yet.
		'shouldGiveNothingWithoutAResult' => [
			'config'   => $defaults,
			'expected' => [ 'roots' => [] ],
		],

		// A served folder that exists.
		'shouldGiveAServedFolder' => [
			'config'   => array_merge( $defaults, [ 'stored' => [ 'backup/' ] ] ),
			'expected' => [ 'roots' => [ 'backup/' ] ],
		],

		// A served folder that is gone needs no rule.
		'shouldDropAFolderThatIsGone' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'custom' ], 'stored' => [ 'backup/', 'custom/' ] ] ),
			'expected' => [ 'roots' => [ 'custom/' ] ],
		],

		// A folder that is not one of the checked folders is ignored.
		'shouldDropAFolderThatWasNeverChecked' => [
			'config'   => array_merge( $defaults, [ 'stored' => [ 'other/' ] ] ),
			'expected' => [ 'roots' => [] ],
		],
	],
];
