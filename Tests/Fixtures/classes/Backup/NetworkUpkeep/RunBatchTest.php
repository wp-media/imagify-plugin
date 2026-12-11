<?php

use Imagify\Backup\Storage;

$site_defaults = [
	'active'   => true,
	'legacy'   => true,
	'current'  => false,
	'archived' => false,
	'locked'   => false,
];

$config_defaults = [
	'site'           => 'multisite',
	'sites'          => [ $site_defaults ],
	'batch_size'     => 100,
	'last_id'        => 0,
	'unfinished'     => 0,
	'marker'         => null,
	'network_active' => false,
	'on_sub_site'    => false,
	'second_run'     => false,
];

$moved = [
	'state'       => 'moved',
	'moved'       => true,
	'legacy_kept' => false,
];

$untouched = [
	'state'       => '',
	'moved'       => false,
	'legacy_kept' => true,
];

$no_next = null;

return [
	'test_data' => [
		// A site nobody visited gets its legacy folder moved, with the rules, and the pass is recorded as done.
		'shouldMoveTheFolderOfASiteNobodyVisited' => [
			'config'   => $config_defaults,
			'expected' => [
				'sites' => [ $moved ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// Archived sites are processed too: their files are still on disk.
		'shouldProcessAnArchivedSite' => [
			'config'   => array_merge( $config_defaults, [ 'sites' => [ array_merge( $site_defaults, [ 'archived' => true ] ) ] ] ),
			'expected' => [
				'sites' => [ $moved ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// A site that is already up to date is left alone.
		'shouldSkipASiteThatIsUpToDate' => [
			'config'   => array_merge( $config_defaults, [ 'sites' => [ array_merge( $site_defaults, [ 'current' => true ] ) ] ] ),
			'expected' => [
				'sites' => [ [ 'state' => 'fresh', 'moved' => false, 'legacy_kept' => true ] ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// Where Imagify is neither active on the site nor on the network, nothing is touched.
		'shouldSkipASiteWhereImagifyIsNotActive' => [
			'config'   => array_merge( $config_defaults, [ 'sites' => [ array_merge( $site_defaults, [ 'active' => false ] ) ] ] ),
			'expected' => [
				'sites' => [ $untouched ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// A network activation covers every site, whatever its own list of plugins.
		'shouldProcessEverySiteWhenImagifyIsNetworkActive' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'sites'          => [ array_merge( $site_defaults, [ 'active' => false ] ) ],
					'network_active' => true,
				]
			),
			'expected' => [
				'sites' => [ $moved ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// A full batch enqueues the next one after the last processed site, and the pass is not done yet.
		'shouldEnqueueTheNextBatchWhenTheBatchIsFull' => [
			'config'   => array_merge( $config_defaults, [ 'batch_size' => 1 ] ),
			'expected' => [
				'sites' => [ $untouched ],
				'next'  => [
					'last_id'    => 'lowest',
					'unfinished' => 0,
				],
				'done'  => false,
			],
		],

		// The batch holding the last sites records the pass as done and enqueues nothing.
		'shouldMarkThePassDoneAtTheLastBatch' => [
			'config'   => array_merge( $config_defaults, [ 'last_id' => 'before_site_0', 'batch_size' => 5 ] ),
			'expected' => [
				'sites' => [ $moved ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// Paging follows site IDs: the sites up to the given ID are not processed again, whatever became of them.
		'shouldContinueAfterTheLastProcessedSiteID' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'sites'   => [ $site_defaults, $site_defaults ],
					'last_id' => 'site_0',
				]
			),
			'expected' => [
				'sites' => [ $untouched, $moved ],
				'next'  => $no_next,
				'done'  => true,
			],
		],

		// Each batch starts after the site the previous one ended on, even when the site query was cached.
		'shouldMoveOnToTheNextSiteWithTheEnqueuedArguments' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'sites'      => [ $site_defaults, $site_defaults ],
					'last_id'    => 'before_site_0',
					'batch_size' => 1,
					'second_run' => true,
				]
			),
			'expected' => [
				'sites' => [ $moved, $moved ],
				'next'  => [
					'last_id'    => 'site_1',
					'unfinished' => 0,
				],
				'done'  => false,
			],
		],

		// A site whose run is locked stays out of date: the pass is not done, and starts over once the lock has expired.
		'shouldRetryWhenASiteIsLocked' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'sites'   => [ array_merge( $site_defaults, [ 'locked' => true ] ) ],
					'last_id' => 'before_site_0',
				]
			),
			'expected' => [
				'sites'  => [ $untouched ],
				'next'   => [
					'last_id'    => 0,
					'unfinished' => 0,
				],
				'done'   => false,
				'marker' => [
					'attempts' => 1,
					'failed'   => 0,
				],
			],
		],

		// The number of sites left out of date follows the batches of the pass.
		'shouldCarryTheUnfinishedCountToTheNextBatch' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'sites'      => [ array_merge( $site_defaults, [ 'locked' => true ] ) ],
					'last_id'    => 'before_site_0',
					'batch_size' => 1,
					'unfinished' => 2,
				]
			),
			'expected' => [
				'sites' => [ $untouched ],
				'next'  => [
					'last_id'    => 'site_0',
					'unfinished' => 3,
				],
				'done'  => false,
			],
		],

		// After the last attempt the pass is over, with the number of sites given up on.
		'shouldGiveUpAfterTheLastAttempt' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'sites'   => [ array_merge( $site_defaults, [ 'locked' => true ] ) ],
					'last_id' => 'before_site_0',
					'marker'  => [
						'version'  => Storage::VERSION,
						'done'     => false,
						'time'     => 1,
						'attempts' => 2,
						'failed'   => 0,
					],
				]
			),
			'expected' => [
				'sites'  => [ $untouched ],
				'next'   => $no_next,
				'done'   => true,
				'marker' => [
					'attempts' => 3,
					'failed'   => 1,
				],
			],
		],

		// A pass without a site left out of date clears the count of attempts.
		'shouldClearTheAttemptsOnceEverySiteIsCurrent' => [
			'config'   => array_merge(
				$config_defaults,
				[
					'marker' => [
						'version'  => Storage::VERSION,
						'done'     => false,
						'time'     => 1,
						'attempts' => 2,
						'failed'   => 0,
					],
				]
			),
			'expected' => [
				'sites'  => [ $moved ],
				'next'   => $no_next,
				'done'   => true,
				'marker' => [
					'attempts' => 0,
					'failed'   => 0,
				],
			],
		],

		// The pass only runs from the main site.
		'shouldDoNothingFromASubSite' => [
			'config'   => array_merge( $config_defaults, [ 'on_sub_site' => true ] ),
			'expected' => [
				'sites' => [ $untouched ],
				'next'  => $no_next,
				'done'  => false,
			],
		],

		// A single site has no network to walk.
		'shouldDoNothingOnASingleSite' => [
			'config'   => array_merge( $config_defaults, [ 'site' => 'single', 'sites' => [] ] ),
			'expected' => [
				'sites' => [],
				'next'  => $no_next,
				'done'  => false,
			],
		],
	],
];
