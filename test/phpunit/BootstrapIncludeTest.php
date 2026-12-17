<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    test/phpunit/BootstrapIncludeTest.php
 * \ingroup pdfform
 * \brief   Structural tests of the centralized main.inc.php loading
 *          (core/bootstrap.php): every web entry page includes the
 *          bootstrap through a __DIR__-relative path, no page resolves
 *          main.inc.php itself, and the bootstrap anchors its
 *          candidate lookup to its own __DIR__.
 *
 *          Pure file-based tests: they run against the repository tree
 *          alone and need no Dolibarr instance. The instance tests of
 *          the later phases boot the instance the way
 *          test/phpunit/*.php files of a Dolibarr module do.
 */
final class BootstrapIncludeTest extends PHPUnit\Framework\TestCase
{
	/**
	 * The web entry pages of the module: root-level pages and admin
	 * pages. Extend when a new entry page lands.
	 *
	 * @return array<string>
	 */
	private function webEntryPages(): array
	{
		$root = dirname(__DIR__, 2);
		$pages = array_merge(
			glob($root.'/*.php') ?: [],
			glob($root.'/admin/*.php') ?: []
		);
		$this->assertNotEmpty($pages, 'no web entry page found: the module layout moved?');
		return $pages;
	}

	public function testEveryWebEntryPageIncludesTheBootstrap(): void
	{
		foreach ($this->webEntryPages() as $page) {
			$code = (string) file_get_contents($page);
			$this->assertMatchesRegularExpression(
				"/require_once __DIR__\.'(?:/[\w.-]+)*\/core\/bootstrap\.php';/",
				$code,
				basename($page).' must include core/bootstrap.php through a __DIR__-relative path'
			);
		}
	}

	public function testNoWebEntryPageResolvesMainIncItself(): void
	{
		foreach ($this->webEntryPages() as $page) {
			$code = (string) file_get_contents($page);
			$this->assertStringNotContainsString(
				'main.inc.php',
				$code,
				basename($page).' resolves main.inc.php itself: delete the fallback block, include core/bootstrap.php instead'
			);
		}
	}

	public function testBootstrapAnchorsItsCandidatesToItsOwnDir(): void
	{
		$code = (string) file_get_contents(__DIR__.'/../../core/bootstrap.php');
		$this->assertStringContainsString('__DIR__."/../../",', $code, 'the bootstrap lost its __DIR__-anchored fixed candidates');
		$this->assertStringContainsString('realpath(__FILE__)', $code, 'the bootstrap must compare the real path of itself');
	}
}
