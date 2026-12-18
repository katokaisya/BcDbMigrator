<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Legacy3;

use BcDbMigrator\Builder5\ContentTreeBuilder;
use BcDbMigrator\Builder5\MigrationReport;
use Cake\Core\Configure;

/**
 * 3 系のサイト設定・ページカテゴリ・固定ページから、5 系のサイト・フォルダ・固定ページの行を作る
 *
 * - メインサイトとそのルートフォルダを作る
 * - ページカテゴリはフォルダにする。ただし mobile・smartphone のカテゴリは、site_configs で機能が有効で
 *   配下にページがあるときだけサブサイト（とそのルートフォルダ）にし、そうでなければ配下ごと移さない
 * - 固定ページのコード欄は、そのページ専用の固定ページテンプレートに書き出す（5 系にコード欄は無い）
 *
 * contents の lft・rght・level・url は付けない（ブログ・メールを足してから ContentTreeBuilder で付ける）。
 */
class SiteReader3
{
	/** mobile・smartphone のカテゴリから作るサブサイトの値（前例どおり） */
	private const DEVICE_SITES = [
		'mobile' => ['alias' => 'm', 'device' => 'mobile', 'display_name' => 'モバイル'],
		'smartphone' => ['alias' => 's', 'device' => 'smartphone', 'display_name' => 'スマートフォン'],
	];

	/** タイトルが空のページに入れる値（5 系の入力チェックの文言に合わせる） */
	private const EMPTY_TITLE = 'タイトルを入力してください。';

	private array $sites = [];
	private array $contentFolders = [];
	private array $pages = [];
	private array $contents = [];
	private int $nextContentId = 1;
	private int $nextFolderId = 1;
	/** @var array<int|string, list<array>> カテゴリ ID（ルートは ''）=> 子のカテゴリ */
	private array $childCategories = [];
	/** @var array<int|string, list<array>> カテゴリ ID（カテゴリなしは ''）=> ページ */
	private array $pagesByCategory = [];
	/** @var array<int, true> 移したページの 3 系の ID */
	private array $placedPages = [];
	/** @var list<array{id:int, url:string, title:string, template:string}> コード欄をテンプレートにしたページ */
	private array $codePages = [];

	/**
	 * @return array{sites:list<array>, content_folders:list<array>, pages:list<array>, contents:list<array>}
	 */
	public function read(OldTables $old, IdMap $map, MigrationReport $report, string $migrationDir): array
	{
		$this->reset();
		$siteConfigs = [];
		foreach($old->rows('site_configs') as $row) $siteConfigs[$row['name']] = $row['value'];
		$siteTitle = (string)($siteConfigs['name'] ?? '');

		$categories = $old->rows('page_categories');
		usort($categories, fn($a, $b) => [(int)($a['lft'] ?? 0), (int)$a['id']] <=> [(int)($b['lft'] ?? 0), (int)$b['id']]);
		foreach($categories as $category) {
			$this->childCategories[$this->key($category['parent_id'])][] = $category;
		}
		$pages = $old->rows('pages');
		usort($pages, fn($a, $b) => [(int)($a['sort'] ?? 0), (int)$a['id']] <=> [(int)($b['sort'] ?? 0), (int)$b['id']]);
		foreach($pages as $page) {
			$this->pagesByCategory[$this->key($page['page_category_id'])][] = $page;
		}

		// メインサイトとルートフォルダ
		$this->sites[] = $this->siteRow(1, null, '', ((string)($siteConfigs['formal_name'] ?? '') ?: 'メインサイト'), $siteTitle, '', '', true, false);
		$rootId = $this->addFolder([
			'name' => '',
			'title' => $siteTitle,
			'site_id' => 1,
			'parent_id' => null,
			'site_root' => true,
			'layout_template' => 'default',
		], '');

		// mobile・smartphone のカテゴリ（最上位にあるもの）を振り分ける
		$deviceCategories = [];
		foreach($this->childCategories[''] ?? [] as $category) {
			if (!isset(self::DEVICE_SITES[$category['name']])) continue;
			$pageCount = $this->countPages($category['id']);
			if (!empty($siteConfigs[$category['name']]) && $pageCount > 0) {
				$deviceCategories[] = $category;
				continue;
			}
			$report->addWarning(sprintf(
				'ページカテゴリ「%s」（3系の ID %d）と配下（ページ %d 件）は、使っていないため移しませんでした（site_configs.%s が無効、または配下にページが無い）。',
				$category['name'], $category['id'], $pageCount, $category['name']
			));
		}

		// メインサイトのフォルダとページ
		$this->addChildren($map, '', $rootId, 1, true);

		// サブサイト
		$siteId = 1;
		foreach($deviceCategories as $category) {
			$siteId++;
			$device = self::DEVICE_SITES[$category['name']];
			$this->sites[] = $this->siteRow($siteId, 1, $category['name'], $device['display_name'], $siteTitle, $device['alias'], $device['device'], false, true);
			$map->set('site', $category['id'], $siteId);
			$subRootId = $this->addFolder([
				'name' => $device['alias'],
				'title' => $device['display_name'],
				'site_id' => $siteId,
				'parent_id' => $rootId,
				'site_root' => true,
				'layout_template' => (string)($category['layout_template'] ?? ''),
			], (string)($category['content_template'] ?? ''));
			$map->set('folder', $category['id'], $subRootId);
			$this->addChildren($map, $category['id'], $subRootId, $siteId, false);
		}

		// カテゴリが見つからないページ（移さなかったカテゴリの配下を除く）はルートに置く
		$excluded = [];
		foreach($this->childCategories[''] ?? [] as $category) {
			if (isset(self::DEVICE_SITES[$category['name']]) && !in_array($category, $deviceCategories, true)) {
				$excluded = array_merge($excluded, $this->descendantIds($category['id']));
			}
		}
		foreach($pages as $page) {
			if (isset($this->placedPages[(int)$page['id']])) continue;
			if ($page['page_category_id'] !== null && $page['page_category_id'] !== '' && in_array((int)$page['page_category_id'], $excluded, true)) continue;
			$this->addPage($map, $page, $rootId, 1);
			$report->addWarning(sprintf(
				'固定ページ「%s」（3系の ID %d）のカテゴリ（ID %s）が見つからないため、トップフォルダの直下に移しました。',
				$page['name'], $page['id'], $page['page_category_id']
			));
		}

		// コード欄のテンプレートを書き、重点 QC に載せる（URL は 5 系のもの）
		$urls = array_column(ContentTreeBuilder::build($this->contents), 'url', 'id');
		foreach($this->codePages as $codePage) {
			$url = $urls[$map->get('page', $codePage['id'])] ?? $codePage['url'];
			$this->writeTemplate($migrationDir, $codePage, $url);
			$report->addQcPage($url, $codePage['title'], 'テンプレート ' . $codePage['template']);
		}

		return [
			'sites' => $this->sites,
			'content_folders' => $this->contentFolders,
			'pages' => $this->pages,
			'contents' => $this->contents,
		];
	}

	private function reset(): void
	{
		$this->sites = $this->contentFolders = $this->pages = $this->contents = [];
		$this->childCategories = $this->pagesByCategory = $this->placedPages = $this->codePages = [];
		$this->nextContentId = $this->nextFolderId = 1;
	}

	/**
	 * カテゴリの子（フォルダ）とページを足す。フォルダが先、ページが後
	 *
	 * @param bool $skipDevice 最上位の mobile・smartphone のカテゴリを飛ばす（メインサイトのとき）
	 */
	private function addChildren(IdMap $map, int|string $categoryId, int $parentContentId, int $siteId, bool $skipDevice): void
	{
		foreach($this->childCategories[$this->key($categoryId)] ?? [] as $category) {
			if ($skipDevice && isset(self::DEVICE_SITES[$category['name']])) continue;
			$folderId = $this->addFolder([
				'name' => (string)$category['name'],
				'title' => (string)($category['title'] ?? '') !== '' ? (string)$category['title'] : (string)$category['name'],
				'site_id' => $siteId,
				'parent_id' => $parentContentId,
				'site_root' => false,
				'layout_template' => (string)($category['layout_template'] ?? ''),
				'created' => $category['created'] ?? null,
				'modified' => $category['modified'] ?? null,
			], (string)($category['content_template'] ?? ''));
			$map->set('folder', $category['id'], $folderId);
			$this->addChildren($map, $category['id'], $folderId, $siteId, false);
		}
		foreach($this->pagesByCategory[$this->key($categoryId)] ?? [] as $page) {
			$this->addPage($map, $page, $parentContentId, $siteId);
		}
	}

	/**
	 * フォルダ（content_folders と contents）を足す
	 *
	 * @return int contents の ID
	 */
	private function addFolder(array $values, string $pageTemplate): int
	{
		$folderId = $this->nextFolderId++;
		$this->contentFolders[] = [
			'id' => $folderId,
			'folder_template' => '',
			'page_template' => $pageTemplate,
			'created' => $values['created'] ?? null,
			'modified' => $values['modified'] ?? null,
		];
		return $this->addContent([
			'name' => $values['name'],
			'type' => 'ContentFolder',
			'entity_id' => $folderId,
			'site_id' => $values['site_id'],
			'parent_id' => $values['parent_id'],
			'title' => $values['title'],
			'author_id' => null,
			'layout_template' => $values['layout_template'],
			'status' => true,
			'publish_begin' => null,
			'publish_end' => null,
			'exclude_search' => false,
			'created_date' => $values['created'] ?? null,
			'modified_date' => $values['modified'] ?? null,
			'site_root' => $values['site_root'],
			'created' => $values['created'] ?? null,
			'modified' => $values['modified'] ?? null,
		]);
	}

	/**
	 * 固定ページ（pages と contents）を足す。コード欄があればテンプレートの対象にする
	 */
	private function addPage(IdMap $map, array $page, int $parentContentId, int $siteId): void
	{
		$pageId = (int)$page['id'];
		$title = (string)($page['title'] ?? '') !== '' ? (string)$page['title'] : self::EMPTY_TITLE;
		$code = trim((string)($page['code'] ?? ''));
		$template = $code !== '' ? 'migrated_page_' . $pageId : '';
		$this->pages[] = [
			'id' => $pageId,
			'contents' => (string)($page['contents'] ?? ''),
			'draft' => (string)($page['draft'] ?? ''),
			'page_template' => $template,
			'created' => $page['created'] ?? null,
			'modified' => $page['modified'] ?? null,
		];
		$contentId = $this->addContent([
			'name' => (string)$page['name'],
			'type' => 'Page',
			'entity_id' => $pageId,
			'site_id' => $siteId,
			'parent_id' => $parentContentId,
			'title' => $title,
			'author_id' => $page['author_id'] !== null && $page['author_id'] !== '' ? (int)$page['author_id'] : null,
			'layout_template' => '',
			'status' => (bool)$page['status'],
			'publish_begin' => $this->dateOrNull($page['publish_begin'] ?? null),
			'publish_end' => $this->dateOrNull($page['publish_end'] ?? null),
			'exclude_search' => (bool)($page['exclude_search'] ?? false),
			'created_date' => $page['created'] ?? null,
			'modified_date' => $page['modified'] ?? null,
			'site_root' => false,
			'created' => $page['created'] ?? null,
			'modified' => $page['modified'] ?? null,
		]);
		$map->set('page', $pageId, $contentId);
		$this->placedPages[$pageId] = true;
		if ($template !== '') {
			$this->codePages[] = ['id' => $pageId, 'url' => (string)($page['url'] ?? ''), 'title' => $title, 'template' => $template, 'code' => $code];
		}
	}

	/**
	 * contents の行を足す。self_* は 3 系の値をそのまま使う（公開終了に公開開始を入れない）
	 *
	 * @return int contents の ID
	 */
	private function addContent(array $values): int
	{
		$id = $this->nextContentId++;
		$this->contents[] = [
			'id' => $id,
			'name' => $values['name'],
			'plugin' => 'BaserCore',
			'type' => $values['type'],
			'entity_id' => $values['entity_id'],
			'site_id' => $values['site_id'],
			'alias_id' => null,
			'main_site_content_id' => null,
			'parent_id' => $values['parent_id'],
			'title' => $values['title'],
			'eyecatch' => '',
			'author_id' => $values['author_id'],
			'layout_template' => $values['layout_template'],
			'status' => $values['status'],
			'publish_begin' => $values['publish_begin'],
			'publish_end' => $values['publish_end'],
			'self_status' => $values['status'],
			'self_publish_begin' => $values['publish_begin'],
			'self_publish_end' => $values['publish_end'],
			'exclude_search' => $values['exclude_search'],
			'created_date' => $values['created_date'],
			'modified_date' => $values['modified_date'],
			'site_root' => $values['site_root'],
			'deleted_date' => null,
			'exclude_menu' => false,
			'blank_link' => false,
			'created' => $values['created'],
			'modified' => $values['modified'],
		];
		return $id;
	}

	private function siteRow(int $id, ?int $mainSiteId, string $name, string $displayName, string $title, string $alias, string $device, bool $status, bool $autoRedirect): array
	{
		return [
			'id' => $id,
			'main_site_id' => $mainSiteId,
			'name' => $name,
			'display_name' => $displayName,
			'title' => $title,
			'alias' => $alias,
			'theme' => (string)Configure::read('BcApp.defaultFrontTheme'),
			'status' => $status,
			'use_subdomain' => false,
			'relate_main_site' => false,
			'device' => $device,
			'lang' => '',
			'same_main_url' => false,
			'auto_redirect' => $autoRedirect,
			'auto_link' => false,
			'domain_type' => 0,
			'created' => null,
			'modified' => null,
		];
	}

	/**
	 * 3 系ではコード欄を本文の前に出していた（Page::addBaserPageTag()）。同じ順に置く。
	 * 本文の出力は 5 系の BcFront の templates/Pages/default.php と同じ
	 */
	private function writeTemplate(string $migrationDir, array $codePage, string $url): void
	{
		$dir = $migrationDir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'Pages';
		if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
			throw new \RuntimeException($dir . ' を作成できませんでした。');
		}
		$body = implode("\n", [
			'<?php',
			'/**',
			' * 3系の固定ページのコード欄から移したテンプレート',
			' *',
			' * 3系の固定ページ ID: ' . $codePage['id'] . '（5系の URL: ' . str_replace('*/', '* /', $url) . '）',
			' * 3系ではコード欄を本文の前に出力していたため、同じ順に置いている。',
			' * 本文の出力は baserCMS 5 の BcFront の templates/Pages/default.php と同じ。',
			' *',
			' * @var \BaserCore\View\AppView $this',
			' * @var \BaserCore\Model\Entity\Page $page',
			' */',
			'?>',
			$codePage['code'],
			'',
			'<?php echo $page->contents ?>',
			'',
			'<?php $this->BcBaser->updateInfo() ?>',
			'',
		]);
		file_put_contents($dir . DIRECTORY_SEPARATOR . $codePage['template'] . '.php', $body);
	}

	/** カテゴリとその配下のページの件数 */
	private function countPages(int|string $categoryId): int
	{
		$count = 0;
		foreach($this->descendantIds($categoryId) as $id) {
			$count += count($this->pagesByCategory[$this->key($id)] ?? []);
		}
		return $count;
	}

	/** @return list<int> カテゴリ自身と配下のカテゴリの ID */
	private function descendantIds(int|string $categoryId): array
	{
		$ids = [(int)$categoryId];
		foreach($this->childCategories[$this->key($categoryId)] ?? [] as $child) {
			$ids = array_merge($ids, $this->descendantIds($child['id']));
		}
		return $ids;
	}

	/** 親なし・カテゴリなし（null・''・0）は '' にそろえる */
	private function key(mixed $id): int|string
	{
		return ($id === null || $id === '' || (int)$id === 0) ? '' : (int)$id;
	}

	private function dateOrNull(mixed $value): ?string
	{
		return ($value === null || $value === '') ? null : (string)$value;
	}
}
