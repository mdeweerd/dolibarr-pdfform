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
	public $dolRenum = array();
	public $dolStripFilter = false;
	public $dolNewLength = null;
	public $dolStreamLength = null;
	public $dolWidgetBoxes = array();
	public $dolKids = array();
	public $dolPagesNodes = array();
	public $useCheckboxParser = false;
	public $pdf_source = '';
	public $fdf_source = '';
	public $pdf_output = '';
	public $pdf_entries = array();
	public $fdf_content = '';
	public $fdf_parse_needed = false;
	public $value_entries = array();
	public $positions = array();
	public $offsets = array();
	public $pointer = 0;
	public $shifts = array();
	public $shift = 0;
	public $streams = '';
	public $streams_filter = '';
	public $safe_mode = false;
	public $check_mode = false;
	public $halt_mode = false;
	public $info = array();
	public $fields = array();
	public $verbose = false;
	public $verbose_level = 1;
	public $support = '';
	public $flatten_mode = false;
	public $compress_mode = false;
	public $uncompress_mode = false;
	public $security = array();
	public $needAppearancesTrue = false;
	public $isUTF8 = false;
	public $pending_checkbox_kids = array();

	public function __construct($pdf_source = null, $fdf_source = null)
	{
	}

	public function Load($data, $isUTF8 = false)
	{
	}

	public function load_file($type, $content = null)
	{
	}

	public function set_modes($mode, $value)
	{
	}

	public function Info($asArray = false)
	{
	}

	public function Plays($cool)
	{
	}

	public function Fix()
	{
	}

	public function Compress()
	{
	}

	public function Uncompress()
	{
	}

	public function Flatten()
	{
	}

	public function Password($type, $code)
	{
	}

	public function Encrypt($bits)
	{
	}

	public function Allow($permissions = null)
	{
	}

	public function ListFields()
	{
	}

	public function dolPageIndex()
	{
	}

	public function dolWalkPages($node, &$index, &$number, $depth = 0)
	{
	}

	public function dolWidgetsOf($objnum, $pageindex, $depth = 0)
	{
	}

	public function Merge($flatten = false)
	{
	}

	public function Close($dest)
	{
	}

	public function get_buffer($pdf_file = '')
	{
	}

	public function Output($dest = '', $name = '')
	{
	}

	public function pdf_decode_field_value($value)
	{
	}

	public function pdf_encode_field_value($value)
	{
	}

	public function static_method_call($method)
	{
	}

	public function replace_value($matches, $value)
	{
	}

	public function _set_field_value($line, $value)
	{
	}

	public function _encode_value($str)
	{
	}

	public function _set_field_value2($line, $value, $append)
	{
	}

	public function set_field_value($type, $name, $value)
	{
	}

	public function set_field_tooltip($name, $value)
	{
	}

	public function set_field_checkbox($name, $value)
	{
	}

	public function dumpEntries($entries, $tag = '', $halt = false)
	{
	}

	public function dumpContent($content, $tag = '', $halt = false)
	{
	}

	public function getContent($filename, $filetype)
	{
	}

	public function getEntries($filename, $filetype)
	{
	}

	public function _hex2bin($hexString)
	{
	}

	public function _bin2hex($str)
	{
	}

	public function get_xref_table()
	{
	}

	public function get_xref_start()
	{
	}

	public function get_xref_start_line()
	{
	}

	public function get_xref_start_value()
	{
	}

	public function read_xref_start_value()
	{
	}

	public function get_offset_object_value($object_id)
	{
	}

	public function read_offset_object_value($object_id)
	{
	}

	public function fix_xref_start()
	{
	}

	public function _get_offsets_starting_from_zero()
	{
	}

	public function _get_positions_ordered()
	{
	}

	public function fix_xref_table()
	{
	}

	public function apply_offset_shift_from_object($object_id, $offset_shift)
	{
	}

	public function _apply_offset_shift($from, $shift)
	{
	}

	public function decodeValue($encoding, $value)
	{
	}

	public function getFilters($sep = '|')
	{
	}

	public function getFilter($name)
	{
	}

	public function is_text_stream($stream_content)
	{
	}

	public function change_stream_value($stream, $value)
	{
	}

	public function _set_text_value($stream, $value)
	{
	}

	public function _extract_pdf_definition_value($name, $line, &$match)
	{
	}

	public function extract_pdf_definition_value($name, $line, &$match)
	{
	}

	public function decode_pdf_name($name)
	{
	}

	public function parsePDFEntries(&$lines)
	{
	}

	public function _protectContentValues($content)
	{
	}

	public function _unprotectContentValues($content)
	{
	}

	public function parseFDFContent()
	{
	}

	public function closeFile()
	{
	}

	public function dolNeedsNormalization($content)
	{
	}

	public function dolNormalizePdf($content)
	{
	}

	public function dolParseXrefSection($content, $offset)
	{
	}

	public function dolParseXrefTable($content, $offset)
	{
	}

	public function dolParseXrefStream($content, $offset)
	{
	}

	public function dolTrailerEntries($dict)
	{
	}

	public function dolExtractDict($content, $pos)
	{
	}

	public function dolStreamData($content, $pos, $dict)
	{
	}

	public function dolUndoPngPredictor($data, $colors, $bpc, $columns)
	{
	}

	public function dolObjectBodyAt($content, $offset, $expected)
	{
	}

	public function dolRenumRef($ref)
	{
	}

	public function dolResolveLength($body, $content, $map)
	{
	}

	public function dolFormatObjectBody($body)
	{
	}

	public function dolRawStream($rest)
	{
	}

	public function dolOnlyFlate($dict)
	{
	}

	public function dolInflate($data, $dict)
	{
	}

	public function dolTokenize($text)
	{
	}

	public function dolFormatDict($tokens, &$i, $depth = 0)
	{
	}

	public function dolFormatValue($tokens, &$i, $depth = 0)
	{
	}

	public function dolExpandObjectStream($content, $map, $stmnum)
	{
	}

	public function Error($msg)
	{
	}
}
