<?php

$hostile = 'Failed<img src=x onerror="alert(1)"><svg onload="alert(2)"></svg>';

return [
	'test_data' => [
		'shouldFilterAWpErrorMessage'           => [
			'config'   => [
				'type'    => 'wp_error',
				'message' => $hostile,
			],
			'expected' => 'Failed',
		],

		'shouldTranslateAKnownWpErrorMessage'   => [
			'config'   => [
				'type'    => 'wp_error',
				'message' => 'Invalid token',
			],
			'expected' => 'Invalid API key',
		],

		'shouldFilterAStringMessage'            => [
			'config'   => [
				'type'    => 'string',
				'message' => $hostile,
			],
			'expected' => 'Failed',
		],

		'shouldFilterTheErrorOfAnArrayMessage'  => [
			'config'   => [
				'type'    => 'array',
				'message' => [ 'error' => $hostile ],
			],
			'expected' => 'Failed',
		],

		'shouldFilterTheDetailOfAnArrayMessage' => [
			'config'   => [
				'type'    => 'array',
				'message' => [ 'detail' => $hostile ],
			],
			'expected' => 'Failed',
		],

		'shouldFilterTheFirstValueOfAnArrayMessage' => [
			'config'   => [
				'type'    => 'array',
				'message' => [ 'foo' => $hostile ],
			],
			'expected' => 'Failed',
		],

		'shouldKeepAPlainMessageUnchanged'      => [
			'config'   => [
				'type'    => 'string',
				'message' => 'Invalid request',
			],
			'expected' => 'Invalid request',
		],
	],
];
