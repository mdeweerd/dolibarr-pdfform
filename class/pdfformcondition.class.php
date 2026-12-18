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
 * \file    class/pdfformcondition.class.php
 * \ingroup pdfform
 * \brief   Condition evaluation for checkbox (BTN) mappings: a button
 *          field is checked when the condition holds on the resolved
 *          source value, e.g. '==5', '!=5', '>=2', 'true', or empty
 *          (checked when the value is not empty).
 *
 *          The class is pure: no Dolibarr object, no database.
 */
final class PdfFormCondition
{
	/**
	 * Evaluate a condition against a value.
	 *
	 * @param  string $condition The condition: '==x', '!=x', '>=x', '<=x', '>x', '<x', 'true'/'vrai', 'false'/'faux', a bare value (equality), or empty (true when the value is not empty)
	 * @param  string $value     The resolved source value
	 * @return bool
	 */
	public static function evaluate(string $condition, string $value): bool
	{
		$condition = trim($condition);
		if ($condition === '') {
			return $value !== '';
		}
		$lc = strtolower($condition);
		if (in_array($lc, array('true', 'vrai'), true)) {
			return true;
		}
		if (in_array($lc, array('false', 'faux'), true)) {
			return false;
		}
		if (preg_match('/^(==|!=|>=|<=|>|<)\s*(.+)$/', $condition, $m)) {
			$op = $m[1];
			$rhs = trim($m[2]);
			if (is_numeric($value) && is_numeric($rhs)) {
				$l = (float) $value;
				$r = (float) $rhs;
				switch ($op) {
					case '==': return $l == $r;
					case '!=': return $l != $r;
					case '>=': return $l >= $r;
					case '<=': return $l <= $r;
					case '>': return $l > $r;
					case '<': return $l < $r;
				}
			}
			switch ($op) {
				case '==': return $value === $rhs;
				case '!=': return $value !== $rhs;
				case '>=': return strcmp($value, $rhs) >= 0;
				case '<=': return strcmp($value, $rhs) <= 0;
				case '>': return strcmp($value, $rhs) > 0;
				case '<': return strcmp($value, $rhs) < 0;
			}
		}
		// A bare word is an equality test
		return $value === $condition;
	}
}
