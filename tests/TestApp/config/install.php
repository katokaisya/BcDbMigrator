<?php
/**
 * テスト用の接続先
 *
 * プラグインを baserCMS のサイト（<site>/plugins/BcDbMigrator）に置いて実行するときは、
 * サイトの config/install.php の Datasources.test を使う（接続情報をこのリポジトリに書かないため）。
 * 単独で実行するときは、環境変数（DB_HOST / DB_USER / DB_PWD / DB_TEST_DATABASE）を使う。
 */
$siteInstall = dirname(__DIR__, 5) . DS . 'config' . DS . 'install.php';
if (file_exists($siteInstall)) {
    $site = require $siteInstall;
    if (!empty($site['Datasources.test'])) {
        return [
            'Datasources.default' => $site['Datasources.test'],
            'Datasources.test' => $site['Datasources.test'],
        ];
    }
}

$test = [
    'className' => 'Cake\\Database\\Connection',
    'driver' => 'Cake\\Database\\Driver\\Mysql',
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'username' => env('DB_USER', 'root'),
    'password' => env('DB_PWD', 'root'),
    'database' => env('DB_TEST_DATABASE', 'test_basercms'),
    'prefix' => '',
    'schema' => '',
    'persistent' => '',
    'encoding' => 'utf8mb4',
    'log' => filter_var(env('SQL_LOG', false), FILTER_VALIDATE_BOOLEAN),
];
return [
    'Datasources.default' => $test,
    'Datasources.test' => $test,
];
