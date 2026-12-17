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

use BaserCore\Utility\BcUtil;
use Cake\Utility\Inflector;

/**
 * 旧版の管理画面の URL（/admin/...）を 5 系の URL（/baser/admin/...）に読み替える
 *
 * アクセス制限・よく使う項目の URL に使う。版に依存しない。
 */
class AdminUrlConverter
{
	/**
	 * 読み替えの規則（先に一致したものを使う）
	 */
	private const RULES = [
		'/^\/admin\/favorites(\/|(?=\*)|$)/' => '/baser/admin/bc-favorite/favorites/',
		'/^\/admin\/editor_templates(\/|(?=\*)|$)/' => '/baser/admin/bc-editor-template/editor_templates/',
		'/^\/admin\/pages(\/|(?=\*)|$)/' => '/baser/admin/baser-core/pages/',
		'/^\/admin\/themes(\/|(?=\*)|$)/' => '/baser/admin/baser-core/themes/',
		'/^\/admin\/content_folders(\/|(?=\*)|$)/' => '/baser/admin/baser-core/content_folders/',
		'/^\/admin\/contents(\/|(?=\*)|$)/' => '/baser/admin/baser-core/contents/',
		'/^\/admin\/dblogs(\/|(?=\*)|$)/' => '/baser/admin/baser-core/dblogs/',
		'/^\/admin\/permissions(\/|(?=\*)|$)/' => '/baser/admin/baser-core/permissions/',
		'/^\/admin\/plugins(\/|(?=\*)|$)/' => '/baser/admin/baser-core/plugins/',
		'/^\/admin\/site_configs(\/|(?=\*)|$)/' => '/baser/admin/baser-core/site_configs/',
		'/^\/admin\/sites(\/|(?=\*)|$)/' => '/baser/admin/baser-core/sites/',
		'/^\/admin\/user_groups(\/|(?=\*)|$)/' => '/baser/admin/baser-core/user_groups/',
		'/^\/admin\/users(\/|(?=\*)|$)/' => '/baser/admin/baser-core/users/',
		'/^\/admin\/widget_areas(\/|(?=\*)|$)/' => '/baser/admin/bc-widget-area/widget_areas/',
		'/^\/admin\/tools(\/|(?=\*)|$)/' => '/baser/admin/baser-core/utilities/',
		'/^\/admin\/theme_files(\/|(?=\*)|$)/' => '/baser/admin/bc-theme-file/theme_files/',
		'/^\/admin\/theme_folders(\/|(?=\*)|$)/' => '/baser/admin/bc-theme-file/theme_folders/',
		'/^\/admin\/search_indices(\/|(?=\*)|$)/' => '/baser/admin/bc-search-index/search_indexes/',
		'/^\/admin\/theme_configs(\/|(?=\*)|$)/' => '/baser/admin/bc-theme-config/theme_configs/',
		'/^\/admin\/content_links(\/|(?=\*)|$)/' => '/baser/admin/bc-content-link/content_links/',
		'/^\/admin\/blog(\/|(?=\*)|$)/' => '/baser/admin/bc-blog/',
		'/^\/admin\/mail(\/|(?=\*)|$)/' => '/baser/admin/bc-mail/',
		'/^\/admin\/uploader(\/|(?=\*)|$)/' => '/baser/admin/bc-uploader/',
		'/^\/admin\/burger_editor(\/|(?=\*)|$)/' => '/baser/admin/burger-editor/',
		'/^\/admin\/optional_link(\/|(?=\*)|$)/' => '/baser/admin/optional-link/',
	];

	/**
	 * 読み替える。読み替えられないときは元の値を返す
	 *
	 * @param string $url
	 * @return string
	 */
	public static function convert(string $url): string
	{
		foreach(self::RULES as $pattern => $replacement) {
			$converted = preg_replace($pattern, $replacement, $url);
			if ($converted !== $url) return $converted;
		}
		// 上に無いプラグインの管理画面（/admin/baser_partner/... など）は、
		// 移行先にそのプラグインがあれば /baser/admin/baser-partner/... に読み替える
		if (preg_match('/^\/admin\/([a-z0-9_]+)(\/|(?=\*)|$)(.*)$/', $url, $matches)) {
			$plugin = Inflector::camelize($matches[1]);
			if (BcUtil::getPluginPath($plugin)) {
				return '/baser/admin/' . Inflector::dasherize($matches[1]) . '/' . $matches[3];
			}
		}
		return $url;
	}
}
