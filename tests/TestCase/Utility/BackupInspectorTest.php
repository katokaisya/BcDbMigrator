<?php
/**
 * baserCMS :  Based Website Development Project <https://basercms.net>
 * Copyright (c) NPO baser foundation <https://baserfoundation.org/>
 *
 * @copyright     Copyright (c) NPO baser foundation
 * @link          https://basercms.net baserCMS Project
 * @license       https://basercms.net/license/index.html MIT License
 */

namespace BcDbMigrator\Test\TestCase\Utility;

use BaserCore\TestSuite\BcTestCase;
use BcDbMigrator\Utility\BackupInspector;

class BackupInspectorTest extends BcTestCase
{
	private string $dir;

	public function setUp(): void
	{
		parent::setUp();
		$this->dir = TMP . 'bc_db_migrator_inspector' . DS;
		$this->clean();
		mkdir($this->dir, 0777, true);
	}

	public function tearDown(): void
	{
		$this->clean();
		parent::tearDown();
	}

	public function testDetectsByFolder()
	{
		$this->assertNull(BackupInspector::detect($this->dir));

		mkdir($this->dir . 'plugin');
		mkdir($this->dir . 'baser');
		$this->assertSame(3, BackupInspector::detect($this->dir));

		rmdir($this->dir . 'baser');
		mkdir($this->dir . 'core');
		$this->assertSame(4, BackupInspector::detect($this->dir));
	}

	private function clean(): void
	{
		foreach(['baser', 'core', 'plugin'] as $sub) {
			if (is_dir($this->dir . $sub)) rmdir($this->dir . $sub);
		}
		if (is_dir($this->dir)) rmdir($this->dir);
	}
}
