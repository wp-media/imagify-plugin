<?php

$defaults = [
	'dirs'       => [ 'backup' ],
	'dedicated'  => false,
	'ssl_verify' => false,
	'responses'  => [
		'backup' => 'serve',
		'custom' => 'serve',
	],
];

return [
	'test_data' => [
		// The probe comes back with its own content: the server ignores the rules.
		'shouldReportAFolderTheServerDelivers' => [
			'config'   => $defaults,
			'expected' => [
				'requests' => 1,
				'served'   => [ 'backup' ],
				'unknown'  => false,
				'stored'   => true,
			],
		],

		// A refusal is the expected behaviour.
		'shouldReportAFolderTheServerRefuses' => [
			'config'   => array_merge( $defaults, [ 'responses' => [ 'backup' => 'status:403' ] ] ),
			'expected' => [
				'requests' => 1,
				'served'   => [],
				'unknown'  => false,
				'stored'   => true,
			],
		],

		// A page answering 200 with another content (a soft 404 or a catch-all route) is not the probe.
		'shouldNotTrustAStatusWithAnotherBody' => [
			'config'   => array_merge( $defaults, [ 'responses' => [ 'backup' => 'other_body' ] ] ),
			'expected' => [
				'requests' => 1,
				'served'   => [],
				'unknown'  => false,
				'stored'   => true,
			],
		],

		// A request that fails tells nothing.
		'shouldReportUnknownWhenTheRequestFails' => [
			'config'   => array_merge( $defaults, [ 'responses' => [ 'backup' => 'error' ] ] ),
			'expected' => [
				'requests' => 1,
				'served'   => [],
				'unknown'  => true,
				'stored'   => true,
			],
		],

		// Each folder gets its own probe and its own verdict.
		'shouldJudgeEachFolderOnItsOwn' => [
			'config'   => array_merge(
				$defaults,
				[
					'dirs'      => [ 'backup', 'custom' ],
					'responses' => [
						'backup' => 'status:403',
						'custom' => 'serve',
					],
				]
			),
			'expected' => [
				'requests' => 2,
				'served'   => [ 'custom' ],
				'unknown'  => false,
				'stored'   => true,
			],
		],

		// The dedicated folder has a name nobody can guess: it is never probed.
		'shouldNeverProbeTheDedicatedFolder' => [
			'config'   => array_merge( $defaults, [ 'dedicated' => true ] ),
			'expected' => [
				'requests' => 1,
				'served'   => [ 'backup' ],
				'unknown'  => false,
				'stored'   => true,
			],
		],

		// With no folder to check there is no request and nothing is stored.
		'shouldDoNothingWithoutAFolderToCheck' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [], 'dedicated' => true ] ),
			'expected' => [
				'requests' => 0,
				'served'   => [],
				'unknown'  => false,
				'stored'   => false,
			],
		],

		// The certificate check follows the filter used by the loopback requests of Site Health.
		'shouldFollowTheLoopbackSslVerifyFilter' => [
			'config'   => array_merge( $defaults, [ 'ssl_verify' => true ] ),
			'expected' => [
				'requests' => 1,
				'served'   => [ 'backup' ],
				'unknown'  => false,
				'stored'   => true,
			],
		],
	],
];
