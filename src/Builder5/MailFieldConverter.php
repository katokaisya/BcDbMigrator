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
 * 旧版のメールフォームの項目（mail_fields）の 1 行を 5 系の形に直す
 *
 * rows → text_rows、入力チェック（valid）の読み替え、null → ''
 */
class MailFieldConverter
{
	/**
	 * @param array $record 旧版の mail_fields の 1 行
	 * @return array 5 系の mail_fields の 1 行
	 */
	public static function convert(array $record): array
	{
		$record['text_rows'] = $record['rows'] ?? null;
		unset($record['rows']);
		$record['valid'] = $record['valid'] ?? '';
		$record['valid_ex'] = (string)($record['valid_ex'] ?? '');
		$record['options'] = (string)($record['options'] ?? '');
		if ($record['valid'] === 'VALID_NOT_EMPTY') $record['valid'] = 1;
		if ($record['valid'] === 'VALID_EMAIL') {
			$record['valid'] = 1;
			$record['valid_ex'] = self::append($record['valid_ex'], ',', 'VALID_EMAIL');
		}
		if ($record['valid'] === '/^(|[0-9]+)$/') {
			unset($record['valid']);
			$record['valid_ex'] = self::append($record['valid_ex'], ',', 'VALID_NUMBER');
		}
		if (!empty($record['valid']) && $record['valid'] === '/^([0-9]+)$/') {
			$record['valid'] = 1;
			$record['valid_ex'] = self::append($record['valid_ex'], ',', 'VALID_NUMBER');
		}
		if (!empty($record['valid']) && $record['valid'] === '/^(|[0-9\-]+)$/') {
			unset($record['valid']);
			$record['options'] = self::append($record['options'], '|', 'regex|^(|[0-9\-]+)$');
		}
		if (!empty($record['valid']) && $record['valid'] === '/^([0-9\-]+)$/') {
			$record['valid'] = 1;
			$record['options'] = self::append($record['options'], '|', 'regex|^([0-9\-]+)$');
		}
		$validEx = $record['valid_ex'] ? explode(',', $record['valid_ex']) : [];
		$key = array_search('VALID_NOT_UNCHECKED', $validEx);
		if ($key !== false) {
			$record['valid'] = 1;
			unset($validEx[$key]);
			$record['valid_ex'] = implode(',', $validEx);
		}
		foreach($record as $key => $value) {
			if (is_null($value)) $record[$key] = '';
		}
		return $record;
	}

	private static function append(string $value, string $separator, string $item): string
	{
		return ($value === '' ? '' : $value . $separator) . $item;
	}
}
