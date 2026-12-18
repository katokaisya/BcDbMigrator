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
use BcDbMigrator\Legacy3\IdMap;
use BcDbMigrator\Legacy3\OldTables;

class OldTablesTest extends BcTestCase
{
	use Legacy3TestTrait;

	public function tearDown(): void
	{
		$this->dropLegacy3Tables();
		parent::tearDown();
	}

	public function testLegacyBackupIsLoaded()
	{
		$this->loadLegacy3Backup();
		$tables = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);

		$this->assertTrue($tables->has('page_categories'));
		$this->assertContains('contact_messages', $tables->names());
		$pages = $tables->rows('pages');
		$this->assertCount(5, $pages);
		$this->assertSame([1, 2, 3, 4, 5], array_map('intval', array_column($pages, 'id')));
		$this->assertSame('トップページ', $pages[0]['title']);
		$this->assertSame('<?php echo 1; ?>', $pages[2]['code']);
		$contact = $tables->rows('contact_messages');
		$this->assertCount(2, $contact);
		$this->assertSame('テスト一郎', $contact[0]['name']);
	}

	/**
	 * 3 系の mail_fields の rows は MySQL 8 の予約語。引用符で囲まないと CSV が 1 行も入らない
	 */
	public function testReservedWordColumnIsLoaded()
	{
		$this->loadLegacy3Backup();
		$tables = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		$fields = $tables->rows('mail_fields');
		$this->assertCount(4, $fields);
		$this->assertArrayHasKey('rows', $fields[0]);
	}

	public function testMissingTableGivesEmpty()
	{
		$this->loadLegacy3Backup();
		$tables = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		$this->assertFalse($tables->has('no_such_table'));
		$this->assertSame([], $tables->rows('no_such_table'));
	}

	public function testIdMapKeepsIdsByKind()
	{
		$map = new IdMap();
		$map->set('page', 3, 12);
		$map->set('folder', 3, 7);
		$map->set('mail', 'messages', 2);
		$this->assertSame(12, $map->get('page', 3));
		$this->assertSame(12, $map->get('page', '3'));
		$this->assertSame(7, $map->get('folder', 3));
		$this->assertSame(2, $map->get('mail', 'messages'));
		$this->assertNull($map->get('blog', 3));
		$this->assertSame([3 => 12], $map->all('page'));
		$this->assertSame([], $map->all('site'));
	}
}
