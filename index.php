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
 * \file    index.php
 * \ingroup pdfform
 * \brief   Home page of module PdfForm: the list of the AcroForm PDF
 *          templates of the entity. Template upload (PLAN.md, Phase 1)
 *          replaces the empty list of phase 0.
 */
require_once __DIR__.'/core/bootstrap.php';

global $conf, $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['admin', 'pdfform@pdfform']);

// Access control
$permissiontoread = $user->hasRight('pdfform', 'read');
if (!$permissiontoread) {
	accessforbidden();
}

// The templates of the current entity only: record-level isolation is
// the responsibility of the module, standard Dolibarr permissions are
// not row-based.
$sql = "SELECT t.rowid, t.ref, t.label, t.active";
$sql .= " FROM ".MAIN_DB_PREFIX."pdfform_template AS t";
$sql .= " WHERE t.entity IN (".getEntity('pdfform_template').")";
$sql .= " ORDER BY t.label ASC";

$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}

// View
$title = $langs->trans('PdfFormHome');
llxHeader('', $title, '');

// The add button of the list, rendered the way the core list pages do
// (societe/list.php): a '+' in the title bar, write right only (FR-1)
$newcardbutton = dolGetButtonTitle($langs->trans('PdfFormAddTemplate'), $langs->trans('PdfFormAddTemplateHelp'), 'fa fa-plus-circle', dol_buildpath('/pdfform/upload.php', 1).'?mainmenu=tools&leftmenu=pdfform', '', $user->hasRight('pdfform', 'write'));
print_barre_liste($title, 0, $_SERVER['PHP_SELF'], '', '', '', '', -1, '', 'generic', 0, $newcardbutton);

print '<table class="pdfform-templates noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Ref').'</td>';
print '<td>'.$langs->trans('Label').'</td>';
print '<td class="center">'.$langs->trans('Status').'</td>';
print '</tr>';

$nb = 0;
while ($obj = $db->fetch_object($resql)) {
	$nb++;
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag($obj->ref).'</td>';
	print '<td>'.dol_escape_htmltag($obj->label).'</td>';
	print '<td class="center">'.yn((int) $obj->active).'</td>';
	print '</tr>';
}
$db->free($resql);

if ($nb === 0) {
	print '<tr class="oddeven"><td colspan="3" class="opacitymedium">';
	print $langs->trans('PdfFormNoTemplateYet');
	print '</td></tr>';
}
print '</table>';

llxFooter();

$db->close();
