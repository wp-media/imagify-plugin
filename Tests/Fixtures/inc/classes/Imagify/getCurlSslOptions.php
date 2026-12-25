<?php

/*
 * 'default' stands for the CA bundle shipped with WordPress (wp-includes/certificates/ca-bundle.crt).
 * - request_args:      values merged into the request arguments through `http_request_args`.
 * - ssl_verify_filter: value returned by `https_ssl_verify`; null returns the value it received.
 * - filter_value:      value `https_ssl_verify` is expected to receive.
 */
return [
	'test_data' => [
		'shouldVerifyAgainstTheWordPressBundleByDefault'          => [
			'config'   => [
				'request_args'      => [],
				'ssl_verify_filter' => null,
			],
			'expected' => [
				'filter_value' => 'default',
				'verify'       => true,
				'ca_file'      => 'default',
			],
		],

		'shouldUseTheCaBundleSetThroughHttpRequestArgs'           => [
			'config'   => [
				'request_args'      => [ 'sslcertificates' => '/etc/ssl/certs/custom-ca.crt' ],
				'ssl_verify_filter' => null,
			],
			'expected' => [
				'filter_value' => '/etc/ssl/certs/custom-ca.crt',
				'verify'       => true,
				'ca_file'      => '/etc/ssl/certs/custom-ca.crt',
			],
		],

		'shouldTurnVerificationOffWhenHttpRequestArgsDisablesIt'  => [
			'config'   => [
				'request_args'      => [ 'sslverify' => false ],
				'ssl_verify_filter' => null,
			],
			'expected' => [
				'filter_value' => false,
				'verify'       => false,
				'ca_file'      => null,
			],
		],

		'shouldTurnVerificationOffWhenTheCoreFilterReturnsFalse'  => [
			'config'   => [
				'request_args'      => [],
				'ssl_verify_filter' => false,
			],
			'expected' => [
				'filter_value' => 'default',
				'verify'       => false,
				'ca_file'      => null,
			],
		],

		'shouldUseTheCaBundleReturnedByTheCoreFilter'             => [
			'config'   => [
				'request_args'      => [],
				'ssl_verify_filter' => '/etc/ssl/certs/filtered-ca.crt',
			],
			'expected' => [
				'filter_value' => 'default',
				'verify'       => true,
				'ca_file'      => '/etc/ssl/certs/filtered-ca.crt',
			],
		],

		'shouldKeepTheConfiguredBundleWhenTheCoreFilterReturnsTrue' => [
			'config'   => [
				'request_args'      => [ 'sslcertificates' => '/etc/ssl/certs/custom-ca.crt' ],
				'ssl_verify_filter' => true,
			],
			'expected' => [
				'filter_value' => '/etc/ssl/certs/custom-ca.crt',
				'verify'       => true,
				'ca_file'      => '/etc/ssl/certs/custom-ca.crt',
			],
		],

		'shouldFallBackToTheWordPressBundleWhenTheArgIsEmpty'     => [
			'config'   => [
				'request_args'      => [ 'sslcertificates' => '' ],
				'ssl_verify_filter' => null,
			],
			'expected' => [
				'filter_value' => 'default',
				'verify'       => true,
				'ca_file'      => 'default',
			],
		],
	],
];
