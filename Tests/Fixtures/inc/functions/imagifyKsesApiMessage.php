<?php

return [
	'test_data' => [
		'shouldRemoveScriptAndEventHandlers'      => [
			'config'   => [
				'message' => 'Failed<img src=x onerror="alert(1)"><svg onload="alert(2)"></svg>',
			],
			'expected' => 'Failed',
		],

		'shouldRemoveScriptTags'                  => [
			'config'   => [
				'message' => 'Failed<script>alert(1)</script>',
			],
			'expected' => 'Failedalert(1)',
			// WordPress 7.2+ KSES (HTML API) drops the script contents along with the tag.
			'expected_html_api' => 'Failed',
		],

		'shouldRemoveJavascriptLinksAndHandlers'  => [
			'config'   => [
				'message' => '<a href="javascript:alert(1)" onclick="alert(2)">x</a>',
			],
			'expected' => '<a href="alert(1)">x</a>',
		],

		'shouldKeepTheAllowedMarkup'              => [
			'config'   => [
				'message' => '<code>x</code> <em>y</em> <strong>z</strong>',
			],
			'expected' => '<code>x</code> <em>y</em> <strong>z</strong>',
		],

		'shouldKeepTheUnknownErrorHelpLink'       => [
			'config'   => [
				'message' => 'An unknown error occurred: <a href="https://imagify.io/documentation/optimization-is-stuck/" rel="noopener" target="_blank">More info and possible solutions</a>',
			],
			'expected' => 'An unknown error occurred: <a href="https://imagify.io/documentation/optimization-is-stuck/" rel="noopener" target="_blank">More info and possible solutions</a>',
		],

		'shouldKeepPlainText'                     => [
			'config'   => [
				'message' => 'Invalid API key',
			],
			'expected' => 'Invalid API key',
		],

		'shouldReturnAnEmptyStringForAnArray'     => [
			'config'   => [
				'message' => [ '<script>alert(1)</script>' ],
			],
			'expected' => '',
		],

		'shouldReturnAnEmptyStringForNull'        => [
			'config'   => [
				'message' => null,
			],
			'expected' => '',
		],
	],
];
