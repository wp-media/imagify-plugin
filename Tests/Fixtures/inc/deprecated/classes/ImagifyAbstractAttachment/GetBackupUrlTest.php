<?php

return [
	'test_data' => [
		// A Media Library attachment gets the authenticated preview URL.
		'shouldReturnThePreviewUrlOfAnAttachment' => [
			'config'   => [ 'id' => 123 ],
			'expected' => [ 'url' => true ],
		],

		// An invalid attachment has no URL.
		'shouldReturnFalseForAnInvalidAttachment' => [
			'config'   => [ 'id' => 0 ],
			'expected' => [ 'url' => false ],
		],
	],
];
