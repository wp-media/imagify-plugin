<?php

use Imagify\Backup\RulesCheck;
use Imagify\Backup\Subscriber;

return [
	'test_data' => [
		// The hooks are registered.
		'shouldRegisterTheHooks' => [
			'config'   => [],
			'expected' => [
				'registered'   => [
					[
						'hook'     => 'admin_init',
						'method'   => 'maybe_run_upkeep',
						'priority' => 20,
					],
					[
						'hook'     => 'init',
						'method'   => 'maybe_enqueue_upkeep',
						'priority' => 20,
					],
					[
						'hook'     => 'imagify_upgrade',
						'method'   => 'run_upkeep',
						'priority' => null,
					],
					[
						'hook'     => 'imagify_activation',
						'method'   => 'run_upkeep',
						'priority' => null,
					],
					[
						'hook'     => Subscriber::SCHEDULER_HOOK,
						'method'   => 'run_upkeep',
						'priority' => null,
					],
					[
						'hook'     => 'admin_init',
						'method'   => 'maybe_enqueue_rules_check',
						'priority' => 30,
					],
					[
						'hook'     => RulesCheck::SCHEDULER_HOOK,
						'method'   => 'run_rules_check',
						'priority' => null,
					],
					[
						'hook'     => 'admin_notices',
						'method'   => 'maybe_display_notice',
						'priority' => null,
					],
					[
						'hook'     => 'network_admin_notices',
						'method'   => 'maybe_display_notice',
						'priority' => null,
					],
					[
						'hook'     => 'wp_ajax_imagify_backup_preview',
						'method'   => 'serve_preview',
						'priority' => null,
					],
				],
				'unregistered' => [ 'wp_ajax_nopriv_imagify_backup_preview' ],
			],
		],

		// Nothing is removed on deactivation.
		'shouldNotListenToTheDeactivation' => [
			'config'   => [],
			'expected' => [
				'unsubscribed' => [ 'imagify_deactivation' ],
			],
		],
	],
];
