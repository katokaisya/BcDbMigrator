<?php
/**
 * baserCMS 3 系のデータを、BcDbMigrator（5.4.x-legacy）で変換する zip に書き出すシェル
 *
 * 管理画面の「データメンテナンス」のバックアップ（ToolsController::_backupDb()）と同じ形
 * （直下に baser/ と plugin/、表ごとのスキーマと CSV）で書き出す。違いは次の 2 つだけ。
 *
 * - CSV を UTF-8 で書く（管理画面のバックアップは SJIS で、SJIS に無い文字が ? に化ける）
 * - プラグインの接続の表を、プラグインの一覧に載っているかにかかわらずすべて書く
 *   （サードパーティ製プラグインの表も、変換の報告の「移さなかった表」に載せるため）
 *
 * 置き場所：3 系のサイトの app/Console/Command/BcDbMigratorExportShell.php
 * 使い方（<root> は lib/ と app/ が並ぶフォルダ）：
 *   php <root>/lib/Cake/Console/cake.php -app <root>/app bc_db_migrator_export /path/to/output.zip
 *
 * baserCMS 3.0.9 以上（CakePHP 2）で動く。PHP 5.x でも動くように書いている。
 */

App::uses('BcAppShell', 'Console/Command');
App::uses('Simplezip', 'Vendor');
App::uses('Folder', 'Utility');

class BcDbMigratorExportShell extends BcAppShell {

/**
 * main
 */
	public function main() {
		if (empty($this->args[0])) {
			$this->error('出力する zip のパスを指定してください。', '例：php <root>/lib/Cake/Console/cake.php -app <root>/app bc_db_migrator_export /tmp/baser3_export.zip');
		}
		$output = $this->args[0];
		if (!preg_match('/\.zip$/', $output)) {
			$this->error('出力のパスは .zip で終わる名前にしてください。');
		}
		if (!is_dir(dirname($output)) || !is_writable(dirname($output))) {
			$this->error('出力先のフォルダが無いか、書き込めません：' . dirname($output));
		}

		set_time_limit(0);
		$tmpDir = TMP . 'bc_db_migrator_export' . DS;
		$this->_resetFolder($tmpDir);

		$this->out('コアの表を書き出します。');
		if (!$this->_writeTables('baser', $tmpDir . 'baser' . DS)) {
			$this->_resetFolder($tmpDir, false);
			$this->error('コアの表の書き出しに失敗しました。');
		}
		$this->out('プラグインの表を書き出します。');
		if (!$this->_writeTables('plugin', $tmpDir . 'plugin' . DS)) {
			$this->_resetFolder($tmpDir, false);
			$this->error('プラグインの表の書き出しに失敗しました。');
		}

		$Simplezip = new Simplezip();
		$Simplezip->addFolder($tmpDir);
		if (file_put_contents($output, $Simplezip->getZippedData()) === false) {
			$this->_resetFolder($tmpDir, false);
			$this->error('zip を書き込めませんでした：' . $output);
		}
		$this->_resetFolder($tmpDir, false);
		$this->out('<info>書き出しました：' . $output . '</info>');
		$this->out('BcDbMigrator では文字コードに UTF-8 を指定してください（コマンドは --encoding UTF-8）。');
	}

/**
 * 接続の表を、スキーマと UTF-8 の CSV に書き出す
 *
 * ToolsController::_writeBackup() と同じ選び方で、プラグインでの絞り込みだけを外している。
 *
 * @param string $configKeyName 接続の名前（baser / plugin）
 * @param string $path 書き出し先（末尾に / が付く）
 * @return bool
 */
	protected function _writeTables($configKeyName, $path) {
		$db = ConnectionManager::getDataSource($configKeyName);
		$db->cacheSources = false;
		$prefix = $db->config['prefix'];
		$pluginDbPrefix = Configure::read('BcEnv.pluginDbPrefix');
		$count = 0;
		foreach ($db->listSources() as $fullName) {
			if (!preg_match('/^' . preg_quote($prefix, '/') . '([^_].+)$/', $fullName, $matches)) {
				continue;
			}
			$table = $matches[1];
			// コアの接続では、プラグインの表（接頭辞が pg_ など）を除く。プラグインの接続で書くため
			if ($pluginDbPrefix && preg_match('/^' . preg_quote($pluginDbPrefix, '/') . '[^_].+$/', $table)) {
				continue;
			}
			$model = Inflector::classify(Inflector::singularize($table));
			// file を渡し、スキーマのファイル名を表の名前どおりにする（モデル名から戻すと名前が変わる表がある）
			// file を渡すと writeSchema() は model を配列に包まないので、こちらで配列にする（foreach の警告が出る）
			if (!$db->writeSchema(array('path' => $path, 'model' => array($model),'file' => $table . '.php', 'name' => Inflector::camelize($table)))) {
				$this->err('スキーマの書き出しに失敗しました：' . $table);
				return false;
			}
			if (!$db->writeCsv(array('path' => $path . $table . '.csv', 'encoding' => 'UTF-8'))) {
				$this->err('CSV の書き出しに失敗しました：' . $table);
				return false;
			}
			$count++;
		}
		$this->out('  ' . $count . ' 表');
		return true;
	}

/**
 * 作業用のフォルダを空にする
 *
 * @param string $dir
 * @param bool $create 作り直すか
 */
	protected function _resetFolder($dir, $create = true) {
		if (is_dir($dir)) {
			$Folder = new Folder($dir);
			$Folder->delete();
		}
		if ($create) {
			$Folder = new Folder();
			$Folder->create($dir . 'baser', 0777);
			$Folder->create($dir . 'plugin', 0777);
		}
	}

}
