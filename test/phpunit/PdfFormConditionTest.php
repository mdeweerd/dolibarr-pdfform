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
 * \file    test/phpunit/PdfFormConditionTest.php
 * \ingroup pdfform
 * \brief   Pure tests of the BTN condition evaluation.
 */
require_once dirname(__DIR__, 2).'/class/pdfformcondition.class.php';

final class PdfFormConditionTest extends PHPUnit\Framework\TestCase
{
	public function testEmptyConditionMeansNotEmpty(): void
	{
		$this->assertTrue(PdfFormCondition::evaluate('', 'x'));
		$this->assertFalse(PdfFormCondition::evaluate('', ''));
	}

	public function testEqualityOperators(): void
	{
		$this->assertTrue(PdfFormCondition::evaluate('==5', '5'));
		$this->assertFalse(PdfFormCondition::evaluate('==5', '6'));
		$this->assertTrue(PdfFormCondition::evaluate('!=5', '6'));
		$this->assertFalse(PdfFormCondition::evaluate('!=5', '5'));
	}

	public function testNumericComparisonOperators(): void
	{
		$this->assertTrue(PdfFormCondition::evaluate('>=5', '5'));
		$this->assertTrue(PdfFormCondition::evaluate('>4', '5'));
		$this->assertFalse(PdfFormCondition::evaluate('<5', '5'));
		$this->assertTrue(PdfFormCondition::evaluate('<=5', '5'));
	}

	public function testBooleanWords(): void
	{
		$this->assertTrue(PdfFormCondition::evaluate('true', ''));
		$this->assertTrue(PdfFormCondition::evaluate('vrai', 'anything'));
		$this->assertFalse(PdfFormCondition::evaluate('false', 'x'));
		$this->assertFalse(PdfFormCondition::evaluate('faux', 'x'));
	}

	public function testBareWordIsEquality(): void
	{
		$this->assertTrue(PdfFormCondition::evaluate('oui', 'oui'));
		$this->assertFalse(PdfFormCondition::evaluate('oui', 'non'));
	}

	public function testStringComparisonWhenNotNumeric(): void
	{
		$this->assertTrue(PdfFormCondition::evaluate('==abc', 'abc'));
		$this->assertFalse(PdfFormCondition::evaluate('==abc', 'abd'));
	}
}
