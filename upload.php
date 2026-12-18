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
 * \file    upload.php
 * \ingroup pdfform
 * \brief   Upload of an AcroForm PDF template (FR-1): the file is
 *          validated (PDF magic header, size cap), stored under the
 *          module documents directory (never in htdocs), and its form
 *          fields are listed. Re-uploading the same ref replaces the
 *          file and keeps the mapping of the fields that still exist.
 */
require_once __DIR__.'/core/bootstrap.php';
require_once __DIR__.'/class/pdfformparser.class.php';
// files.lib.php is NOT loaded by the Dolibarr entry script: the pages
// that use the file helpers (dol_is_dir, dol_mkdir, dol_move_uploaded_file,
// dol_delete_file) must require it themselves.
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

global $conf, $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['admin', 'pdfform@pdfform']);

// Access control: adding a template needs the write right
if (!$user->hasRight('pdfform', 'write')) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');

// Size cap from the module constant, 5 MB by default (NFR-1)
$maxsizemb = (int) getDolGlobalString('PDFFORM_MAX_UPLOAD_SIZE', '5');
$maxsize = $maxsizemb * 1024 * 1024;

// Numbering of the template refs: the form proposes the mask with the
// counter shown as '(PROV)'; the real number is taken on upload (FR-1)
$numrefaddon = (string) preg_replace('/[^a-z0-9_]/i', '', getDolGlobalString('PDFFORM_TEMPLATE_ADDON', 'mod_pdfform_simple'));
if ($numrefaddon !== '') {
	require_once __DIR__.'/core/modules/pdfform/'.$numrefaddon.'.class.php';
}
$mask = getDolGlobalString('PDFFORM_TEMPLATE_MASK', 'PF{yy}-{0000}');
$proposedref = (string) preg_replace('/\{yyyy\}/i', date('Y'), $mask);
$proposedref = (string) preg_replace('/\{yy\}/i', date('y'), $proposedref);
$proposedref = (string) preg_replace('/\{mm\}/i', date('m'), $proposedref);
$proposedref = (string) preg_replace('/\{dd\}/i', date('d'), $proposedref);
$proposedref = (string) preg_replace('/\{0+\}/', '(PROV)', $proposedref);

$uploadedfields = null;

/*
 * Actions
 */
if ($action === 'add' && !empty($_FILES['pdftemplate']) && is_array($_FILES['pdftemplate'])) {
	$ref = strtoupper((string) preg_replace('/[^A-Z0-9\-()]/', '', GETPOST('ref', 'alpha')));
	if (strpos($ref, '(PROV)') !== false && $numrefaddon !== '' && class_exists($numrefaddon)) {
		// The proposed provisional ref: (PROV) takes the real next number now
		$modnum = new $numrefaddon();
		$next = $modnum->getNextValue(null, null);
		if (is_string($next) && (string) preg_match('/^[A-Z0-9\-]+$/i', $next)) {
			$ref = strtoupper($next);
		}
	}
	$label = GETPOST('label', 'alphanohtml');

	if (empty($ref) || empty($label)) {
		setEventMessages($langs->trans('PdfFormUploadRefLabelRequired'), null, 'errors');
	} elseif ($_FILES['pdftemplate']['error'] !== UPLOAD_ERR_OK) {
		setEventMessages($langs->trans('PdfFormUploadError'), null, 'errors');
	} elseif ($_FILES['pdftemplate']['size'] > $maxsize) {
		setEventMessages($langs->trans('PdfFormUploadTooBig', $maxsizemb), null, 'errors');
	} else {
		$pdfbytes = file_get_contents($_FILES['pdftemplate']['tmp_name']);
		// NFR-1: PDF only, checked on the magic header
		if ($pdfbytes === false || substr($pdfbytes, 0, 5) !== '%PDF-') {
			setEventMessages($langs->trans('PdfFormUploadNotPdf'), null, 'errors');
		} else {
			// FR-1: a PDF without AcroForm fields is refused with a clear message
			$fields = null;
			try {
				$parser = new PdfFormParser($pdfbytes);
				$parser->parse();
				$fields = $parser->getFields();
			} catch (RuntimeException $e) {
				dol_syslog('pdfform upload: parser refused the file: '.$e->getMessage(), LOG_WARNING);
			}
			if ($fields === null) {
				setEventMessages($langs->trans('PdfFormUploadReadError'), null, 'errors');
			} elseif (count($fields) === 0) {
				setEventMessages($langs->trans('PdfFormUploadNoAcroForm'), null, 'errors');
			} else {
				// The file is stored under the documents tree, never inside htdocs
				$original = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['pdftemplate']['name']));
				if (!is_string($original) || $original === '') {
					$original = 'template.pdf';
				}
				$filename = $ref.'_'.$original;
				$targetdir = DOL_DATA_ROOT.'/pdfform/templates';
				if (!dol_is_dir($targetdir) && !dol_mkdir($targetdir)) {
					setEventMessages($langs->trans('PdfFormUploadDirError'), null, 'errors');
				} elseif (dol_move_uploaded_file($_FILES['pdftemplate']['tmp_name'], $targetdir.'/'.$filename, 1) < 0) {
					setEventMessages($langs->trans('PdfFormUploadMoveError'), null, 'errors');
				} else {
					// Same ref re-uploaded: replace the file, keep the row and
					// the fieldmap of the fields that still exist (FR-1)
					$sql = "SELECT rowid, filename FROM ".MAIN_DB_PREFIX."pdfform_template WHERE entity = ".(int) $conf->entity." AND ref = '".$db->escape($ref)."'";
					$resql = $db->query($sql);
					$fk_template = 0;
					if ($resql && ($obj = $db->fetch_object($resql))) {
						$fk_template = (int) $obj->rowid;
						if (!empty($obj->filename) && $obj->filename !== $filename) {
							dol_delete_file($targetdir.'/'.$obj->filename);
						}
						$sql = "UPDATE ".MAIN_DB_PREFIX."pdfform_template SET label = '".$db->escape($label)."', filename = '".$db->escape($filename)."', tms = '".$db->idate(dol_now())."' WHERE rowid = ".$fk_template;
						$db->query($sql);
					} else {
						$sql = "INSERT INTO ".MAIN_DB_PREFIX."pdfform_template (entity, ref, label, filename, active, fk_user_author, datec)";
						$sql .= " VALUES (".(int) $conf->entity.", '".$db->escape($ref)."', '".$db->escape($label)."', '".$db->escape($filename)."', 1, ".(int) $user->id.", '".$db->idate(dol_now())."')";
						$db->query($sql);
						$fk_template = (int) $db->last_insert_id(MAIN_DB_PREFIX.'pdfform_template');
					}
					// Drop the mappings of the fields that no longer exist
					if ($fk_template > 0 && is_array($fields)) {
						$names = array();
						foreach ($fields as $field) {
							if (is_array($field) && isset($field['name']) && is_string($field['name'])) {
								$names[] = "'".$db->escape($field['name'])."'";
							}
						}
						if (count($names) > 0) {
							$sql = "DELETE FROM ".MAIN_DB_PREFIX."pdfform_fieldmap WHERE fk_template = ".$fk_template." AND fieldname NOT IN (".implode(',', $names).")";
							$db->query($sql);
						}
					}
					setEventMessages($langs->trans('PdfFormUploadSuccess', $ref), null, 'mesgs');
					$uploadedfields = $fields;
				}
			}
		}
	}
}

/*
 * View
 */
$title = $langs->trans('PdfFormUploadTemplate');
llxHeader('', $title, '');
dol_htmloutput_events();

print load_fiche_titre($title, '', 'generic');

print '<form name="pdfform_upload" enctype="multipart/form-data" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="add">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Parameter').'</td>';
print '<td>'.$langs->trans('Value').'</td>';
print '</tr>';
print '<tr class="oddeven"><td><label for="ref">'.$langs->trans('Ref').'</label></td>';
print '<td><input type="text" id="ref" name="ref" size="32" maxlength="64" required value="'.dol_escape_htmltag($proposedref).'"></td></tr>';
print '<tr class="oddeven"><td><label for="label">'.$langs->trans('Label').'</label></td>';
print '<td><input type="text" id="label" name="label" size="48" maxlength="255" required></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('PdfFormUploadFile').'</td>';
print '<td><input type="file" name="pdftemplate" accept="application/pdf" required> ('.$langs->trans('PdfFormMaxUploadSize').' '.$maxsizemb.' MB)</td></tr>';
print '</table>';

print '<div class="center">';
print '<input type="submit" class="button" value="'.$langs->trans('PdfFormUploadAdd').'">';
print '</div>';
print '</form>';

// The form fields of the uploaded template (FR-1 field listing)
if (is_array($uploadedfields)) {
	print '<br>';
	print load_fiche_titre($langs->trans('PdfFormUploadFields'), '', 'generic');
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('Name').'</td>';
	print '<td>'.$langs->trans('Type').'</td>';
	print '</tr>';
	foreach ($uploadedfields as $field) {
		if (is_array($field) && isset($field['name'], $field['type'])) {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $field['name']).'</td><td>'.dol_escape_htmltag((string) $field['type']).'</td></tr>';
		}
	}
	print '</table>';
}

llxFooter();

$db->close();
