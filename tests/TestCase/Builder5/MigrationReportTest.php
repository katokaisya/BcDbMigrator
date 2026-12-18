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
use BcDbMigrator\Builder5\MigrationReport;

class MigrationReportTest extends BcTestCase
{
    private string $dir;

    public function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'bc_db_migrator_report_test';
        $this->removeDir($this->dir);
    }

    public function tearDown(): void
    {
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    public function testWritesSections()
    {
        $report = new MigrationReport();
        $report->addCount('pages', 32, 32);
        $report->addWarning('警告の例');
        $report->addSkippedTable('menus', '5系に無い表');
        $report->addPossiblyLost('pages', '7', 'contents');
        $report->addFileMove('files/blog/news/', 'files/blog/1/');
        $report->addQcPage('/about', '会社概要', '専用テンプレートへ出力');
        $report->addTruncated('Sites', 1, 'description', 300);
        $report->addSkippedColumns('users', ['old_column']);
        $report->write($this->dir);

        $md = file_get_contents($this->dir . DS . 'MIGRATION_REPORT.md');
        foreach(['件数', '警告', '移さなかった表', '文字が欠けた可能性', 'ファイルの置き場所の付け替え', '重点 QC のページ', '切った値', '落とした列'] as $heading) {
            $this->assertMatchesRegularExpression('/^#+ ' . preg_quote($heading, '/') . '$/m', $md, $heading);
        }
        foreach(['pages', '警告の例', 'menus', '5系に無い表', 'contents', '/about', '会社概要', 'description', '300', 'old_column'] as $value) {
            $this->assertStringContainsString($value, $md, $value);
        }

        $moves = json_decode(file_get_contents($this->dir . DS . 'file_moves.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([['from' => 'files/blog/news/', 'to' => 'files/blog/1/']], $moves);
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
