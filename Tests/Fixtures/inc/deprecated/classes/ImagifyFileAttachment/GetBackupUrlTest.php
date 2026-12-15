<?php

return [
	'test_data' => [
		// A custom folders file gets the authenticated preview URL.
		'shouldReturnThePreviewUrlOfAFile' => [
			'config'   => [ 'id' => 45 ],
			'expected' => [ 'url' => true ],
		],

		// An invalid file has no URL.
		'shouldReturnFalseForAnInvalidFile' => [
			'config'   => [ 'id' => 0 ],
			'expected' => [ 'url' => false ],
		],
	],
];
