<?php

return [
	'test_data' => [
		'shouldGiveAPathRelativeToTheRootOrTheFileName' => [
			'config'   => [
				'paths' => [
					'{base}backup/2026/11/x.jpg',
					'/somewhere/else/y.jpg',
				],
			],
			'expected' => [
				'paths' => [
					'backup/2026/11/x.jpg',
					'backup/y.jpg',
				],
			],
		],
	],
];
