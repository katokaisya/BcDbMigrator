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

use BcDbMigrator\Builder5\MailFieldConverter;
use BcDbMigrator\Builder5\MigrationReport;

/**
 * 3 系のブログ・メールから、5 系のブログ・メールの行を作る
 *
 * - ブログ・メールの 5 系の ID は 3 系の ID のまま（ファイルの置き場所 files/blog/<id>/ などに合わせるため）
 * - コンテンツはメインサイトのトップフォルダ（contents の ID 1）の直下に、3 系の name で置く
 * - 3 系の name・title・layout・status・exclude_search は contents の列にする（5 系の表には無い）
 * - 受信内容は、`messages`（名前が messages のメール）と `<name>_messages` を、対応するメールの ID ごとにまとめる
 */
class BlogMailReader3
{
	/** メインサイトのトップフォルダの contents の ID（SiteReader3 が作る） */
	private const ROOT_CONTENT_ID = 1;

	private const BLOG_CONTENT_COLUMNS = ['id', 'description', 'template', 'list_count', 'list_direction', 'feed_count', 'tag_use', 'comment_use', 'comment_approve', 'auth_captcha', 'widget_area', 'eye_catch_size', 'use_content', 'created', 'modified'];
	private const BLOG_CATEGORY_COLUMNS = ['id', 'blog_content_id', 'no', 'name', 'title', 'status', 'parent_id', 'lft', 'rght', 'created', 'modified'];
	private const BLOG_TAG_COLUMNS = ['id', 'name', 'created', 'modified'];
	private const BLOG_POST_TAG_COLUMNS = ['id', 'blog_post_id', 'blog_tag_id', 'created', 'modified'];
	private const BLOG_COMMENT_COLUMNS = ['id', 'blog_content_id', 'blog_post_id', 'no', 'status', 'name', 'email', 'url', 'message', 'created', 'modified'];
	private const MAIL_CONTENT_COLUMNS = ['id', 'description', 'sender_1', 'sender_2', 'sender_name', 'subject_user', 'subject_admin', 'form_template', 'mail_template', 'redirect_url', 'widget_area', 'ssl_on', 'save_info', 'auth_captcha', 'publish_begin', 'publish_end', 'created', 'modified'];
	private const MAIL_FIELD_COLUMNS = ['id', 'mail_content_id', 'no', 'name', 'field_name', 'type', 'head', 'attention', 'before_attachment', 'after_attachment', 'source', 'size', 'text_rows', 'maxlength', 'options', 'class', 'default_value', 'description', 'group_field', 'group_valid', 'valid', 'valid_ex', 'auto_convert', 'not_empty', 'use_field', 'no_send', 'sort', 'created', 'modified'];

	/** 3 系の null を '' にする列（文字の列）。数値・日時の列は null のまま */
	private const TEXT_COLUMNS = ['name', 'title', 'description', 'template', 'list_direction', 'eye_catch_size', 'content', 'detail', 'content_draft', 'detail_draft', 'eye_catch', 'email', 'url', 'message', 'sender_1', 'sender_2', 'sender_name', 'subject_user', 'subject_admin', 'form_template', 'mail_template', 'redirect_url'];

	private int $nextContentId = 1;

	/**
	 * @return array{contents:list<array>, blog_contents:list<array>, blog_posts:list<array>, blog_categories:list<array>, blog_tags:list<array>, blog_posts_blog_tags:list<array>, blog_comments:list<array>, mail_contents:list<array>, mail_fields:list<array>, mail_messages:array<int, array{fields:list<string>, rows:list<array>}>}
	 */
	public function read(OldTables $old, IdMap $map, MigrationReport $report): array
	{
		// SiteReader3 が使った contents の ID の続きから振る
		$used = array_merge([self::ROOT_CONTENT_ID], array_values($map->all('folder')), array_values($map->all('page')));
		$this->nextContentId = max($used) + 1;

		$result = [
			'contents' => [],
			'blog_contents' => [],
			'blog_posts' => [],
			'blog_categories' => $this->pick($old->rows('blog_categories'), self::BLOG_CATEGORY_COLUMNS),
			'blog_tags' => $this->pick($old->rows('blog_tags'), self::BLOG_TAG_COLUMNS),
			'blog_posts_blog_tags' => $this->pick($old->rows('blog_posts_blog_tags'), self::BLOG_POST_TAG_COLUMNS),
			'blog_comments' => $this->pick($old->rows('blog_comments'), self::BLOG_COMMENT_COLUMNS),
			'mail_contents' => [],
			'mail_fields' => [],
			'mail_messages' => [],
		];

		foreach($old->rows('blog_contents') as $blog) {
			$id = (int)$blog['id'];
			$result['blog_contents'][] = $this->pick([$blog], self::BLOG_CONTENT_COLUMNS)[0];
			$result['contents'][] = $this->content($blog, 'BcBlog', 'BlogContent', (string)($blog['layout'] ?? ''));
			$map->set('blog', $id, $this->nextContentId - 1);
			$report->addFileMove('files/blog/' . $blog['name'] . '/', 'files/blog/' . $id . '/');
		}

		foreach($old->rows('blog_posts') as $post) {
			$row = $post;
			$row['title'] = $post['name'];
			$row['name'] = '';
			$row['posted'] = ($post['posts_date'] ?? '') !== '' && $post['posts_date'] !== null ? $post['posts_date'] : $post['created'];
			$result['blog_posts'][] = $this->pick([$row], ['id', 'blog_content_id', 'no', 'name', 'title', 'content', 'detail', 'blog_category_id', 'user_id', 'status', 'posted', 'content_draft', 'detail_draft', 'publish_begin', 'publish_end', 'exclude_search', 'eye_catch', 'created', 'modified'])[0];
		}

		$mailsByName = [];
		foreach($old->rows('mail_contents') as $mail) {
			$id = (int)$mail['id'];
			$mailsByName[(string)$mail['name']] = $id;
			$result['mail_contents'][] = $this->pick([$mail], self::MAIL_CONTENT_COLUMNS)[0];
			$result['contents'][] = $this->content($mail, 'BcMail', 'MailContent', (string)($mail['layout_template'] ?? ''));
			$map->set('mail', $id, $this->nextContentId - 1);
			$report->addFileMove('files/mail/limited/' . $mail['name'] . '/', 'files/mail/limited/' . $id . '/');
			$result['mail_messages'][$id] = ['fields' => [], 'rows' => []];
		}

		$fields = $old->rows('mail_fields');
		usort($fields, fn($a, $b) => [(int)$a['mail_content_id'], (int)($a['sort'] ?? 0), (int)$a['id']] <=> [(int)$b['mail_content_id'], (int)($b['sort'] ?? 0), (int)$b['id']]);
		foreach($fields as $field) {
			$converted = MailFieldConverter::convert($field);
			$result['mail_fields'][] = $this->pickConverted($converted);
			$mailId = (int)$field['mail_content_id'];
			$fieldName = (string)($field['field_name'] ?? '');
			if (isset($result['mail_messages'][$mailId]) && $fieldName !== '' && !in_array($fieldName, $result['mail_messages'][$mailId]['fields'], true)) {
				$result['mail_messages'][$mailId]['fields'][] = $fieldName;
			}
		}

		// 受信内容の表：messages は名前が messages のメール、<name>_messages は名前が <name> のメール
		foreach($old->names() as $table) {
			if ($table === 'messages') {
				$name = 'messages';
			} elseif (str_ends_with($table, '_messages')) {
				$name = substr($table, 0, -strlen('_messages'));
			} else {
				continue;
			}
			if (!isset($mailsByName[$name])) {
				$report->addSkippedTable($table, '対応するメールフォーム（名前「' . $name . '」）が無いため');
				continue;
			}
			$result['mail_messages'][$mailsByName[$name]]['rows'] = $old->rows($table);
		}

		return $result;
	}

	/**
	 * ブログ・メールの contents の行（トップフォルダの直下）
	 */
	private function content(array $row, string $plugin, string $type, string $layoutTemplate): array
	{
		$status = (bool)($row['status'] ?? false);
		return [
			'id' => $this->nextContentId++,
			'name' => (string)$row['name'],
			'plugin' => $plugin,
			'type' => $type,
			'entity_id' => (int)$row['id'],
			'site_id' => 1,
			'alias_id' => null,
			'main_site_content_id' => null,
			'parent_id' => self::ROOT_CONTENT_ID,
			'title' => (string)($row['title'] ?? '') !== '' ? (string)$row['title'] : (string)$row['name'],
			'eyecatch' => '',
			'author_id' => null,
			'layout_template' => $layoutTemplate,
			'status' => $status,
			'publish_begin' => null,
			'publish_end' => null,
			'self_status' => $status,
			'self_publish_begin' => null,
			'self_publish_end' => null,
			'exclude_search' => (bool)($row['exclude_search'] ?? false),
			'created_date' => $row['created'] ?? null,
			'modified_date' => $row['modified'] ?? null,
			'site_root' => false,
			'deleted_date' => null,
			'exclude_menu' => false,
			'blank_link' => false,
			'created' => $row['created'] ?? null,
			'modified' => $row['modified'] ?? null,
		];
	}

	/**
	 * 5 系の列だけを取り出す。3 系に無い列は入れない。文字の列の null は ''、それ以外の '' は null
	 *
	 * @param list<array> $rows
	 * @param list<string> $columns
	 * @return list<array>
	 */
	private function pick(array $rows, array $columns): array
	{
		$picked = [];
		foreach($rows as $row) {
			$out = [];
			foreach($columns as $column) {
				if (!array_key_exists($column, $row)) continue;
				$value = $row[$column];
				if (in_array($column, self::TEXT_COLUMNS, true)) {
					$value = (string)($value ?? '');
				} elseif ($value === '') {
					$value = null;
				}
				$out[$column] = $value;
			}
			$picked[] = $out;
		}
		return $picked;
	}

	/**
	 * MailFieldConverter の結果（null は '' 済み）から 5 系の列を取り出す
	 */
	private function pickConverted(array $field): array
	{
		$out = [];
		foreach(self::MAIL_FIELD_COLUMNS as $column) {
			if (array_key_exists($column, $field)) $out[$column] = $field[$column];
		}
		return $out;
	}
}
