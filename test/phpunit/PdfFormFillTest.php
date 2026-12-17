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
 * \file    test/phpunit/PdfFormFillTest.php
 * \ingroup pdfform
 * \brief   Tests of the built-in AcroForm writer (class/pdfformfiller.class.php)
 *          against the reference template of FR-8: filling every field,
 *          then re-reading the document with PdfFormParser, must return
 *          exactly the written values (the fill check of FR-8), and the
 *          update must be incremental (the original bytes untouched).
 *
 *          Pure tests: they need no Dolibarr instance, only the
 *          repository tree, the same shape as PdfFormParserTest.
 */

require_once __DIR__.'/../../class/pdfformfiller.class.php';
require_once __DIR__.'/../../class/pdfformtags.class.php';

/**
 * @coversDefaultClass PdfFormFiller
 */
final class PdfFormFillTest extends PHPUnit\Framework\TestCase
{
	/**
	 * The bytes of the reference template (FR-8).
	 *
	 * @return string
	 */
	private function fixtureBytes()
	{
		$bytes = file_get_contents(__DIR__.'/../fixtures/pdfform_all_tags.pdf');
		$this->assertIsString($bytes, 'the reference template is missing from test/fixtures');
		return $bytes;
	}

	/**
	 * One value per dictionary tag. The first fields carry the
	 * characters a PDF literal string has to survive: parentheses,
	 * a backslash, a line break and UTF-8 accents.
	 *
	 * @return array<string, string>
	 */
	private function sampleValues()
	{
		$values = array();
		$index = 0;
		foreach (PdfFormTags::getAllTags() as $tag) {
			$values[$tag] = 'value-'.$index;
			$index++;
		}
		$tags = array_keys($values);
		$values[$tags[0]] = 'a(b)c\\d';
		$values[$tags[1]] = "line\nbreak";
		$values[$tags[2]] = 'éàü-UTF-8';
		return $values;
	}

	public function testEveryFilledFieldReadsBackItsValue(): void
	{
		$values = $this->sampleValues();
		$filled = (new PdfFormFiller())->fill($this->fixtureBytes(), $values);

		$parser = new PdfFormParser($filled);
		$parser->parse();
		$fields = $parser->getFields();

		$this->assertCount(count($values), $fields, 'the filled document must expose one field per tag');
		foreach ($fields as $field) {
			$this->assertArrayHasKey($field['name'], $values, 'unexpected field '.$field['name'].' after the fill');
			$this->assertSame($values[$field['name']], $field['value'], 'field '.$field['name'].' did not read back its written value');
		}
	}

	public function testTheUpdateIsIncremental(): void
	{
		$original = $this->fixtureBytes();
		$filled = (new PdfFormFiller())->fill($original, $this->sampleValues());

		$this->assertNotSame($original, $filled);
		$this->assertSame($original, substr($filled, 0, strlen($original)), 'the original bytes must stay untouched: the update is incremental');
		$this->assertMatchesRegularExpression('/\/NeedAppearances true/', $filled, 'the update must ask the viewer to regenerate the appearances');
		$this->assertMatchesRegularExpression('/\/Prev /', $filled, 'the new trailer must chain to the previous xref section');
	}

	public function testFillingAValueForEveryTagTwiceKeepsTheLastValues(): void
	{
		$values = $this->sampleValues();
		$filler = new PdfFormFiller();
		$once = $filler->fill($this->fixtureBytes(), $values);
		$twice = $filler->fill($once, $values);

		$parser = new PdfFormParser($twice);
		$parser->parse();
		// getFieldValues() follows the document order of /Fields, the
		// sample values the sorted dictionary: compare by sorted keys.
		$read = $parser->getFieldValues();
		ksort($read);
		$expected = $values;
		ksort($expected);
		$this->assertSame($expected, $read, 'a second fill of the already filled document must produce the same values');
	}

	public function testEmptyValuesReturnTheBytesUnchanged(): void
	{
		$bytes = $this->fixtureBytes();
		$this->assertSame($bytes, (new PdfFormFiller())->fill($bytes, array()));
	}

	public function testAValueForAnUnknownFieldIsRefused(): void
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no field named');
		(new PdfFormFiller())->fill($this->fixtureBytes(), array('__NO_SUCH_TAG__' => 'x'));
	}
}
