<?php

return [
	'test_data' => [
		// The main site marks the pass as not done and enqueues it, even when a previous pass was queued recently.
		'shouldStartANewPassOnTheMainSite' => [
			'config'   => [
				'site'        => 'multisite',
				'on_sub_site' => false,
			],
			'expected' => [
				'done'    => false,
				'batches' => [ [ 'last_id' => 0, 'unfinished' => 0 ] ],
			],
		],

		// A site of the network leaves the pass alone.
		'shouldDoNothingOnASubSite' => [
			'config'   => [
				'site'        => 'multisite',
				'on_sub_site' => true,
			],
			'expected' => [
				'done'    => true,
				'batches' => [],
			],
		],

		// A single site has no network to walk.
		'shouldDoNothingOnASingleSite' => [
			'config'   => [
				'site'        => 'single',
				'on_sub_site' => false,
			],
			'expected' => [
				'done'    => true,
				'batches' => [],
			],
		],
	],
];
