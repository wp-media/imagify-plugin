<?php

return [
	'test_data' => [
		'shouldNotPrintMarkupFromAStoredMessage' => [
			'config'   => [
				'message' => 'Done<img src=x onerror="alert(document.domain)"><script>alert(1)</script><svg onload="alert(2)"></svg>',
			],
			'expected' => [
				'contains'     => [ '<strong class="big">Done' ],
				'not_contains' => [ 'onerror', 'onload', '<script', '<svg', '<img src=x' ],
			],
		],

		'shouldKeepTheAllowedMarkup'             => [
			'config'   => [
				'message' => 'Kept <em>em</em> <code>code</code> <a href="https://example.com/">link</a>',
			],
			'expected' => [
				'contains'     => [ '<strong class="big">Kept <em>em</em> <code>code</code> link</strong>' ],
				'not_contains' => [ 'https://example.com/' ],
			],
		],

		'shouldPrintAKnownMessage'               => [
			'config'   => [
				'message' => 'WebP file is larger than the original image',
			],
			'expected' => [
				'contains'     => [ 'Convert:', '<strong class="big">WebP file is larger than the original image</strong>' ],
				'not_contains' => [],
			],
		],

		'shouldPrintNoConvertLineWithoutMessage' => [
			'config'   => [
				'message' => '',
			],
			'expected' => [
				'contains'     => [ 'Original Saving:' ],
				'not_contains' => [ 'Convert:' ],
			],
		],
	],
];
