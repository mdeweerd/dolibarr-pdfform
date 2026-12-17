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
 * \file    test/phpunit/PdfFormParserTest.php
 * \ingroup pdfform
 * \brief   Tests of the built-in AcroForm reader (class/pdfformparser.class.php)
 *          against the reference template of FR-8: the fields of
 *          test/fixtures/pdfform_all_tags.pdf must match the tag
 *          dictionary exactly, and the parser must refuse anything
 *          outside its documented scope with an explicit exception.
 *
 *          Pure tests: they need no Dolibarr instance, only the
 *          repository tree, the same shape as BootstrapIncludeTest.
 */

require_once __DIR__.'/../../class/pdfformparser.class.php';
require_once __DIR__.'/../../class/pdfformtags.class.php';

/**
 * @coversDefaultClass PdfFormParser
 */
final class PdfFormParserTest extends PHPUnit\Framework\TestCase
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
	 * A parsed reference template: the fixture is small enough to
	 * parse once per test method and stay independent.
	 *
	 * @return PdfFormParser
	 */
	private function parsedFixture()
	{
		$parser = new PdfFormParser($this->fixtureBytes());
		$parser->parse();
		return $parser;
	}

	public function testReferenceTemplateExposesEveryTagOfTheDictionary(): void
	{
		$fields = $this->parsedFixture()->getFields();
		$expected = PdfFormTags::getAllTags();

		$this->assertCount(count($expected), $fields, 'the reference template and the tag dictionary disagree on the number of fields');

		$names = array_column($fields, 'name');
		sort($names);
		$this->assertSame($expected, $names, 'the field names of the reference template must be exactly the tags of the dictionary');
	}

	public function testReferenceTemplateFieldsAreEmptyTextFields(): void
	{
		foreach ($this->parsedFixture()->getFields() as $field) {
			$this->assertSame('Tx', $field['type'], 'field '.$field['name'].' must be a text field');
			$this->assertSame('', $field['value'], 'field '.$field['name'].' must start empty');
			$this->assertGreaterThan(0, $field['object'], 'field '.$field['name'].' must carry its object number');
		}
	}

	public function testFieldValuesMirrorTheFields(): void
	{
		$values = $this->parsedFixture()->getFieldValues();
		$fields = $this->parsedFixture()->getFields();
		$this->assertCount(count($fields), $values);
		foreach ($fields as $field) {
			$this->assertArrayHasKey($field['name'], $values);
			$this->assertSame($field['value'], $values[$field['name']]);
		}
	}

	public function testTheCatalogCarriesAnAcroForm(): void
	{
		$this->assertGreaterThan(0, $this->parsedFixture()->getAcroFormObject(), 'the reference template must carry an AcroForm');
	}

	public function testGetFieldsRefusesToRunBeforeParse(): void
	{
		$parser = new PdfFormParser($this->fixtureBytes());
		$this->assertExceptionFrom($parser, 'getFields', 'parse() must run');
	}

	public function testParseRefusesBytesWithoutThePdfHeader(): void
	{
		$parser = new PdfFormParser('not a pdf at all');
		$this->assertExceptionFrom($parser, 'parse', 'not a PDF');
	}

	public function testParseRefusesAPdfWithoutStartxref(): void
	{
		$parser = new PdfFormParser("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
		$this->assertExceptionFrom($parser, 'parse', 'startxref');
	}

	public function testParseRefusesAnEncryptedTrailer(): void
	{
		$bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\nxref\n0 2\n0000000000 65535 f \n0000000009 00000 n \ntrailer\n<< /Size 2 /Root 1 0 R /Encrypt 4 0 R >>\nstartxref\n45\n%%EOF\n";
		$parser = new PdfFormParser($bytes);
		$this->assertExceptionFrom($parser, 'parse', 'encrypted');
	}

	public function testParseRefusesACrossReferenceStream(): void
	{
		// startxref points at a binary object instead of an xref table.
		$bytes = "%PDF-1.4\n1 0 obj\n<< /Type /ObjStm >>\nendobj\nstartxref\n9\n%%EOF\n";
		$parser = new PdfFormParser($bytes);
		$this->assertExceptionFrom($parser, 'parse', 'cross-reference stream');
	}

	/**
	 * Call a method, expect a RuntimeException carrying $needle.
	 *
	 * @param PdfFormParser $parser Parser under test, already constructed
	 * @param string $method Method to call: 'parse' or 'getFields'
	 * @param string $needle Text the exception message must contain
	 * @return void
	 */
	private function assertExceptionFrom($parser, $method, $needle)
	{
		try {
			if ($method === 'parse') {
				$parser->parse();
			} else {
				$parser->getFields();
			}
			$this->fail('PdfFormParser::'.$method.' must throw on this input');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString($needle, $e->getMessage());
			return;
		}
	}
}
