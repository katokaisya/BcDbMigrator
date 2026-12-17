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

use Cake\Core\Plugin as CakePlugin;
use Cake\Log\Log;

/**
 * 旧版のエディタの設定値（site_configs.editor）を 5 系の値に読み替える
 *
 * 旧版の BurgerEditor（BurgerEditor.BurgerEditor）は、5 系ではコアの BcBurgerEditor になる。
 * BcBurgerEditor が読み込まれていないときや、読み替えられない値のときは CKEditor にする。
 */
class EditorConverter
{
	/**
	 * @param string $editor 旧版の値
	 * @return string 5 系の値
	 */
	public static function convert(string $editor): string
	{
		$map = [
			'BcCkeditor' => 'BaserCore.BcCkeditor',
			'BurgerEditor.BurgerEditor' => 'BcBurgerEditor.BurgerEditor',
			'none' => 'none',
		];
		$converted = $map[$editor] ?? 'BaserCore.BcCkeditor';
		if ($converted === 'BcBurgerEditor.BurgerEditor' && !CakePlugin::isLoaded('BcBurgerEditor')) {
			Log::write('warning', 'BcBurgerEditor が読み込まれていないため、エディタを CKEditor にしました。', ['scope' => 'migrate_db']);
			return 'BaserCore.BcCkeditor';
		}
		return $converted;
	}
}
