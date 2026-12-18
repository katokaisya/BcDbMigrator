<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Utility;

/**
 * 展開したバックアップの版を、直下のフォルダで判定する
 *
 * 管理画面のバックアップは、コアの表を 3 系は baser/、4 系は core/ に入れる（プラグインの表はどちらも plugin/）。
 */
class BackupInspector
{
	/**
	 * 4 系のバックアップを渡されたときの文言
	 */
	public const FOUR_SERIES_MESSAGE = '4系のバックアップは 5.2.x ブランチの BcDbMigrator を使用してください。';

	/**
	 * @param string $tmpPath 展開したフォルダ
	 * @return int|null 3・4、判定できなければ null
	 */
	public static function detect(string $tmpPath): ?int
	{
		$tmpPath = rtrim($tmpPath, '/\\') . DIRECTORY_SEPARATOR;
		if (is_dir($tmpPath . 'baser')) return 3;
		if (is_dir($tmpPath . 'core')) return 4;
		return null;
	}
}
