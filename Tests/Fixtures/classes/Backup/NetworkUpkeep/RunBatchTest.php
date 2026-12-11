<?php

$site_defaults = [
	'active'   => true,
	'legacy'   => true,
	'current'  => false,
	'archived' => false,
];

$config_defaults = [
	'site'           => 'multisite',
	'sites'          => [ $site_defaults ],
	'batch_size'     => 100,
	'offset'         => 0,
	'network_active' => false,
	'on_sub_site'    => false,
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

return [
	'test_data' => [
		// A site nobody visited gets its legacy folder moved, with the rules, and the pass is recorded as done.
		'shouldMoveTheFolderOfASiteNobodyVisited' => [
			'config'   => $config_defaults,
			'expected' => [
				'sites'       => [ $moved ],
				'next_offset' => null,
				'done'        => true,
			],
		],

		// Archived sites are processed too: their files are still on disk.
		'shouldProcessAnArchivedSite' => [
			'config'   => array_merge( $config_defaults, [ 'sites' => [ array_merge( $site_defaults, [ 'archived' => true ] ) ] ] ),
			'expected' => [
				'sites'       => [ $moved ],
				'next_offset' => null,
				'done'        => true,
			],
		],

		// A site that is already up to date is left alone.
		'shouldSkipASiteThatIsUpToDate' => [
			'config'   => array_merge( $config_defaults, [ 'sites' => [ array_merge( $site_defaults, [ 'current' => true ] ) ] ] ),
			'expected' => [
				'sites'       => [ [ 'state' => 'fresh', 'moved' => false, 'legacy_kept' => true ] ],
				'next_offset' => null,
				'done'        => true,
			],
		],

		// Where Imagify is neither active on the site nor on the network, nothing is touched.
		'shouldSkipASiteWhereImagifyIsNotActive' => [
			'config'   => array_merge( $config_defaults, [ 'sites' => [ array_merge( $site_defaults, [ 'active' => false ] ) ] ] ),
			'expected' => [
				'sites'       => [ $untouched ],
				'next_offset' => null,
				'done'        => true,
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
				'sites'       => [ $moved ],
				'next_offset' => null,
				'done'        => true,
			],
		],

		// A full batch enqueues the next one at the following offset, and the pass is not done yet.
		'shouldEnqueueTheNextBatchWhenTheBatchIsFull' => [
			'config'   => array_merge( $config_defaults, [ 'batch_size' => 1 ] ),
			'expected' => [
				'sites'       => [ $untouched ],
				'next_offset' => 'size',
				'done'        => false,
			],
		],

		// The batch holding the last sites records the pass as done and enqueues nothing.
		'shouldMarkThePassDoneAtTheLastBatch' => [
			'config'   => array_merge( $config_defaults, [ 'offset' => 'last', 'batch_size' => 5 ] ),
			'expected' => [
				'sites'       => [ $moved ],
				'next_offset' => null,
				'done'        => true,
			],
		],

		// The pass only runs from the main site.
		'shouldDoNothingFromASubSite' => [
			'config'   => array_merge( $config_defaults, [ 'on_sub_site' => true ] ),
			'expected' => [
				'sites'       => [ $untouched ],
				'next_offset' => null,
				'done'        => false,
			],
		],

		// A single site has no network to walk.
		'shouldDoNothingOnASingleSite' => [
			'config'   => array_merge( $config_defaults, [ 'site' => 'single', 'sites' => [] ] ),
			'expected' => [
				'sites'       => [],
				'next_offset' => null,
				'done'        => false,
			],
		],
	],
];
