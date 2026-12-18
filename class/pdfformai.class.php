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
 * \file    class/pdfformai.class.php
 * \ingroup pdfform
 * \brief   Parsing of the AI mapping answer (FR-5): the model answers one
 *          JSON object, optionally markdown-fenced, with a "mapping" key
 *          (field => tag|null) and a "doubts" key (field => reason). Only
 *          tags of the committed vocabulary are kept.
 *
 *          The class is pure: no Dolibarr object, no database.
 */
final class PdfFormAiAnswer
{
	/**
	 * Parse the raw AI answer.
	 *
	 * @param  string   $raw        The raw model output (possibly fenced in ```json ... ```)
	 * @param  string[] $vocabulary The allowed tags
	 * @return array{proposal: array<string,string>, doubts: array<string,string>, error: string} proposal = kept field=>tag pairs, doubts = field=>reason, error = '' or why the answer was unusable
	 */
	public static function parse(string $raw, array $vocabulary): array
	{
		$result = array('proposal' => array(), 'doubts' => array(), 'error' => '');

		$clean = trim($raw);
		$clean = (string) preg_replace('/^```[a-z]*\s*/i', '', $clean);
		$clean = (string) preg_replace('/\s*```$/', '', $clean);
		$json = $clean;
		if (preg_match('/\{.*\}/s', $clean, $m)) {
			$json = $m[0];
		}
		$decoded = json_decode($json, true);
		if (!is_array($decoded)) {
			$result['error'] = 'unparsable answer';
			return $result;
		}

		// New shape {"mapping": {...}, "doubts": {...}}; old shape: the mapping object itself
		$mapping = (isset($decoded['mapping']) && is_array($decoded['mapping'])) ? $decoded['mapping'] : $decoded;
		foreach ($mapping as $fname => $tag) {
			if (is_string($fname) && is_string($tag) && in_array($tag, $vocabulary, true)) {
				$result['proposal'][$fname] = $tag;
			}
		}
		if (isset($decoded['doubts']) && is_array($decoded['doubts'])) {
			foreach ($decoded['doubts'] as $fname => $why) {
				if (is_string($fname) && is_string($why)) {
					$result['doubts'][$fname] = $why;
				}
			}
		}
		if (count($result['proposal']) === 0 && count($mapping) > 0) {
			$result['error'] = 'no usable field mapping in the answer';
		}
		return $result;
	}
}
