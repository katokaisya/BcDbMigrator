<?php
/**
 * 3 系のテスト用データ（backup/baser・backup/plugin の CSV）を作る
 *
 * 値はすべて作ったもの。管理画面のバックアップと同じく SJIS で書き出す。
 * 中身を変えたら、このスクリプトを流し直して CSV を作り直す：
 *   php tests/Fixture/Legacy3/build_csv.php
 */

$dir = __DIR__ . '/backup';
$at = '2020-01-01 00:00:00';

$tables = [
	'baser' => [
		'site_configs' => [
			['id' => 1, 'name' => 'name', 'value' => 'テストサイト'],
			['id' => 2, 'name' => 'description', 'value' => str_repeat('テストの説明文です。', 30)],
			['id' => 3, 'name' => 'keyword', 'value' => 'テスト,サンプル'],
			['id' => 4, 'name' => 'editor', 'value' => 'BurgerEditor.BurgerEditor'],
			['id' => 5, 'name' => 'mobile', 'value' => '0'],
			['id' => 6, 'name' => 'smartphone', 'value' => '0'],
		],
		'page_categories' => [
			['id' => 1, 'parent_id' => '', 'lft' => 1, 'rght' => 2, 'name' => 'mobile', 'title' => 'モバイル', 'sort' => 1, 'contents_navi' => 0, 'owner_id' => '', 'layout_template' => '', 'content_template' => ''],
			['id' => 2, 'parent_id' => '', 'lft' => 3, 'rght' => 4, 'name' => 'smartphone', 'title' => 'スマートフォン', 'sort' => 2, 'contents_navi' => 0, 'owner_id' => '', 'layout_template' => '', 'content_template' => ''],
			['id' => 3, 'parent_id' => '', 'lft' => 5, 'rght' => 8, 'name' => 'senior', 'title' => 'シニア', 'sort' => 3, 'contents_navi' => 0, 'owner_id' => '', 'layout_template' => '', 'content_template' => ''],
			['id' => 4, 'parent_id' => 3, 'lft' => 6, 'rght' => 7, 'name' => 'care', 'title' => '介護', 'sort' => 4, 'contents_navi' => 0, 'owner_id' => '', 'layout_template' => '', 'content_template' => ''],
		],
		'pages' => [
			self_page(1, 'index', 'トップページ', '', '/index', '<p>トップの本文</p>', 'トップの説明', '', '', ''),
			self_page(2, 'index', 'シニアのトップ', 3, '/senior/index', '<p>シニアの本文</p>', '', '2020-04-01 10:00:00', '2030-03-31 23:59:59', ''),
			self_page(3, 'flow', '介護の流れ', 4, '/senior/care/flow', '<p>流れの本文</p>', '', '', '', '<?php echo 1; ?>'),
			self_page(4, 'access', 'アクセス', '', '/access', '<p>アクセスの本文</p>', '', '', '', '<script>console.log("access");</script>'),
			self_page(5, 'about', '会社概要', '', '/about', '<p>会社?概要の本文</p>', '', '', '', ''),
		],
		'contents' => [
			['id' => 1, 'type' => 'ページ', 'model' => 'Page', 'model_id' => 1, 'category' => '', 'title' => 'トップページ', 'detail' => 'トップの本文', 'url' => '/', 'status' => 1, 'priority' => '0.5'],
		],
		'plugin_contents' => [
			['id' => 1, 'content_id' => 1, 'name' => 'news', 'plugin' => 'blog'],
			['id' => 2, 'content_id' => 1, 'name' => 'contact', 'plugin' => 'mail'],
			['id' => 3, 'content_id' => 2, 'name' => 'messages', 'plugin' => 'mail'],
		],
		'users' => [
			['id' => 1, 'name' => 'admin', 'password' => str_repeat('0', 40), 'real_name_1' => '管理', 'real_name_2' => '', 'email' => 'admin@example.com', 'user_group_id' => 1, 'nickname' => ''],
			['id' => 2, 'name' => 'operator', 'password' => str_repeat('1', 40), 'real_name_1' => '運営', 'real_name_2' => '', 'email' => 'operator@example.com', 'user_group_id' => 2, 'nickname' => ''],
		],
		'user_groups' => [
			['id' => 1, 'name' => 'admins', 'title' => 'システム管理', 'auth_prefix' => 'admin', 'use_admin_globalmenu' => 1, 'default_favorites' => ''],
			['id' => 2, 'name' => 'operators', 'title' => 'サイト運営', 'auth_prefix' => 'admin', 'use_admin_globalmenu' => 0, 'default_favorites' => ''],
		],
		'permissions' => [
			['id' => 1, 'no' => 1, 'sort' => 1, 'name' => '固定ページ', 'user_group_id' => 2, 'url' => '/admin/pages/*', 'auth' => 1, 'status' => 1],
			['id' => 2, 'no' => 2, 'sort' => 2, 'name' => '不明な管理画面', 'user_group_id' => 2, 'url' => '/admin/foo/*', 'auth' => 0, 'status' => 1],
		],
		'favorites' => [
			['id' => 1, 'user_id' => 1, 'name' => '固定ページ一覧', 'url' => '/admin/pages/index', 'sort' => 1],
		],
		'plugins' => [
			['id' => 1, 'name' => 'Blog', 'title' => 'ブログ', 'version' => '3.0.12', 'status' => 1, 'db_inited' => 1, 'priority' => 1],
			['id' => 2, 'name' => 'Mail', 'title' => 'メールフォーム', 'version' => '3.0.12', 'status' => 1, 'db_inited' => 1, 'priority' => 2],
			['id' => 3, 'name' => 'Feed', 'title' => 'フィードリーダー', 'version' => '3.0.12', 'status' => 1, 'db_inited' => 1, 'priority' => 3],
			['id' => 4, 'name' => 'Uploader', 'title' => 'アップローダー', 'version' => '3.0.12', 'status' => 1, 'db_inited' => 1, 'priority' => 4],
			['id' => 5, 'name' => 'BurgerEditor', 'title' => 'BurgerEditor', 'version' => '1.0.0', 'status' => 1, 'db_inited' => 1, 'priority' => 5],
		],
		'menus' => [
			['id' => 1, 'no' => 1, 'name' => 'ホーム', 'link' => '/', 'menu_type' => 'default', 'sort' => 1, 'status' => 1],
		],
		'widget_areas' => [
			['id' => 1, 'name' => '標準サイドバー', 'widgets' => 'a:0:{}'],
		],
		'editor_templates' => [
			['id' => 1, 'name' => '画像（左）とテキスト', 'image' => 'template1.gif', 'description' => 'テンプレートの説明', 'html' => '<div class="template-image-float-left"></div>'],
		],
		'theme_configs' => [
			['id' => 1, 'name' => 'color_main', 'value' => '001800'],
			['id' => 2, 'name' => 'logo', 'value' => ''],
		],
		'dblogs' => [
			['id' => 1, 'name' => 'ログインしました。', 'user_id' => 1],
		],
	],
	'plugin' => [
		'blog_contents' => [
			['id' => 1, 'name' => 'news', 'title' => 'お知らせ', 'description' => 'お知らせの説明', 'layout' => 'default', 'template' => 'default', 'status' => 1, 'list_count' => 10, 'list_direction' => 'DESC', 'feed_count' => 10, 'tag_use' => 1, 'comment_use' => 1, 'comment_approve' => 0, 'auth_captcha' => 0, 'widget_area' => '', 'exclude_search' => 0, 'eye_catch_size' => '', 'use_content' => 1],
		],
		'blog_posts' => [
			['id' => 1, 'blog_content_id' => 1, 'no' => 1, 'name' => '最初の記事', 'content' => '<p>概要</p>', 'detail' => '<p>詳細</p>', 'blog_category_id' => 1, 'user_id' => 1, 'status' => 1, 'posts_date' => '2020-02-01 09:00:00', 'content_draft' => '', 'detail_draft' => '', 'publish_begin' => '', 'publish_end' => '', 'exclude_search' => 0, 'eye_catch' => '00000001_eye_catch.jpg'],
			['id' => 2, 'blog_content_id' => 1, 'no' => 2, 'name' => '二つ目の記事', 'content' => '<p>概要2</p>', 'detail' => '', 'blog_category_id' => '', 'user_id' => 1, 'status' => 1, 'posts_date' => '2020-03-01 09:00:00', 'content_draft' => '', 'detail_draft' => '', 'publish_begin' => '', 'publish_end' => '', 'exclude_search' => 0, 'eye_catch' => ''],
		],
		'blog_categories' => [
			['id' => 1, 'blog_content_id' => 1, 'no' => 1, 'name' => 'info', 'title' => 'インフォメーション', 'status' => 1, 'parent_id' => '', 'lft' => 1, 'rght' => 2, 'owner_id' => ''],
		],
		'blog_tags' => [
			['id' => 1, 'name' => 'タグ1'],
		],
		'blog_posts_blog_tags' => [
			['id' => 1, 'blog_post_id' => 1, 'blog_tag_id' => 1],
		],
		'blog_comments' => [
			['id' => 1, 'blog_content_id' => 1, 'blog_post_id' => 1, 'no' => 1, 'status' => 1, 'name' => 'テスト投稿者', 'email' => 'comment@example.com', 'url' => '', 'message' => 'コメントの本文'],
		],
		'mail_contents' => [
			self_mail(1, 'contact', 'お問い合わせ'),
			self_mail(2, 'messages', '資料請求'),
		],
		'mail_fields' => [
			self_field(1, 1, 1, 'お名前', 'name', 'text', 'VALID_NOT_EMPTY'),
			self_field(2, 1, 2, 'メールアドレス', 'email', 'email', 'VALID_EMAIL'),
			self_field(3, 2, 1, 'お名前', 'name', 'text', 'VALID_NOT_EMPTY'),
			self_field(4, 2, 2, 'メールアドレス', 'email', 'email', 'VALID_EMAIL'),
		],
		'contact_messages' => [
			['id' => 1, 'name' => 'テスト一郎', 'email' => 'test1@example.com'],
			['id' => 2, 'name' => 'テスト二郎', 'email' => 'test2@example.com'],
		],
		'messages' => [
			['id' => 1, 'name' => 'テスト三郎', 'email' => 'test3@example.com'],
		],
		'feed_configs' => [
			['id' => 1, 'name' => 'お知らせ', 'feed_title_index' => '', 'category_index' => '', 'template' => 'default', 'display_number' => 5],
		],
		'uploader_files' => [
			['id' => 1, 'name' => 'sample.pdf', 'alt' => 'サンプル', 'uploader_category_id' => '', 'user_id' => 1, 'publish_begin' => '', 'publish_end' => ''],
		],
	],
];

function self_page($id, $name, $title, $categoryId, $url, $contents, $description, $begin, $end, $code)
{
	return ['id' => $id, 'sort' => $id, 'name' => $name, 'title' => $title, 'description' => $description, 'contents' => $contents, 'page_category_id' => $categoryId, 'status' => 1, 'url' => $url, 'draft' => '', 'author_id' => 1, 'publish_begin' => $begin, 'publish_end' => $end, 'exclude_search' => 0, 'code' => $code, 'unlinked_mobile' => 0, 'unlinked_smartphone' => 0];
}

function self_mail($id, $name, $title)
{
	return ['id' => $id, 'name' => $name, 'title' => $title, 'description' => '', 'sender_1' => 'form@example.com', 'sender_2' => '', 'sender_name' => 'テストサイト', 'subject_user' => 'お問い合わせありがとうございます', 'subject_admin' => 'お問い合わせがありました', 'layout_template' => 'default', 'form_template' => 'default', 'mail_template' => 'mail_default', 'redirect_url' => '', 'status' => 1, 'auth_captcha' => 0, 'widget_area' => '', 'ssl_on' => 0, 'save_info' => 1, 'exclude_search' => 0, 'publish_begin' => '', 'publish_end' => ''];
}

function self_field($id, $mailContentId, $no, $name, $fieldName, $type, $valid)
{
	return ['id' => $id, 'mail_content_id' => $mailContentId, 'no' => $no, 'name' => $name, 'field_name' => $fieldName, 'type' => $type, 'head' => $name, 'attention' => '', 'before_attachment' => '', 'after_attachment' => '', 'source' => '', 'size' => '', 'rows' => '', 'maxlength' => '', 'options' => '', 'class' => '', 'separator' => '', 'default_value' => '', 'description' => '', 'group_field' => '', 'group_valid' => '', 'valid' => $valid, 'valid_ex' => '', 'auto_convert' => '', 'not_empty' => 1, 'use_field' => 1, 'no_send' => 0, 'sort' => $no];
}

foreach($tables as $folder => $list) {
	foreach($list as $table => $rows) {
		$fp = fopen('php://temp', 'r+');
		$head = array_merge(array_keys($rows[0]), ['created', 'modified']);
		fputcsv($fp, $head, ',', '"', '');
		foreach($rows as $row) {
			fputcsv($fp, array_merge(array_values($row), [$at, $at]), ',', '"', '');
		}
		rewind($fp);
		$csv = stream_get_contents($fp);
		fclose($fp);
		file_put_contents("$dir/$folder/$table.csv", mb_convert_encoding($csv, 'SJIS-win', 'UTF-8'));
	}
}
echo "done\n";
