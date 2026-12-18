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
 * 変換の報告（MIGRATION_REPORT.md と file_moves.json）
 *
 * 変換の途中で件数・警告・移さなかったもの・重点 QC のページなどをためて、最後に書き出す。
 */
class MigrationReport
{
	/** @var list<array{table:string, source:int, written:int}> */
	private array $counts = [];
	/** @var list<string> */
	private array $warnings = [];
	/** @var list<array{table:string, reason:string}> */
	private array $skippedTables = [];
	/** @var list<array{table:string, id:string, column:string}> */
	private array $possiblyLost = [];
	/** @var list<array{from:string, to:string}> */
	private array $fileMoves = [];
	/** @var list<array{url:string, title:string, handling:string}> */
	private array $qcPages = [];
	/** @var list<array{table_alias:string, entity_id:int, column:string, length:int}> */
	private array $truncated = [];
	/** @var list<array{table:string, columns:list<string>}> */
	private array $skippedColumns = [];

	public function addCount(string $table, int $source, int $written): void
	{
		$this->counts[] = ['table' => $table, 'source' => $source, 'written' => $written];
	}

	public function addWarning(string $message): void
	{
		$this->warnings[] = $message;
	}

	public function addSkippedTable(string $table, string $reason): void
	{
		$this->skippedTables[] = ['table' => $table, 'reason' => $reason];
	}

	public function addPossiblyLost(string $table, string $id, string $column): void
	{
		$this->possiblyLost[] = ['table' => $table, 'id' => $id, 'column' => $column];
	}

	public function addFileMove(string $from, string $to): void
	{
		$this->fileMoves[] = ['from' => $from, 'to' => $to];
	}

	public function addQcPage(string $url, string $title, string $handling): void
	{
		$this->qcPages[] = ['url' => $url, 'title' => $title, 'handling' => $handling];
	}

	public function addTruncated(string $tableAlias, int $entityId, string $column, int $length): void
	{
		$this->truncated[] = ['table_alias' => $tableAlias, 'entity_id' => $entityId, 'column' => $column, 'length' => $length];
	}

	/**
	 * @param list<string> $columns
	 */
	public function addSkippedColumns(string $table, array $columns): void
	{
		if (!$columns) return;
		$this->skippedColumns[] = ['table' => $table, 'columns' => array_values($columns)];
	}

	/**
	 * $dir/MIGRATION_REPORT.md と $dir/file_moves.json を書く
	 */
	public function write(string $dir): void
	{
		if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
			throw new \RuntimeException($dir . ' を作成できませんでした。');
		}
		file_put_contents($dir . DIRECTORY_SEPARATOR . 'MIGRATION_REPORT.md', $this->toMarkdown());
		file_put_contents(
			$dir . DIRECTORY_SEPARATOR . 'file_moves.json',
			json_encode($this->fileMoves, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
		);
	}

	private function toMarkdown(): string
	{
		$lines = ['# 移行の報告', ''];

		$lines = array_merge($lines, $this->table('件数', ['表', '変換元', '書いた件数'], array_map(
			fn($c) => [$c['table'], (string)$c['source'], (string)$c['written']], $this->counts)));

		$lines[] = '## 警告';
		$lines[] = '';
		if ($this->warnings) {
			foreach($this->warnings as $warning) $lines[] = '- ' . $this->inline($warning);
		} else {
			$lines[] = 'なし';
		}
		$lines[] = '';

		$lines = array_merge($lines, $this->table('移さなかった表', ['表', '理由'], array_map(
			fn($s) => [$s['table'], $s['reason']], $this->skippedTables)));
		$lines = array_merge($lines, $this->table('文字が欠けた可能性', ['表', 'ID', '列'], array_map(
			fn($p) => [$p['table'], $p['id'], $p['column']], $this->possiblyLost)));
		$lines = array_merge($lines, $this->table('ファイルの置き場所の付け替え', ['元', '先'], array_map(
			fn($m) => [$m['from'], $m['to']], $this->fileMoves)));
		$lines = array_merge($lines, $this->table('重点 QC のページ', ['URL', 'タイトル', '扱い'], array_map(
			fn($q) => [$q['url'], $q['title'], $q['handling']], $this->qcPages)));
		$lines = array_merge($lines, $this->table('切った値', ['対象', 'ID', '列', '元の文字数'], array_map(
			fn($t) => [$t['table_alias'], (string)$t['entity_id'], $t['column'], (string)$t['length']], $this->truncated)));
		$lines = array_merge($lines, $this->table('落とした列', ['表', '列'], array_map(
			fn($s) => [$s['table'], implode(', ', $s['columns'])], $this->skippedColumns)));

		return implode("\n", $lines);
	}

	/**
	 * 見出しと表の行を作る。行が無ければ「なし」
	 *
	 * @param list<string> $header
	 * @param list<list<string>> $rows
	 * @return list<string>
	 */
	private function table(string $heading, array $header, array $rows): array
	{
		$lines = ['## ' . $heading, ''];
		if (!$rows) {
			return array_merge($lines, ['なし', '']);
		}
		$lines[] = '| ' . implode(' | ', $header) . ' |';
		$lines[] = '|' . str_repeat(' --- |', count($header));
		foreach($rows as $row) {
			$lines[] = '| ' . implode(' | ', array_map(fn($v) => $this->cell($v), $row)) . ' |';
		}
		$lines[] = '';
		return $lines;
	}

	/** 表のセルで崩れる文字（| と改行）を逃がす */
	private function cell(string $value): string
	{
		return str_replace('|', '\|', $this->inline($value));
	}

	private function inline(string $value): string
	{
		return str_replace(["\r\n", "\r", "\n"], ' ', $value);
	}
}
