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
$tab = GETPOST('tab', 'alpha');
if (empty($tab)) {
	$tab = 'setup';
}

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

// Tabs of the configuration page: the parameters and the documentation
$head = [];
$head[0] = [$_SERVER['PHP_SELF'], $langs->trans('PdfFormSetupTab'), 'setup'];
$head[1] = [$_SERVER['PHP_SELF'].'?tab=documentation', $langs->trans('PdfFormDocumentationTab'), 'documentation'];
print dol_get_fiche_head($head, $tab, '', -1, 'generic');

if ($tab === 'documentation') {
	// How to use the module: upload a PDF template, map its fields,
	// generate a filled copy for a thirdparty (FR-9).
	print '<div class="pdfform-doc">';

	print '<h3>'.$langs->trans('PdfFormDocWhat').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocWhatText').'</p>';
	print '<ol>';
	print '<li>'.$langs->trans('PdfFormDocStep1').'</li>';
	print '<li>'.$langs->trans('PdfFormDocStep2').'</li>';
	print '<li>'.$langs->trans('PdfFormDocStep3').'</li>';
	print '</ol>';

	// Link to the module home page (the template list). The idmenu of its
	// menu entry is read from llx_menu using the module's own menu
	// parameters (the descriptor $menu array), never hardcoded.
	require_once __DIR__.'/../core/modules/modPdfForm.class.php';
	$modpdfform = new modPdfForm($db);
	$menus = $modpdfform->menu;
	$homemenu = (is_array($menus) && isset($menus[0]) && is_array($menus[0])) ? $menus[0] : array();
	$homainmenu = (isset($homemenu['mainmenu']) && is_string($homemenu['mainmenu'])) ? $homemenu['mainmenu'] : 'tools';
	$homeleftmenu = (isset($homemenu['leftmenu']) && is_string($homemenu['leftmenu'])) ? $homemenu['leftmenu'] : 'pdfform';
	$homepath = (isset($homemenu['url']) && is_string($homemenu['url'])) ? $homemenu['url'] : '/pdfform/index.php';
	$homeurl = dol_buildpath($homepath, 1).'?mainmenu='.urlencode($homainmenu).'&leftmenu='.urlencode($homeleftmenu);
	$sqlmenu = "SELECT rowid FROM ".MAIN_DB_PREFIX."menu WHERE module = '".$db->escape($modpdfform->rights_class)."' AND mainmenu = '".$db->escape($homainmenu)."' AND leftmenu = '".$db->escape($homeleftmenu)."' AND entity IN (0, ".(int) $conf->entity.") ORDER BY rowid DESC LIMIT 1";
	$resqlmenu = $db->query($sqlmenu);
	if ($resqlmenu && ($objmenu = $db->fetch_object($resqlmenu))) {
		$homeurl .= '&idmenu='.(int) $objmenu->rowid;
	}
	print '<p><a href="'.$homeurl.'">'.$langs->trans('PdfFormDocHomeLink').'</a></p>';

	print '<h3>'.$langs->trans('PdfFormDocRights').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocRightsText').'</p>';

	print '<h3>'.$langs->trans('PdfFormDocUpload').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocUploadText').'</p>';

	print '<h3>'.$langs->trans('PdfFormDocMapping').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocMappingText').'</p>';

	print '<h3>'.$langs->trans('PdfFormDocGenerate').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocGenerateText').'</p>';

	print '<h3>'.$langs->trans('PdfFormDocDualEngine').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocDualEngineText').'</p>';

	print '<h3>'.$langs->trans('PdfFormDocAiExtraction').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocAiExtractionText').'</p>';

	print '<h3>'.$langs->trans('PdfFormDocStorage').'</h3>';
	print '<p>'.$langs->trans('PdfFormDocStorageText').'</p>';

	print '</div>';
} else {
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
}

llxFooter();

$db->close();
