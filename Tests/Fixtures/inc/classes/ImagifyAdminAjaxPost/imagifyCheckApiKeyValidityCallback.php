<?php

return [
	'test_data' => [
		'shouldFilterMarkupFromTheApiError' => [
			'config'   => [
				'api_detail' => 'Invalid key<img src=x onerror="alert(1)"><svg onload="alert(2)"></svg> <a href="javascript:alert(3)" onclick="alert(4)">help</a>',
			],
			'expected' => 'Invalid key <a href="alert(3)">help</a>',
		],

		'shouldTranslateAKnownApiError'     => [
			'config'   => [
				'api_detail' => 'Invalid token',
			],
			'expected' => 'Invalid API key',
		],
	],
];
