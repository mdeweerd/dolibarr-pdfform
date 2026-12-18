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
 * \file    core/class/actions_pdfform.class.php
 * \ingroup pdfform
 * \brief   Hooks of module PdfForm: a "generate a filled PDF" action on
 *          the thirdparty card (context thirdpartycard, FR-3 entry point).
 */
require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/**
 * Class of the PdfForm hooks
 */
class ActionsPdfform extends CommonHookActions
{
	/**
	 * Add a "generate a filled PDF" button on the thirdparty card
	 *
	 * @param  array<string,mixed> $parameters  Hook parameters
	 * @param  object             $object      The thirdparty card object
	 * @param  string             $action      Current action
	 * @param  HookManager        $hookmanager Hook manager
	 * @return int                              0
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if ($this->isContext($parameters, 'thirdpartycard') && is_object($object) && !empty($object->id) && $user->hasRight('pdfform', 'read')) {
			$langs->load('pdfform@pdfform');
			print '<a class="butAction" href="'.dol_buildpath('/pdfform/generate.php', 1).'?socid='.(int) $object->id.'">'.$langs->trans('PdfFormGenerate').'</a>';
		}

		return 0;
	}
}
