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
 * Phan config for the module of this repository - Phan 6.x (latest). Run
 * from the repository root with the Dolibarr core checkout in dolibarr/
 * (see .github/workflows/analyse.yml). Adapted from the Dolibarr core
 * dev/tools/phan/config.php: only the module directories at the ROOT of
 * this repository are analysed, the core is parsed for context. The
 * findings live in the committed .phan/baseline.txt generated on the
 * first workflow run: only NEW findings fail the job.
 */

// The Dolibarr core checkout the module is analysed against: dolibarr/
// inside the repository by default (the CI layout), or a sibling checkout
// through DOLIBARR_DIR (e.g. DOLIBARR_DIR=../dolibarr).
$dolibarrDir = getenv('DOLIBARR_DIR') ?: __DIR__.'/../dolibarr';

if (!defined('DOL_DOCUMENT_ROOT')) {
	define('DOL_DOCUMENT_ROOT', $dolibarrDir.'/htdocs');
}

return [
	'target_php_version' => '8.2',
	'backward_compatibility_checks' => false,
	'simplify_ast' => true,

	'globals_type_map' => [
		'action' => 'string',
		'conf' => '\\Conf',
		'db' => '\\DoliDB',
		'extrafields' => '\\ExtraFields',
		'form' => '\\Form',
		'hookmanager' => '\\HookManager',
		'langs' => '\\Translate',
		'leftmenu' => 'string',
		'mainmenu' => 'string',
		'menumanager' => '\\MenuManager',
		'mysoc' => '\\Societe',
		'user' => '\\User',
		'dolibarr_main_document_root' => 'string',
		'dolibarr_main_db_type' => '?string',
	],

	// Symbols provided at runtime by the Dolibarr entry scripts: page
	// functions and the CSRF token helper. Same purpose as
	// .ci/dolibarr-runtime.php, which PHPStan loads through its own
	// bootstrap. The module lives at the root of the repository: its
	// entry page is a file, not a directory.
	// Paths relative to the repository root Phan runs from: Phan
	// identifies analysed files by exactly these paths, and the
	// generated baseline (load AND save) keys them the same way.
	'file_list' => [
		'.ci/dolibarr-runtime.php',
		// Stub of the vendored FPDM library: declares its symbols without
		// parsing the vendored sources (same policy as the core stubs).
		'.ci/stubs/fpdm.php',
		'index.php',
		'upload.php',
		'generate.php',
		'mapping.php',
	],

	'directory_list' => [
		// Parsed for context, excluded from analysis below.
		$dolibarrDir.'/htdocs/core',
		$dolibarrDir.'/htdocs/societe/class',
		$dolibarrDir.'/htdocs/user/class',
		$dolibarrDir.'/htdocs/ai/class',
		// Analysed.
		'admin',
		'class',
		'core',
	],

	'exclude_analysis_directory_list' => [
		$dolibarrDir,
		'.ci',
		'test',
		'includes',
	],

	// Single process: deterministic and within the memory budget of the
	// job (see the workflow). The parsed core is large but the analysed
	// module is small.
	'processes' => 1,
];
