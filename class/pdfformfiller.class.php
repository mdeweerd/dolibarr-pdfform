<?php
/* Copyright (C) 2026 MDW <mdaweerd@users.noreply.github.com>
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
 * \file        class/pdfformfiller.class.php
 * \ingroup     pdfform
 * \brief       Built-in AcroForm writer of module PdfForm (FR-2, FR-4):
 *              fills the text fields of a PDF form and returns the
 *              updated document.
 *
 *              Pure PHP, no dependency. The update is incremental: the
 *              original bytes are kept untouched, the rewritten field
 *              objects and the AcroForm are appended, and a new xref
 *              section with /NeedAppearances true tells the viewer to
 *              regenerate the field appearances. The scope matches
 *              PdfFormParser: classic xref layout, text fields (/Tx).
 *              Anything outside that scope is a reported limitation
 *              (an exception with a clear message), never a silent
 *              failure.
 */

require_once __DIR__.'/pdfformparser.class.php';

/**
 * Filler of the AcroForm text fields of a PDF file.
 *
 * Usage: fill($pdfBytes, $values) with $values = field name => value
 * (the values come from the Dolibarr substitution array of the
 * template mapping). The method returns the complete updated PDF
 * bytes. The class is pure: no Dolibarr object, no database, no
 * filesystem access beyond the bytes it is given.
 */
class PdfFormFiller
{
	/**
	 * Fill the text fields of a PDF form and return the updated bytes.
	 *
	 * Every given name must exist in the form and be a text field
	 * (/Tx); anything else is an explicit exception. Values keep their
	 * UTF-8 bytes; the /V strings are escaped the way PDF literal
	 * strings require. An empty $values returns the bytes unchanged.
	 *
	 * @param string $pdfBytes The complete content of a PDF file
	 * @param array<string, string> $values Field name => value
	 * @return string The updated PDF content
	 * @throws RuntimeException When the template or a value is outside the supported scope
	 */
	public function fill($pdfBytes, $values)
	{
		if (count($values) === 0) {
			return $pdfBytes;
		}

		$parser = new PdfFormParser($pdfBytes);
		$parser->parse();
		$byName = array();
		foreach ($parser->getFields() as $field) {
			$byName[$field['name']] = $field;
		}
		foreach (array_keys($values) as $name) {
			if (!isset($byName[$name])) {
				throw new RuntimeException('pdfform: the template has no field named '.$name);
			}
		}

		$acroFormObject = $parser->getAcroFormObject();
		if ($acroFormObject === null) {
			throw new RuntimeException('pdfform: the template carries no form to fill');
		}

		// The objects to rewrite: every filled field, plus the
		// AcroForm for /NeedAppearances.
		$updates = array();
		foreach ($values as $name => $value) {
			$field = $byName[$name];
			$body = $parser->getObjectBody($field['object']);
			if ($body === null) {
				throw new RuntimeException('pdfform: the object of field '.$name.' is missing from the xref');
			}
			if ($field['type'] === 'Btn') {
				// Checkbox/radio: /V and /AS get the on-state name or /Off
				$on = !in_array($value, array('0', 0, false, 'false', 'off', ''), true);
				$state = $on ? (isset($field['onstate']) && $field['onstate'] !== '' ? (string) $field['onstate'] : 'Yes') : 'Off';
				$updates[$field['object']] = $this->setButtonState((string) $body, $state);
				continue;
			}
			if ($field['type'] !== 'Tx') {
				throw new RuntimeException('pdfform: field '.$name.' is not a text field (FR-2 scope v1)');
			}
			$updates[$field['object']] = $this->setFieldValue((string) $body, (string) $value);
		}
		$acroBody = $parser->getObjectBody($acroFormObject);
		if ($acroBody === null) {
			throw new RuntimeException('pdfform: the AcroForm object is missing from the xref');
		}
		$updates[$acroFormObject] = $this->forceNeedAppearances((string) $acroBody);

		return $this->appendUpdate($pdfBytes, $parser, $updates);
	}

	/**
	 * Set /V and /AS of a button field to a state name (/Yes, /Off, ...)
	 *
	 * @param  string $body  Raw object body of the field
	 * @param  string $state The state name, without the slash
	 * @return string The updated raw object body
	 */
	private function setButtonState($body, $state)
	{
		$state = (string) preg_replace('/[^A-Za-z0-9_.-]/', '', $state);
		$out = (string) preg_replace('/\/V\s+(\([^)]*\)|<[0-9A-Fa-f\s]*>|\/[A-Za-z0-9_.-]+)/', '/V /'.$state, $body, 1, $countv);
		if ($countv === 0) {
			$out = (string) preg_replace('/>>\s*$/', '/V /'.$state.' >>', $out, 1);
		}
		$out = (string) preg_replace('/\/AS\s+\/[A-Za-z0-9_.-]+/', '/AS /'.$state, $out, 1, $countas);
		if ($countas === 0) {
			$out = (string) preg_replace('/>>\s*$/', '/AS /'.$state.' >>', $out, 1);
		}
		return $out;
	}

	/**
	 * Replace the /V of a field dictionary with the escaped value.
	 *
	 * @param string $body Raw object body of the field
	 * @param string $value New value, UTF-8 bytes
	 * @return string The updated raw object body
	 * @throws RuntimeException When the body carries no dictionary
	 */
	private function setFieldValue($body, $value)
	{
		$dict = $this->removeVEntry($body);
		$close = strrpos($dict, '>>');
		if ($close === false) {
			throw new RuntimeException('pdfform: the field object carries no dictionary');
		}
		return substr($dict, 0, $close).'/V ('.$this->escapeLiteral($value).') '.substr($dict, $close);
	}

	/**
	 * Remove the /V entry of a field dictionary (the value is
	 * appended again by setFieldValue).
	 *
	 * @param string $body Raw object body of the field
	 * @return string The body without its /V entry
	 * @throws RuntimeException When the /V value is malformed
	 */
	private function removeVEntry($body)
	{
		$matches = array();
		if (!preg_match('/\/V\s+/', $body, $matches, PREG_OFFSET_CAPTURE)) {
			return $body;
		}
		$start = $matches[0][1];
		$valuePos = $start + strlen($matches[0][0]);
		$rest = substr($body, $valuePos);
		$first = ($rest !== '' ? $rest[0] : '');
		if ($first === '(') {
			// Balanced literal string: walk to its closing parenthesis.
			$i = 1;
			$depth = 1;
			$len = strlen($rest);
			while ($i < $len) {
				$char = $rest[$i];
				if ($char === '\\') {
					$i += 2;
					continue;
				}
				if ($char === '(') {
					$depth++;
				} elseif ($char === ')') {
					$depth--;
					if ($depth === 0) {
						$i++;
						break;
					}
				}
				$i++;
			}
			if ($depth !== 0) {
				throw new RuntimeException('pdfform: unbalanced /V string in a field dictionary');
			}
			$end = $valuePos + $i;
		} elseif ($first === '<' && ($valuePos + 1 >= strlen($body) || $body[$valuePos + 1] !== '<')) {
			// Hex string.
			$end = strpos($body, '>', $valuePos);
			if ($end === false) {
				throw new RuntimeException('pdfform: unterminated /V hex string in a field dictionary');
			}
			$end++;
		} elseif ($first === '<') {
			throw new RuntimeException('pdfform: a /V dictionary is outside the supported scope (FR-2 v1)');
		} else {
			// Raw token: a name or a number.
			$token = array();
			if (preg_match('/\S+/', $rest, $token)) {
				$end = $valuePos + strlen($token[0]);
			} else {
				$end = $valuePos;
			}
		}
		return substr($body, 0, $start).substr($body, $end);
	}

	/**
	 * Escape a value the way a PDF literal string requires.
	 *
	 * @param string $value Value, UTF-8 bytes
	 * @return string The escaped content of a literal string
	 */
	private function escapeLiteral($value)
	{
		return str_replace(
			array('\\', '(', ')', "\r", "\n"),
			array('\\\\', '\\(', '\\)', '\\r', '\\n'),
			$value
		);
	}

	/**
	 * Rewrite the AcroForm body with /NeedAppearances true, so the
	 * viewer regenerates the appearances of the filled fields.
	 *
	 * @param string $body Raw object body of the AcroForm
	 * @return string The updated raw object body
	 * @throws RuntimeException When the body carries no dictionary
	 */
	private function forceNeedAppearances($body)
	{
		if (preg_match('/\/NeedAppearances\s+(?:true|false)/', $body)) {
			return (string) preg_replace('/\/NeedAppearances\s+(?:true|false)/', '/NeedAppearances true', $body, 1);
		}
		$close = strrpos($body, '>>');
		if ($close === false) {
			throw new RuntimeException('pdfform: the AcroForm object carries no dictionary');
		}
		return substr($body, 0, $close).'/NeedAppearances true '.substr($body, $close);
	}

	/**
	 * Append the incremental update: the rewritten objects, a new xref
	 * section covering every object, and the new trailer.
	 *
	 * @param string $base The original PDF bytes
	 * @param PdfFormParser $parser The parsed original document
	 * @param array<int, string> $updates Object number => new raw body
	 * @return string The updated PDF content
	 */
	private function appendUpdate($base, $parser, $updates)
	{
		$oldOffsets = $parser->getObjectOffsets();
		$size = $parser->getSize();
		foreach (array_keys($updates) as $num) {
			$size = max($size, $num + 1);
		}
		$size = max($size, 1);

		// The rewritten objects, in object number order.
		ksort($updates);
		$block = '';
		$newOffsets = array();
		foreach ($updates as $num => $body) {
			$newOffsets[$num] = strlen($base) + strlen($block);
			$block .= $num.' 0 obj'."\n".rtrim($body, "\n")."\n".'endobj'."\n";
		}

		// The new xref section, covering every object of the file.
		$xrefOffset = strlen($base) + strlen($block);
		$block .= 'xref'."\n".'0 '.$size."\n";
		$block .= '0000000000 65535 f '."\n";
		for ($num = 1; $num < $size; $num++) {
			if (isset($newOffsets[$num])) {
				$block .= sprintf('%010d 00000 n ', $newOffsets[$num])."\n";
			} elseif (isset($oldOffsets[$num])) {
				$block .= sprintf('%010d 00000 n ', $oldOffsets[$num])."\n";
			} else {
				$block .= '0000000000 65535 f '."\n";
			}
		}

		// The new trailer: same catalog, optional /Info preserved,
		// /Prev pointing at the previous xref section.
		$trailer = '<< /Size '.$size.' /Root '.$parser->getRootObject().' 0 R';
		$info = array();
		if (preg_match('/\/Info\s+([0-9]+)\s+0\s+R/', $parser->getTrailerDictionary(), $info)) {
			$trailer .= ' /Info '.$info[1].' 0 R';
		}
		$trailer .= ' /Prev '.$parser->getLastXrefOffset().' >>';
		$block .= 'trailer'."\n".$trailer."\n";
		$block .= 'startxref'."\n".$xrefOffset."\n";
		$block .= '%%EOF'."\n";

		return $base.$block;
	}
}
