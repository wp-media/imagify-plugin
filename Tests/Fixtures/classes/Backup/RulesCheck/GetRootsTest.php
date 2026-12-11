<?php

$defaults = [
	'dirs'      => [ 'backup', 'custom' ],
	'dedicated' => false,
	'filtered'  => null,
];

return [
	'test_data' => [
		// The legacy folder and the custom folders root, when they exist.
		'shouldGiveTheLegacyAndTheCustomFolders' => [
			'config'   => $defaults,
			'expected' => [ 'roots' => [ 'backup/', 'custom/' ] ],
		],

		// A folder that does not exist is left out.
		'shouldSkipAFolderThatDoesNotExist' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'custom' ] ] ),
			'expected' => [ 'roots' => [ 'custom/' ] ],
		],

		// Nothing to check.
		'shouldGiveNothingWhenNoFolderExists' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [] ] ),
			'expected' => [ 'roots' => [] ],
		],

		// The dedicated folder has an unguessable name and is never checked.
		'shouldNeverGiveTheDedicatedFolder' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'custom' ], 'dedicated' => true ] ),
			'expected' => [ 'roots' => [ 'custom/' ] ],
		],

		// A customized folder is checked in place of the legacy one.
		'shouldGiveACustomizedFolder' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'custom' ], 'filtered' => '{base}filtered/' ] ),
			'expected' => [ 'roots' => [ 'filtered/', 'custom/' ] ],
		],

		// A folder outside the site root has no URL to request.
		'shouldSkipAFolderOutsideTheSiteRoot' => [
			'config'   => array_merge( $defaults, [ 'dirs' => [ 'custom' ], 'filtered' => '{outside}' ] ),
			'expected' => [ 'roots' => [ 'custom/' ] ],
		],
	],
];
