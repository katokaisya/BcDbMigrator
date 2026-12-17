<?php

use Cake\Log\Log;

// テストでは setUp のたびにプラグインの bootstrap が呼ばれるので、二度目は何もしない
if (!Log::getConfig('migrate_db')) {
	Log::setConfig('migrate_db', [
		'className' => 'File',
		'path' => LOGS,
		'file' => 'migrate_db',
		'scopes' => ['migrate_db'],
		'levels' => ['info', 'error']
	]);
}
