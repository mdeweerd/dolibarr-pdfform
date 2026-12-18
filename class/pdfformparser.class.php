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
 * \file        class/pdfformparser.class.php
 * \ingroup     pdfform
 * \brief       Built-in AcroForm reader of module PdfForm (FR-1, FR-4):
 *              reads the fields of a PDF form and their values.
 *
 *              Pure PHP, no dependency. The scope of this reader is
 *              the classic PDF layout: an xref table (no
 *              cross-reference stream), no object stream, no
 *              encryption. Anything outside that scope is a reported
 *              limitation (an exception with a clear message), never
 *              a silent failure. The reference template of FR-8
 *              (test/fixtures/pdfform_all_tags.pdf) and the files
 *              produced by PdfFormFiller stay inside the scope.
 */

/**
 * Reader of the AcroForm fields of a PDF file.
 *
 * Usage: construct with the PDF bytes, call parse() once (it throws a
 * RuntimeException on anything it refuses), then read the fields.
 * The class is pure: no Dolibarr object, no database, no filesystem
 * access beyond the bytes it is given.
 */
class PdfFormParser
{
	/**
	 * The raw PDF bytes.
	 *
	 * @var string
	 */
	private $bytes = '';

	/**
	 * Object number => byte offset of "N 0 obj" in $bytes, newest
	 * xref section wins.
	 *
	 * @var array<int, int>
	 */
	private $offsets = array();

	/**
	 * Object number => raw object body (between "obj" and "endobj").
	 *
	 * @var array<int, string>
	 */
	private $bodies = array();

	/**
	 * Object number of the document catalog (/Root).
	 *
	 * @var int
	 */
	private $rootObject = 0;

	/**
	 * The /Size of the trailer: one more than the highest object number.
	 *
	 * @var int
	 */
	private $size = 0;

	/**
	 * Object number of the /AcroForm dictionary, null when the PDF
	 * carries no form.
	 *
	 * @var int|null
	 */
	private $acroFormObject;

	/**
	 * Parsed fields: list with the keys name, type, value, object
	 * (object = the object number carrying the /T).
	 *
	 * @var array<int, array{name: string, type: string, value: string, object: int}>|null
	 */
	private $fields;

	/**
	 * True once parse() completed.
	 *
	 * @var bool
	 */
	private $parsed = false;

	/**
	 * The byte offset of the newest xref section (the last startxref
	 * value): the /Prev of the next incremental update.
	 *
	 * @var int
	 */
	private $lastXref = 0;

	/**
	 * The trailer dictionary of the newest xref section.
	 *
	 * @var string
	 */
	private $trailer = '';

	/**
	 * @param string $pdfBytes The complete content of a PDF file
	 */
	public function __construct($pdfBytes)
	{
		$this->bytes = $pdfBytes;
	}

	/**
	 * Parse the PDF structure: header, xref chain, trailer, catalog.
	 *
	 * Throws on anything outside the supported scope (not a PDF, no
	 * startxref, cross-reference stream, encrypted file, broken xref).
	 *
	 * @return void
	 * @throws RuntimeException
	 */
	public function parse()
	{
		if (substr($this->bytes, 0, 5) !== '%PDF-') {
			throw new RuntimeException('pdfform: not a PDF: the %PDF- header is missing');
		}
		$lastStartxref = $this->findLastStartxref();
		if ($lastStartxref === null) {
			throw new RuntimeException('pdfform: no startxref keyword: the PDF is truncated or broken');
		}
		$this->lastXref = $lastStartxref;

		$sectionOffset = $lastStartxref;
		$sections = 0;
		while ($sectionOffset !== null) {
			if ($sections > 64) {
				throw new RuntimeException('pdfform: more than 64 xref sections: broken file');
			}
			$section = $this->parseXrefSection($sectionOffset);
			$sections++;
			foreach ($section['offsets'] as $num => $offset) {
				if (!isset($this->offsets[$num])) {
					// The newest section is parsed first, so the first
					// definition seen for an object is the current one.
					$this->offsets[$num] = $offset;
				}
			}
			if ($this->rootObject === 0) {
				$this->rootObject = $section['root'];
				$this->size = $section['size'];
			}
			$sectionOffset = $section['prev'];
		}
		if ($this->rootObject === 0) {
			throw new RuntimeException('pdfform: no /Root in the trailer: broken file');
		}

		$this->acroFormObject = $this->resolveAcroFormObject();
		$this->parsed = true;
	}

	/**
	 * The fields of the form, in the order of /Fields.
	 *
	 * @return array<int, array{name: string, type: string, value: string, object: int}>
	 *         type is the /FT: Tx (text), Btn (button), Ch (choice),
	 *         Sig (signature); value is the current /V ('' when unset);
	 *         object is the object number carrying the /T.
	 * @throws RuntimeException
	 */
	public function getFields()
	{
		if ($this->fields !== null) {
			return $this->fields;
		}
		if (!$this->parsed) {
			throw new RuntimeException('pdfform: parse() must run before the fields can be read');
		}
		$this->fields = array();
		if ($this->acroFormObject === null) {
			return $this->fields;
		}
		$acroForm = $this->getObjectBody($this->acroFormObject);
		if ($acroForm === null) {
			throw new RuntimeException('pdfform: the AcroForm object is missing from the xref');
		}
		$fieldObjects = $this->findReferenceArray($acroForm, '/Fields');
		foreach ($fieldObjects as $num) {
			$this->collectFields((int) $num, 0);
		}
		return $this->fields;
	}

	/**
	 * The current values of the fields: field name => /V value.
	 *
	 * @return array<string, string>
	 * @throws RuntimeException
	 */
	public function getFieldValues()
	{
		$values = array();
		foreach ($this->getFields() as $field) {
			$values[$field['name']] = $field['value'];
		}
		return $values;
	}

	/**
	 * The object number of the AcroForm dictionary, null when absent.
	 *
	 * @return int|null
	 */
	public function getAcroFormObject()
	{
		return $this->acroFormObject;
	}

	/**
	 * The object number of the catalog (/Root of the trailer).
	 *
	 * @return int
	 */
	public function getRootObject()
	{
		return $this->rootObject;
	}

	/**
	 * The /Size announced by the trailer.
	 *
	 * @return int
	 */
	public function getSize()
	{
		return $this->size;
	}

	/**
	 * The byte offset of the newest xref section: what an incremental
	 * update cites in its /Prev.
	 *
	 * @return int
	 */
	public function getLastXrefOffset()
	{
		return $this->lastXref;
	}

	/**
	 * The trailer dictionary of the newest xref section.
	 *
	 * @return string
	 */
	public function getTrailerDictionary()
	{
		return $this->trailer;
	}

	/**
	 * Object number => byte offset of "N 0 obj", newest xref wins.
	 * PdfFormFiller builds the next xref section from it.
	 *
	 * @return array<int, int>
	 */
	public function getObjectOffsets()
	{
		return $this->offsets;
	}

	/**
	 * The raw body of an object (between "obj" and "endobj"), or null
	 * when the object is not defined by the xref chain.
	 *
	 * @param int $num Object number
	 * @return string|null
	 */
	public function getObjectBody($num)
	{
		if (isset($this->bodies[$num])) {
			return $this->bodies[$num];
		}
		if (!isset($this->offsets[$num])) {
			return null;
		}
		$offset = $this->offsets[$num];
		$header = $num.' 0 obj';
		if (substr($this->bytes, $offset, strlen($header)) !== $header) {
			throw new RuntimeException('pdfform: xref offset of object '.$num.' does not point at its header');
		}
		$start = $offset + strlen($header);
		$end = strpos($this->bytes, 'endobj', $start);
		if ($end === false) {
			throw new RuntimeException('pdfform: no endobj after object '.$num.': broken file');
		}
		$body = substr($this->bytes, $start, $end - $start);
		$this->bodies[$num] = $body;
		return $body;
	}

	/**
	 * The position of the last startxref value, null when absent.
	 *
	 * @return int|null
	 */
	private function findLastStartxref()
	{
		$pos = strrpos($this->bytes, 'startxref');
		if ($pos === false) {
			return null;
		}
		$rest = trim(substr($this->bytes, $pos + strlen('startxref')));
		$line = strtok($rest, "\r\n");
		if ($line === false || !preg_match('/^[0-9]+$/', $line)) {
			return null;
		}
		return (int) $line;
	}

	/**
	 * Parse one xref section and its trailer.
	 *
	 * @param int $offset The startxref value pointing at the section
	 * @return array{offsets: array<int, int>, prev: int|null, root: int, size: int}
	 * @throws RuntimeException
	 */
	private function parseXrefSection($offset)
	{
		if (substr($this->bytes, $offset, 4) !== 'xref') {
			// A binary object at the startxref position means a
			// cross-reference stream: outside the supported scope.
			$at = substr($this->bytes, $offset, 16);
			if (preg_match('/^[0-9]+ 0 obj/', $at)) {
				throw new RuntimeException('pdfform: cross-reference stream PDFs are not supported by the built-in engine (FR-4 scope)');
			}
			throw new RuntimeException('pdfform: startxref does not point at an xref table: broken file');
		}

		$offsets = array();
		$pos = $offset + 5;
		// Subsections until the trailer keyword.
		while (true) {
			$line = $this->readLine($pos);
			if ($line === null || $line === '') {
				// Blank line between subsections: skip and continue.
				if ($line === '') {
					$pos = $this->skipLine($pos);
					continue;
				}
				throw new RuntimeException('pdfform: truncated xref table');
			}
			if ($line === 'trailer') {
				break;
			}
			if (!preg_match('/^([0-9]+) ([0-9]+)$/', $line, $m)) {
				throw new RuntimeException('pdfform: malformed xref subsection header: "'.$line.'"');
			}
			$first = (int) $m[1];
			$count = (int) $m[2];
			$pos = $this->skipLine($pos);
			for ($i = 0; $i < $count; $i++) {
				$entry = substr($this->bytes, $pos, 20);
				if (strlen($entry) < 20) {
					throw new RuntimeException('pdfform: truncated xref entry');
				}
				$type = $entry[17];
				if ($type === 'n' && trim(substr($entry, 0, 10)) !== '') {
					$offsets[$first + $i] = (int) substr($entry, 0, 10);
				}
				$pos += 20;
			}
		}

		// Trailer dictionary after the "trailer" keyword.
		$dictStart = strpos($this->bytes, '<<', $pos);
		$dictEnd = strpos($this->bytes, '>>', $dictStart === false ? 0 : $dictStart);
		if ($dictStart === false || $dictEnd === false) {
			throw new RuntimeException('pdfform: no trailer dictionary');
		}
		$dict = substr($this->bytes, $dictStart, $dictEnd - $dictStart + 2);
		if (strpos($dict, '/Encrypt') !== false) {
			throw new RuntimeException('pdfform: encrypted PDFs are not supported by the built-in engine (FR-4 scope)');
		}
		if ($this->trailer === '') {
			// The newest section is parsed first: keep its trailer.
			$this->trailer = $dict;
		}
		if (!preg_match('/\/Root\s+([0-9]+)\s+0\s+R/', $dict, $m)) {
			throw new RuntimeException('pdfform: no /Root in the trailer');
		}
		$root = (int) $m[1];
		$size = 0;
		if (preg_match('/\/Size\s+([0-9]+)/', $dict, $m)) {
			$size = (int) $m[1];
		}
		$prev = null;
		if (preg_match('/\/Prev\s+([0-9]+)/', $dict, $m)) {
			$prev = (int) $m[1];
		}
		return array('offsets' => $offsets, 'prev' => $prev, 'root' => $root, 'size' => $size);
	}

	/**
	 * Read the line starting at $pos (up to \n or \r), null at the end.
	 *
	 * @param int $pos Byte position
	 * @return string|null
	 */
	private function readLine($pos)
	{
		if ($pos >= strlen($this->bytes)) {
			return null;
		}
		$end = strpos($this->bytes, "\n", $pos);
		if ($end === false) {
			$end = strlen($this->bytes);
		}
		$line = substr($this->bytes, $pos, $end - $pos);
		return rtrim($line, "\r");
	}

	/**
	 * The position after the line starting at $pos.
	 *
	 * @param int $pos Byte position
	 * @return int
	 */
	private function skipLine($pos)
	{
		$end = strpos($this->bytes, "\n", $pos);
		if ($end === false) {
			return strlen($this->bytes);
		}
		return $end + 1;
	}

	/**
	 * The object number the /AcroForm of the catalog points at, null
	 * when the catalog carries no form.
	 *
	 * @return int|null
	 * @throws RuntimeException
	 */
	private function resolveAcroFormObject()
	{
		$catalog = $this->getObjectBody($this->rootObject);
		if ($catalog === null) {
			throw new RuntimeException('pdfform: the catalog object is missing from the xref');
		}
		if (!preg_match('/\/AcroForm\s+([0-9]+)\s+0\s+R/', $catalog, $m)) {
			return null;
		}
		return (int) $m[1];
	}

	/**
	 * The object numbers of a reference array entry of a dictionary,
	 * in order: "/Key [1 0 R 2 0 R ...]".
	 *
	 * @param string $dict Dictionary (or full body) holding the entry
	 * @param string $key Entry name, for example '/Fields'
	 * @return array<int, string>
	 */
	private function findReferenceArray($dict, $key)
	{
		$matches = array();
		if (!preg_match('/'.preg_quote($key, '/').'\s*\[(.*?)\]/s', $dict, $matches)) {
			return array();
		}
		$refs = array();
		if (preg_match_all('/([0-9]+)\s+0\s+R/', $matches[1], $all)) {
			$refs = $all[1];
		}
		return $refs;
	}

	/**
	 * Collect the fields under one /Fields entry, through /Kids.
	 *
	 * @param int $num Object number of the entry
	 * @param int $depth Recursion guard
	 * @return void
	 * @throws RuntimeException
	 */
	private function collectFields($num, $depth)
	{
		if ($depth > 16) {
			throw new RuntimeException('pdfform: more than 16 levels of /Kids: broken form');
		}
		if ($this->fields === null) {
			$this->fields = array();
		}
		$body = $this->getObjectBody($num);
		if ($body === null) {
			throw new RuntimeException('pdfform: the field object '.$num.' is missing from the xref');
		}
		$dict = $this->dictionaryPart($body);
		$name = $this->readStringEntry($dict, '/T');
		if ($name !== null) {
			$type = $this->fieldType($dict, $num);
			$value = $this->readFieldValue($dict);
			$this->fields[] = array('name' => $name, 'type' => $type, 'value' => $value, 'object' => $num, 'onstate' => $this->readButtonOnState($dict));
		}
		$kids = $this->findReferenceArray($dict, '/Kids');
		foreach ($kids as $kid) {
			$this->collectFields((int) $kid, $depth + 1);
		}
	}

	/**
	 * The dictionary part of an object body: up to the first stream.
	 *
	 * @param string $body Raw object body
	 * @return string
	 */
	private function dictionaryPart($body)
	{
		$stream = strpos($body, 'stream');
		if ($stream === false) {
			return $body;
		}
		return substr($body, 0, $stream);
	}

	/**
	 * The /FT type of a field, walking the /Parent chain when the
	 * field itself does not carry it.
	 *
	/**
	 * The "on" state name of a button field (/AP /N dictionary, first key
	 * that is not /Off), empty for non-button fields.
	 *
	 * @param  string $dict The field dictionary
	 * @return string
	 */
	private function readButtonOnState($dict)
	{
		if (!preg_match('/\/AP\s*<<(.+)/s', $dict, $ap)) {
			return '';
		}
		if (!preg_match('/\/N\s*<<(.*)/s', $ap[1], $n)) {
			return '';
		}
		if (preg_match_all('/\/([A-Za-z0-9_.-]+)/', $n[1], $m)) {
			foreach ($m[1] as $key) {
				if (strcasecmp($key, 'Off') !== 0) {
					return $key;
				}
			}
		}
		return '';
	}

	/**
	 * The field type (/FT), followed through /Parent when the widget does
	 * not carry it itself.
	 *
	 * @param string $dict Dictionary of the field
	 * @param int $num Object number of the field
	 * @return string
	 * @throws RuntimeException
	 */
	private function fieldType($dict, $num)
	{
		$current = $dict;
		$guard = 0;
		while ($guard < 16) {
			$guard++;
			if (preg_match('/\/FT\s+\/([A-Za-z]+)/', $current, $m)) {
				return $m[1];
			}
			if (!preg_match('/\/Parent\s+([0-9]+)\s+0\s+R/', $current, $m)) {
				return '';
			}
			$parent = $this->getObjectBody((int) $m[1]);
			if ($parent === null) {
				throw new RuntimeException('pdfform: the parent of field '.$num.' is missing from the xref');
			}
			$current = $this->dictionaryPart($parent);
		}
		throw new RuntimeException('pdfform: more than 16 levels of /Parent for field '.$num);
	}

	/**
	 * Read the value of a string entry (/T): a literal string or a
	 * hex string. null when the entry is absent.
	 *
	 * @param string $dict Dictionary holding the entry
	 * @param string $key Entry name, for example '/T'
	 * @return string|null
	 */
	private function readStringEntry($dict, $key)
	{
		$matches = array();
		if (!preg_match('/'.preg_quote($key, '/').'\s+([\(<])/', $dict, $matches, PREG_OFFSET_CAPTURE)) {
			return null;
		}
		return $this->decodeStringAt($dict, $matches[1][1]);
	}

	/**
	 * Read the current /V of a field: the decoded string, the raw
	 * token of a name or number, '' when unset.
	 *
	 * @param string $dict Dictionary of the field
	 * @return string
	 */
	private function readFieldValue($dict)
	{
		if (!preg_match('/\/V\s+([\(<])/', $dict, $m, PREG_OFFSET_CAPTURE)) {
			$raw = array();
			if (preg_match('/\/V\s+(\S+)/', $dict, $raw)) {
				if ($raw[1] === 'null') {
					return '';
				}
				// A name value (/Yes, /Off): return the name without the slash
				return ($raw[1][0] === '/') ? substr($raw[1], 1) : $raw[1];
			}
			return '';
		}
		return $this->decodeStringAt($dict, $m[1][1]);
	}

	/**
	 * Decode the PDF string starting at $pos in $source: a literal
	 * ((...)) with escape sequences and balanced parentheses, or a
	 * hex (<...>).
	 *
	 * @param string $source The bytes holding the string
	 * @param int $pos Position of the opening "(" or "<"
	 * @return string
	 */
	private function decodeStringAt($source, $pos)
	{
		$char = $pos < strlen($source) ? $source[$pos] : '';
		if ($char === '<') {
			if ($pos + 1 < strlen($source) && $source[$pos + 1] === '<') {
				// A dictionary, not a hex string: nothing to decode.
				return '';
			}
			$end = strpos($source, '>', $pos + 1);
			if ($end === false) {
				return '';
			}
			$hex = preg_replace('/\s+/', '', substr($source, $pos + 1, $end - $pos - 1));
			return $this->decodeHexString((string) $hex);
		}

		// Literal string: walk with escape and nesting handling.
		$out = '';
		$i = $pos + 1;
		$depth = 1;
		$len = strlen($source);
		while ($i < $len) {
			$ch = $source[$i];
			if ($ch === '\\') {
				$i++;
				if ($i >= $len) {
					break;
				}
				$esc = $source[$i];
				if ($esc === 'n') {
					$out .= "\n";
				} elseif ($esc === 'r') {
					$out .= "\r";
				} elseif ($esc === 't') {
					$out .= "\t";
				} elseif ($esc === 'b') {
					$out .= chr(8);
				} elseif ($esc === 'f') {
					$out .= chr(12);
				} elseif ($esc === '(' || $esc === ')' || $esc === '\\') {
					$out .= $esc;
				} elseif ($esc === "\r") {
					// Line continuation: a \r\n or a lone \r is dropped.
					if ($i + 1 < $len && $source[$i + 1] === "\n") {
						$i++;
					}
				} elseif ($esc === "\n") {
					// Line continuation, dropped.
				} elseif ($esc >= '0' && $esc <= '7') {
					$octal = $esc;
					while ($i + 1 < $len && strlen($octal) < 3 && $source[$i + 1] >= '0' && $source[$i + 1] <= '7') {
						$i++;
						$octal .= $source[$i];
					}
					$out .= chr((int) octdec($octal));
				} else {
					$out .= $esc;
				}
				$i++;
				continue;
			}
			if ($ch === '(') {
				$depth++;
			} elseif ($ch === ')') {
				$depth--;
				if ($depth === 0) {
					break;
				}
			}
			$out .= $ch;
			$i++;
		}
		return $out;
	}

	/**
	 * Decode a hex string: pairs of hex digits, UTF-16BE when the
	 * value starts with the byte-order mark, raw bytes otherwise.
	 *
	 * @param string $hex Hex digits without whitespace
	 * @return string
	 */
	private function decodeHexString($hex)
	{
		if (strlen($hex) % 2 === 1) {
			$hex .= '0';
		}
		$raw = pack('H*', $hex);
		if (substr($raw, 0, 2) === "\xfe\xff") {
			return $this->utf16beToUtf8(substr($raw, 2));
		}
		return $raw;
	}

	/**
	 * Convert UTF-16BE bytes to UTF-8 (basic multilingual plane).
	 *
	 * @param string $bytes Even number of bytes
	 * @return string
	 */
	private function utf16beToUtf8($bytes)
	{
		$out = '';
		$len = strlen($bytes);
		for ($i = 0; $i + 1 < $len; $i += 2) {
			$code = (ord($bytes[$i]) << 8) | ord($bytes[$i + 1]);
			if ($code < 0x80) {
				$out .= chr($code);
			} elseif ($code < 0x800) {
				$out .= chr(0xC0 | ($code >> 6)).chr(0x80 | ($code & 0x3F));
			} else {
				$out .= chr(0xE0 | ($code >> 12)).chr(0x80 | (($code >> 6) & 0x3F)).chr(0x80 | ($code & 0x3F));
			}
		}
		return $out;
	}
}
