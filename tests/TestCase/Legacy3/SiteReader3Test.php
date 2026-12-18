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

use BaserCore\TestSuite\BcTestCase;
use BcDbMigrator\Builder5\ContentTreeBuilder;
use BcDbMigrator\Builder5\MigrationReport;
use BcDbMigrator\Legacy3\IdMap;
use BcDbMigrator\Legacy3\OldTables;
use BcDbMigrator\Legacy3\SiteReader3;
use Cake\Datasource\ConnectionManager;

class SiteReader3Test extends BcTestCase
{
	use Legacy3TestTrait;

	private string $migrationDir;

	private IdMap $map;

	private MigrationReport $report;

	public function setUp(): void
	{
		parent::setUp();
		$this->migrationDir = TMP . 'bc_db_migrator_site_reader' . DS . '_migration';
		$this->removeLegacy3Dir(dirname($this->migrationDir));
		$this->loadLegacy3Backup();
		$this->map = new IdMap();
		$this->report = new MigrationReport();
	}

	public function tearDown(): void
	{
		$this->dropLegacy3Tables();
		$this->removeLegacy3Dir(dirname($this->migrationDir));
		parent::tearDown();
	}

	public function testFoldersAndPagesKeepHierarchy()
	{
		$result = $this->read();
		$contents = $this->byId(ContentTreeBuilder::build($result['contents']));
		$flow = $contents[$this->map->get('page', 3)];
		$this->assertSame('Page', $flow['type']);
		$this->assertSame('/senior/care/flow', $flow['url']);
		$care = $contents[$flow['parent_id']];
		$this->assertSame('care', $care['name']);
		$this->assertSame('ContentFolder', $care['type']);
		$senior = $contents[$care['parent_id']];
		$this->assertSame('senior', $senior['name']);
		$this->assertSame(1, $senior['parent_id']);
		$this->assertSame($this->map->get('folder', 4), $care['id']);
		// フォルダの中のページのテンプレートは、カテゴリの content_template を引き継ぐ
		$this->assertContains($care['entity_id'], array_column($result['content_folders'], 'id'));
	}

	public function testPublishEndIsNotPublishBegin()
	{
		$contents = $this->byId($this->read()['contents']);
		$seniorIndex = $contents[$this->map->get('page', 2)];
		$this->assertSame('2020-04-01 10:00:00', $this->dateString($seniorIndex['self_publish_begin']));
		$this->assertSame('2030-03-31 23:59:59', $this->dateString($seniorIndex['self_publish_end']));
		$this->assertSame('2030-03-31 23:59:59', $this->dateString($seniorIndex['publish_end']));
	}

	public function testUnusedMobileCategoriesAreNotMigrated()
	{
		$result = $this->read();
		$this->assertCount(1, $result['sites']);
		$this->assertSame(1, $result['sites'][0]['id']);
		$this->assertSame('テストサイト', $result['sites'][0]['title']);
		$names = array_column($result['contents'], 'name');
		$this->assertNotContains('mobile', $names);
		$this->assertNotContains('smartphone', $names);
		$this->assertNull($this->map->get('folder', 1));
		$this->assertNull($this->map->get('folder', 2));
		$md = $this->writeReport();
		$this->assertStringContainsString('mobile', $md);
		$this->assertStringContainsString('smartphone', $md);
		$this->assertStringContainsString('使っていないため移しませんでした', $md);
	}

	public function testMobileSiteIsCreatedWhenEnabledAndUsed()
	{
		$db = ConnectionManager::get($this->legacy3Migrator->oldDbConfigKeyName);
		$prefix = $db->config()['prefix'];
		$db->execute("UPDATE {$prefix}site_configs SET value = '1' WHERE name = 'smartphone'");
		$db->execute("INSERT INTO {$prefix}pages (id, sort, name, title, contents, page_category_id, status, url, author_id, exclude_search, unlinked_mobile, unlinked_smartphone, created, modified) VALUES (6, 6, 'sp_page', 'スマホのページ', '<p>スマホ</p>', 2, 1, '/smartphone/sp_page', 1, 0, 0, 0, '2020-01-01 00:00:00', '2020-01-01 00:00:00')");

		$result = $this->read();
		$this->assertCount(2, $result['sites']);
		$sub = $result['sites'][1];
		$this->assertSame('s', $sub['alias']);
		$this->assertSame('smartphone', $sub['device']);
		$this->assertSame(1, $sub['main_site_id']);
		$this->assertSame($sub['id'], $this->map->get('site', 2));

		$contents = $this->byId(ContentTreeBuilder::build($result['contents']));
		$page = $contents[$this->map->get('page', 6)];
		$this->assertSame($sub['id'], $page['site_id']);
		$this->assertSame('/s/sp_page', $page['url']);
		$root = $contents[$page['parent_id']];
		$this->assertTrue((bool)$root['site_root']);
		$this->assertSame($sub['id'], $root['site_id']);
		// mobile は有効でないので、引き続き移さない
		$this->assertNull($this->map->get('folder', 1));
	}

	public function testPhpCodeBecomesTemplate()
	{
		$result = $this->read();
		$pages = $this->byId($result['pages']);
		$this->assertSame('migrated_page_3', $pages[3]['page_template']);
		$template = $this->migrationDir . DS . 'templates' . DS . 'Pages' . DS . 'migrated_page_3.php';
		$this->assertFileExists($template);
		$body = file_get_contents($template);
		$this->assertStringContainsString('<?php echo 1; ?>', $body);
		$this->assertStringContainsString('$page->contents', $body);
		$this->assertArrayNotHasKey('code', $pages[3]);
		$md = $this->writeReport();
		$this->assertStringContainsString('/senior/care/flow', $md);
		$this->assertStringContainsString('テンプレート migrated_page_3', $md);
	}

	public function testScriptCodeAlsoBecomesTemplate()
	{
		$result = $this->read();
		$pages = $this->byId($result['pages']);
		$this->assertSame('migrated_page_4', $pages[4]['page_template']);
		$this->assertSame('<p>アクセスの本文</p>', $pages[4]['contents']);
		$body = file_get_contents($this->migrationDir . DS . 'templates' . DS . 'Pages' . DS . 'migrated_page_4.php');
		$this->assertStringContainsString('<script>console.log("access");</script>', $body);
		// 3 系はコード欄を本文の前に出していた（Page::addBaserPageTag()）
		$this->assertLessThan(strpos($body, '$page->contents'), strpos($body, '<script>'));
		// コード欄が空のページは標準のテンプレートのまま
		$this->assertSame('', $pages[1]['page_template']);
		$this->assertFileDoesNotExist($this->migrationDir . DS . 'templates' . DS . 'Pages' . DS . 'migrated_page_1.php');
		$md = $this->writeReport();
		$this->assertStringContainsString('/access', $md);
		$this->assertStringContainsString('テンプレート migrated_page_4', $md);
	}

	private function read(): array
	{
		$old = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		return (new SiteReader3())->read($old, $this->map, $this->report, $this->migrationDir);
	}

	private function writeReport(): string
	{
		$dir = dirname($this->migrationDir) . DS . 'report';
		$this->report->write($dir);
		return file_get_contents($dir . DS . 'MIGRATION_REPORT.md');
	}

	private function byId(array $rows): array
	{
		return array_column($rows, null, 'id');
	}

	private function dateString($value): ?string
	{
		if ($value === null) return null;
		return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string)$value;
	}
}
