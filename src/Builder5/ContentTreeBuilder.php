<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Builder5;

/**
 * contents の行に、入れ子集合（lft・rght・level）と url を付ける
 *
 * - 並びは入力の順（兄弟の順）
 * - url は親の url＋name。フォルダ・ブログ・メールは末尾に / を付ける
 * - メインサイトのルート（site_root、親なし）は /、サブサイトのルートは /<name>/（5 系ではルートの name が alias）
 */
class ContentTreeBuilder
{
	private const FOLDER_TYPES = ['ContentFolder', 'BlogContent', 'MailContent'];

	/**
	 * @param array $contents id・parent_id・site_id・name・type・site_root を持つ行
	 * @return array lft・rght・level・url を付けた行（入力の順）
	 */
	public static function build(array $contents): array
	{
		$children = [];
		$roots = [];
		$ids = array_column($contents, 'id');
		foreach($contents as $index => $content) {
			$parentId = $content['parent_id'] ?? null;
			if ($parentId === null || !in_array($parentId, $ids)) {
				$roots[] = $index;
			} else {
				$children[$parentId][] = $index;
			}
		}
		$counter = 1;
		foreach($roots as $index) {
			self::walk($contents, $children, $index, 0, '', $counter);
		}
		return $contents;
	}

	private static function walk(array &$contents, array $children, int $index, int $level, string $parentUrl, int &$counter): void
	{
		$content = &$contents[$index];
		$isFolder = in_array($content['type'], self::FOLDER_TYPES, true);
		if (!empty($content['site_root'])) {
			$url = ($content['parent_id'] ?? null) === null || (string)$content['name'] === ''
				? '/'
				: '/' . $content['name'] . '/';
		} else {
			$url = $parentUrl . $content['name'] . ($isFolder ? '/' : '');
		}
		$content['url'] = $url;
		$content['level'] = $level;
		$content['lft'] = $counter++;
		unset($content);
		foreach($children[$contents[$index]['id']] ?? [] as $child) {
			self::walk($contents, $children, $child, $level + 1, $url, $counter);
		}
		$contents[$index]['rght'] = $counter++;
	}
}
