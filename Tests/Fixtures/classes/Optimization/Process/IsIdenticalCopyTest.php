<?php

return [
	'test_data' => [
		'shouldReturnTrueWhenTheCopyIsIdentical' => [
			'config'   => [
				'copy'   => 'abcdef',
				'source' => 'abcdef',
			],
			'expected' => [ 'result' => true ],
		],

		'shouldReturnFalseWhenTheSizesDiffer' => [
			'config'   => [
				'copy'   => 'abc',
				'source' => 'abcdef',
			],
			'expected' => [ 'result' => false ],
		],

		'shouldReturnFalseWhenTheSizesMatchButNotTheHashes' => [
			'config'   => [
				'copy'   => 'abcdeg',
				'source' => 'abcdef',
			],
			'expected' => [ 'result' => false ],
		],

		// A missing copy is not identical.
		'shouldReturnFalseWhenTheCopyIsMissing' => [
			'config'   => [
				'copy'   => null,
				'source' => 'abcdef',
			],
			'expected' => [ 'result' => false ],
		],
	],
];
