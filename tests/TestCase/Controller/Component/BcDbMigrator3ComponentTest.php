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
		parent::setUp();
		// 変換は 5 系の表に標準テーマの初期データを入れる。テスト用アプリには BcThemeSample が無いので BcFront を使う
		$this->defaultFrontTheme = Configure::read('BcApp.defaultFrontTheme');
		Configure::write('BcApp.defaultFrontTheme', 'BcFront');
		$this->tmpPath = TMP . 'dbmigrator' . DS;
		$this->removeLegacy3Dir($this->tmpPath);
		$this->copyLegacy3Dir(dirname(__DIR__, 3) . DS . 'Fixture' . DS . 'Legacy3' . DS . 'backup', rtrim($this->tmpPath, DS));

		$controller = new class(new ServerRequest()) extends Controller {
			public $_tmpPath;
		};
		$controller->_tmpPath = $this->tmpPath;
		$this->migrator = new BcDbMigrator3Component(new ComponentRegistry($controller));
		$this->dropLegacy3Connections($this->migrator->newDbConfigKeyName, $this->migrator->oldDbConfigKeyName);
		$this->migrator->startup(new Event('Controller.startup', $controller));
		$this->assertTrue($this->migrator->migrate('SJIS'), $this->migrateLog());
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
