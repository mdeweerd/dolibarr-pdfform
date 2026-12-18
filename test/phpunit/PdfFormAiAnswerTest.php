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
 * \file    test/phpunit/PdfFormAiAnswerTest.php
 * \ingroup pdfform
 * \brief   Pure tests of the AI mapping answer parsing (FR-5), including
 *          a real model reply (fenced and pretty-printed shapes).
 */
require_once dirname(__DIR__, 2).'/class/pdfformai.class.php';

final class PdfFormAiAnswerTest extends PHPUnit\Framework\TestCase
{
	private function vocabulary(): array
	{
		return array('__REF__', '__DATE_CREATION__', '__MYCOMPANY_NAME__', '__MYCOMPANY_PROFID1__', '__MYCOMPANY_FULLADDRESS__', '__MYCOMPANY_EMAIL__', '__THIRDPARTY_NAME__', '__THIRDPARTY_IDPROF1__', '__THIRDPARTY_ADDRESS__', '__THIRDPARTY_EMAIL__', '__LABEL__', '__NOW_TMS_YMD__', '__CONTRACT_HIGHEST_PLANNED_START_DATE__');
	}

	public function testRealModelReply(): void
	{
		$raw = <<<'JSON'
{
  "mapping": {
    "contrat_reference": "__REF__",
    "contrat_date": "__DATE_CREATION__",
    "responsable_raison_sociale": "__MYCOMPANY_NAME__",
    "responsable_siren": "__MYCOMPANY_PROFID1__",
    "finalites": null,
    "fait_le": "__NOW_TMS_YMD__",
    "effet_date": "__CONTRACT_HIGHEST_PLANNED_START_DATE__"
  },
  "doubts": {
    "contrat_date": "__DATE_YMD__ also carries the object date; __DATE_CREATION__ chosen."
  }
}
JSON;
		$res = PdfFormAiAnswer::parse($raw, $this->vocabulary());
		$this->assertSame('', $res['error']);
		$this->assertSame('__REF__', $res['proposal']['contrat_reference']);
		$this->assertSame('__MYCOMPANY_PROFID1__', $res['proposal']['responsable_siren']);
		$this->assertArrayNotHasKey('finalites', $res['proposal'], 'null values must not be proposed as tags');
		$this->assertArrayHasKey('contrat_date', $res['doubts']);
	}

	public function testFencedJsonIsUnwrapped(): void
	{
		$raw = "```json\n{\"mapping\": {\"a\": \"__REF__\"}, \"doubts\": {}}\n```";
		$res = PdfFormAiAnswer::parse($raw, $this->vocabulary());
		$this->assertSame('', $res['error']);
		$this->assertSame(array('a' => '__REF__'), $res['proposal']);
	}

	public function testOldBareObjectShapeStillWorks(): void
	{
		$raw = '{"a": "__REF__", "b": null}';
		$res = PdfFormAiAnswer::parse($raw, $this->vocabulary());
		$this->assertSame('', $res['error']);
		$this->assertSame(array('a' => '__REF__'), $res['proposal']);
	}

	public function testUnknownTagsAreDropped(): void
	{
		$raw = '{"mapping": {"a": "__NOT_A_TAG__"}, "doubts": {}}';
		$res = PdfFormAiAnswer::parse($raw, $this->vocabulary());
		$this->assertSame(array(), $res['proposal']);
		$this->assertSame('no usable field mapping in the answer', $res['error']);
	}

	public function testGarbageIsAnError(): void
	{
		$res = PdfFormAiAnswer::parse('sorry, I cannot help', $this->vocabulary());
		$this->assertSame('unparsable answer', $res['error']);
	}
}
