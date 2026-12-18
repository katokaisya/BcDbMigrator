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
use Cake\Datasource\ConnectionManager;
use Cake\Log\LogTrait;
use Psr\Log\LogLevel;

/**
 * サイト・コンテンツの説明文とキーワードを、BcSeo の seo_metas の行にする
 *
 * 5 系では説明文とキーワードを sites・contents の列ではなく BcSeo の seo_metas に保存する。
 * seo_metas の列は 255 文字までなので、超える値は切って、切ったものを返す。
 */
class SeoMetaWriter
{
	use LogTrait;

	/** seo_metas の description・keywords の最大の文字数 */
	public const MAX_LENGTH = 255;

	/**
	 * 移行先に seo_metas を用意する
	 *
	 * 移行先に seo_metas が無いときは、BcSeo のマイグレーションを流して作る
	 * （`bin/cake migrations migrate -p BcSeo` と同じ）。
	 * BcSeo が無い環境では作れないため、移さない旨をログに残す。
	 * （5.2.x の BcDbMigrator5Component::_prepareSeoMetas() を移したもの）
	 *
	 * @return bool seo_metas を用意できたかどうか
	 */
	public function prepare(): bool
	{
		if ($this->hasTable()) return true;
		try {
			/** @var \BaserCore\BcPlugin $plugin */
			$plugin = CakePlugin::getCollection()->create('BcSeo');
		} catch (\Throwable $e) {
			$this->log('移行先に BcSeo が無いため、サイト・コンテンツの説明文とキーワードは移行しません。', LogLevel::WARNING, 'migrate_db');
			return false;
		}
		try {
			// 'default' が別名（テストでは test）のときも、実際の接続先に流すため設定名を渡す
			$plugin->migrate(['connection' => ConnectionManager::get('default')->configName()]);
		} catch (\Throwable $e) {
			$this->log('seo_metas の作成に失敗しました: ' . $e->getMessage(), LogLevel::ERROR, 'migrate_db');
		}
		if (!$this->hasTable()) {
			$this->log('seo_metas を作成できなかったため、サイト・コンテンツの説明文とキーワードは移行しません。', LogLevel::ERROR, 'migrate_db');
			return false;
		}
		$this->log('移行先に seo_metas が無かったため、BcSeo のマイグレーションを実行して作成しました。', LogLevel::INFO, 'migrate_db');
		return true;
	}

	/**
	 * seo_metas の行を作る
	 *
	 * 説明文とキーワードが両方空のものは捨てる。255 文字を超える値は切り、truncated に載せる。
	 *
	 * @param list<array{table_alias:string, entity_id:int, description:string, keywords:string}> $items
	 * @return array{rows:list<array>, truncated:list<array{table_alias:string, entity_id:int, column:string, length:int}>}
	 */
	public function rows(array $items): array
	{
		$rows = [];
		$truncated = [];
		foreach($items as $item) {
			$item['description'] = (string)($item['description'] ?? '');
			$item['keywords'] = (string)($item['keywords'] ?? '');
			if ($item['description'] === '' && $item['keywords'] === '') continue;
			foreach(['description', 'keywords'] as $column) {
				$length = mb_strlen($item[$column]);
				if ($length <= self::MAX_LENGTH) continue;
				$item[$column] = mb_substr($item[$column], 0, self::MAX_LENGTH);
				$truncated[] = [
					'table_alias' => $item['table_alias'],
					'entity_id' => $item['entity_id'],
					'column' => $column,
					'length' => $length,
				];
			}
			$item['table_id'] = 0;
			$rows[] = $item;
		}
		return ['rows' => $rows, 'truncated' => $truncated];
	}

	/**
	 * 移行先に seo_metas があるかどうか
	 */
	private function hasTable(): bool
	{
		$db = ConnectionManager::get('default');
		return in_array(($db->config()['prefix'] ?? '') . 'seo_metas', $db->getSchemaCollection()->listTables(), true);
	}
}
