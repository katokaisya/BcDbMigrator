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
use BcDbMigrator\Builder5\AdminUrlConverter;

class AdminUrlConverterTest extends BcTestCase
{
    public function testKnownPrefixesAreConverted()
    {
        $this->assertSame('/baser/admin/baser-core/pages/*', AdminUrlConverter::convert('/admin/pages/*'));
        $this->assertSame('/baser/admin/bc-blog/blog_posts/index/1', AdminUrlConverter::convert('/admin/blog/blog_posts/index/1'));
        $this->assertSame('/baser/admin/bc-mail/', AdminUrlConverter::convert('/admin/mail'));
    }

    public function testUnknownStaysAsIs()
    {
        $this->assertSame('/admin/unknown_plugin/x', AdminUrlConverter::convert('/admin/unknown_plugin/x'));
    }
}
