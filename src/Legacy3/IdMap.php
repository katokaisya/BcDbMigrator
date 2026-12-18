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

/**
 * 3 系の ID から 5 系の ID への対応
 *
 * $kind は site・folder・page・blog・mail。3 系の ID は数値のほか、名前（メールの messages など）も使える。
 */
class IdMap
{
	/** @var array<string, array<int|string, int>> */
	private array $map = [];

	public function set(string $kind, int|string $oldId, int $newId): void
	{
		$this->map[$kind][$this->key($oldId)] = $newId;
	}

	public function get(string $kind, int|string $oldId): ?int
	{
		return $this->map[$kind][$this->key($oldId)] ?? null;
	}

	/**
	 * @return array<int|string, int> 3 系の ID => 5 系の ID
	 */
	public function all(string $kind): array
	{
		return $this->map[$kind] ?? [];
	}

	/** DB から読んだ '3' と 3 を同じものとして扱う */
	private function key(int|string $oldId): int|string
	{
		return is_string($oldId) && ctype_digit($oldId) ? (int)$oldId : $oldId;
	}
}
