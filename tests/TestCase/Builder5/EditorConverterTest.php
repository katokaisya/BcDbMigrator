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
use BcDbMigrator\Builder5\EditorConverter;

class EditorConverterTest extends BcTestCase
{
    public function testMap()
    {
        $this->assertSame('BaserCore.BcCkeditor', EditorConverter::convert('BcCkeditor'));
        $this->assertSame('none', EditorConverter::convert('none'));
        $this->assertSame('BaserCore.BcCkeditor', EditorConverter::convert('NoSuchEditor'));
    }
}
