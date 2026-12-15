<?php

return [
	'test_data' => [
		// A folder under the site root.
		'shouldGiveThePathUnderTheSiteRoot' => [
			'config'   => [ 'folder' => '{site_root}wp-content/uploads/backup/' ],
			'expected' => [ 'path' => 'wp-content/uploads/backup/' ],
		],

		// The trailing slash is added.
		'shouldAddTheTrailingSlash' => [
			'config'   => [ 'folder' => '{site_root}imagify-backup' ],
			'expected' => [ 'path' => 'imagify-backup/' ],
		],

		// The site root itself has no path to match.
		'shouldGiveNothingForTheSiteRoot' => [
			'config'   => [ 'folder' => '{site_root}' ],
			'expected' => [ 'path' => '' ],
		],

		// A folder outside the site root has no URL.
		'shouldGiveNothingOutsideTheSiteRoot' => [
			'config'   => [ 'folder' => '{outside}' ],
			'expected' => [ 'path' => '' ],
		],
	],
];
