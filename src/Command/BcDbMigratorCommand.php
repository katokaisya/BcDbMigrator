<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.0
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Command;

use BaserCore\Utility\BcFolder;
use BaserCore\Utility\BcZip;
use BcDbMigrator\Controller\Component\BcDbMigrator3Component;
use BcDbMigrator\Utility\BackupInspector;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Controller\ComponentRegistry;
use Cake\Controller\Controller;
use Cake\Event\Event;
use Cake\Http\ServerRequest;

/**
 * BcDbMigratorCommand
 */
class BcDbMigratorCommand extends Command
{

    /**
     * buildOptionParser
     *
     * @param ConsoleOptionParser $parser
     * @return ConsoleOptionParser
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser = parent::buildOptionParser($parser);
        $parser->addArgument('path', [
            'help' => 'バックアップZipファイルのパス',
            'required' => true
        ]);
        $parser->addOption('encoding', [
            'help' => 'バックアップの CSV の文字コード（3系の管理画面のバックアップは SJIS、書き出しスクリプトの zip は UTF-8）',
            'choices' => ['SJIS', 'UTF-8'],
        ]);
        $parser->addOption('theme', [
            'help' => '3系のテーマのフォルダ。渡すと Pages/ の本文のファイルと DB のページの差を報告する',
        ]);
        return $parser;
    }

    /**
     * execute
     *
     * @param Arguments $args
     * @param ConsoleIo $io
     * @return int|void|null
     */
    public function execute(Arguments $args, ConsoleIo $io)
    {
        $path = $args->getArgument('path');

        if (!file_exists($path)) {
            $io->error('指定されたZipファイルが存在しません: ' . $path);
            return static::CODE_ERROR;
        }

        $theme = $args->getOption('theme');
        if ($theme && !is_dir($theme)) {
            $io->error('指定されたテーマのフォルダが存在しません: ' . $theme);
            return static::CODE_ERROR;
        }

        $tmpPath = TMP . 'dbmigrator' . DS;
        
        // クリーンアップ
        $folder = new BcFolder($tmpPath);
        $folder->delete();
        $folder->create(0777);

        // 解凍
        $io->out('Zipファイルを解凍しています...');
        $bcZip = new BcZip();
        if (!$bcZip->extract($path, $tmpPath)) {
            $io->error('Zipファイルの解凍に失敗しました。');
            return static::CODE_ERROR;
        }

        // フォルダ構造の正規化（Controllerロジックの移植）
        if (!$this->normalizeDirectory($tmpPath)) {
            $io->error('バックアップファイルに問題があります。バージョンが違う可能性があります。');
            return static::CODE_ERROR;
        }

        $version = BackupInspector::detect($tmpPath);
        if ($version === 4) {
            $io->error(BackupInspector::FOUR_SERIES_MESSAGE);
            (new BcFolder($tmpPath))->delete();
            return static::CODE_ERROR;
        }
        if ($version !== 3) {
            $io->error('baserCMS 3系のバックアップと判定できませんでした（直下に baser/ と plugin/ が必要です）。');
            (new BcFolder($tmpPath))->delete();
            return static::CODE_ERROR;
        }
        $encoding = $args->getOption('encoding') ?: 'SJIS';

        // ダミーコントローラーのセットアップ
        $request = new ServerRequest();
        $controller = new class($request) extends Controller {
            public $_tmpPath;
        };
        $controller->_tmpPath = $tmpPath;

        $registry = new ComponentRegistry($controller);
        $migrator = new BcDbMigrator3Component($registry);
        $migrator->themePath = $theme ?: null;
        $migrator->startup(new Event('Controller.startup', $controller));

        $io->out('マイグレーションを開始します（文字コード: ' . $encoding . '）...');
        if (!$migrator->migrate($encoding)) {
            $io->error('マイグレーションに失敗しました。ログ（logs/migrate_db.log）を確認してください。');
            return static::CODE_ERROR;
        }
        $io->success('マイグレーションが完了しました。');
        $newPassword = $migrator->getNewPassword();
        if (env('HASH_TYPE') === 'sha1') {
            $io->out('ユーザーのパスワードは以前のものを引き継いでいますのでそのまま利用してください。');
        } elseif ($newPassword) {
            $io->out('すべてのユーザーのパスワードは、「' . $newPassword . '」にセットされています。');
        }

        // ZIP圧縮（画面の download() と同じ。直下に平らに並べ、_migration/ も含める）
        $version = str_replace(' ', '_', \BaserCore\Utility\BcUtil::getVersion());
        $distPath = TMP . 'baserbackup_' . $version . '_' . date('Ymd_His') . '.zip';
        (new BcZip())->create($tmpPath, $distPath);
        (new BcFolder($tmpPath))->delete();
        $io->out('変換の報告は zip の中の ' . BcDbMigrator3Component::MIGRATION_DIR . '/MIGRATION_REPORT.md にあります。');
        $io->out('出力: ' . $distPath);
        return static::CODE_SUCCESS;
    }

    /**
     * ディレクトリ構成を正規化する
     * 
     * @param string $tmpPath
     * @return bool
     */
    protected function normalizeDirectory($tmpPath)
    {
        $folder = new BcFolder($tmpPath);
        $files = $folder->read();
        
        if (empty($files[0])) {
            return false;
        }

        $valid = false;
        $directFolder = '';
        foreach($files[0] as $file) {
            if ($file === 'plugin') {
                $valid = true;
            }
            $directFolder = $file;
        }

        if (!$valid) {
            $subFolderPath = $tmpPath . $directFolder . DS;
            if (!is_dir($subFolderPath)) {
                return false;
            }

            $folder = new BcFolder($subFolderPath);
            $files = $folder->read();
            if (empty($files[0])) {
                return false;
            }

            foreach($files[0] as $file) {
                $folder = new BcFolder();
                $folder->move($tmpPath . $file, ['from' => $subFolderPath . $file, 'chmod' => 0777]);
            }
            $folder->delete($subFolderPath);
        }
        return true;
    }
}
