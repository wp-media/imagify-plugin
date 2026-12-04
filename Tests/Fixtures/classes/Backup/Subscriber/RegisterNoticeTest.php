<?php

use Imagify\Backup\Subscriber;

return [
	'test_data' => [
		'shouldRegisterTheNotice' => [
			'config'   => [ 'notices' => [] ],
			'expected' => [ 'notice_id' => Subscriber::NOTICE_ID ],
		],
	],
];
