<?php

use Imagify\Backup\Subscriber;

return [
	'test_data' => [
		// A single site keeps the plain ID.
		'shouldRegisterTheNotice' => [
			'config'   => [
				'site'    => 'single',
				'notices' => [],
			],
			'expected' => [ 'notice_id' => Subscriber::NOTICE_ID ],
		],

		// On multisite each site has its own notice ID.
		'shouldRegisterTheNoticeOfTheCurrentSite' => [
			'config'   => [
				'site'    => 'multisite',
				'notices' => [],
			],
			'expected' => [ 'notice_id' => Subscriber::NOTICE_ID . '-{blog_id}' ],
		],
	],
];
