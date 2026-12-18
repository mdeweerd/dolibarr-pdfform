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
 * \file    mapping.php
 * \ingroup pdfform
 * \brief   Field mapping of a PDF template (FR-2): each form field is
 *          mapped to a Dolibarr substitution tag or to a free value,
 *          with an AI proposal button (FR-5) through the Dolibarr AI
 *          module when it is available.
 */
require_once __DIR__.'/core/bootstrap.php';
require_once __DIR__.'/class/pdfformparser.class.php';
require_once __DIR__.'/class/pdfformtags.class.php';
// files.lib.php is NOT loaded by the Dolibarr entry script: the pages
// that use the file helpers must require it themselves.
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

global $conf, $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['admin', 'pdfform@pdfform']);

// Access control
if (!$user->hasRight('pdfform', 'read')) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');
$tplid = GETPOSTINT('template');

$fields = null;
$tplobj = null;
$proposal = null;
$doubts = array();
$extracted = null;

// The selected template, restricted to the current entity
if ($tplid > 0) {
	$sql = "SELECT rowid, ref, label, filename FROM ".MAIN_DB_PREFIX."pdfform_template WHERE rowid = ".$tplid." AND entity IN (".getEntity('pdfform_template').")";
	$resql = $db->query($sql);
	$tplobj = $resql ? $db->fetch_object($resql) : null;
	if ($tplobj) {
		$srcfile = DOL_DATA_ROOT.'/pdfform/templates/'.$tplobj->filename;
		$pdfbytes = is_file($srcfile) ? file_get_contents($srcfile) : false;
		if ($pdfbytes !== false) {
			try {
				$parser = new PdfFormParser($pdfbytes);
				$parser->parse();
				$fields = $parser->getFields();
			} catch (RuntimeException $e) {
				dol_syslog('pdfform mapping: parser refused the template: '.$e->getMessage(), LOG_WARNING);
			}
		}
	}
}

/*
 * Actions
 */
if ($action === 'save' && $user->hasRight('pdfform', 'write') && $tplobj && is_array($fields)) {
	$postedtags = GETPOST('mapping_tag', 'array');
	$postedfrees = GETPOST('free_value', 'array');
	$postednames = GETPOST('fieldname', 'array');
	if (!is_array($postedtags)) {
		$postedtags = array();
	}
	if (!is_array($postedfrees)) {
		$postedfrees = array();
	}
	if (!is_array($postednames)) {
		$postednames = array();
	}
	$fieldtypes = array();
	foreach ($fields as $f) {
		if (is_array($f) && isset($f['name']) && is_string($f['name'])) {
			$fieldtypes[$f['name']] = isset($f['type']) ? (string) $f['type'] : '';
		}
	}
	$position = 0;
	foreach ($postednames as $i => $fname) {
		$fname = (string) $fname;
		$tag = isset($postedtags[$i]) ? (string) $postedtags[$i] : '';
		$free = isset($postedfrees[$i]) ? (string) $postedfrees[$i] : '';
		// A button (/Btn) field maps to a source tag + a condition in the value
		$ftype = isset($fieldtypes[$fname]) ? $fieldtypes[$fname] : '';
		$mapping_type = ($ftype === 'Btn') ? 'btn' : (($tag !== '') ? 'tag' : 'free');
		// Upsert the mapping row of the field
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."pdfform_fieldmap WHERE fk_template = ".(int) $tplobj->rowid." AND fieldname = '".$db->escape($fname)."'";
		$resqlmap = $db->query($sql);
		$existing = $resqlmap ? $db->fetch_object($resqlmap) : null;
		if ($existing) {
			$sql = "UPDATE ".MAIN_DB_PREFIX."pdfform_fieldmap SET mapping_type = '".$mapping_type."', tag = ".($tag !== '' ? "'".$db->escape($tag)."'" : "NULL").", free_value = '".$db->escape($free)."', position = ".$position.", tms = '".$db->idate(dol_now())."' WHERE rowid = ".(int) $existing->rowid;
		} else {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."pdfform_fieldmap (fk_template, fieldname, fieldtype, mapping_type, tag, free_value, position, tms)";
			$sql .= " VALUES (".(int) $tplobj->rowid.", '".$db->escape($fname)."', '', '".$mapping_type."', ".($tag !== '' ? "'".$db->escape($tag)."'" : "NULL").", '".$db->escape($free)."', ".$position.", '".$db->idate(dol_now())."')";
		}
		$db->query($sql);
		$position++;
	}
	setEventMessages($langs->trans('PdfFormMappingSaved'), null, 'mesgs');
	$action = '';
}

// AI mapping proposal (FR-5): the field list and the tag vocabulary go
// to the Dolibarr AI module; nothing is saved until the manager validates.
if ($action === 'ai_propose' && $user->hasRight('pdfform', 'write') && $tplobj && is_array($fields)) {
	if (!isModEnabled('ai')) {
		$msg = $langs->trans('PdfFormAiNotAvailable');
		if ($user->admin) {
			$msg .= ' '.$langs->trans('PdfFormAiEnableHint')
				.' <a href="'.DOL_URL_ROOT.'/admin/modules.php">'.$langs->trans('PdfFormAiActivateModule').'</a>'
				.' - <a href="'.DOL_URL_ROOT.'/ai/admin/setup.php">'.$langs->trans('PdfFormAiConfigure').'</a>';
		}
		setEventMessages($msg, null, 'errors');
	} else {
		require_once DOL_DOCUMENT_ROOT.'/ai/class/ai.class.php';
		$fieldnames = array();
		foreach ($fields as $field) {
			if (is_array($field) && isset($field['name']) && is_string($field['name'])) {
				$fieldnames[] = $field['name'];
			}
		}
		$vocabulary = PdfFormTags::getAllTags();
		$prompt = "You map PDF form fields to Dolibarr substitution tags.\n"
			."\n"
			."Context: the PDF is the template \"".$tplobj->label."\". You cannot know the purpose of the form beyond that label; use only it.\n"
			."\n"
			."Fields:\n"
			.implode(', ', $fieldnames)."\n"
			."\n"
			."Allowed tags (use exactly, no others):\n"
			.implode(', ', $vocabulary)."\n"
			."\n"
			."Rules, in priority order:\n"
			."1. Map a field only if a tag carries the same information. Otherwise null.\n"
			."2. Free-text legal clauses, checkbox choices, lists of sub-processors, delays, durations, place of signature, and handwritten signatures: null.\n"
			."3. Company identifiers follow the French convention: SIREN = __MYCOMPANY_PROFID1__ (or __THIRDPARTY_IDPROF1__ for the third party), SIRET = __MYCOMPANY_PROFID3__ (or __THIRDPARTY_IDPROF3__), TVA intracommunautaire = __MYCOMPANY_VATNUMBER__ (or __THIRDPARTY_TVAINTRA__).\n"
			."4. Dates: the contract date is the Dolibarr object date. Signature date (\"fait le\") is the generation date, not the object date.\n"
			."5. If two tags could fit, choose the one specific to the Dolibarr object type over a generic one, and record the rejected one in \"doubts\".\n"
			."\n"
			."Output: a single JSON object with two keys: \"mapping\" (one key per input field, value = one allowed tag or null) and \"doubts\" (field => why the mapping was uncertain, {} if none). No extra keys, no comments, no text outside the JSON.";
		$ai = new Ai($db);
		$response = $ai->generateContent($prompt);
		if (is_array($response) && !empty($response['error'])) {
			// The full request is journaled so a failure can be analyzed
			dol_syslog('pdfform ai_propose failed: '.(string) $response['message'].' | prompt was: '.$prompt, LOG_WARNING);
			setEventMessages($langs->trans('PdfFormAiError', (string) $response['message']), null, 'errors');
		} elseif (is_string($response)) {
			// The AI answers markdown-fenced JSON: strip the fences, take the first {...} block
			$clean = trim($response);
			$clean = (string) preg_replace('/^```[a-z]*\s*/i', '', $clean);
			$clean = (string) preg_replace('/\s*```$/', '', $clean);
			$json = $clean;
			if (preg_match('/\{.*\}/s', $clean, $m)) {
				$json = $m[0];
			}
			$decoded = json_decode($json, true);
			if (is_array($decoded)) {
				// New shape: {"mapping": {...}, "doubts": {...}}; old shape: the mapping object itself
				$mapping = (isset($decoded['mapping']) && is_array($decoded['mapping'])) ? $decoded['mapping'] : $decoded;
				$proposal = array();
				foreach ($mapping as $fname => $tag) {
					if (is_string($fname) && is_string($tag) && in_array($tag, $vocabulary, true)) {
						$proposal[$fname] = $tag;
					}
				}
				if (isset($decoded['doubts']) && is_array($decoded['doubts']) && count($decoded['doubts']) > 0) {
					$doubts = array();
					foreach ($decoded['doubts'] as $fname => $why) {
						if (is_string($fname) && is_string($why)) {
							$doubts[$fname] = $why;
						}
					}
				}
				setEventMessages($langs->trans('PdfFormAiProposalNote'), null, 'mesgs');
			} else {
				dol_syslog('pdfform ai_propose unparsable answer, full reply: '.$response, LOG_WARNING);
				setEventMessages($langs->trans('PdfFormAiError', 'unparsable answer'), null, 'errors');
			}
		} else {
			setEventMessages($langs->trans('PdfFormAiError', 'empty answer'), null, 'errors');
		}
	}
	$action = '';
}

// FR-6: upload an already filled PDF: its AcroForm values are read and
// prefill the free-value inputs of the form below, never the database.
if ($action === 'extract' && $tplobj && is_array($fields) && !empty($_FILES['filledpdf']) && is_array($_FILES['filledpdf'])) {
	if ($_FILES['filledpdf']['error'] === UPLOAD_ERR_OK) {
		$bytes = file_get_contents($_FILES['filledpdf']['tmp_name']);
		if ($bytes !== false && substr($bytes, 0, 5) === '%PDF-') {
			try {
				$px = new PdfFormParser($bytes);
				$px->parse();
				$extracted = $px->getFieldValues();
				setEventMessages($langs->trans('PdfFormExtracted'), null, 'mesgs');
			} catch (RuntimeException $e) {
				setEventMessages($langs->trans('PdfFormUploadReadError'), null, 'errors');
			}
		} else {
			setEventMessages($langs->trans('PdfFormUploadNotPdf'), null, 'errors');
		}
	} else {
		setEventMessages($langs->trans('PdfFormUploadError'), null, 'errors');
	}
	$action = '';
}

// The stored mapping of the template
$map = array();
if ($tplobj) {
	$sqlmap = "SELECT fieldname, mapping_type, tag, free_value FROM ".MAIN_DB_PREFIX."pdfform_fieldmap WHERE fk_template = ".(int) $tplobj->rowid;
	$resqlmap = $db->query($sqlmap);
	if ($resqlmap) {
		while ($objmap = $db->fetch_object($resqlmap)) {
			$map[(string) $objmap->fieldname] = $objmap;
		}
	}
}

/*
 * View
 */
$title = $langs->trans('PdfFormMappingPage');
llxHeader('', $title, '');
dol_htmloutput_events();

print_barre_liste($title, 0, $_SERVER['PHP_SELF'], 'template='.$tplid, '', '', '', -1, '', 'generic', 0, '');

// Template selector (the mapping page is reached from the list, but
// stays reachable directly)
print '<form name="pdfform_mapping_select" method="GET" action="'.$_SERVER['PHP_SELF'].'">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('PdfFormTemplate').'</td><td></td></tr>';
print '<tr class="oddeven"><td>';
print '<select name="template" onchange="this.form.submit()">';
print '<option value="0">'.($tplobj ? dol_escape_htmltag($tplobj->ref.' - '.$tplobj->label) : $langs->trans('PdfFormSelectTemplate')).'</option>';
$sqlt = "SELECT rowid, ref, label FROM ".MAIN_DB_PREFIX."pdfform_template WHERE entity IN (".getEntity('pdfform_template').") ORDER BY label ASC";
$resqlt = $db->query($sqlt);
if ($resqlt) {
	while ($objt = $db->fetch_object($resqlt)) {
		print '<option value="'.(int) $objt->rowid.'"'.((int) $objt->rowid === $tplid ? ' selected' : '').'>'.dol_escape_htmltag($objt->ref.' - '.$objt->label).'</option>';
	}
}
print '</select>';
print '</td><td></td></tr>';
print '</table>';
print '</form>';

if ($tplobj && is_array($fields)) {
	$canwrite = $user->hasRight('pdfform', 'write');
	$alltags = PdfFormTags::getAllTags();
	$categories = PdfFormTags::getCategories();

	// FR-6: extraction of the values of an already filled PDF (text PDFs)
	if ($canwrite) {
		print '<form name="pdfform_extract" enctype="multipart/form-data" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="template" value="'.(int) $tplobj->rowid.'">';
		print $langs->trans('PdfFormExtractFromFilled').' ';
		print '<input type="file" name="filledpdf" accept="application/pdf"> ';
		print '<button type="submit" class="button" name="action" value="extract">'.$langs->trans('PdfFormExtract').'</button>';
		print '</form><br>';
	}

	print '<form name="pdfform_mapping" method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="template" value="'.(int) $tplobj->rowid.'">';

	// The action buttons, above and below the field list
	$buttons = '';
	if ($canwrite) {
		$buttons = '<div class="center">'
			.'<button type="submit" class="button" name="action" value="save">'.$langs->trans('PdfFormSaveMapping').'</button>'
			.' <button type="submit" class="button" name="action" value="ai_propose">'.$langs->trans('PdfFormAiPropose').'</button>'
			.'</div>';
	}
	print $buttons;

	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('Name').'</td>';
	print '<td>'.$langs->trans('Type').'</td>';
	print '<td>'.$langs->trans('PdfFormMapping').'</td>';
	print '<td>'.$langs->trans('PdfFormFreeValue').'</td>';
	print '</tr>';

	$i = 0;
	foreach ($fields as $field) {
		if (!is_array($field) || !isset($field['name']) || !is_string($field['name'])) {
			continue;
		}
		$fname = $field['name'];
		$curtag = '';
		$curfree = '';
		if (isset($map[$fname])) {
			if ($map[$fname]->mapping_type === 'tag' && $map[$fname]->tag !== null) {
				$curtag = (string) $map[$fname]->tag;
			}
			if ($map[$fname]->free_value !== null) {
				$curfree = (string) $map[$fname]->free_value;
			}
		}
		// The AI proposal prefills the tag when present; nothing is saved yet
		if (is_array($proposal) && isset($proposal[$fname])) {
			$curtag = $proposal[$fname];
		}
		// FR-6: the values extracted from an uploaded filled PDF prefill the free values
		if (is_array($extracted) && isset($extracted[$fname])) {
			$curfree = (string) $extracted[$fname];
		}

		print '<tr class="oddeven">';
		print '<td>'.dol_escape_htmltag($fname).'<input type="hidden" name="fieldname['.$i.']" value="'.dol_escape_htmltag($fname).'"></td>';
		print '<td>'.dol_escape_htmltag(isset($field['type']) ? (string) $field['type'] : '').'</td>';
		print '<td><select name="mapping_tag['.$i.']"'.($canwrite ? '' : ' disabled').'>';
		print '<option value="">('.$langs->trans('PdfFormFreeValue').')</option>';
		foreach ($categories as $catkey => $catlabel) {
			print '<optgroup label="'.dol_escape_htmltag(is_string($catlabel) ? $catlabel : (string) $catkey).'">';
			foreach ($alltags as $tag) {
				if (PdfFormTags::getCategoryOf($tag) === $catkey) {
					print '<option value="'.dol_escape_htmltag($tag).'"'.($tag === $curtag ? ' selected' : '').'>'.dol_escape_htmltag($tag).'</option>';
				}
			}
			print '</optgroup>';
		}
		print '</select></td>';
		$isbtn = (isset($field['type']) && $field['type'] === 'Btn');
		print '<td><input type="text" name="free_value['.$i.']" size="32" value="'.dol_escape_htmltag($curfree).'"'.($canwrite ? '' : ' readonly').($isbtn ? ' placeholder="'.dol_escape_htmltag($langs->trans('PdfFormConditionHelp')).'"' : '').'></td>';
		print '</tr>';
		$i++;
	}
	print '</table>';

	// The doubts the AI reported, if any
	if (count($doubts) > 0) {
		print '<p class="opacitymedium">'.$langs->trans('PdfFormAiDoubts').'</p>';
		print '<ul>';
		foreach ($doubts as $fname => $why) {
			print '<li>'.dol_escape_htmltag((string) $fname).' : '.dol_escape_htmltag((string) $why).'</li>';
		}
		print '</ul>';
	}

	print $buttons;
	print '</form>';
} elseif ($tplobj) {
	print '<p class="opacitymedium">'.$langs->trans('PdfFormUploadReadError').'</p>';
}

llxFooter();

$db->close();
