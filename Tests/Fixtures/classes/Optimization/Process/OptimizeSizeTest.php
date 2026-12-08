<?php

$invalid_token = [
	'type'    => 'error',
	'message' => 'Invalid token',
];

$defaults = [
	'api'                => $invalid_token,
	'scaled'             => false,
	'width'              => 800,
	'height'             => 600,
	'preexisting_backup' => false,
	'resize'             => false,
	'filters'            => [],
];

return [
	'test_data' => [
		// A backup created by a run that fails is deleted.
		'shouldDeleteTheBackupCreatedByAFailedRun' => [
			'config'   => $defaults,
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => false,
				'backup_exists'        => false,
				'scaled_backup_exists' => null,
			],
		],

		// A backup that existed before the run is kept.
		'shouldKeepTheBackupExistingBeforeTheRun' => [
			'config'   => array_merge( $defaults, [ 'preexisting_backup' => true ] ),
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => false,
				'backup_exists'        => true,
				'scaled_backup_exists' => null,
			],
		],

		// The "already compressed" answer is not a failure: the backup is kept.
		'shouldKeepTheBackupWhenTheImageIsAlreadyOptimized' => [
			'config'   => array_merge(
				$defaults,
				[
					'api' => [
						'type'    => 'error',
						'message' => 'This image is already compressed',
					],
				]
			),
			'expected' => [
				'status'               => 'already_optimized',
				'resizing_succeeded'   => false,
				'backup_exists'        => true,
				'scaled_backup_exists' => null,
			],
		],

		// A successful run keeps the backup.
		'shouldKeepTheBackupOnSuccess' => [
			'config'   => array_merge( $defaults, [ 'api' => [ 'type' => 'success' ] ] ),
			'expected' => [
				'status'               => 'success',
				'resizing_succeeded'   => false,
				'backup_exists'        => true,
				'scaled_backup_exists' => null,
			],
		],

		// A failed run that resized the file (no '-scaled' file) keeps the backup, the only full-resolution copy.
		'shouldKeepTheBackupWhenAFailedRunResizedWithoutScaledFile' => [
			'config'   => array_merge(
				$defaults,
				[
					'width'  => 2500,
					'height' => 1500,
					'resize' => true,
				]
			),
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => true,
				'backup_exists'        => true,
				'scaled_backup_exists' => null,
			],
		],

		// A failed run that resized the '-scaled' file keeps both backups.
		'shouldKeepBothBackupsWhenAFailedRunResizedTheScaledFile' => [
			'config'   => array_merge(
				$defaults,
				[
					'scaled' => true,
					'resize' => true,
				]
			),
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => false,
				'backup_exists'        => true,
				'scaled_backup_exists' => true,
			],
		],

		// A failed run on a '-scaled' fixture, with no resizing, deletes both copies it made.
		'shouldDeleteBothCopiesWhenAFailedRunHasScaledFile' => [
			'config'   => array_merge( $defaults, [ 'scaled' => true ] ),
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => false,
				'backup_exists'        => false,
				'scaled_backup_exists' => false,
			],
		],

		// A context that does not own its backups is never touched.
		'shouldNeverTouchAContextNotOwningBackups' => [
			'config'   => array_merge( $defaults, [ 'filters' => [ 'imagify_contexts_owning_backups' => [] ] ] ),
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => false,
				'backup_exists'        => true,
				'scaled_backup_exists' => null,
			],
		],

		// A run stopped before the backup step keeps the backup that existed, even when it equals the file.
		'shouldKeepTheExistingBackupWhenTheRunStopsEarly' => [
			'config'   => array_merge(
				$defaults,
				[
					'preexisting_backup' => true,
					'filters'            => [ 'imagify_before_optimize_size' => new WP_Error( 'stopped', 'Stopped by a filter.' ) ],
				]
			),
			'expected' => [
				'status'               => 'error',
				'resizing_succeeded'   => false,
				'backup_exists'        => true,
				'scaled_backup_exists' => null,
			],
		],
	],
];
