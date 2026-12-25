<?php

return [
	'test_data' => [
		'shouldGetTheTlsOptionsBeforeSendingAnUpload' => [
			'config'   => [
				'endpoint' => 'upload/',
			],
			'expected' => [
				'error_message' => 'imagify-tls-options-reached',
			],
		],
	],
];
