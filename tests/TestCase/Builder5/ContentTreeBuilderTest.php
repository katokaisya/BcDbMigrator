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
use BcDbMigrator\Builder5\ContentTreeBuilder;
use Cake\Utility\Hash;

class ContentTreeBuilderTest extends BcTestCase
{
    public function testUrlsAndNestedSets()
    {
        $rows = ContentTreeBuilder::build([
            ['id' => 1, 'parent_id' => null, 'site_id' => 1, 'name' => '', 'type' => 'ContentFolder', 'site_root' => true],
            ['id' => 2, 'parent_id' => 1, 'site_id' => 1, 'name' => 'senior', 'type' => 'ContentFolder', 'site_root' => false],
            ['id' => 3, 'parent_id' => 2, 'site_id' => 1, 'name' => 'index', 'type' => 'Page', 'site_root' => false],
            ['id' => 4, 'parent_id' => 1, 'site_id' => 1, 'name' => 'news', 'type' => 'BlogContent', 'site_root' => false],
        ]);
        $byId = Hash::combine($rows, '{n}.id', '{n}');
        $this->assertSame('/', $byId[1]['url']);
        $this->assertSame('/senior/', $byId[2]['url']);
        $this->assertSame('/senior/index', $byId[3]['url']);
        $this->assertSame('/news/', $byId[4]['url']);
        $this->assertSame([1, 8, 0], [$byId[1]['lft'], $byId[1]['rght'], $byId[1]['level']]);
        $this->assertSame([2, 5, 1], [$byId[2]['lft'], $byId[2]['rght'], $byId[2]['level']]);
        $this->assertSame([3, 4, 2], [$byId[3]['lft'], $byId[3]['rght'], $byId[3]['level']]);
        $this->assertSame([6, 7, 1], [$byId[4]['lft'], $byId[4]['rght'], $byId[4]['level']]);
    }

    public function testSubSiteRootUsesAlias()
    {
        $rows = ContentTreeBuilder::build([
            ['id' => 1, 'parent_id' => null, 'site_id' => 1, 'name' => '', 'type' => 'ContentFolder', 'site_root' => true],
            ['id' => 2, 'parent_id' => 1, 'site_id' => 2, 'name' => 's', 'type' => 'ContentFolder', 'site_root' => true],
            ['id' => 3, 'parent_id' => 2, 'site_id' => 2, 'name' => 'about', 'type' => 'Page', 'site_root' => false],
        ]);
        $byId = Hash::combine($rows, '{n}.id', '{n}');
        $this->assertSame('/s/', $byId[2]['url']);
        $this->assertSame('/s/about', $byId[3]['url']);
    }
}
