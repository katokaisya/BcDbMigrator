<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Controller\Component;

use BcDbMigrator\Builder5\ContentTreeBuilder;
use BcDbMigrator\Builder5\MailMessageTableBuilder;
use BcDbMigrator\Builder5\MigrationReport;
use BcDbMigrator\Builder5\NewTableWriter;
use BcDbMigrator\Builder5\SeoMetaWriter;
use BcDbMigrator\Legacy3\BlogMailReader3;
use BcDbMigrator\Legacy3\CoreReader3;
use BcDbMigrator\Legacy3\IdMap;
use BcDbMigrator\Legacy3\OldTables;
use BcDbMigrator\Legacy3\SiteReader3;
use Cake\Datasource\ConnectionManager;
use Psr\Log\LogLevel;

/**
 * baserCMS 3 系のバックアップを、5 系の復元用のデータに変換する
 *
 * 3 系の表（bc_old_）を Legacy3 の部品で読み、5 系の行にして bc_new_ に書き、
 * 5 系のスキーマと CSV を一時フォルダの直下に書き出す。報告などは _migration/ に置く（復元には読まれない）。
 */
class BcDbMigrator3Component extends BcDbMigratorComponent implements BcDbMigratorInterface
{
	/**
	 * 3 系の管理画面のバックアップは、コアの表を baser/ に入れる
	 * @var string
	 */
	public $coreFolder = 'baser';

	/**
	 * 3 系のテーマのフォルダ（渡されたら Pages/ と DB の差を報告する）
	 */
	public ?string $themePath = null;

	/** 報告などの置き場所（一時フォルダの中） */
	public const MIGRATION_DIR = '_migration';

	/** 読み込んで 5 系の行にする 3 系の表（受信内容の表は BlogMailReader3 が扱う） */
	private const CONSUMED_TABLES = [
		'site_configs', 'page_categories', 'pages', 'users', 'user_groups', 'permissions', 'favorites', 'plugins',
		'widget_areas', 'editor_templates', 'theme_configs', 'uploader_files', 'uploader_categories', 'uploader_configs',
		'blog_contents', 'blog_posts', 'blog_categories', 'blog_tags', 'blog_posts_blog_tags', 'blog_comments',
		'mail_contents', 'mail_fields', 'mail_configs',
	];

	private string $newPassword = '';

	private array $message = [];

	private bool $seoReady = false;

	private ?MigrationReport $report = null;

	/**
	 * startup
	 *
	 * 移行先に seo_metas を用意できれば、BcSeo も変換用の表に入れる
	 */
	public function startup(\Cake\Event\EventInterface $event)
	{
		parent::startup($event);
		$this->seoReady = (new SeoMetaWriter())->prepare();
		if ($this->seoReady) {
			$this->_defaultPlugins[] = 'BcSeo';
		}
	}

	/**
	 * 変換する
	 *
	 * 途中で例外が出ても、退避した phinxlog と変換用の表を元に戻す
	 * （基底の migrate() は例外のときに _tearDown() を呼ばない）
	 */
	public function migrate($encoding)
	{
		try {
			return parent::migrate($encoding);
		} catch (\Throwable $e) {
			$this->log('変換に失敗しました: ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')', LogLevel::ERROR, 'migrate_db');
			try {
				$this->_tearDown();
			} catch (\Throwable $e2) {
				$this->log('後片付けに失敗しました: ' . $e2->getMessage(), LogLevel::ERROR, 'migrate_db');
			}
			return false;
		}
	}

	public function getNewPassword()
	{
		return $this->newPassword;
	}

	public function getMessage()
	{
		return $this->message;
	}

	/**
	 * 最後の変換の報告
	 */
	public function getReport(): ?MigrationReport
	{
		return $this->report;
	}

	/**
	 * スキーマ：3 系の表のスキーマを消し、5 系のスキーマを書く
	 *
	 * 受信内容の表（mail_message_<ID>）は移行先のサイトのメールフォームの定義なので消し、
	 * migrateData() で移したメールの項目から作り直す。
	 */
	public function migrateSchema()
	{
		// _setUp() で表にした 3 系のスキーマ。残すと復元で 5 系に無い表ができる
		foreach(glob($this->tmpPath . '*Schema.php') as $file) {
			unlink($file);
		}
		if (!$this->writeNewSchema()) return false;
		foreach(glob($this->tmpPath . 'MailMessage[0-9]*Schema.php') as $file) {
			unlink($file);
		}
		return true;
	}

	/**
	 * データ：3 系の表を読み、5 系の行を書いて CSV にする
	 */
	public function migrateData()
	{
		$report = $this->report = new MigrationReport();
		$migrationDir = $this->tmpPath . self::MIGRATION_DIR;
		$old = new OldTables($this->oldDbConfigKeyName);
		$map = new IdMap();
		$oldCsvTables = $this->listCsvTables();
		$this->checkLoadedRows($old, $oldCsvTables, $report);

		$site = (new SiteReader3())->read($old, $map, $report, $migrationDir);
		$blogMail = (new BlogMailReader3())->read($old, $map, $report);
		$coreReader = new CoreReader3();
		$core = $coreReader->read($old, $map, $report);
		$this->newPassword = $coreReader->getNewPassword();

		$tables = [
			'sites' => $site['sites'],
			'contents' => ContentTreeBuilder::build(array_merge($site['contents'], $blogMail['contents'])),
			'content_folders' => $site['content_folders'],
			'pages' => $site['pages'],
		];
		foreach(['blog_contents', 'blog_posts', 'blog_categories', 'blog_tags', 'blog_posts_blog_tags', 'blog_comments', 'mail_contents', 'mail_fields'] as $table) {
			$tables[$table] = $blogMail[$table];
		}
		$tables['mail_configs'] = $this->mailConfigs($old);
		$tables += $core;
		if (!$this->seoReady) {
			unset($tables['seo_metas']);
			$report->addWarning('移行先に BcSeo が無いため、サイト・固定ページの説明文とキーワード（seo_metas）は移していません。');
		}

		$writer = new NewTableWriter($this->newDbConfigKeyName);
		$written = [];
		foreach($tables as $table => $rows) {
			$result = $writer->write($table, $rows);
			$report->addCount($table, count($rows), $result['written']);
			$report->addSkippedColumns($table, $result['droppedColumns']);
			$this->reportQuestionMarks($report, $table, $rows);
			$written[] = $table;
		}

		$builder = new MailMessageTableBuilder();
		foreach($blogMail['mail_messages'] as $mailContentId => $message) {
			$table = 'mail_message_' . $mailContentId;
			$count = $builder->build($this->newDbConfigKeyName, (int)$mailContentId, $message['fields'], $message['rows'], $this->tmpPath);
			$report->addCount($table, count($message['rows']), $count);
			$this->reportQuestionMarks($report, $table, $message['rows']);
			$written[] = $table;
		}

		foreach($written as $table) {
			$this->writeCsv($table);
		}
		$this->deleteUnwrittenCsv($written, $oldCsvTables, $report);

		if ($this->themePath) {
			$this->reportThemePages($old, $report);
		}

		$report->write($migrationDir);
		$this->log('変換の報告を ' . self::MIGRATION_DIR . '/MIGRATION_REPORT.md に書きました。', LogLevel::INFO, 'migrate_db');
		return true;
	}

	/**
	 * 一時フォルダの直下にある CSV の表名
	 *
	 * @return list<string>
	 */
	private function listCsvTables(): array
	{
		$tables = array_map(fn($file) => basename($file, '.csv'), glob($this->tmpPath . '*.csv'));
		sort($tables);
		return $tables;
	}

	/**
	 * CSV の行数と、bc_old_ に読み込めた行数を比べる
	 *
	 * 基底の _loadCsv() は読み込みの例外を握りつぶすため、ここで食い違いを警告に出す
	 */
	private function checkLoadedRows(OldTables $old, array $csvTables, MigrationReport $report): void
	{
		foreach($csvTables as $table) {
			$csvCount = count($this->readCsv($table) ?: []);
			$loaded = count($old->rows($table));
			if ($csvCount !== $loaded) {
				$report->addWarning(sprintf(
					'3系の %s は CSV に %d 行ありますが、読み込めたのは %d 行です（読み込めなかった行は移していません）。',
					$table, $csvCount, $loaded
				));
			}
		}
	}

	/**
	 * mail_configs：5 系の標準の行（BcMail のインストールで入るもの）に、3 系の値を重ねる
	 *
	 * 3 系の mail_configs は 1 行に列で持ち、5 系は name・value の行で持つ
	 */
	private function mailConfigs(OldTables $old): array
	{
		$db = ConnectionManager::get($this->newDbConfigKeyName);
		$prefix = $db->config()['prefix'] ?? '';
		$values = [];
		foreach($db->execute('SELECT name, value FROM ' . $db->getDriver()->quoteIdentifier($prefix . 'mail_configs') . ' ORDER BY id')->fetchAll('assoc') as $row) {
			$values[$row['name']] = $row['value'];
		}
		$oldRows = $old->rows('mail_configs');
		foreach($oldRows[0] ?? [] as $name => $value) {
			if (in_array($name, ['id', 'created', 'modified'], true)) continue;
			$values[$name] = (string)($value ?? '');
		}
		$rows = [];
		$id = 1;
		foreach($values as $name => $value) {
			$rows[] = ['id' => $id++, 'name' => $name, 'value' => $value, 'created' => null, 'modified' => null];
		}
		return $rows;
	}

	/**
	 * 値に ? を含む行を「文字が欠けた可能性」に出す
	 *
	 * SJIS の管理画面のバックアップでは、SJIS に無い文字が ? に変わっている。
	 * PHP のタグ（<? と ?>）と URL のクエリ（?name=）は除く
	 */
	private function reportQuestionMarks(MigrationReport $report, string $table, array $rows): void
	{
		foreach($rows as $row) {
			foreach($row as $column => $value) {
				if (!is_string($value) || !str_contains($value, '?')) continue;
				$rest = preg_replace(['/<\?(php|=)?/', '/\?>/', '/\?[\w%.\-\[\]]+=/'], '', $value);
				if (!str_contains($rest, '?')) continue;
				$report->addPossiblyLost($table, (string)($row['id'] ?? ''), (string)$column);
			}
		}
	}

	/**
	 * 変換が書いていない CSV を消し、移さなかった表として報告する
	 */
	private function deleteUnwrittenCsv(array $written, array $oldCsvTables, MigrationReport $report): void
	{
		foreach($this->listCsvTables() as $table) {
			if (in_array($table, $written, true)) continue;
			$this->deleteCsv($table);
		}
		foreach($oldCsvTables as $table) {
			if (in_array($table, self::CONSUMED_TABLES, true)) continue;
			// 受信内容の表は BlogMailReader3 が扱う（対応するメールが無い表はそこで報告済み）
			if ($table === 'messages' || str_ends_with($table, '_messages')) continue;
			$report->addSkippedTable($table, $this->skipReason($table));
		}
	}

	private function skipReason(string $table): string
	{
		if ($table === 'contents') return '3系の検索インデックス。5系では管理画面の「検索インデックス」で作り直す';
		if (in_array($table, ['menus', 'global_menus', 'plugin_contents'], true)) return '5系に無い表';
		if (str_starts_with($table, 'feed_')) return 'Feed は5系で廃止';
		if ($table === 'dblogs') return '5系では利用状況の記録方法が異なる（ダッシュボードの「最近の動き」は空になる）';
		if ($table === 'blog_configs') return '5系ではブログごとの設定に統合されている';
		return 'サードパーティ製プラグインの表（5系に表が無いため移さない）';
	}

	/**
	 * 3 系のテーマの Pages/ と DB のページの差を報告する
	 *
	 * 3 系は固定ページの本文をテーマの Pages/<カテゴリ>/<名前>.php にも書き出す
	 * （Page::createPageTemplate()。先頭に管理用のタグ、空行、本文）。DB を正本にし、
	 * DB に無いファイルと、本文が DB と違うファイルを警告に出す。Pages/templates/ はページのテンプレートなので除く
	 */
	private function reportThemePages(OldTables $old, MigrationReport $report): void
	{
		$pagesDir = rtrim($this->themePath, '/\\') . DS . 'Pages';
		if (!is_dir($pagesDir)) {
			$report->addWarning('テーマのフォルダに Pages がないため、テーマのページのファイルとは比べていません（' . $this->themePath . '）。');
			return;
		}
		$pagesByUrl = [];
		foreach($old->rows('pages') as $page) {
			$pagesByUrl[(string)$page['url']] = $page;
		}
		$files = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pagesDir, \RecursiveDirectoryIterator::SKIP_DOTS));
		foreach($iterator as $file) {
			if (!$file->isFile() || $file->getExtension() !== 'php') continue;
			$relative = str_replace(DS, '/', substr($file->getPathname(), strlen($pagesDir) + 1));
			if (str_starts_with($relative, 'templates/')) continue;
			$files[] = $relative;
		}
		sort($files);
		foreach($files as $relative) {
			$url = '/' . substr($relative, 0, -strlen('.php'));
			if (!isset($pagesByUrl[$url])) {
				$report->addWarning(sprintf('テーマのページのファイル Pages/%s（URL %s）は DB に無いため移していません。', $relative, $url));
				continue;
			}
			$body = $this->pageBody((string)file_get_contents($pagesDir . DS . $relative));
			if ($body !== $this->normalize((string)$pagesByUrl[$url]['contents'])) {
				$report->addWarning(sprintf('テーマのページのファイル Pages/%s（URL %s）は、本文が DB と違うため、5系には DB の本文を移しました。ファイルの本文が正しい場合は手で直してください。', $relative, $url));
			}
		}
	}

	/**
	 * 3 系のページのファイルから本文を取り出す（管理用のタグの後ろ）
	 */
	private function pageBody(string $file): string
	{
		$end = '<!-- BaserPageTagEnd -->';
		$pos = strpos($file, $end);
		if ($pos !== false) {
			$file = substr($file, $pos + strlen($end));
		}
		return $this->normalize($file);
	}

	private function normalize(string $value): string
	{
		return trim(str_replace(["\r\n", "\r"], "\n", $value));
	}
}
