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
use BcDbMigrator\Builder5\MailMessageTableBuilder;
use Cake\Datasource\ConnectionManager;

class MailMessageTableBuilderTest extends BcTestCase
{
    private const CONNECTION = 'bcNewDbMigratorTest';

    private string $schemaPath;

    public function setUp(): void
    {
        parent::setUp();
        $config = ConnectionManager::getConfig('test');
        $config['prefix'] = 'bc_new_' . ($config['prefix'] ?? '');
        ConnectionManager::drop(self::CONNECTION);
        ConnectionManager::setConfig(self::CONNECTION, $config);
        $this->schemaPath = TMP . 'bc_db_migrator_mail_message_test';
        $this->removeDir($this->schemaPath);
    }

    public function tearDown(): void
    {
        $prefix = ConnectionManager::get(self::CONNECTION)->config()['prefix'];
        ConnectionManager::get(self::CONNECTION)->execute('DROP TABLE IF EXISTS ' . $prefix . 'mail_message_3');
        ConnectionManager::drop(self::CONNECTION);
        $this->removeDir($this->schemaPath);
        parent::tearDown();
    }

    public function testTableIsRebuiltFromFields()
    {
        $builder = new MailMessageTableBuilder();
        $written = $builder->build(self::CONNECTION, 3, ['name', 'email', 'id'], [
            ['id' => 1, 'name' => 'a', 'email' => 'a@example.com', 'created' => '2020-01-01 00:00:00', 'modified' => '2020-01-01 00:00:00'],
            ['id' => 2, 'name' => 'b', 'email' => 'b@example.com', 'created' => '2020-01-02 00:00:00', 'modified' => '2020-01-02 00:00:00'],
        ], $this->schemaPath);

        $this->assertSame(2, $written);
        $db = ConnectionManager::get(self::CONNECTION);
        $prefix = $db->config()['prefix'];
        $columns = $db->getSchemaCollection()->describe($prefix . 'mail_message_3')->columns();
        $this->assertSame(['id', 'modified', 'created', 'name', 'email'], $columns);
        $count = $db->execute('SELECT COUNT(*) AS c FROM ' . $prefix . 'mail_message_3')->fetch('assoc')['c'];
        $this->assertEquals(2, $count);
        $this->assertFileExists($this->schemaPath . DS . 'MailMessage3Schema.php');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach(scandir($dir) as $file) {
            if ($file === '.' || $file === '..') continue;
            unlink($dir . DS . $file);
        }
        rmdir($dir);
    }
}
