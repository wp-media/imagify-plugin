<?php

return [
	'test_data' => [
		'shouldStripMarkupFromTheApiMessage'                 => [
			'config'   => [
				'size'     => 'full',
				'response' => [
					'message'       => 'Done<img src=x onerror="alert(document.domain)"><script>alert(1)</script>',
					'original_size' => 1000,
					'new_size'      => 800,
				],
			],
			'expected' => [
				'message'   => 'Done',
				'size_data' => [
					'success' => true,
				],
			],
		],

		'shouldStoreAKnownApiMessageTranslated'              => [
			'config'   => [
				'size'     => 'full',
				'response' => [
					'message'       => 'WELL DONE. This image is already compressed, no further compression required',
					'original_size' => 1000,
					'new_size'      => 1000,
				],
			],
			'expected' => [
				'message'   => 'WELL DONE. This media file is already optimized, no further optimization is required.',
				'size_data' => [
					'success' => true,
				],
			],
		],

		'shouldNotStoreAMessageThatIsOnlyMarkup'             => [
			'config'   => [
				'size'     => 'full',
				'response' => [
					'message'       => '<img src=x onerror="alert(1)">',
					'original_size' => 1000,
					'new_size'      => 800,
				],
			],
			'expected' => [
				'message'   => null,
				'size_data' => [
					'success' => true,
				],
			],
		],

		'shouldNotStoreAMessageThatIsNotAString'             => [
			'config'   => [
				'size'     => 'full',
				'response' => [
					'message'       => [ '<b>x</b>' ],
					'original_size' => 1000,
					'new_size'      => 800,
				],
			],
			'expected' => [
				'message'   => null,
				'size_data' => [
					'success' => true,
				],
			],
		],

		'shouldStripMarkupFromTheApiError'                   => [
			'config'   => [
				'size'     => 'full',
				'wp_error' => 'Failed<img src=x onerror="alert(1)">',
			],
			'expected' => [
				'message'   => null,
				'size_data' => [
					'success' => false,
					'error'   => 'Failed',
				],
			],
		],

		'shouldStoreAnEmptyReasonForAMarkupOnlyNextGenRefusal' => [
			'config'   => [
				'size'     => 'full@imagify-webp',
				'response' => [
					'message'       => '<img src=x onerror="alert(1)">',
					'original_size' => 1000,
					'new_size'      => 1200,
				],
			],
			'expected' => [
				'message'   => null,
				'size_data' => [
					'permanent_error' => true,
					'success'         => false,
					'error'           => '',
				],
			],
		],
	],
];
