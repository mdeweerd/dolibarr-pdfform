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
 * \file    test/phpunit/PdfFormButtonFillTest.php
 * \ingroup pdfform
 * \brief   Fill of a checkbox (/Btn) field on a synthetic one-page PDF:
 *          /V and /AS take the on-state name or /Off, read back with the
 *          parser.
 */
require_once dirname(__DIR__, 2).'/class/pdfformparser.class.php';
require_once dirname(__DIR__, 2).'/class/pdfformfiller.class.php';

final class PdfFormButtonFillTest extends PHPUnit\Framework\TestCase
{
	/**
	 * Build a minimal classic-xref PDF with one checkbox field named
	 * 'checkme' whose on-state is /Yes.
	 */
	private function buildCheckboxPdf(): string
	{
		$objects = array(
			1 => '<< /Type /Catalog /Pages 2 0 R /AcroForm 4 0 R >>',
			2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Annots [5 0 R] /Resources << >> >>',
			4 => '<< /Fields [5 0 R] /DA (/Helv 0 Tf 0 g) >>',
			5 => '<< /Type /Annot /Subtype /Widget /FT /Btn /T (checkme) /V /Off /AS /Off /AP <</N <</Yes 6 0 R /Off 7 0 R>>>> /Rect [10 10 30 30] >>',
			6 => '<< /Type /XObject /Subtype /Form /BBox [0 0 20 20] /Length 0 >>'."\n".'stream'."\n\n".'endstream',
			7 => '<< /Type /XObject /Subtype /Form /BBox [0 0 20 20] /Length 0 >>'."\n".'stream'."\n\n".'endstream',
		);
		$pdf = "%PDF-1.4\n";
		$offsets = array();
		foreach ($objects as $num => $body) {
			$offsets[$num] = strlen($pdf);
			$pdf .= $num." 0 obj\n".$body."\nendobj\n";
		}
		$xrefPos = strlen($pdf);
		$max = max(array_keys($objects));
		$pdf .= "xref\n0 ".($max + 1)."\n";
		$pdf .= "0000000000 65535 f \n";
		for ($i = 1; $i <= $max; $i++) {
			$pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
		}
		$pdf .= "trailer\n<< /Size ".($max + 1)." /Root 1 0 R >>\nstartxref\n".$xrefPos."\n%%EOF\n";
		return $pdf;
	}

	public function testCheckboxFieldIsDetectedWithItsOnState(): void
	{
		$parser = new PdfFormParser($this->buildCheckboxPdf());
		$parser->parse();
		$fields = $parser->getFields();
		$this->assertCount(1, $fields);
		$this->assertSame('checkme', $fields[0]['name']);
		$this->assertSame('Btn', $fields[0]['type']);
		$this->assertSame('Yes', $fields[0]['onstate']);
	}

	public function testFillChecksTheBox(): void
	{
		$filler = new PdfFormFiller();
		$filled = $filler->fill($this->buildCheckboxPdf(), array('checkme' => '1'));
		$parser = new PdfFormParser($filled);
		$parser->parse();
		$fields = $parser->getFields();
		$this->assertSame('Yes', $fields[0]['value']);
		$this->assertStringContainsString('/AS /Yes', $filled);
	}

	public function testFillUnchecksTheBox(): void
	{
		$filler = new PdfFormFiller();
		$filled = $filler->fill($this->buildCheckboxPdf(), array('checkme' => '0'));
		$parser = new PdfFormParser($filled);
		$parser->parse();
		$fields = $parser->getFields();
		$this->assertSame('Off', $fields[0]['value']);
		$this->assertStringContainsString('/AS /Off', $filled);
	}
}
