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

use Authentication\PasswordHasher\DefaultPasswordHasher;
use BaserCore\Utility\BcUtil;
use BcDbMigrator\Builder5\AdminUrlConverter;
use BcDbMigrator\Builder5\EditorConverter;
use BcDbMigrator\Builder5\MigrationReport;
use BcDbMigrator\Builder5\SeoMetaWriter;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\Utility\Security;

/**
 * 3 系のユーザー・設定・そのほかの表から、5 系の行を作る
 *
 * 規則は 5.2.x の BcDbMigrator5Component（_updateUserGroup・_updateUser・_updatePermissions・
 * _updateFavorite・_updateSiteConfig・_updatePlugin）と同じ。違いは各メソッドの注記を見る。
 */
class CoreReader3
{
	/** 5 系の site_configs に移さない 3 系の設定（サイト名・SEO は sites・seo_metas へ、ほかは 5 系に無い） */
	private const SITE_CONFIG_EXCLUDES = ['mail_encode', 'name', 'keyword', 'description', 'theme', 'use_universal_analytics', 'category_permission', 'main_site_display_name', 'formal_name'];

	/** 5 系で名前に Bc が付いたコアプラグイン */
	private const OLD_CORE_PLUGINS = ['Blog', 'Mail', 'Uploader'];

	/** 5 系に無いため移さないプラグイン */
	private const DROPPED_PLUGINS = ['Feed'];

	private string $newPassword = '';

	/**
	 * @return array<string, list<array>>
	 */
	public function read(OldTables $old, IdMap $map, MigrationReport $report): array
	{
		return [
			'user_groups' => $this->userGroups($old),
			'users' => $this->users($old),
			'users_user_groups' => $this->usersUserGroups($old),
			'permission_groups' => [[
				// PermissionGroupsService::buildDefaultEtcRuleGroup('Admin', '管理システム') と同じ行
				'id' => 1,
				'name' => '管理システム その他',
				'type' => 'Admin',
				'plugin' => null,
				'status' => true,
				'created' => null,
				'modified' => null,
			]],
			'permissions' => $this->permissions($old, $report),
			'favorites' => $this->favorites($old),
			'site_configs' => $this->siteConfigs($old),
			'plugins' => $this->plugins($old),
			'widget_areas' => $old->rows('widget_areas'),
			'editor_templates' => $old->rows('editor_templates'),
			'theme_configs' => $old->rows('theme_configs'),
			'uploader_files' => $old->rows('uploader_files'),
			'uploader_categories' => $old->rows('uploader_categories'),
			'uploader_configs' => $old->rows('uploader_configs'),
			'seo_metas' => $this->seoMetas($old, $map, $report),
		];
	}

	/**
	 * 全ユーザーに付けた新しいパスワード（平文）。read() のあとに呼ぶ
	 */
	public function getNewPassword(): string
	{
		return $this->newPassword;
	}

	private function userGroups(OldTables $old): array
	{
		$rows = [];
		foreach($old->rows('user_groups') as $group) {
			$isAdmin = (int)$group['id'] === 1;
			$authPrefix = array_map(fn($p) => Inflector::camelize(trim($p)), explode(',', (string)($group['auth_prefix'] ?? '')));
			$rows[] = [
				'id' => (int)$group['id'],
				'name' => (string)$group['name'],
				'title' => (string)($group['title'] ?? ''),
				'auth_prefix' => implode(',', $authPrefix),
				// 3 系に use_move_contents は無い。システム管理だけ、5 系の標準と同じく許可する
				'use_move_contents' => $group['use_move_contents'] ?? $isAdmin,
				'auth_prefix_settings' => $isAdmin ? '' : '{"Admin":{"type":"2"},"Api/Admin":{"type":"2"}}',
				'created' => $group['created'] ?? null,
				'modified' => $group['modified'] ?? null,
			];
		}
		return $rows;
	}

	/**
	 * 画面とコマンドでは「すべてのユーザーのパスワード」として 1 つだけ表示するため、全ユーザーに同じ値を付ける。
	 * HASH_TYPE が sha1 のときは、3 系のハッシュをそのまま使う（5 系が 3・4 系の方式で照合する）
	 */
	private function users(OldTables $old): array
	{
		$this->newPassword = Security::randomString(10);
		$hasher = new DefaultPasswordHasher();
		$keepOld = env('HASH_TYPE') === 'sha1';
		$rows = [];
		foreach($old->rows('users') as $user) {
			$oldPassword = (string)($user['password'] ?? '');
			$rows[] = [
				'id' => (int)$user['id'],
				'name' => (string)$user['name'],
				'password' => $keepOld && $oldPassword !== '' ? $oldPassword : $hasher->hash($this->newPassword),
				'real_name_1' => (string)($user['real_name_1'] ?? ''),
				'real_name_2' => (string)($user['real_name_2'] ?? ''),
				'email' => (string)($user['email'] ?? ''),
				'nickname' => (string)($user['nickname'] ?? ''),
				'status' => true,
				'created' => $user['created'] ?? null,
				'modified' => $user['modified'] ?? null,
			];
		}
		return $rows;
	}

	private function usersUserGroups(OldTables $old): array
	{
		$rows = [];
		$id = 1;
		foreach($old->rows('users') as $user) {
			if ($user['user_group_id'] === null || $user['user_group_id'] === '') continue;
			$rows[] = [
				'id' => $id++,
				'user_id' => (int)$user['id'],
				'user_group_id' => (int)$user['user_group_id'],
				'created' => $user['created'] ?? null,
				'modified' => $user['modified'] ?? null,
			];
		}
		return $rows;
	}

	private function permissions(OldTables $old, MigrationReport $report): array
	{
		$rows = [];
		$unconverted = [];
		foreach($old->rows('permissions') as $permission) {
			if ($permission['url'] === '/admin/*') continue;
			$url = AdminUrlConverter::convert((string)$permission['url']);
			if (str_starts_with($url, '/admin/')) $unconverted[] = $url;
			$rows[] = [
				'id' => (int)$permission['id'],
				'no' => $permission['no'],
				'sort' => $permission['sort'],
				'name' => (string)($permission['name'] ?? ''),
				'user_group_id' => $permission['user_group_id'],
				'url' => $url,
				'auth' => (bool)$permission['auth'],
				'method' => '*',
				'status' => (bool)$permission['status'],
				'permission_group_id' => 1,
				'created' => $permission['created'] ?? null,
				'modified' => $permission['modified'] ?? null,
			];
		}
		if ($unconverted) {
			$report->addWarning('5系の管理画面の URL に読み替えられなかったアクセスルール: ' . implode(', ', array_unique($unconverted)));
		}
		if ($rows) {
			// 3 系は「拒否したものだけ見られない」、5 系は既定で「許可したものだけ見られる」（BcPrefixAuth.Admin.permissionType = 1）
			$report->addWarning('3系のアクセスルールを移しました。5系は既定で「許可したものだけ見られる」ため、管理者以外のユーザーグループは、'
				. '管理画面の「ユーザーグループ」→「アクセスルール」で、5系の標準のルールで作り直す（アクセスルールグループの再構築）か、許可のルールを足してください。');
		}
		return $rows;
	}

	private function favorites(OldTables $old): array
	{
		$rows = [];
		foreach($old->rows('favorites') as $favorite) {
			$favorite['url'] = AdminUrlConverter::convert((string)$favorite['url']);
			$rows[] = $favorite;
		}
		return $rows;
	}

	private function siteConfigs(OldTables $old): array
	{
		$values = [];
		foreach($old->rows('site_configs') as $config) {
			if (in_array($config['name'], self::SITE_CONFIG_EXCLUDES, true)) continue;
			$values[$config['name']] = (string)($config['value'] ?? '');
		}
		$values['version'] = BcUtil::getVersion();
		$values['use_update_notice'] = '1';
		$values['outer_service_output_header'] = '';
		$values['outer_service_output_footer'] = '';
		$values['admin_theme'] = 'BcAdminThird';
		$values['editor'] = EditorConverter::convert($values['editor'] ?? '');
		$rows = [];
		$id = 1;
		foreach($values as $name => $value) {
			$rows[] = ['id' => $id++, 'name' => $name, 'value' => $value, 'created' => null, 'modified' => null];
		}
		return $rows;
	}

	/**
	 * コアプラグインは 5 系の名前で有効に、ほかは無効のまま移す。Feed は 5 系に無いので移さない。
	 *
	 * 5.2.x と違い、コアプラグインを足すかどうかは「Bc を外した名前が 3 系にあるか」ではなく
	 * 「5 系の名前に読み替えた結果が既にあるか」で決める。5.2.x の規則では、3 系の BurgerEditor
	 * （サードパーティ製）があると 5 系のコアの BcBurgerEditor が足されず、エディタだけが BcBurgerEditor を指す
	 */
	private function plugins(OldTables $old): array
	{
		$corePluginNames = (array)Configure::read('BcApp.corePlugins');
		$records = [];
		foreach($old->rows('plugins') as $plugin) {
			if (in_array($plugin['name'], self::DROPPED_PLUGINS, true)) continue;
			$name = in_array($plugin['name'], self::OLD_CORE_PLUGINS, true) ? 'Bc' . $plugin['name'] : (string)$plugin['name'];
			$records[$name] = [
				'name' => $name,
				'title' => (string)($plugin['title'] ?? $name),
				'version' => (string)($plugin['version'] ?? ''),
				'db_init' => (bool)($plugin['db_inited'] ?? false),
				'created' => $plugin['created'] ?? null,
				'modified' => $plugin['modified'] ?? null,
			];
		}
		$pluginsTable = TableRegistry::getTableLocator()->get('BaserCore.Plugins');
		foreach($corePluginNames as $corePluginName) {
			if ($corePluginName === 'BcCustomContent' || isset($records[$corePluginName])) continue;
			$config = $pluginsTable->getPluginConfig($corePluginName);
			$records[$corePluginName] = [
				'name' => $corePluginName,
				'title' => $config ? (string)$config->title : $corePluginName,
				'version' => '',
				'db_init' => true,
				'created' => null,
				'modified' => null,
			];
		}
		$rows = [];
		$priority = 1;
		foreach($records as $name => $record) {
			$isCore = in_array($name, $corePluginNames, true);
			if ($isCore) $record['version'] = BcUtil::getVersion();
			$record['status'] = $isCore;
			$record['priority'] = $priority;
			$rows[] = ['id' => $priority++] + $record;
		}
		return $rows;
	}

	/**
	 * メインサイト（site_configs の description・keyword）、作ったサブサイト（同じ値）、description のあるページ
	 */
	private function seoMetas(OldTables $old, IdMap $map, MigrationReport $report): array
	{
		$siteConfigs = [];
		foreach($old->rows('site_configs') as $config) $siteConfigs[$config['name']] = (string)($config['value'] ?? '');
		$siteValues = ['description' => $siteConfigs['description'] ?? '', 'keywords' => $siteConfigs['keyword'] ?? ''];
		$items = [['table_alias' => 'Sites', 'entity_id' => 1] + $siteValues];
		foreach($map->all('site') as $siteId) {
			$items[] = ['table_alias' => 'Sites', 'entity_id' => $siteId] + $siteValues;
		}
		foreach($old->rows('pages') as $page) {
			$contentId = $map->get('page', $page['id']);
			if ($contentId === null) continue;
			$items[] = ['table_alias' => 'Contents', 'entity_id' => $contentId, 'description' => (string)($page['description'] ?? ''), 'keywords' => ''];
		}
		$result = (new SeoMetaWriter())->rows($items);
		foreach($result['truncated'] as $truncated) {
			$report->addTruncated($truncated['table_alias'], $truncated['entity_id'], $truncated['column'], $truncated['length']);
		}
		$rows = [];
		$id = 1;
		foreach($result['rows'] as $row) $rows[] = ['id' => $id++] + $row;
		return $rows;
	}
}
