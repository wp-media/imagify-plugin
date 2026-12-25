<?php

return [
	'test_data' => [
		'shouldDescribeAPrivateNonSniffableImage' => [
			'config'   => [
				'path' => '/x/we"ird.jpg',
				'mime' => 'image/jpeg',
				'size' => 12,
			],
			'expected' => [
				'headers' => [
					'Content-Type'           => 'image/jpeg',
					'Content-Length'         => '12',
					'X-Content-Type-Options' => 'nosniff',
					'Cache-Control'          => 'private, no-store, max-age=0',
					'Content-Disposition'    => 'inline; filename="weird.jpg"',
				],
			],
		],
	],
];
