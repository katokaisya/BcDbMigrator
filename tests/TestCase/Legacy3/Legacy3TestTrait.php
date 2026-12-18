<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Test\TestCase\Legacy3;

use BcDbMigrator\Controller\Component\BcDbMigratorComponent;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;

/**
 * 3 系のテスト用データ（tests/Fixture/Legacy3/backup）を変換用の接続（bc_old_）に読み込む
 *
 * BcTestCase のサブクラスで使う。基底の _setUp() のうち、旧側の表の作成と CSV の読み込みだけを行う
 * （phinxlog の退避や bc_new_ の作成はしない。テスト用 DB の phinxlog を動かさないため）。
 */
trait Legacy3TestTrait
{
	/** 読み込みに使ったコンポーネント（接続の名前・接頭辞を参照するため） */
	protected ?BcDbMigratorComponent $legacy3Migrator = null;

	/**
	 * テスト用データを一時フォルダに写し、bc_old_ に読み込む
	 *
	 * @return string 一時フォルダのパス（末尾に / が付く）
	 */
	protected function loadLegacy3Backup(): string
	{
		$tmpPath = TMP . 'bc_db_migrator_legacy3' . DS;
		$this->removeLegacy3Dir($tmpPath);
		$this->copyLegacy3Dir(dirname(__DIR__, 2) . DS . 'Fixture' . DS . 'Legacy3' . DS . 'backup', rtrim($tmpPath, DS));

		$controller = new Controller(new ServerRequest());
		$migrator = new BcDbMigratorComponent(new ComponentRegistry($controller));
		// startup() は変換用の接続を設定する。前のテストの設定が残っていると重なって落ちるため先に外す
		$this->dropLegacy3Connections($migrator->newDbConfigKeyName, $migrator->oldDbConfigKeyName);
		$migrator->startup(new Event('Controller.startup', $controller));
		$migrator->coreFolder = 'baser';
		$migrator->encoding = 'SJIS';
		$this->legacy3Migrator = $migrator;

		$this->dropLegacy3OldTables();
		$oldDb = ConnectionManager::get($migrator->oldDbConfigKeyName);
		$this->execPrivateMethod($migrator, '_createTableBySchema', [$oldDb, $tmpPath . $migrator->coreFolder]);
		$this->execPrivateMethod($migrator, '_createTableBySchema', [$oldDb, $tmpPath . 'plugin']);

		// テスト中の AppTable::addPrefix() は、対象の接続ではなく BaserCore.App の接続の接頭辞を使う
		// （BcUtil::isTest() のときだけの分岐）。切り替えないと CSV がテスト用 DB の本体の表に入るため、
		// 読み込みの間だけ BaserCore.App を旧側の接続にする（基底の _createTableBySchema() と同じやり方）
		$appTable = TableRegistry::getTableLocator()->get('BaserCore.App');
		$currentDb = $appTable->getConnection();
		$appTable->setConnection($oldDb);
		try {
			$this->execPrivateMethod($migrator, '_loadCsv', [$oldDb, $tmpPath . $migrator->coreFolder]);
			$this->execPrivateMethod($migrator, '_loadCsv', [$oldDb, $tmpPath . 'plugin']);
		} finally {
			$appTable->setConnection($currentDb);
			// 読み込みで作られた表のクラス（Pages など）が旧側の表名を持ったまま残らないようにする
			TableRegistry::getTableLocator()->clear();
		}
		return $tmpPath;
	}

	/**
	 * bc_old_ の表を消す（tearDown で呼ぶ）
	 */
	protected function dropLegacy3Tables(): void
	{
		$this->dropLegacy3OldTables();
		$this->dropLegacy3Connections(
			$this->legacy3Migrator?->newDbConfigKeyName ?? 'bcNewDbMigrator',
			$this->legacy3Migrator?->oldDbConfigKeyName ?? 'bcOldDbMigrator'
		);
	}

	/**
	 * bc_old_ の表だけを消す（接続は残す）
	 */
	private function dropLegacy3OldTables(): void
	{
		$name = $this->legacy3Migrator?->oldDbConfigKeyName ?? 'bcOldDbMigrator';
		if (!in_array($name, ConnectionManager::configured(), true)) return;
		$db = ConnectionManager::get($name);
		$prefix = $db->config()['prefix'] ?? '';
		foreach($db->getSchemaCollection()->listTables() as $table) {
			if (str_starts_with($table, $prefix)) {
				$db->execute('DROP TABLE ' . $db->getDriver()->quoteIdentifier($table));
			}
		}
	}

	/**
	 * 変換用の接続の設定と別名を外す
	 *
	 * テストの仕組み（ConnectionHelper::addTestAliases()）は、設定済みの接続に test_<名前> への別名を付ける。
	 * 別名が残ると、次のテストで同じ名前の接続を作っても test_<名前>（存在しない）を探して落ちる。
	 */
	private function dropLegacy3Connections(string ...$names): void
	{
		foreach($names as $name) {
			ConnectionManager::dropAlias($name);
			ConnectionManager::drop($name);
		}
	}

	private function copyLegacy3Dir(string $from, string $to): void
	{
		if (!is_dir($to)) mkdir($to, 0777, true);
		foreach(scandir($from) as $file) {
			if ($file === '.' || $file === '..') continue;
			if (is_dir($from . DS . $file)) {
				$this->copyLegacy3Dir($from . DS . $file, $to . DS . $file);
			} else {
				copy($from . DS . $file, $to . DS . $file);
			}
		}
	}

	private function removeLegacy3Dir(string $dir): void
	{
		$dir = rtrim($dir, DS);
		if (!is_dir($dir)) return;
		foreach(scandir($dir) as $file) {
			if ($file === '.' || $file === '..') continue;
			if (is_dir($dir . DS . $file)) {
				$this->removeLegacy3Dir($dir . DS . $file);
			} else {
				unlink($dir . DS . $file);
			}
		}
		rmdir($dir);
	}
}
