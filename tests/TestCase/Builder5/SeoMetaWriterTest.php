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
use BcDbMigrator\Builder5\SeoMetaWriter;
use Cake\Datasource\ConnectionManager;

class SeoMetaWriterTest extends BcTestCase
{
    public function testEmptyRowsAreSkipped()
    {
        $result = (new SeoMetaWriter())->rows([
            ['table_alias' => 'Sites', 'entity_id' => 1, 'description' => '', 'keywords' => ''],
            ['table_alias' => 'Contents', 'entity_id' => 5, 'description' => '説明', 'keywords' => ''],
        ]);
        $this->assertSame([
            ['table_alias' => 'Contents', 'entity_id' => 5, 'description' => '説明', 'keywords' => '', 'table_id' => 0],
        ], $result['rows']);
        $this->assertSame([], $result['truncated']);
    }

    public function testLongValuesAreTruncatedAndListed()
    {
        $long = str_repeat('あ', 300);
        $result = (new SeoMetaWriter())->rows([
            ['table_alias' => 'Sites', 'entity_id' => 1, 'description' => $long, 'keywords' => 'k'],
        ]);
        $this->assertSame(255, mb_strlen($result['rows'][0]['description']));
        $this->assertSame('k', $result['rows'][0]['keywords']);
        $this->assertSame([
            ['table_alias' => 'Sites', 'entity_id' => 1, 'column' => 'description', 'length' => 300],
        ], $result['truncated']);
    }

    /**
     * 移行先に seo_metas が無いときは、BcSeo のマイグレーションを流して作る
     * （5.2.x の BcDbMigrator5ComponentTest::test_prepareSeoMetas_create を移したもの）
     */
    public function testPrepareCreatesTableWhenMissing()
    {
        $this->dropSeoMetas();
        $this->assertFalse($this->hasSeoMetas());
        $this->assertTrue((new SeoMetaWriter())->prepare());
        $this->assertTrue($this->hasSeoMetas());
    }

    private function hasSeoMetas(): bool
    {
        $db = ConnectionManager::get('default');
        return in_array($db->config()['prefix'] . 'seo_metas', $db->getSchemaCollection()->listTables());
    }

    /**
     * seo_metas と BcSeo のマイグレーション履歴を消し、BcSeo を入れる前の状態にする
     *
     * 履歴を残したままだとマイグレーションが流れないため、両方消す。
     * テストの中で作り直すため、終了後も履歴と表は揃った状態に戻る。
     */
    private function dropSeoMetas(): void
    {
        $db = ConnectionManager::get('default');
        $prefix = $db->config()['prefix'];
        $tables = $db->getSchemaCollection()->listTables();
        if (in_array('bc_seo_phinxlog', $tables)) {
            $db->execute('DELETE FROM bc_seo_phinxlog');
        }
        $db->execute('DROP TABLE IF EXISTS ' . $prefix . 'seo_metas');
    }
}
