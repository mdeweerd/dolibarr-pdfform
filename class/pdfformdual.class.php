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
 * \file    class/pdfformdual.class.php
 * \ingroup pdfform
 * \brief   Dual-engine comparison (FR-4): the values written by the
 *          built-in engine and by FPDM are compared field by field on
 *          the mapped fields; a disagreement is turned into a single
 *          copyable notification formatted as an instruction an LLM can
 *          act on, and journaled to syslog by the caller.
 *
 *          The class is pure: no Dolibarr object, no database, no
 *          filesystem, no engine call (the caller runs the engines).
 */
final class PdfFormDualEngine
{
	/**
	 * Compare the written values of the two engines on the mapped fields.
	 *
	 * @param  array<string,string> $builtinValues  field => value written by the built-in engine (re-read from its output)
	 * @param  array<string,string> $fpdmValues     field => value written by FPDM (re-read from its output)
	 * @param  string[]             $mappedFields   the field names that carry a mapping
	 * @return array<int,array{field:string,builtin:string,fpdm:string}> the disagreements
	 */
	public static function compare(array $builtinValues, array $fpdmValues, array $mappedFields): array
	{
		$disagreements = array();
		foreach ($mappedFields as $field) {
			$field = (string) $field;
			$builtin = isset($builtinValues[$field]) ? (string) $builtinValues[$field] : '';
			$fpdm = isset($fpdmValues[$field]) ? (string) $fpdmValues[$field] : '';
			if ($builtin !== $fpdm) {
				$disagreements[] = array('field' => $field, 'builtin' => $builtin, 'fpdm' => $fpdm);
			}
		}
		return $disagreements;
	}

	/**
	 * Format the disagreements as a single copyable text block, an
	 * instruction an LLM can act on (FR-4).
	 *
	 * @param  string                                              $templateRef the template ref
	 * @param  array<int,array{field:string,builtin:string,fpdm:string}> $disagreements
	 * @return string
	 */
	public static function formatNotification(string $templateRef, array $disagreements): string
	{
		$lines = array();
		$lines[] = 'PDFFORM dual-engine disagreement on template '.$templateRef;
		foreach ($disagreements as $d) {
			$lines[] = 'field '.$d['field'].': built-in engine wrote "'.$d['builtin'].'", FPDM wrote "'.$d['fpdm'].'"';
		}
		$lines[] = 'Instruction: check which engine wrote the correct value for these fields, then update the built-in parser (class/pdfformparser.class.php, class/pdfformfiller.class.php) or report the bug on the FPDM side (vendored in includes/fpdm).';
		return implode("\n", $lines);
	}
}
