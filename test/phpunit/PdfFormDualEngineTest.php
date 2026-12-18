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
 * \file    test/phpunit/PdfFormDualEngineTest.php
 * \ingroup pdfform
 * \brief   Pure tests of the dual-engine comparison (FR-4).
 */
require_once dirname(__DIR__, 2).'/class/pdfformdual.class.php';
require_once dirname(__DIR__, 2).'/class/pdfformfiller.class.php';
require_once dirname(__DIR__, 2).'/includes/fpdm/fpdm.php';

final class PdfFormDualEngineTest extends PHPUnit\Framework\TestCase
{
	public function testNoDisagreementWhenBothEnginesAgree(): void
	{
		$disagreements = PdfFormDualEngine::compare(
			array('a' => 'x', 'b' => 'y'),
			array('a' => 'x', 'b' => 'y', 'c' => 'z'),
			array('a', 'b')
		);
		$this->assertSame(array(), $disagreements);
	}

	public function testDisagreementNamesTheFieldAndBothValues(): void
	{
		$disagreements = PdfFormDualEngine::compare(
			array('__THIRDPARTY_NAME__' => 'ACME', 'other' => 'same'),
			array('__THIRDPARTY_NAME__' => 'ACME Corp', 'other' => 'same'),
			array('__THIRDPARTY_NAME__', 'other')
		);
		$this->assertCount(1, $disagreements);
		$this->assertSame('__THIRDPARTY_NAME__', $disagreements[0]['field']);
		$this->assertSame('ACME', $disagreements[0]['builtin']);
		$this->assertSame('ACME Corp', $disagreements[0]['fpdm']);
	}

	public function testUnmappedFieldsAreNotCompared(): void
	{
		$disagreements = PdfFormDualEngine::compare(
			array('a' => '1'),
			array('a' => '2'),
			array('b')
		);
		$this->assertSame(array(), $disagreements);
	}

	public function testMissingValueOnOneSideIsADisagreement(): void
	{
		$disagreements = PdfFormDualEngine::compare(
			array('a' => 'x'),
			array(),
			array('a')
		);
		$this->assertCount(1, $disagreements);
		$this->assertSame('', $disagreements[0]['fpdm']);
	}

	public function testNotificationIsASingleCopyableBlockNamingFieldValuesAndEngines(): void
	{
		$text = PdfFormDualEngine::formatNotification('PF26-0001', array(
			array('field' => 'a', 'builtin' => '1', 'fpdm' => '2'),
		));
		$this->assertStringContainsString('PF26-0001', $text);
		$this->assertStringContainsString('field a', $text);
		$this->assertStringContainsString('built-in engine wrote "1"', $text);
		$this->assertStringContainsString('FPDM wrote "2"', $text);
		$this->assertStringContainsString('Instruction:', $text);
	}

	public function testFpdmAcceptsAnIncrementalPdfAfterNormalization(): void
	{
		$original = file_get_contents(__DIR__.'/../fixtures/pdfform_all_tags.pdf');
		$incremental = (new PdfFormFiller())->fill($original, array('__THIRDPARTY_NAME__' => 'test'));
		$this->assertStringContainsString('/Prev', substr($incremental, -512));

		$tmp = tempnam(sys_get_temp_dir(), 'pdfform-');
		$this->assertNotFalse($tmp);
		file_put_contents($tmp, $incremental);
		try {
			$fpdm = new FPDM($tmp);
			$this->assertArrayHasKey('__THIRDPARTY_NAME__', $fpdm->ListFields());
		} finally {
			unlink($tmp);
		}
	}

	public function testGenerateSequenceHandlesEmptyValuesAndReadableFpdmOutput(): void
	{
		$original = file_get_contents(__DIR__.'/../fixtures/pdfform_all_tags.pdf');
		$incremental = (new PdfFormFiller())->fill($original, array('__THIRDPARTY_NAME__' => 'test'));
		$parser = new PdfFormParser($incremental);
		$parser->parse();
		$fields = $parser->getFields();
		$values = array();
		$byName = array();
		foreach ($fields as $field) {
			if (!is_array($field) || !isset($field['name'], $field['type'])) {
				continue;
			}
			$name = (string) $field['name'];
			$byName[$name] = $field;
			$values[$name] = $field['type'] === 'Btn' ? '0' : '';
		}
		$values['__THIRDPARTY_NAME__'] = 'ACME';

		$tmp = tempnam(sys_get_temp_dir(), 'pdfform-');
		$this->assertNotFalse($tmp);
		file_put_contents($tmp, $incremental);
		$warnings = array();
		set_error_handler(function ($severity, $message, $file, $line) use (&$warnings) {
			if ($severity !== E_DEPRECATED && $severity !== E_USER_DEPRECATED) {
				$warnings[] = $message.' @ '.$file.':'.$line;
			}
			return true;
		});
		try {
			$fpdm = new FPDM($tmp);
			$fpdm->halt_mode = false;
			$fpdm->Merge();
			foreach ($values as $name => $value) {
				if (isset($byName[$name]['type']) && $byName[$name]['type'] === 'Btn') {
					$fpdm->useCheckboxParser = true;
					$fpdm->set_field_checkbox($name, 'Off');
				} else {
					$fpdm->set_field_value('text', $name, (string) $value);
				}
			}
			$fpdm->fix_xref_table();
			$fpdm->fix_xref_start();
			$output = $fpdm->Output('S');
			$reader = new PdfFormParser($output);
			$reader->parse();
			$actual = $reader->getFieldValues();
		} finally {
			restore_error_handler();
			unlink($tmp);
		}

		$this->assertSame(array(), $warnings, implode("\n", $warnings));
		$this->assertSame('', $actual['__EVENT_DATE_TZUSER__']);
		$this->assertSame('ACME', $actual['__THIRDPARTY_NAME__']);
	}
}
