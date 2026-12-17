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
 * \file    admin/setup.php
 * \ingroup pdfform
 * \brief   Setup page of module PdfForm: the module constants
 *          (maximum upload size, dual-engine comparison).
 */
require_once __DIR__.'/../core/bootstrap.php';

// Libraries
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

global $conf, $db, $langs, $user;

// Translations
$langs->loadLangs(['admin', 'pdfform@pdfform']);

// Access control
if (!$user->admin) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'alpha');

/*
 * Actions
 */
if (preg_match('/set_(.*)/', $action, $reg)) {
	$code = $reg[1];
	if (dolibarr_set_const($db, $code, GETPOST($code, 'alphanohtml'), 'chaine', 0, '', $conf->entity) > 0) {
		header('Location: '.$_SERVER['PHP_SELF']);
		exit;
	} else {
		dol_print_error($db);
	}
}

/*
 * View
 */
$page_name = 'PdfFormSetup';
llxHeader('', $langs->trans($page_name));

// Subheader
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans($page_name), $linkback, 'generic');

print '<form name="pdfform_setup" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="set_PDFFORM_MAX_UPLOAD_SIZE">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Parameter').'</td>';
print '<td class="center">'.$langs->trans('Value').'</td>';
print '</tr>';

// Maximum upload size of a PDF template
print '<tr class="oddeven"><td>';
print '<label for="PDFFORM_MAX_UPLOAD_SIZE">'.$langs->trans('PdfFormMaxUploadSize').'</label>';
print '</td><td class="right">';
print '<input type="text" id="PDFFORM_MAX_UPLOAD_SIZE" name="PDFFORM_MAX_UPLOAD_SIZE" value="'.dol_escape_htmltag(getDolGlobalString('PDFFORM_MAX_UPLOAD_SIZE')).'" size="6" /> MB';
print ' <input type="submit" class="button" value="'.$langs->trans('Modify').'">';
print '</td></tr>';
print '</table>';
print '</form>';

// Dual-engine comparison: a boolean constant, switched like the core
// does for its own boolean setup options.
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Parameter').'</td>';
print '<td class="center">'.$langs->trans('Status').'</td>';
print '</tr>';
print '<tr class="oddeven"><td>'.$langs->trans('PdfFormDualEngine').'</td>';
print '<td class="center">';
print ajax_constantonoff('PDFFORM_DUAL_ENGINE');
print '</td></tr>';
print '</table>';

llxFooter();

$db->close();
