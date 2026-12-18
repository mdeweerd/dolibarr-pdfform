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
 *          templates of the entity, with their document class (view,
 *          set, clear).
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

// Parameters
$action = GETPOST('action', 'aZ09');

/*
 * Actions
 */
// Set or clear the document class (category) of a template: fk_categorie = 0 clears it
if ($action === 'set_categorie' && $user->hasRight('pdfform', 'write')) {
	$rowid = GETPOSTINT('rowid');
	$fk_categorie = GETPOSTINT('fk_categorie');
	$sql = "UPDATE ".MAIN_DB_PREFIX."pdfform_template SET fk_categorie = ".($fk_categorie > 0 ? (string) $fk_categorie : "NULL");
	$sql .= " WHERE rowid = ".$rowid." AND entity IN (".getEntity('pdfform_template').")";
	if ($db->query($sql)) {
		setEventMessages($langs->trans('PdfFormClassSaved'), null, 'mesgs');
	} else {
		dol_print_error($db);
	}
}

// The templates of the current entity only: record-level isolation is
// the responsibility of the module, standard Dolibarr permissions are
// not row-based.
$sql = "SELECT t.rowid, t.ref, t.label, t.active, t.fk_categorie, c.label AS categlabel";
$sql .= " FROM ".MAIN_DB_PREFIX."pdfform_template AS t";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."categorie AS c ON c.rowid = t.fk_categorie";
$sql .= " WHERE t.entity IN (".getEntity('pdfform_template').")";
$sql .= " ORDER BY t.label ASC";

$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}

// The document classes the templates can be tagged with
$categs = array();
$sqlcateg = "SELECT rowid, label FROM ".MAIN_DB_PREFIX."categorie WHERE entity IN (0, ".(int) $conf->entity.") AND visible = 1 ORDER BY label ASC";
$resqlcateg = $db->query($sqlcateg);
if ($resqlcateg) {
	while ($objc = $db->fetch_object($resqlcateg)) {
		$categs[(int) $objc->rowid] = (string) $objc->label;
	}
}

// View
$title = $langs->trans('PdfFormHome');
llxHeader('', $title, '');
dol_htmloutput_events();

// The add button of the list, rendered the way the core list pages do
// (societe/list.php): a '+' in the title bar, write right only (FR-1)
$newcardbutton = dolGetButtonTitle($langs->trans('PdfFormAddTemplate'), $langs->trans('PdfFormAddTemplateHelp'), 'fa fa-plus-circle', dol_buildpath('/pdfform/upload.php', 1).'?mainmenu=tools&leftmenu=pdfform', '', $user->hasRight('pdfform', 'write'));
print_barre_liste($title, 0, $_SERVER['PHP_SELF'], '', '', '', '', -1, '', 'generic', 0, $newcardbutton);

$canwrite = $user->hasRight('pdfform', 'write');

print '<table class="pdfform-templates noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Ref').'</td>';
print '<td>'.$langs->trans('Label').'</td>';
print '<td>'.$langs->trans('PdfFormDocClass').'</td>';
print '<td class="center">'.$langs->trans('PdfFormActive').'</td>';
print '</tr>';

$nb = 0;
while ($obj = $db->fetch_object($resql)) {
	$nb++;
	print '<tr class="oddeven">';
	// The ref links to the mapping page of the template (FR-2)
	print '<td><a href="'.dol_buildpath('/pdfform/mapping.php', 1).'?template='.(int) $obj->rowid.'">'.dol_escape_htmltag($obj->ref).'</a></td>';
	print '<td>'.dol_escape_htmltag($obj->label).'</td>';
	// Document class of the template: shown, settable, clearable (empty option)
	print '<td>';
	if ($canwrite) {
		print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" style="display:inline">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="set_categorie">';
		print '<input type="hidden" name="rowid" value="'.(int) $obj->rowid.'">';
		print '<select name="fk_categorie">';
		print '<option value="0">'.$langs->trans('PdfFormNoClass').'</option>';
		foreach ($categs as $cid => $clabel) {
			print '<option value="'.$cid.'"'.($cid === (int) $obj->fk_categorie ? ' selected' : '').'>'.dol_escape_htmltag($clabel).'</option>';
		}
		print '</select> ';
		print '<input type="submit" class="button" value="'.$langs->trans('Modify').'">';
		print '</form>';
	} else {
		print !empty($obj->categlabel) ? dol_escape_htmltag($obj->categlabel) : $langs->trans('PdfFormNoClass');
	}
	print '</td>';
	print '<td class="center">'.yn((int) $obj->active).'</td>';
	print '</tr>';
}
$db->free($resql);

if ($nb === 0) {
	print '<tr class="oddeven"><td colspan="4" class="opacitymedium">';
	print $langs->trans('PdfFormNoTemplateYet');
	print '</td></tr>';
}
print '</table>';

llxFooter();

$db->close();
