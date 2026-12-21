<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Test\TestCase\Controller\Component;

use BaserCore\TestSuite\BcTestCase;
use BcDbMigrator\Controller\Component\BcDbMigrator3Component;
use BcDbMigrator\Test\TestCase\Legacy3\Legacy3TestTrait;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\Http\ServerRequest;
use Cake\Utility\Inflector;

/**
 * 3 系のテスト用データ（tests/Fixture/Legacy3/backup）を通しで変換する
 */
class BcDbMigrator3ComponentTest extends BcTestCase
{
	use Legacy3TestTrait;

	private mixed $defaultFrontTheme = null;

	private string $tmpPath;

	private BcDbMigrator3Component $migrator;

	public function setUp(): void
	{
		$this->setUpWith('SJIS');
	}

	/**
	 * テスト用データを一時フォルダに写して変換する
	 *
	 * 変換は実際には 1 回ごとに別のリクエスト・プロセスで流れる。同じテストの中で流し直すときは、
	 * tearDown() のあとにこれを呼び、テストの間と同じ後片付けを挟む
	 *
	 * @param string $encoding 変換に渡す CSV の文字コード
	 * @param bool $toUtf8 写したあと CSV を UTF-8 に直す（3 系の書き出しスクリプトの zip を模す）
	 */
	private function setUpWith(string $encoding, bool $toUtf8 = false): void
	{
		parent::setUp();
		// 変換は 5 系の表に標準テーマの初期データを入れる。テスト用アプリには BcThemeSample が無いので BcFront を使う
		$this->defaultFrontTheme = Configure::read('BcApp.defaultFrontTheme');
		Configure::write('BcApp.defaultFrontTheme', 'BcFront');
		$this->tmpPath = TMP . 'dbmigrator' . DS;
		$this->removeLegacy3Dir($this->tmpPath);
		$this->copyLegacy3Dir(dirname(__DIR__, 3) . DS . 'Fixture' . DS . 'Legacy3' . DS . 'backup', rtrim($this->tmpPath, DS));
		if ($toUtf8) {
			foreach(glob($this->tmpPath . '{baser,plugin}' . DS . '*.csv', GLOB_BRACE) as $csv) {
				file_put_contents($csv, mb_convert_encoding(file_get_contents($csv), 'UTF-8', 'SJIS-win'));
			}
		}

		$controller = new class(new ServerRequest()) extends Controller {
			public $_tmpPath;
		};
		$controller->_tmpPath = $this->tmpPath;
		$this->migrator = new BcDbMigrator3Component(new ComponentRegistry($controller));
		$this->dropLegacy3Connections($this->migrator->newDbConfigKeyName, $this->migrator->oldDbConfigKeyName);
		$this->migrator->startup(new Event('Controller.startup', $controller));
		$this->assertTrue($this->migrator->migrate($encoding), $this->migrateLog());
	}

	/**
	 * 出力のファイルの一覧と CSV の中身（users の password の列は除く）
	 */
	private function outputSnapshot(): array
	{
		$snapshot = [];
		$base = strlen($this->tmpPath);
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->tmpPath, \FilesystemIterator::SKIP_DOTS));
		foreach($iterator as $file) {
			$path = substr($file->getPathname(), $base);
			// 変換元（baser/・plugin/）は入力なので比べない
			if (str_starts_with($path, 'baser' . DS) || str_starts_with($path, 'plugin' . DS)) continue;
			if (!str_ends_with($path, '.csv')) {
				$snapshot[$path] = true;
				continue;
			}
			$rows = [];
			$fp = fopen($file->getPathname(), 'r');
			$head = fgetcsv($fp, null, ',', '"', '\\');
			$passwordIndex = $path === 'users.csv' ? array_search('password', $head, true) : false;
			$rows[] = $head;
			while(($row = fgetcsv($fp, null, ',', '"', '\\')) !== false) {
				if ($passwordIndex !== false) unset($row[$passwordIndex]);
				$rows[] = $row;
			}
			fclose($fp);
			$snapshot[$path] = $rows;
		}
		ksort($snapshot);
		return $snapshot;
	}

	public function testRunningTwiceGivesSameOutput()
	{
		$first = $this->outputSnapshot();
		$this->tearDown();
		$this->setUpWith('SJIS');
		$second = $this->outputSnapshot();
		$this->assertSame(array_keys($first), array_keys($second));
		foreach($first as $path => $content) {
			$this->assertSame($content, $second[$path], $path);
		}
	}

	public function testUtf8ExportIsAccepted()
	{
		$this->tearDown();
		$this->setUpWith('UTF-8', true);
		$section = $this->section('文字が欠けた可能性');
		preg_match_all('/^\| [a-z0-9_]+ \| \S+ \| \S+ \|$/m', $section, $matches);
		$this->assertSame(['| pages | 5 | contents |'], $matches[0]);

		$pages = file_get_contents($this->tmpPath . 'pages.csv');
		$this->assertStringContainsString('トップの本文', $pages);
		$this->assertStringContainsString('会社?概要の本文', $pages);
		$this->assertStringContainsString('トップページ', file_get_contents($this->tmpPath . 'contents.csv'));
	}

	public function tearDown(): void
	{
		// 変換が途中で落ちても、テスト用 DB の phinxlog を戻す
		$this->migrator->restorePhinxlog();
		$this->dropLegacy3Connections($this->migrator->newDbConfigKeyName, $this->migrator->oldDbConfigKeyName);
		$this->removeLegacy3Dir($this->tmpPath);
		Configure::write('BcApp.defaultFrontTheme', $this->defaultFrontTheme);
		parent::tearDown();
	}

	public function testOutputContainsOnlyWrittenTables()
	{
		$csvs = array_map(fn($f) => basename($f, '.csv'), glob($this->tmpPath . '*.csv'));
		sort($csvs);
		$written = $this->writtenTables();
		sort($written);
		$this->assertSame($written, $csvs);

		// 5 系に無い表の CSV と、3 系の版の contents（検索インデックス）が残っていない
		$this->assertFileDoesNotExist($this->tmpPath . 'menus.csv');
		$this->assertFileDoesNotExist($this->tmpPath . 'feed_configs.csv');
		$this->assertFileDoesNotExist($this->tmpPath . 'plugin_contents.csv');
		$this->assertStringContainsString('"site_root"', $this->firstLine($this->tmpPath . 'contents.csv'));
		foreach($csvs as $table) {
			$this->assertFileExists($this->tmpPath . Inflector::camelize($table) . 'Schema.php', $table);
		}
		// 3 系の表のスキーマが残っていない（復元で 5 系に無い表ができないように）
		$this->assertFileDoesNotExist($this->tmpPath . 'MenusSchema.php');
		$this->assertFileDoesNotExist($this->tmpPath . 'FeedConfigsSchema.php');
		$this->assertFileDoesNotExist($this->tmpPath . 'ContactMessagesSchema.php');

		$skipped = $this->section('移さなかった表');
		foreach(['contents', 'menus', 'plugin_contents', 'feed_configs', 'dblogs'] as $table) {
			$this->assertMatchesRegularExpression('/^\| ' . $table . ' \| .+ \|$/m', $skipped, $table);
		}
		$this->assertStringContainsString('検索インデックス', $skipped);
		$this->assertStringContainsString('Feed', $skipped);
		$this->assertStringNotContainsString('| pages |', $skipped);
		$this->assertStringNotContainsString('| contact_messages |', $skipped);
	}

	public function testQuestionMarksAreReportedAsPossiblyLost()
	{
		$section = $this->section('文字が欠けた可能性');
		$this->assertMatchesRegularExpression('/^\| pages \| 5 \| contents \|$/m', $section);
		// コード欄の PHP の開始・終了のタグは欠けた文字として扱わない
		$this->assertStringNotContainsString('| pages | 3 |', $section);
	}

	public function testReportIsInMigrationFolder()
	{
		$dir = $this->tmpPath . '_migration' . DS;
		$this->assertFileExists($dir . 'MIGRATION_REPORT.md');
		$this->assertFileExists($dir . 'file_moves.json');
		$this->assertFileExists($dir . 'templates' . DS . 'Pages' . DS . 'migrated_page_3.php');
		$this->assertStringContainsString('| pages | ', $this->section('件数'));
		$this->assertMatchesRegularExpression('/^\| mail_message_\d+ \| 2 \| 2 \|$/m', $this->section('件数'));
	}

	/**
	 * 報告の「件数」に載った表
	 */
	private function writtenTables(): array
	{
		preg_match_all('/^\| ([a-z0-9_]+) \| \d+ \| \d+ \|$/m', $this->section('件数'), $matches);
		return $matches[1];
	}

	private function section(string $heading): string
	{
		$md = file_get_contents($this->tmpPath . '_migration' . DS . 'MIGRATION_REPORT.md');
		$this->assertMatchesRegularExpression('/^## ' . $heading . '$/m', $md);
		foreach(explode("\n## ", $md) as $part) {
			if (str_starts_with($part, $heading . "\n")) return $part;
		}
		return '';
	}

	private function firstLine(string $file): string
	{
		$fp = fopen($file, 'r');
		$line = (string)fgets($fp);
		fclose($fp);
		return $line;
	}

	private function migrateLog(): string
	{
		return file_exists(LOGS . 'migrate_db.log') ? (string)file_get_contents(LOGS . 'migrate_db.log') : '';
	}
}
