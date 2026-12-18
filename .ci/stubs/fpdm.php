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
 * \file    .ci/stubs/fpdm.php
 * \brief   Phan stub of the vendored FPDM library (includes/fpdm): declares
 *          the class and the members the module uses, so the analysis does
 *          not need to parse the vendored sources. Never loaded at runtime.
 */
class FPDM
{
	/** @var bool */
	public $halt_mode = true;
	/** @var bool */
	public $useCheckboxParser = false;

	public function __construct($pdf_source = null, $fdf_source = null)
	{
	}

	public function Merge($flatten = false)
	{
	}

	public function fix_xref_table()
	{
	}

	public function fix_xref_start()
	{
	}

	public function set_field_value($type, $name, $value)
	{
	}

	public function set_field_checkbox($name, $value)
	{
	}

	public function Output($dest = '', $name = '')
	{
	}
}
