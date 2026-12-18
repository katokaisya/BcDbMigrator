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
use BcDbMigrator\Builder5\MigrationReport;
use BcDbMigrator\Legacy3\BlogMailReader3;
use BcDbMigrator\Legacy3\IdMap;
use BcDbMigrator\Legacy3\OldTables;
use BcDbMigrator\Legacy3\SiteReader3;
use Cake\Datasource\ConnectionManager;

class BlogMailReader3Test extends BcTestCase
{
	use Legacy3TestTrait;

	private IdMap $map;

	private MigrationReport $report;

	private string $workDir;

	public function setUp(): void
	{
		parent::setUp();
		$this->workDir = TMP . 'bc_db_migrator_blog_mail';
		$this->removeLegacy3Dir($this->workDir);
		$this->loadLegacy3Backup();
		$this->map = new IdMap();
		$this->report = new MigrationReport();
	}

	public function tearDown(): void
	{
		$this->dropLegacy3Tables();
		$this->removeLegacy3Dir($this->workDir);
		parent::tearDown();
	}

	public function testBlogPostsUsePostedAndTitle()
	{
		$posts = array_column($this->read()['blog_posts'], null, 'id');
		$this->assertSame('2020-02-01 09:00:00', (string)$posts[1]['posted']);
		$this->assertSame('最初の記事', $posts[1]['title']);
		$this->assertSame('00000001_eye_catch.jpg', $posts[1]['eye_catch']);
		$this->assertSame('二つ目の記事', $posts[2]['title']);
		// 3 系の null は ''（文字の列）
		$this->assertSame('', $posts[2]['detail']);
		$this->assertArrayNotHasKey('posts_date', $posts[1]);
	}

	public function testPostedFallsBackToCreated()
	{
		$db = ConnectionManager::get($this->legacy3Migrator->oldDbConfigKeyName);
		$prefix = $db->config()['prefix'];
		$db->execute("UPDATE {$prefix}blog_posts SET posts_date = NULL WHERE id = 2");
		$posts = array_column($this->read()['blog_posts'], null, 'id');
		$this->assertSame('2020-01-01 00:00:00', (string)$posts[2]['posted']);
	}

	public function testBlogKeepsIdForFilePaths()
	{
		$result = $this->read();
		$this->assertSame([1], array_map('intval', array_column($result['blog_contents'], 'id')));
		$contents = array_column($result['contents'], null, 'id');
		$blogContent = $contents[$this->map->get('blog', 1)];
		$this->assertSame('BcBlog', $blogContent['plugin']);
		$this->assertSame('BlogContent', $blogContent['type']);
		$this->assertSame(1, $blogContent['entity_id']);
		$this->assertSame('news', $blogContent['name']);
		$this->assertSame(1, $blogContent['parent_id']);

		$this->report->write($this->workDir);
		$moves = json_decode(file_get_contents($this->workDir . DS . 'file_moves.json'), true);
		$this->assertContains(['from' => 'files/blog/news/', 'to' => 'files/blog/1/'], $moves);
		$this->assertContains(['from' => 'files/mail/limited/contact/', 'to' => 'files/mail/limited/1/'], $moves);
		$this->assertContains(['from' => 'files/mail/limited/messages/', 'to' => 'files/mail/limited/2/'], $moves);
	}

	public function testDefaultAndNamedMessageTablesAreRenamed()
	{
		$messages = $this->read()['mail_messages'];
		$this->assertCount(2, $messages[1]['rows']);
		$this->assertCount(1, $messages[2]['rows']);
		$this->assertSame(['name', 'email'], $messages[1]['fields']);
		$this->assertSame('テスト一郎', $messages[1]['rows'][0]['name']);
		$this->assertSame('テスト三郎', $messages[2]['rows'][0]['name']);
	}

	public function testMessageTableWithoutMailIsSkipped()
	{
		$db = ConnectionManager::get($this->legacy3Migrator->oldDbConfigKeyName);
		$prefix = $db->config()['prefix'];
		$db->execute("CREATE TABLE {$prefix}old_form_messages (id INT PRIMARY KEY, created DATETIME NULL, modified DATETIME NULL)");
		$messages = $this->read()['mail_messages'];
		$this->assertSame([1, 2], array_keys($messages));
		$this->report->write($this->workDir);
		$md = file_get_contents($this->workDir . DS . 'MIGRATION_REPORT.md');
		$this->assertStringContainsString('old_form_messages', $md);
	}

	public function testMailFieldsAreConverted()
	{
		$fields = array_column($this->read()['mail_fields'], null, 'id');
		$this->assertArrayNotHasKey('rows', $fields[1]);
		$this->assertArrayHasKey('text_rows', $fields[1]);
		$this->assertArrayNotHasKey('separator', $fields[1]);
		$this->assertSame(1, $fields[1]['valid']);
		$this->assertSame('VALID_EMAIL', $fields[2]['valid_ex']);
	}

	public function testContentIdsFollowSiteContents()
	{
		$old = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		$site = (new SiteReader3())->read($old, $this->map, $this->report, $this->workDir . DS . '_migration');
		$result = (new BlogMailReader3())->read($old, $this->map, $this->report);
		$siteIds = array_column($site['contents'], 'id');
		$ids = array_column($result['contents'], 'id');
		$this->assertSame([], array_intersect($siteIds, $ids));
		$this->assertSame(max($siteIds) + 1, min($ids));
	}

	private function read(): array
	{
		$old = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		return (new BlogMailReader3())->read($old, $this->map, $this->report);
	}
}
