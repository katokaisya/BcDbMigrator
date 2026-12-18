<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Test\TestCase\Command;

use BaserCore\TestSuite\BcTestCase;
use BcDbMigrator\Command\BcDbMigratorCommand;
use BcDbMigrator\Test\TestCase\Legacy3\Legacy3TestTrait;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use ZipArchive;

/**
 * BcDbMigratorCommand のテスト
 *
 * ConsoleIntegrationTestTrait::exec() ではなく、コマンドを直接 run() する（BcAddonMigrator と同じ）。
 */
class BcDbMigratorCommandTest extends BcTestCase
{
	use Legacy3TestTrait;

	private mixed $defaultFrontTheme = null;

	private string $work;

	private StubConsoleOutput $out;

	private StubConsoleOutput $err;

	public function setUp(): void
	{
		parent::setUp();
		// 変換は 5 系の表に標準テーマの初期データを入れる。テスト用アプリには BcThemeSample が無いので BcFront を使う
		$this->defaultFrontTheme = Configure::read('BcApp.defaultFrontTheme');
		Configure::write('BcApp.defaultFrontTheme', 'BcFront');
		$this->work = TMP . 'bc_db_migrator_command';
		$this->removeLegacy3Dir($this->work);
		mkdir($this->work, 0777, true);
		$this->cleanOutputs();
		$this->dropLegacy3Connections('bcNewDbMigrator', 'bcOldDbMigrator');
	}

	public function tearDown(): void
	{
		$this->dropLegacy3Connections('bcNewDbMigrator', 'bcOldDbMigrator');
		$this->removeLegacy3Dir($this->work);
		$this->cleanOutputs();
		Configure::write('BcApp.defaultFrontTheme', $this->defaultFrontTheme);
		parent::tearDown();
	}

	public function testFourSeriesIsRejected()
	{
		$zip = $this->makeZip(['core/users.csv' => '"id"', 'plugin/blog_posts.csv' => '"id"']);
		$this->assertSame(1, $this->runCommand([$zip]));
		$this->assertStringContainsString('4系のバックアップは 5.2.x ブランチの BcDbMigrator を使用してください。', $this->consoleText());
	}

	public function testUnknownBackupIsRejected()
	{
		$zip = $this->makeZip(['plugin/blog_posts.csv' => '"id"']);
		$this->assertSame(1, $this->runCommand([$zip]));
	}

	public function testEncodingDefaultsToSjisForThree()
	{
		$this->assertSame(0, $this->runCommand([$this->makeFixtureZip()]), $this->consoleText());
		$output = $this->extractOutput();
		$this->assertStringContainsString('会社?概要の本文', file_get_contents($output . DS . 'pages.csv'));
		$this->assertStringContainsString('お知らせ', file_get_contents($output . DS . 'contents.csv'));
		$this->assertFileExists($output . DS . '_migration' . DS . 'MIGRATION_REPORT.md');
		$this->assertStringContainsString('パスワード', $this->consoleText());
	}

	public function testThemePagesDiffIsReported()
	{
		$theme = $this->work . DS . 'theme';
		mkdir($theme . DS . 'Pages' . DS . 'senior' . DS . 'care', 0777, true);
		mkdir($theme . DS . 'Pages' . DS . 'templates', 0777, true);
		// 3 系の Page::addBaserPageTag() の書き出し形式（管理用のタグ、空行、本文）
		$tag = fn($title, $code = '') => implode("\n", array_filter([
			'<!-- BaserPageTagBegin -->',
			"<?php \$this->BcBaser->setTitle('" . $title . "') ?>",
			"<?php \$this->BcBaser->setDescription('') ?>",
			'<?php $this->BcBaser->setPageEditLink(1) ?>',
			$code,
			'<!-- BaserPageTagEnd -->',
		])) . "\n\n";
		file_put_contents($theme . DS . 'Pages' . DS . 'index.php', $tag('トップページ') . '<p>トップの本文</p>');
		file_put_contents($theme . DS . 'Pages' . DS . 'senior' . DS . 'care' . DS . 'flow.php', $tag('介護の流れ', '<?php echo 1; ?>') . "<p>流れの本文</p>\n");
		file_put_contents($theme . DS . 'Pages' . DS . 'about.php', $tag('会社概要') . '<p>テーマだけで直した本文</p>');
		file_put_contents($theme . DS . 'Pages' . DS . 'old_page.php', $tag('昔のページ') . '<p>古い</p>');
		file_put_contents($theme . DS . 'Pages' . DS . 'templates' . DS . 'default.php', '<?php echo $this->BcPage->content() ?>');

		$this->assertSame(0, $this->runCommand([$this->makeFixtureZip(), '--theme', $theme]), $this->consoleText());
		$report = file_get_contents($this->extractOutput() . DS . '_migration' . DS . 'MIGRATION_REPORT.md');
		$this->assertMatchesRegularExpression('/^- .*Pages\/old_page\.php.*DB に無い/m', $report);
		$this->assertMatchesRegularExpression('/^- .*Pages\/about\.php.*\/about.*違う/m', $report);
		$this->assertStringNotContainsString('Pages/index.php', $report);
		$this->assertStringNotContainsString('Pages/senior/care/flow.php', $report);
		$this->assertStringNotContainsString('templates/default.php', $report);
	}

	private function runCommand(array $argv): ?int
	{
		$this->out = new StubConsoleOutput();
		$this->err = new StubConsoleOutput();
		$io = new ConsoleIo($this->out, $this->err, new StubConsoleInput([]));
		try {
			return (new BcDbMigratorCommand())->run($argv, $io);
		} finally {
			// コマンドが作った変換用の接続を外す（次のテストで作り直せるように）
			foreach(['bcNewDbMigrator', 'bcOldDbMigrator'] as $name) {
				if (in_array($name, ConnectionManager::configured(), true)) {
					$this->dropLegacy3Connections($name);
				}
			}
		}
	}

	private function consoleText(): string
	{
		return implode("\n", array_merge($this->out->messages(), $this->err->messages()));
	}

	/**
	 * 3 系のテスト用データを、管理画面のバックアップと同じ形の zip にする
	 */
	private function makeFixtureZip(): string
	{
		$source = dirname(__DIR__, 2) . DS . 'Fixture' . DS . 'Legacy3' . DS . 'backup';
		$files = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS)
		);
		foreach($iterator as $file) {
			$files[substr($file->getPathname(), strlen($source) + 1)] = file_get_contents($file->getPathname());
		}
		return $this->makeZip($files);
	}

	private function makeZip(array $files): string
	{
		$zipPath = $this->work . DS . 'backup_' . count(glob($this->work . DS . '*.zip')) . '.zip';
		$zip = new ZipArchive();
		$zip->open($zipPath, ZipArchive::CREATE);
		foreach($files as $name => $contents) {
			$zip->addFromString($name, $contents);
		}
		$zip->close();
		return $zipPath;
	}

	/**
	 * コマンドが表示した出力 zip を展開する
	 */
	private function extractOutput(): string
	{
		$this->assertMatchesRegularExpression('/: (\S+\.zip)$/m', $this->consoleText());
		preg_match('/: (\S+\.zip)$/m', $this->consoleText(), $matches);
		$dir = $this->work . DS . 'output';
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($matches[1]) === true);
		$zip->extractTo($dir);
		$zip->close();
		return $dir;
	}

	private function cleanOutputs(): void
	{
		foreach(glob(TMP . 'baserbackup_*.zip') as $file) unlink($file);
	}
}
