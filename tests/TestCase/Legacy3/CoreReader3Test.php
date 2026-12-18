<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Test\TestCase\Legacy3;

use BaserCore\TestSuite\BcTestCase;
use BcDbMigrator\Builder5\EditorConverter;
use BcDbMigrator\Builder5\MigrationReport;
use BcDbMigrator\Legacy3\CoreReader3;
use BcDbMigrator\Legacy3\IdMap;
use BcDbMigrator\Legacy3\OldTables;
use BcDbMigrator\Legacy3\SiteReader3;
use Authentication\PasswordHasher\DefaultPasswordHasher;

class CoreReader3Test extends BcTestCase
{
	use Legacy3TestTrait;

	private IdMap $map;

	private MigrationReport $report;

	private string $workDir;

	private CoreReader3 $reader;

	public function setUp(): void
	{
		parent::setUp();
		$this->workDir = TMP . 'bc_db_migrator_core';
		$this->removeLegacy3Dir($this->workDir);
		$this->loadLegacy3Backup();
		$this->map = new IdMap();
		$this->report = new MigrationReport();
		$this->reader = new CoreReader3();
	}

	public function tearDown(): void
	{
		$this->dropLegacy3Tables();
		$this->removeLegacy3Dir($this->workDir);
		parent::tearDown();
	}

	public function testPermissionsAreConvertedAndUnknownReported()
	{
		$result = $this->read();
		$urls = array_column($result['permissions'], 'url');
		$this->assertContains('/baser/admin/baser-core/pages/*', $urls);
		$this->assertContains('/admin/foo/*', $urls);
		foreach($result['permissions'] as $permission) {
			$this->assertSame(1, $permission['permission_group_id']);
			$this->assertSame('*', $permission['method']);
		}
		$this->assertCount(1, $result['permission_groups']);
		$this->assertSame('Admin', $result['permission_groups'][0]['type']);
		$this->assertSame('/baser/admin/baser-core/pages/index', $result['favorites'][0]['url']);

		$md = $this->writeReport();
		$this->assertStringContainsString('/admin/foo/*', $md);
		$this->assertStringNotContainsString('/admin/pages/*', $md);
	}

	public function testAllUsersShareNewPassword()
	{
		$result = $this->read();
		$password = $this->reader->getNewPassword();
		$this->assertNotSame('', $password);
		$hasher = new DefaultPasswordHasher();
		$this->assertCount(2, $result['users']);
		foreach($result['users'] as $user) {
			$this->assertNotSame($password, $user['password']);
			$this->assertTrue($hasher->check($password, $user['password']));
			$this->assertTrue($user['status']);
		}
		$this->assertSame([[1, 1], [2, 2]], array_map(
			fn($r) => [$r['user_id'], $r['user_group_id']], $result['users_user_groups']));
		$groups = array_column($result['user_groups'], null, 'id');
		$this->assertSame('Admin', $groups[1]['auth_prefix']);
		$this->assertSame('', $groups[1]['auth_prefix_settings']);
		$this->assertNotSame('', $groups[2]['auth_prefix_settings']);
	}

	public function testSeoMetasForSiteAndPages()
	{
		$old = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		(new SiteReader3())->read($old, $this->map, $this->report, $this->workDir . DS . '_migration');
		$result = $this->reader->read($old, $this->map, $this->report);

		$sites = array_values(array_filter($result['seo_metas'], fn($r) => $r['table_alias'] === 'Sites'));
		$this->assertCount(1, $sites);
		$this->assertSame(1, $sites[0]['entity_id']);
		$this->assertSame(255, mb_strlen($sites[0]['description']));
		$this->assertSame('テスト,サンプル', $sites[0]['keywords']);

		$contents = array_values(array_filter($result['seo_metas'], fn($r) => $r['table_alias'] === 'Contents'));
		$this->assertCount(1, $contents);
		$this->assertSame($this->map->get('page', 1), $contents[0]['entity_id']);
		$this->assertSame('トップの説明', $contents[0]['description']);

		$md = $this->writeReport();
		$this->assertMatchesRegularExpression('/\| Sites \| 1 \| description \| 300 \|/', $md);
	}

	public function testBcSeoIsEnabledAndFeedIsDropped()
	{
		$plugins = array_column($this->read()['plugins'], null, 'name');
		$this->assertTrue($plugins['BcSeo']['status']);
		$this->assertArrayNotHasKey('Feed', $plugins);
		$this->assertArrayNotHasKey('BcFeed', $plugins);
		$this->assertArrayNotHasKey('Blog', $plugins);
		$this->assertTrue($plugins['BcBlog']['status']);
		$this->assertTrue($plugins['BcMail']['status']);
		$this->assertTrue($plugins['BcUploader']['status']);
		// 3 系の BurgerEditor（サードパーティ製）は無効のまま。5 系のコアの BcBurgerEditor は別に有効で入る
		$this->assertFalse($plugins['BurgerEditor']['status']);
		$this->assertTrue($plugins['BcBurgerEditor']['status']);
		$this->assertArrayNotHasKey('BcCustomContent', $plugins);
		$priorities = array_column($plugins, 'priority');
		$this->assertSame(count($priorities), count(array_unique($priorities)));
	}

	public function testSiteConfigsAreConverted()
	{
		$configs = array_column($this->read()['site_configs'], 'value', 'name');
		// BcBurgerEditor が読み込まれていなければ CKEditor になる（EditorConverter の規則）
		$this->assertSame(EditorConverter::convert('BurgerEditor.BurgerEditor'), $configs['editor']);
		$this->assertSame('BcAdminThird', $configs['admin_theme']);
		$this->assertArrayNotHasKey('name', $configs);
		$this->assertArrayNotHasKey('description', $configs);
		$this->assertArrayNotHasKey('keyword', $configs);
	}

	private function read(): array
	{
		$old = new OldTables($this->legacy3Migrator->oldDbConfigKeyName);
		return $this->reader->read($old, $this->map, $this->report);
	}

	private function writeReport(): string
	{
		$this->report->write($this->workDir);
		return file_get_contents($this->workDir . DS . 'MIGRATION_REPORT.md');
	}
}
