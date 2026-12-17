<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Test\TestCase\Builder5;

use BaserCore\TestSuite\BcTestCase;
use BcDbMigrator\Builder5\NewTableWriter;
use Cake\Datasource\ConnectionManager;

class NewTableWriterTest extends BcTestCase
{
    private const CONNECTION = 'bcNewDbMigratorTest';

    public function setUp(): void
    {
        parent::setUp();
        $config = ConnectionManager::getConfig('test');
        $config['prefix'] = 'bc_new_' . ($config['prefix'] ?? '');
        ConnectionManager::drop(self::CONNECTION);
        ConnectionManager::setConfig(self::CONNECTION, $config);
        $prefix = ConnectionManager::get('test')->config()['prefix'] ?? '';
        $db = ConnectionManager::get('test');
        $db->execute('DROP TABLE IF EXISTS bc_new_' . $prefix . 'user_groups');
        $db->execute('CREATE TABLE bc_new_' . $prefix . 'user_groups LIKE ' . $prefix . 'user_groups');
    }

    public function tearDown(): void
    {
        $prefix = ConnectionManager::get('test')->config()['prefix'] ?? '';
        ConnectionManager::get('test')->execute('DROP TABLE IF EXISTS bc_new_' . $prefix . 'user_groups');
        ConnectionManager::drop(self::CONNECTION);
        parent::tearDown();
    }

    public function testUnknownColumnsAreDroppedAndReported()
    {
        $writer = new NewTableWriter(self::CONNECTION);
        $result = $writer->write('user_groups', [['id' => 9, 'name' => 'a', 'title' => 'A', 'no_such' => 1]]);
        $this->assertSame(1, $result['written']);
        $this->assertSame(['no_such'], $result['droppedColumns']);
        $prefix = ConnectionManager::get(self::CONNECTION)->config()['prefix'];
        $row = ConnectionManager::get(self::CONNECTION)->execute('SELECT * FROM ' . $prefix . 'user_groups')->fetch('assoc');
        $this->assertSame('a', $row['name']);
    }

    public function testWriteTruncatesFirst()
    {
        $writer = new NewTableWriter(self::CONNECTION);
        $writer->write('user_groups', [['id' => 9, 'name' => 'a', 'title' => 'A']]);
        $writer->write('user_groups', [['id' => 9, 'name' => 'a', 'title' => 'A']]);
        $prefix = ConnectionManager::get(self::CONNECTION)->config()['prefix'];
        $count = ConnectionManager::get(self::CONNECTION)->execute('SELECT COUNT(*) AS c FROM ' . $prefix . 'user_groups')->fetch('assoc')['c'];
        $this->assertEquals(1, $count);
    }
}
