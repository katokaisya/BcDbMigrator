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

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * 変換用の接続（bc_new_）の 5 系の表に行を書く
 *
 * ORM を通さず Connection::insert() で入れる（ビヘイビア・イベントの影響を受けないため）。
 * 行の列のうち 5 系の表に無いものは落とし、落とした列名を返す。
 */
class NewTableWriter
{
	private Connection $db;

	public function __construct(string $connectionName)
	{
		$this->db = ConnectionManager::get($connectionName);
	}

	/**
	 * 表を空にしてから行を入れる
	 *
	 * @param string $table 接頭辞を除いた表名
	 * @param array $rows
	 * @return array{written:int, droppedColumns:list<string>}
	 */
	public function write(string $table, array $rows): array
	{
		$this->truncate($table);
		$schema = $this->db->getSchemaCollection()->describe($this->fullName($table));
		$columns = $schema->columns();
		$types = [];
		foreach($columns as $column) $types[$column] = $schema->getColumnType($column);
		$dropped = [];
		$written = 0;
		foreach($rows as $row) {
			$data = [];
			foreach($row as $column => $value) {
				if (!in_array($column, $columns, true)) {
					$dropped[$column] = true;
					continue;
				}
				$data[$column] = $value;
			}
			if (!$data) continue;
			$this->db->insert($this->fullName($table), $data, array_intersect_key($types, $data));
			$written++;
		}
		return ['written' => $written, 'droppedColumns' => array_keys($dropped)];
	}

	/**
	 * 表を空にする
	 *
	 * @param string $table 接頭辞を除いた表名
	 */
	public function truncate(string $table): void
	{
		$schema = $this->db->getSchemaCollection()->describe($this->fullName($table));
		foreach($schema->truncateSql($this->db) as $sql) $this->db->execute($sql);
	}

	private function fullName(string $table): string
	{
		return ($this->db->config()['prefix'] ?? '') . $table;
	}
}
