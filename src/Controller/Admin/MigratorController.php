<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @since         5.0.7
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Controller\Admin;

use BaserCore\Utility\BcUtil;
use BaserCore\Utility\BcZip;
use BcDbMigrator\Controller\Component\BcDbMigrator3Component;
use BcDbMigrator\Utility\BackupInspector;
use Cake\Filesystem\File;
use Psr\Log\LogLevel;

/**
 * MigrationController
 */
class MigratorController extends \BaserCore\Controller\Admin\BcAdminAppController
{

    /**
     * beforeFilter
     */
    public function beforeFilter(\Cake\Event\EventInterface $event)
    {
        parent::beforeFilter($event);
        $this->_tmpPath = TMP . 'dbmigrator' . DS;
        // このブランチ（5.4.x-legacy）は baserCMS 3 系 → 5 系の変換だけを扱う
        $this->migrator = 'BcDbMigrator3';
        if ($this->getMajorVersion() === '5') {
            $this->loadComponent('BcDbMigrator.' . $this->migrator);
        } else {
            $this->BcMessage->setWarning('このプラグインは、このバージョンのbaserCMSに対応していません。');
        }
    }

    /**
     * マイグレーション画面
     */
    public function index()
    {
        $this->setTitle('baserCMS DBマイグレーター');
        if ($this->getRequest()->is('post')) {
            $error = null;
            if ($this->_migrate($this->getRequest()->getData(), $error)) {
                $version = str_replace(' ', '_', BcUtil::getVersion());
                $this->getRequest()->getSession()->write('BcDbMigrator.file', 'baserbackup_' . $version . '_' . date('Ymd_His'));
                $this->getRequest()->getSession()->delete('BcDbMigrator.downloaded');
                $this->BcMessage->setInfo('バックアップデータのマイグレーションが完了しました。ダウンロードボタンよりダウンロードしてください。変換の報告は zip の中の ' . BcDbMigrator3Component::MIGRATION_DIR . '/MIGRATION_REPORT.md にあります。');
                $password = $this->{$this->migrator}->getNewPassword();
                if (env('HASH_TYPE') === 'sha1') {
                    $this->BcMessage->setInfo('ユーザーのパスワードは以前のものを引き継いでいますのでそのまま利用してください。');
                } elseif ($password) {
                    $this->BcMessage->setInfo('すべてのユーザーのパスワードは、「' . $password . '」にセットされています。ログイン後のパスワードの変更をお願いします。');
                }
                $this->redirect(['action' => 'index']);
            } else {
                $this->BcMessage->setError($error ?? 'バックアップデータのマイグレーションが失敗しました。バックアップデータに問題があります。ログファイルを確認してください。');
                $this->redirect(['action' => 'index']);
            }
        }
        if ($this->getRequest()->getSession()->read('BcDbMigrator.downloaded')) {
            $this->getRequest()->getSession()->delete('BcDbMigrator.file');
            $this->getRequest()->getSession()->delete('BcDbMigrator.downloaded');
            $Folder = new \BaserCore\Utility\BcFolder($this->_tmpPath);
            $Folder->delete();
        }

        if (isset($this->{$this->migrator})) {
            $message = $this->{$this->migrator}->getMessage();
        } else {
            $message = [];
        }
        if (!empty($message[0])) {
            $this->set('noticeMessage', $message);
        }
        $file = new \BaserCore\Utility\BcFile(LOGS . 'migrate_db.log', true);
        $this->set('log', $file->read());
    }

    /**
     * ダウンロード
     */
    public function download()
    {
        $this->autoRender = false;
        $fileName = $this->getRequest()->getSession()->read('BcDbMigrator.file');
        if (!$fileName || !is_dir($this->_tmpPath)) {
            $this->notFound();
        }
        // ZIP圧縮
        $distPath = TMP . 'baserbackup_' . BcUtil::getVersion() . '_' . date('Ymd_His') . '.zip';

        $bcZip = new BcZip();
        $bcZip->create($this->_tmpPath, $distPath);
        header("Cache-Control: no-store");
        header("Content-Type: application/zip");
        header("Content-Disposition: attachment; filename=" . basename($distPath) . ";");
        header("Content-Length: " . filesize($distPath));
        while(ob_get_level()) {
            ob_end_clean();
        }
        echo readfile($distPath);

        // ダウンロード
        $Folder = new \BaserCore\Utility\BcFolder();
        $Folder->delete($this->_tmpPath);
        $this->getRequest()->getSession()->write('BcDbMigrator.downloaded', true);
    }

    /**
     * マイグレーション実行
     *
     * @param array $data リクエストデータ
     * @param string|null $error 版の判定で止めたときの文言
     * @return bool
     */
    protected function _migrate($data, ?string &$error = null)
    {
        if (file_exists(LOGS . 'migrate_db.log')) unlink(LOGS . 'migrate_db.log');
        if ($data['backup']->getError() !== UPLOAD_ERR_OK) {
            return false;
        }
        // アップロードファイルを一時フォルダに解凍
        if (!$this->_unzipUploadFileToTmp($data)) {
            return false;
        }
        $version = BackupInspector::detect($this->_tmpPath);
        if ($version !== 3) {
            $error = $version === 4
                ? BackupInspector::FOUR_SERIES_MESSAGE
                : 'baserCMS 3系のバックアップと判定できませんでした（直下に baser/ と plugin/ が必要です）。';
            $this->log($error, LogLevel::ERROR, 'migrate_db');
            (new \BaserCore\Utility\BcFolder())->delete($this->_tmpPath);
            return false;
        }
        $encoding = ($data['encoding'] ?? '') === 'UTF-8' ? 'UTF-8' : 'SJIS';
        if (!$this->{$this->migrator}->migrate($encoding)) {
            return false;
        }
        return true;
    }

    /**
     * アップロードしたファイルを一時フォルダに解凍する
     *
     * @param array $data リクエストデータ
     * @return bool
     */
    public function _unzipUploadFileToTmp($data)
    {
        $Folder = new \BaserCore\Utility\BcFolder();
        $Folder->delete($this->_tmpPath);
        $Folder->create($this->_tmpPath, 0777);
        $targetPath = $this->_tmpPath . $data['backup']->getClientFilename();
        try {
            $data['backup']->moveTo($targetPath);
        } catch(\Throwable) {
            return false;
        }
        // ZIPファイルを解凍する
        $BcZip = new \BaserCore\Utility\BcZip();
        if (!$BcZip->extract($targetPath, $this->_tmpPath)) {
            return false;
        }
        $Folder = new \BaserCore\Utility\BcFolder($this->_tmpPath);
        $files = $Folder->read();
        if (empty($files[0])) {
            $this->log('バックアップファイルに問題があります。バージョンが違う可能性があります。', LogLevel::ERROR, 'migrate_db');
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
            $Folder = new \BaserCore\Utility\BcFolder($this->_tmpPath . DS . $directFolder);
            $files = $Folder->read();
            if (empty($files[0])) {
                $this->log('バックアップファイルに問題があります。バージョンが違う可能性があります。', LogLevel::ERROR, 'migrate_db');
                return false;
            }
            foreach($files[0] as $file) {
                $Folder = new \BaserCore\Utility\BcFolder();
                $Folder->move($this->_tmpPath . DS . $file, ['from' => $this->_tmpPath . DS . $directFolder . DS . $file, 'chmod' => 777]);
            }
            $Folder->delete($this->_tmpPath . DS . $directFolder);
        }
        @unlink($targetPath);
        return true;
    }

    /**
     * baserCMSのメジャーバージョンを取得
     *
     * @return string
     */
    public function getMajorVersion()
    {
        return preg_replace('/([0-9])\\..+/', "\$1", \BaserCore\Utility\BcUtil::getVersion());
    }

}
