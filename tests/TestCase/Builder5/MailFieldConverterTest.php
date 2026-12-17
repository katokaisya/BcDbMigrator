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
use BcDbMigrator\Builder5\MailFieldConverter;

class MailFieldConverterTest extends BcTestCase
{
    public function testValidRules()
    {
        $row = MailFieldConverter::convert(['id' => 1, 'valid' => 'VALID_NOT_EMPTY', 'valid_ex' => '', 'options' => '', 'rows' => 5]);
        $this->assertSame(1, $row['valid']);
        $this->assertSame(5, $row['text_rows']);
        $this->assertArrayNotHasKey('rows', $row);

        $row = MailFieldConverter::convert(['id' => 2, 'valid' => 'VALID_EMAIL', 'valid_ex' => null, 'options' => null, 'rows' => null]);
        $this->assertSame(1, $row['valid']);
        $this->assertSame('VALID_EMAIL', $row['valid_ex']);
        $this->assertSame('', $row['options']);
        $this->assertSame('', $row['text_rows']);
    }
}
