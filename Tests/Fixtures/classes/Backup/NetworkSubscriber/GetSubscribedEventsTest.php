<?php

use Imagify\Backup\NetworkUpkeep;

return [
	'test_data' => [
		// The batch action receives the last site ID and the unfinished count.
		'shouldListenToTheUpkeepEvents' => [
			'config'   => [],
			'expected' => [
				'events' => [
					'init'                        => [ 'maybe_enqueue', 20 ],
					'imagify_upgrade'             => [ 'restart', 10, 0 ],
					'imagify_activation'          => 'restart',
					NetworkUpkeep::SCHEDULER_HOOK => [ 'run_batch', 10, 2 ],
				],
			],
		],
	],
];
