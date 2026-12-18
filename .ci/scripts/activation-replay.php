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
 * \file    .ci/scripts/activation-replay.php
 * \brief   FR-7 proof on the CI instance: a disable/enable cycle of the
 *          module replays the sql/ statements cleanly and leaves the
 *          templates and fieldmaps intact. Runs after
 *          activate-module.php (module on, rights granted); re-grants
 *          the rights at the end because the cycle wipes them.
 *
 *          Reads DOLIBARR_HTDOCS and MODULE from the environment (see
 *          .github/workflows/test.yml).
 */

if (PHP_SAPI !== 'cli') {
	echo "Error: this script must be run from the command line.\n";
	exit(1);
}

global $conf, $db, $langs, $user, $mysoc;

$htdocs = getenv('DOLIBARR_HTDOCS');
$module = getenv('MODULE');
$rightsclass = getenv('RIGHTS_CLASS');
if (!$htdocs || !file_exists($htdocs . '/master.inc.php') || !$module) {
	fwrite(STDERR, "DOLIBARR_HTDOCS and MODULE must point at the instance and its module (see .github/workflows/test.yml).\n");
	exit(2);
}

require_once $htdocs . '/master.inc.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

// The CI user, the way activate-module.php loads it in CLI.
$user = new User($db);
$user->fetch(1);

$classname = getenv('MODULE_CLASS');
if (!$classname) {
	fwrite(STDERR, "MODULE_CLASS must name the module descriptor class (see .github/workflows/test.yml).\n");
	exit(2);
}
require_once $htdocs . '/custom/' . $module . '/core/modules/' . $classname . '.class.php';

$mod = new $classname($db);

function count_rows($db, $table)
{
	$resql = $db->query('SELECT COUNT(*) AS n FROM ' . MAIN_DB_PREFIX . $table);
	if (!$resql) {
		return -1;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);
	return $obj ? (int) $obj->n : -1;
}

$templatesBefore = count_rows($db, 'pdfform_template');
$fieldmapsBefore = count_rows($db, 'pdfform_fieldmap');
echo "Before the cycle: {$templatesBefore} template(s), {$fieldmapsBefore} fieldmap row(s)\n";

// Disable then enable: the sql/ statements replay at the activation.
if ($mod->remove() < 0) {
	fwrite(STDERR, 'remove() failed: ' . $mod->error . "\n");
	exit(1);
}
if ($mod->init() < 0) {
	fwrite(STDERR, 'init() failed: ' . $mod->error . "\n");
	exit(1);
}

$templatesAfter = count_rows($db, 'pdfform_template');
$fieldmapsAfter = count_rows($db, 'pdfform_fieldmap');
echo "After the cycle: {$templatesAfter} template(s), {$fieldmapsAfter} fieldmap row(s)\n";

// The tables must still exist (the activation replayed the sql/ files).
foreach (array('pdfform_template', 'pdfform_fieldmap') as $table) {
	$resql = $db->query(
		"SELECT COUNT(*) AS n FROM information_schema.tables"
		. " WHERE table_schema = DATABASE() AND table_name = '" . $db->escape(MAIN_DB_PREFIX . $table) . "'"
	);
	$obj = $resql ? $db->fetch_object($resql) : null;
	if ($resql) {
		$db->free($resql);
	}
	if (!$obj || (int) $obj->n !== 1) {
		fwrite(STDERR, "Table " . MAIN_DB_PREFIX . $table . " is missing after the off/on cycle.\n");
		exit(1);
	}
}

if ($templatesBefore < 0 || $fieldmapsBefore < 0 || $templatesAfter !== $templatesBefore || $fieldmapsAfter !== $fieldmapsBefore) {
	fwrite(STDERR, "FR-7 FAILED: the off/on cycle lost data (templates {$templatesBefore}->{$templatesAfter}, fieldmaps {$fieldmapsBefore}->{$fieldmapsAfter}).\n");
	exit(1);
}

// The cycle wiped the module rights: grant them again to the CI user,
// the way activate-module.php does.
if ($rightsclass) {
	$resql = $db->query(
		"SELECT DISTINCT r.id FROM " . MAIN_DB_PREFIX . "rights_def AS r"
		. " WHERE r.module = '" . $db->escape($rightsclass) . "' AND r.entity = " . (int) $conf->entity
	);
	$granted = 0;
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			if ($user->addrights((int) $obj->id, '', '', (int) $conf->entity) > 0) {
				$granted++;
			}
		}
		$db->free($resql);
	}
	echo "Re-granted {$granted} {$rightsclass} right(s) to user " . (int) $user->id . "\n";
	if ($granted < 1) {
		fwrite(STDERR, "No right re-granted after the cycle: the page smoke would read a forbidden zone.\n");
		exit(1);
	}
}

echo "FR-7 OK: the off/on cycle replayed cleanly, data intact.\n";
