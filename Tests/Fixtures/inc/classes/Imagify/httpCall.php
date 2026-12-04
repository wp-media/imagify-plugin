<?php

return [
	'test_data' => [
		'shouldVerifyTheCertificateOnGetRequests'  => [
			'config'   => [
				'endpoint' => 'status/',
				'args'     => [ 'timeout' => 10 ],
			],
			'expected' => [
				'sslverify' => true,
			],
		],

		'shouldVerifyTheCertificateOnPostRequests' => [
			'config'   => [
				'endpoint' => 'users/',
				'args'     => [
					'method'    => 'POST',
					'post_data' => [ 'email' => 'imagify@example.com' ],
				],
			],
			'expected' => [
				'sslverify' => true,
			],
		],
	],
];
