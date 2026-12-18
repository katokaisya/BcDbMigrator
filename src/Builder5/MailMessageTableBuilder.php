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

use BaserCore\Service\BcDatabaseService;
use Cake\Database\Schema\TableSchema;
use Cake\Datasource\ConnectionManager;

/**
 * メールの受信内容の表（mail_message_<メールフォームID>）を、移行したメールの項目から作り直す
 *
 * 受信内容の表はメールフォームごとに列が異なる。移行先のサイトにある表の定義のまま復元すると、
 * 移行したメールフォームの項目と列が合わず、送信された内容が保存されない。
 * 変換用の接続に表を作って行を入れ、その定義を書き出す。移行先のサイトの表には触れない。
 * （5.2.x の BcDbMigrator5Component::_rebuildMailMessageSchemas() と同じ列）
 */
class MailMessageTableBuilder
{
	/**
	 * 表を作り直して行を入れ、スキーマを書き出す
	 *
	 * @param string $connectionName 変換用の接続（bc_new_）
	 * @param int $mailContentId 5 系のメールフォームの ID
	 * @param list<string> $fieldNames メールの項目名（並び順）
	 * @param list<array> $rows 受信内容の行
	 * @param string $schemaPath スキーマ（MailMessage<ID>Schema.php）の書き出し先
	 * @return int 入れた行数
	 */
	public function build(string $connectionName, int $mailContentId, array $fieldNames, array $rows, string $schemaPath): int
	{
		$db = ConnectionManager::get($connectionName);
		$prefix = $db->config()['prefix'] ?? '';
		$tableName = 'mail_message_' . $mailContentId;
		$schema = new TableSchema($prefix . $tableName);
		$schema->addColumn('id', ['type' => 'integer', 'null' => false, 'autoIncrement' => true]);
		$schema->addColumn('modified', ['type' => 'datetime', 'null' => true, 'default' => null]);
		$schema->addColumn('created', ['type' => 'datetime', 'null' => true, 'default' => null]);
		foreach($fieldNames as $fieldName) {
			// 既存の列（id・created・modified）と重なる項目は追加しない
			if (!$fieldName || $schema->hasColumn($fieldName)) continue;
			$schema->addColumn($fieldName, ['type' => 'text', 'null' => true, 'default' => null]);
		}
		$schema->addConstraint('primary', ['type' => 'primary', 'columns' => ['id']]);
		if (in_array($prefix . $tableName, $db->getSchemaCollection()->listTables(), true)) {
			foreach($schema->dropSql($db) as $sql) $db->execute($sql);
		}
		foreach($schema->createSql($db) as $sql) $db->execute($sql);
		// 作り直した表を読み直させる（同じ名前の古い定義がキャッシュに残らないように）
		$db->getSchemaCollection()->describe($prefix . $tableName, ['forceRefresh' => true]);

		$result = (new NewTableWriter($connectionName))->write($tableName, $rows);

		if (!(new BcDatabaseService())->writeSchema($tableName, ['path' => $schemaPath, 'prefix' => $prefix])) {
			throw new \RuntimeException($tableName . ' のスキーマを書き出せませんでした。');
		}
		return $result['written'];
	}
}
