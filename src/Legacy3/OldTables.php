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

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * 変換用の接続（bc_old_）に読み込んだ 3 系の表を読む
 *
 * ORM を通さず、表の行をそのまま配列で返す（3 系の表に対応する Table クラスは無いため）。
 */
class OldTables
{
	private Connection $db;

	private string $prefix;

	/** @var list<string>|null 接頭辞を除いた表名 */
	private ?array $names = null;

	public function __construct(string $connectionName)
	{
		$this->db = ConnectionManager::get($connectionName);
		$this->prefix = $this->db->config()['prefix'] ?? '';
	}

	/**
	 * 表があるかどうか
	 *
	 * @param string $table 接頭辞を除いた表名
	 */
	public function has(string $table): bool
	{
		return in_array($table, $this->names(), true);
	}

	/**
	 * 表の行をすべて id 順で返す。表が無ければ []
	 *
	 * @param string $table 接頭辞を除いた表名
	 * @return list<array>
	 */
	public function rows(string $table): array
	{
		if (!$this->has($table)) return [];
		$fullName = $this->prefix . $table;
		$driver = $this->db->getDriver();
		$columns = $this->db->getSchemaCollection()->describe($fullName)->columns();
		$sql = 'SELECT * FROM ' . $driver->quoteIdentifier($fullName);
		if (in_array('id', $columns, true)) $sql .= ' ORDER BY ' . $driver->quoteIdentifier('id');
		return $this->db->execute($sql)->fetchAll('assoc');
	}

	/**
	 * 接頭辞を除いた表名の一覧
	 *
	 * @return list<string>
	 */
	public function names(): array
	{
		if ($this->names !== null) return $this->names;
		$names = [];
		foreach($this->db->getSchemaCollection()->listTables() as $table) {
			if ($this->prefix !== '' && !str_starts_with($table, $this->prefix)) continue;
			$names[] = substr($table, strlen($this->prefix));
		}
		return $this->names = $names;
	}
}
