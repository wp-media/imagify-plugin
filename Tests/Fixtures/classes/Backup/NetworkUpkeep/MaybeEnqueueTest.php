<?php

use Imagify\Backup\Storage;

$defaults = [
	'site'        => 'multisite',
	'marker'      => null,
	'on_sub_site' => false,
	'calls'       => 1,
];

return [
	'test_data' => [
		// The main site enqueues the first batch, once, however many times the trigger fires.
		'shouldEnqueueOnceOnTheMainSite' => [
			'config'   => array_merge( $defaults, [ 'calls' => 2 ] ),
			'expected' => [ 'batches' => [ [ 'last_id' => 0, 'unfinished' => 0 ] ] ],
		],

		// A site of the network cannot enqueue: its actions live in its own tables.
		'shouldNotEnqueueFromASubSite' => [
			'config'   => array_merge( $defaults, [ 'on_sub_site' => true ] ),
			'expected' => [ 'batches' => [] ],
		],

		// A pass already done for the current version is not enqueued again.
		'shouldNotEnqueueOnceDone' => [
			'config'   => array_merge(
				$defaults,
				[ 'marker' => [ 'version' => Storage::VERSION, 'done' => true, 'time' => 1 ] ]
			),
			'expected' => [ 'batches' => [] ],
		],

		// A pass done for an older version is enqueued again.
		'shouldEnqueueWhenTheMarkerIsForAnOlderVersion' => [
			'config'   => array_merge(
				$defaults,
				[ 'marker' => [ 'version' => Storage::VERSION - 1, 'done' => true, 'time' => 1 ] ]
			),
			'expected' => [ 'batches' => [ [ 'last_id' => 0, 'unfinished' => 0 ] ] ],
		],

		// An unfinished pass is enqueued again.
		'shouldEnqueueWhenTheMarkerIsNotDone' => [
			'config'   => array_merge(
				$defaults,
				[ 'marker' => [ 'version' => Storage::VERSION, 'done' => false, 'time' => 1 ] ]
			),
			'expected' => [ 'batches' => [ [ 'last_id' => 0, 'unfinished' => 0 ] ] ],
		],

		// A single site has no network to walk.
		'shouldDoNothingOnASingleSite' => [
			'config'   => array_merge( $defaults, [ 'site' => 'single' ] ),
			'expected' => [ 'batches' => [] ],
		],
	],
];
