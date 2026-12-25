<?php

return [
	'test_data' => [
		'shouldAllowAdminOnSingleSite'           => [
			'config'   => [
				'site'        => 'single',
				'role'        => 'administrator',
				'super_admin' => false,
			],
			'expected' => [
				'is_denied'    => false,
				'is_site_only' => false,
			],
		],
		'shouldAllowSiteAdminOnMultisite'        => [
			'config'   => [
				'site'        => 'multisite',
				'role'        => 'administrator',
				'super_admin' => false,
			],
			'expected' => [
				'is_denied'    => false,
				'is_site_only' => false,
			],
		],
		'shouldAllowSiteAdminWhenNetworkActive'  => [
			'config'   => [
				'site'        => 'network-active',
				'role'        => 'administrator',
				'super_admin' => false,
			],
			'expected' => [
				'is_denied'    => false,
				'is_site_only' => true,
			],
		],
		'shouldAllowSuperAdminWhenNetworkActive' => [
			'config'   => [
				'site'        => 'network-active',
				'role'        => 'administrator',
				'super_admin' => true,
			],
			'expected' => [
				'is_denied'    => false,
				'is_site_only' => false,
			],
		],
		'shouldDenyEditor'                       => [
			'config'   => [
				'site'        => 'any',
				'role'        => 'editor',
				'super_admin' => false,
			],
			'expected' => [
				'is_denied'    => true,
				'is_site_only' => false,
			],
		],
		'shouldDenySubscriber'                   => [
			'config'   => [
				'site'        => 'any',
				'role'        => 'subscriber',
				'super_admin' => false,
			],
			'expected' => [
				'is_denied'    => true,
				'is_site_only' => false,
			],
		],
	],
];
