<?php

// `nonce` is the action the submitted nonce was created for; null means no nonce is sent.
return [
	'test_data' => [
		'shouldRedirectToBulkWhenNonceIsValid' => [
			'config'   => [
				'nonce'            => 'imagify-options',
				'submit_goto_bulk' => true,
			],
			'expected' => [
				'redirect'         => 'upload.php?page=imagify-bulk-optimization',
				'network_redirect' => 'admin.php?page=imagify-bulk-optimization',
			],
		],

		'shouldNotRedirectToNetworkBulkPageWhenCustomFoldersBulkOptimizeIsDenied' => [
			'config'   => [
				'nonce'                             => 'imagify-options',
				'submit_goto_bulk'                  => true,
				'deny_custom_folders_bulk_optimize' => true,
			],
			'expected' => [
				'redirect'         => 'upload.php?page=imagify-bulk-optimization',
				'network_redirect' => null,
			],
		],

		'shouldNotRedirectWithoutTheBulkButton' => [
			'config'   => [
				'nonce'            => 'imagify-options',
				'submit_goto_bulk' => false,
			],
			'expected' => [
				'redirect' => null,
			],
		],

		'shouldNotRedirectWithoutNonce' => [
			'config'   => [
				'nonce'            => null,
				'submit_goto_bulk' => true,
			],
			'expected' => [
				'redirect' => null,
			],
		],

		'shouldNotRedirectWithNonceForAnotherAction' => [
			'config'   => [
				'nonce'            => 'another-action',
				'submit_goto_bulk' => true,
			],
			'expected' => [
				'redirect' => null,
			],
		],
	],
];
