<?php

$defaults = [
	'stub_filters'      => false,
	'media_context'     => null,
	'backup_preexisted' => false,
	'files_altered'     => false,
];

return [
	'test_data' => [
		// A context that does not own its backups (e.g. NextGEN Gallery) is never deleted from.
		'shouldKeepTheBackupOfAContextNotOwningBackups' => [
			'config'   => array_merge(
				$defaults,
				[
					'stub_filters'  => true,
					'media_context' => 'ngg',
				]
			),
			'expected' => [ 'result' => null ],
		],

		// Nothing is deleted when the files were altered or the backup already existed.
		'shouldKeepTheBackupWhenTheFilesWereAltered' => [
			'config'   => array_merge( $defaults, [ 'files_altered' => true ] ),
			'expected' => [ 'result' => null ],
		],

		'shouldKeepTheBackupWhenTheBackupPreexisted' => [
			'config'   => array_merge( $defaults, [ 'backup_preexisted' => true ] ),
			'expected' => [ 'result' => null ],
		],

		'shouldKeepTheBackupWhenTheBackupPreexistedAndTheFilesWereAltered' => [
			'config'   => array_merge(
				$defaults,
				[
					'backup_preexisted' => true,
					'files_altered'     => true,
				]
			),
			'expected' => [ 'result' => null ],
		],
	],
];
