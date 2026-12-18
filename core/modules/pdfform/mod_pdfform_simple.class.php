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
 * \file    core/modules/pdfform/mod_pdfform_simple.class.php
 * \ingroup pdfform
 * \brief   Numbering model "Simple" of the PDF templates: the mask
 *          PDFFORM_TEMPLATE_MASK (default 'PF{yy}-{0000}') gives the refs.
 *          The upload form proposes the ref with the counter shown as
 *          '(PROV)'; the number is taken when the template is uploaded.
 *          Kept in a subdirectory of core/modules on purpose: a
 *          mod*.class.php at the top level would be scanned as a module
 *          descriptor by admin/modules.php.
 */
require_once DOL_DOCUMENT_ROOT.'/core/class/commonnumrefgenerator.class.php';

/**
 * Class to manage the numbering of the PDF templates (model "Simple")
 */
class mod_pdfform_simple extends CommonNumRefGenerator
{
	/**
	 * @var string Version, possible values are: 'development', 'experimental', 'dolibarr' or a version string
	 */
	public $version = 'dolibarr';

	/**
	 * @var string Error message
	 */
	public $error = '';

	/**
	 * @var int Position
	 */
	public $position = 10;

	/**
	 * @var string Name
	 */
	public $name = 'Simple';

	/**
	 * Returns the description of the numbering model: the current mask.
	 *
	 * @param  Translate $langs Lang object to use for output
	 * @return string           Descriptive text
	 */
	public function info($langs)
	{
		$langs->load('admin');

		$texte = $langs->trans('GenericNumRefModelDesc')."<br>\n";
		$texte .= $langs->trans('Mask').' : '.getDolGlobalString('PDFFORM_TEMPLATE_MASK');

		return $texte;
	}

	/**
	 * Return an example of numbering
	 *
	 * @return string Example
	 */
	public function getExample()
	{
		global $langs;

		$numExample = $this->getNextValue(null, null);
		if (!is_string($numExample) || $numExample === '' || preg_match('/^Error/i', $numExample)) {
			$numExample = $langs->trans('NotConfigured');
		}

		return $numExample;
	}

	/**
	 * Return the next free value of the template ref
	 *
	 * @param  Societe|null $objsoc  Object thirdparty (unused here)
	 * @param  object|null  $object  Object we need next value for (unused here)
	 * @return string|int<-1,0>      Value if OK, 0/-1 if KO
	 */
	public function getNextValue($objsoc, $object)
	{
		global $db;

		// functions2.lib.php is not loaded by default either
		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

		// Default when the const is not in llx_const yet (module activated
		// before the const existed): the mask of the descriptor.
		$mask = getDolGlobalString('PDFFORM_TEMPLATE_MASK', 'PF{yy}-{0000}');
		if (!$mask) {
			$this->error = 'NotConfigured';
			return 0;
		}

		$entity = getEntity('pdfform_template');
		$date = (is_object($object) && !empty($object->datec)) ? $object->datec : dol_now();

		return get_next_value($db, $mask, 'pdfform_template', 'ref', '', $objsoc, (int) $date, 'next', false, null, $entity);
	}
}
