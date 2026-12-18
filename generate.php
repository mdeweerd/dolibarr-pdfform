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
 * \file    generate.php
 * \ingroup pdfform
 * \brief   Generation of a filled PDF for a thirdparty (FR-3): pick a
 *          template, edit the free values, fill with the built-in
 *          engine, download the result; the filled copy is attached to
 *          the thirdparty's Documents tab.
 */
require_once __DIR__.'/core/bootstrap.php';
require_once __DIR__.'/class/pdfformparser.class.php';
require_once __DIR__.'/class/pdfformfiller.class.php';
require_once __DIR__.'/class/pdfformdual.class.php';
require_once __DIR__.'/class/pdfformcondition.class.php';
// files.lib.php is NOT loaded by the Dolibarr entry script: the pages
// that use the file helpers must require it themselves.
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

global $conf, $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['admin', 'companies', 'pdfform@pdfform']);

// Access control
if (!$user->hasRight('pdfform', 'read')) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');
$socid = GETPOSTINT('socid');
$tplid = GETPOSTINT('template');

$generatedfile = null;
$disagreements = array();
$tplref = '';
$dualengine = (int) getDolGlobalString('PDFFORM_DUAL_ENGINE', '1') === 1;

/*
 * Actions
 */
if ($action === 'generate') {
	if ($tplid <= 0 || $socid <= 0) {
		setEventMessages($langs->trans('PdfFormGenerateNeedTemplateAndSoc'), null, 'errors');
	} else {
		// The template, restricted to the current entity (entity isolation)
		$sql = "SELECT rowid, ref, label, filename FROM ".MAIN_DB_PREFIX."pdfform_template WHERE rowid = ".$tplid." AND entity IN (".getEntity('pdfform_template').")";
		$resql = $db->query($sql);
		$objtpl = $resql ? $db->fetch_object($resql) : null;
		if ($objtpl) {
			$tplref = (string) $objtpl->ref;
		}

		$thirdparty = new Societe($db);
		if (empty($objtpl) || $thirdparty->fetch($socid) <= 0) {
			setEventMessages($langs->trans('PdfFormGenerateNotFound'), null, 'errors');
		} else {
			$srcfile = DOL_DATA_ROOT.'/pdfform/templates/'.$objtpl->filename;
			$pdfbytes = is_file($srcfile) ? file_get_contents($srcfile) : false;
			if ($pdfbytes === false) {
				setEventMessages($langs->trans('PdfFormGenerateFileMissing'), null, 'errors');
			} else {
				$fields = null;
				try {
					$parser = new PdfFormParser($pdfbytes);
					$parser->parse();
					$fields = $parser->getFields();
				} catch (RuntimeException $e) {
					dol_syslog('pdfform generate: parser refused the template: '.$e->getMessage(), LOG_WARNING);
				}
				if ($fields === null) {
					setEventMessages($langs->trans('PdfFormUploadReadError'), null, 'errors');
				} else {
					// The mapping of the template (FR-2)
					$map = array();
					$sqlmap = "SELECT fieldname, mapping_type, tag, free_value FROM ".MAIN_DB_PREFIX."pdfform_fieldmap WHERE fk_template = ".(int) $objtpl->rowid;
					$resqlmap = $db->query($sqlmap);
					if ($resqlmap) {
						while ($objmap = $db->fetch_object($resqlmap)) {
							$map[$objmap->fieldname] = $objmap;
						}
					}

					// The tags resolve from the company and thirdparty records
					$substitutionarray = getCommonSubstitutionArray($langs, 0, null, $thirdparty);
					complete_substitutions_array($substitutionarray, $langs, $thirdparty);

					$values = array();
					foreach ($fields as $field) {
						if (!is_array($field) || !isset($field['name']) || !is_string($field['name'])) {
							continue;
						}
						$fname = $field['name'];
						if (isset($map[$fname]) && $map[$fname]->mapping_type === 'btn') {
							// Checkbox: checked when the condition holds on the resolved source tag
							$src = '';
							if (!empty($map[$fname]->tag) && isset($substitutionarray[(string) $map[$fname]->tag])) {
								$src = (string) $substitutionarray[(string) $map[$fname]->tag];
							}
							$cond = ($map[$fname]->free_value !== null) ? (string) $map[$fname]->free_value : '';
							$values[$fname] = PdfFormCondition::evaluate($cond, $src) ? '1' : '0';
						} elseif (isset($map[$fname]) && $map[$fname]->mapping_type === 'tag' && !empty($map[$fname]->tag)) {
							$tag = (string) $map[$fname]->tag;
							$values[$fname] = isset($substitutionarray[$tag]) ? (string) $substitutionarray[$tag] : '';
						} else {
							// Free value: editable on the page, prefilled with the stored one
							$posted = GETPOST('free_'.$fname, 'restricthtml');
							$prefill = (isset($map[$fname]) && $map[$fname]->free_value !== null) ? (string) $map[$fname]->free_value : '';
							$values[$fname] = ($posted !== '') ? $posted : $prefill;
						}
					}

					$filled = null;
					try {
						$filler = new PdfFormFiller();
						$filled = $filler->fill($pdfbytes, $values);
					} catch (RuntimeException $e) {
						dol_syslog('pdfform generate: filler refused: '.$e->getMessage(), LOG_WARNING);
					}

					// FR-4: with PDFFORM_DUAL_ENGINE on, the same values also go
					// through FPDM and the two outputs are compared field by field
					$fpdmValues = null;
					if ($dualengine && $filled !== null) {
						try {
							require_once __DIR__.'/includes/fpdm/fpdm.php';
							$fpdm = new FPDM($srcfile);
							$fpdm->halt_mode = false;
							$fpdm->Merge();
							$fbyname = array();
							foreach ($fields as $ff) {
								if (is_array($ff) && isset($ff['name']) && is_string($ff['name'])) {
									$fbyname[$ff['name']] = $ff;
								}
							}
							foreach ($values as $fname => $fvalue) {
								$ftype = (isset($fbyname[(string) $fname]['type'])) ? (string) $fbyname[(string) $fname]['type'] : '';
								if ($ftype === 'Btn') {
									$fpdm->useCheckboxParser = true;
									$onstate = (isset($fbyname[(string) $fname]['onstate']) && $fbyname[(string) $fname]['onstate'] !== '') ? (string) $fbyname[(string) $fname]['onstate'] : 'Yes';
									$fpdm->set_field_checkbox((string) $fname, ((string) $fvalue === '1') ? $onstate : 'Off');
								} else {
									$fpdm->set_field_value('text', (string) $fname, (string) $fvalue);
								}
							}
							$fpdm->fix_xref_table();
							$fpdm->fix_xref_start();
							$fpdmout = $fpdm->Output('S');
							$pfpdm = new PdfFormParser(is_string($fpdmout) ? $fpdmout : '');
							$pfpdm->parse();
							$fpdmValues = $pfpdm->getFieldValues();
						} catch (Throwable $e) {
							dol_syslog('pdfform generate: FPDM engine failed: '.$e->getMessage(), LOG_WARNING);
							$fpdmValues = null;
						}
					}
					if ($dualengine && $filled !== null) {
						try {
							$pback = new PdfFormParser($filled);
							$pback->parse();
							$builtinValues = $pback->getFieldValues();
							$mappedfields = array();
							foreach ($fields as $field) {
								if (is_array($field) && isset($field['name'], $map[(string) $field['name']])) {
									$mappedfields[] = (string) $field['name'];
								}
							}
							$disagreements = is_array($fpdmValues)
								? PdfFormDualEngine::compare($builtinValues, $fpdmValues, $mappedfields)
								: array(array('field' => '*', 'builtin' => 'fill ok', 'fpdm' => 'FPDM output unreadable'));
							if (count($disagreements) > 0) {
								// NFR-5: full context to syslog, with the versions
								dol_syslog(
									'pdfform dual-engine disagreement, template '.$tplref.', PHP '.PHP_VERSION.', FPDM vendored (PR #41258): '
									.PdfFormDualEngine::formatNotification($tplref, $disagreements),
									LOG_WARNING
								);
							}
						} catch (RuntimeException $e) {
							dol_syslog('pdfform generate: built-in output unreadable: '.$e->getMessage(), LOG_WARNING);
						}
					}
					if ($filled === null) {
						setEventMessages($langs->trans('PdfFormGenerateFillError'), null, 'errors');
					} else {
						// The filled copy goes under the module documents directory
						$outdir = DOL_DATA_ROOT.'/pdfform/output';
						if (!dol_is_dir($outdir) && !dol_mkdir($outdir)) {
							setEventMessages($langs->trans('PdfFormUploadDirError'), null, 'errors');
						} else {
							$outname = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $objtpl->ref.'_soc'.$socid.'_'.dol_now().'.pdf');
							if (file_put_contents($outdir.'/'.$outname, $filled) === false) {
								setEventMessages($langs->trans('PdfFormUploadMoveError'), null, 'errors');
							} else {
								// Attach the filled PDF to the thirdparty's Documents tab
								$sql = "INSERT INTO ".MAIN_DB_PREFIX."ecm_files (entity, filepath, filename, label, src_object_type, src_object_id, gen_or_uploaded, fk_user_creat, date_creation)";
								$sql .= " VALUES (".(int) $conf->entity.", 'pdfform/output', '".$db->escape($outname)."', '".$db->escape($objtpl->ref.' - '.$thirdparty->name)."', 'societe', ".$socid.", 'generated', ".(int) $user->id.", '".$db->idate(dol_now())."')";
								$db->query($sql);
								setEventMessages($langs->trans('PdfFormGenerateSuccess', $outname), null, 'mesgs');
								$generatedfile = 'output/'.$outname;
							}
						}
					}
				}
			}
		}
	}
}

/*
 * View
 */
$title = $langs->trans('PdfFormGenerate');
llxHeader('', $title, '');
dol_htmloutput_events();

print_barre_liste($title, 0, $_SERVER['PHP_SELF'], 'socid='.$socid, '', '', '', -1, '', 'generic', 0, '');

print '<form name="pdfform_generate" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Parameter').'</td>';
print '<td>'.$langs->trans('Value').'</td>';
print '</tr>';

// Thirdparty: from the socid parameter (hook of the card), or entered
print '<tr class="oddeven"><td>'.$langs->trans('ThirdParty').'</td><td>';
if ($socid > 0) {
	$thirdparty = new Societe($db);
	if ($thirdparty->fetch($socid) > 0) {
		print dol_escape_htmltag($thirdparty->name);
	}
	print '<input type="hidden" name="socid" value="'.$socid.'">';
} else {
	print '<input type="text" name="socid" size="8" value=""> ('.$langs->trans('PdfFormGenerateSocIdHelp').')';
}
print '</td></tr>';

// The active templates of the current entity
print '<tr class="oddeven"><td><label for="template">'.$langs->trans('PdfFormTemplate').'</label></td><td>';
print '<select id="template" name="template">';
$sqlt = "SELECT rowid, ref, label FROM ".MAIN_DB_PREFIX."pdfform_template WHERE entity IN (".getEntity('pdfform_template').") AND active = 1 ORDER BY label ASC";
$resqlt = $db->query($sqlt);
if ($resqlt) {
	while ($objt = $db->fetch_object($resqlt)) {
		print '<option value="'.(int) $objt->rowid.'"'.((int) $objt->rowid === $tplid ? ' selected' : '').'>'.dol_escape_htmltag($objt->ref.' - '.$objt->label).'</option>';
	}
}
print '</select>';
print '</td></tr>';
print '</table>';

// The mapped fields of the selected template, free values editable
if ($tplid > 0) {
	print '<br>';
	print load_fiche_titre($langs->trans('PdfFormGenerateFields'), '', 'generic');
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('Name').'</td>';
	print '<td>'.$langs->trans('PdfFormMapping').'</td>';
	print '<td>'.$langs->trans('Value').'</td>';
	print '</tr>';
	$sqlmap = "SELECT fieldname, mapping_type, tag, free_value FROM ".MAIN_DB_PREFIX."pdfform_fieldmap WHERE fk_template = ".$tplid." ORDER BY fieldname ASC";
	$resqlmap = $db->query($sqlmap);
	$nbfields = 0;
	if ($resqlmap) {
		while ($objmap = $db->fetch_object($resqlmap)) {
			$nbfields++;
			print '<tr class="oddeven">';
			print '<td>'.dol_escape_htmltag($objmap->fieldname).'</td>';
			print '<td>'.($objmap->mapping_type === 'tag' ? dol_escape_htmltag((string) $objmap->tag) : $langs->trans('PdfFormFreeValue')).'</td>';
			print '<td>';
			if ($objmap->mapping_type === 'tag') {
				print $langs->trans('PdfFormResolvedFromThirdparty');
			} elseif ($objmap->mapping_type === 'btn') {
				print $langs->trans('PdfFormBtnCondition').' '.dol_escape_htmltag((string) $objmap->tag).' : '.dol_escape_htmltag((string) $objmap->free_value);
			} else {
				print '<input type="text" name="free_'.dol_escape_htmltag($objmap->fieldname).'" size="40" value="'.dol_escape_htmltag((string) $objmap->free_value).'">';
			}
			print '</td>';
			print '</tr>';
		}
	}
	if ($nbfields === 0) {
		print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans('PdfFormNoMappingYet').'</td></tr>';
	}
	print '</table>';
}

print '<div class="center">';
print '<button type="submit" class="button" name="action" value="select">'.$langs->trans('PdfFormShowFields').'</button>';
print ' <button type="submit" class="button" name="action" value="generate">'.$langs->trans('PdfFormGenerateGo').'</button>';
print '</div>';
print '</form>';

// The generated filled PDF: download link
if ($generatedfile !== null) {
	print '<p><a class="button" href="'.DOL_URL_ROOT.'/document.php?modulepart=pdfform&file='.urlencode($generatedfile).'">'.$langs->trans('PdfFormDownload').'</a></p>';
}

// FR-4: a disagreement between the two engines is shown as a single
// copyable text block (and was written to syslog above)
if (count($disagreements) > 0) {
	print '<br>';
	print load_fiche_titre($langs->trans('PdfFormDualDisagreement'), '', 'generic');
	print '<pre class="pdfform-dual-notification">'.dol_escape_htmltag(PdfFormDualEngine::formatNotification($tplref, $disagreements)).'</pre>';
}

llxFooter();

$db->close();
