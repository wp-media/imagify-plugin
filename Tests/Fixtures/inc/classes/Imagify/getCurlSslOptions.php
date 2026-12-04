<?php

return [
	'test_data' => [
		'shouldVerifyPeerAndHostAgainstTheWordPressBundleByDefault' => [
			'config'   => [
				'endpoint'     => 'upload/',
				'filter_value' => null,
			],
			'expected' => [
				'options'   => [
					CURLOPT_SSL_VERIFYPEER => true,
					CURLOPT_SSL_VERIFYHOST => 2,
				],
				'ca_bundle' => true,
			],
		],

		'shouldKeepVerificationWhenTheCoreFilterReturnsTrue'        => [
			'config'   => [
				'endpoint'     => 'upload/',
				'filter_value' => true,
			],
			'expected' => [
				'options'   => [
					CURLOPT_SSL_VERIFYPEER => true,
					CURLOPT_SSL_VERIFYHOST => 2,
				],
				'ca_bundle' => true,
			],
		],

		'shouldTurnVerificationOffOnlyWhenTheCoreFilterReturnsFalse' => [
			'config'   => [
				'endpoint'     => 'upload/',
				'filter_value' => false,
			],
			'expected' => [
				'options'   => [
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_SSL_VERIFYHOST => 0,
				],
				'ca_bundle' => false,
			],
		],
	],
];
