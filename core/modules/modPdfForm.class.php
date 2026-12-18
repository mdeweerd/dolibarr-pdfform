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
 * 	\defgroup   pdfform     Module PdfForm
 * 	\file       core/modules/modPdfForm.class.php
 * 	\ingroup    pdfform
 * 	\brief      Description and activation file for module PdfForm
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 *  Description and activation class for module PdfForm: fills AcroForm
 *  PDF templates with Dolibarr company and thirdparty data.
 */
class modPdfForm extends DolibarrModules
{
	/**
	 * Where to store the module in the setup page (0=common, 1=interface, 2=others, 3=very specific).
	 * DolibarrModules reads $this->special but does not declare it; declared
	 * here so the property exists (and static analysis sees it).
	 *
	 * @var int
	 */
	public $special = 2;

	/**
	 *   Constructor. Define names, constants, directories, permissions.
	 *
	 *   @param     DoliDB     $db      Database handler
	 */
	public function __construct($db)
	{
		global $langs;

		$this->db = $db;

		// Id for module (must be unique). Free id: check it stays
		// unique in Home -> System information -> Dolibarr.
		$this->numero = 109000;
		$this->editor_name = 'MDW';
		$this->editor_url = 'https://github.com/mdeweerd/dolibarr-pdfform';
		// Key text used to identify module (for permissions, menus, etc...)
		$this->rights_class = 'pdfform';

		// Family can be 'crm','financial','hr','projects','products','ecm','technic','other'
		$this->family = 'technic';
		// Module label (no space allowed), used if translation string 'ModuleXXXName' not found
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		// Module description, used if translation string 'ModuleXXXDesc' not found
		$this->description = "Fill AcroForm PDF templates with Dolibarr company and thirdparty data";
		$this->version = '0.1.0';

		// Key used in llx_const table to save module status enabled/disabled
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		// Picto: core picto, no image shipped with the module
		$this->picto = 'generic';

		// Hooks used by the module (contexts). Each added context lands
		// here WITH the code that uses it (core/class/actions_pdfform.class.php).
		$this->module_parts = ['hooks' => ['thirdpartycard']];

		// Data directories to create when module is enabled.
		$this->dirs = ["/pdfform/templates", "/pdfform/output"];

		// Config pages, stored into the admin directory of the module.
		$this->config_page_url = ["setup.php@pdfform"];

		// Dependencies
		$this->hidden = false;
		$this->depends = [];		// List of module ids that must be enabled if this module is enabled
		$this->requiredby = [];	// List of module ids to disable if this one is disabled
		$this->conflictwith = [];	// List of module ids this module is in conflict with
		$this->phpmin = [7, 4];	// Minimum version of PHP required by module
		$this->need_dolibarr_version = [24, 0];	// Minimum version of Dolibarr required by module
		$this->langfiles = ["pdfform@pdfform"];

		// Constants defined when the module is enabled.
		$this->const = [
			0 => ['PDFFORM_MAX_UPLOAD_SIZE', 'chaine', '5', 'Maximum size (MB) of an uploaded PDF template', 0, 'current', 0],
			1 => ['PDFFORM_DUAL_ENGINE', 'bool', 1, 'Fill with both engines and compare their results', 1, 'current', 0],
			2 => ['PDFFORM_TEMPLATE_ADDON', 'chaine', 'mod_pdfform_simple', 'Numbering model of the PDF templates', 0, 'current', 0],
			3 => ['PDFFORM_TEMPLATE_MASK', 'chaine', 'PF{yy}-{0000}', 'Mask of the template refs (codes {yy}, {mm}, {0000})', 0, 'current', 0],
		];

		// Dictionaries
		$this->dictionaries = [];

		// Boxes
		$this->boxes = [];

		// Permissions
		$this->rights = [];
		$r = 0;

		$this->rights[$r][0] = $this->numero.sprintf('%02d', $r + 1);	// Permission id (must not be already used)
		$this->rights[$r][1] = 'ReadPdfFormTemplates';	// Permission label
		$this->rights[$r][3] = 0;	// Permission by default for new user (0/1)
		$this->rights[$r][4] = 'read';	// Checked with $user->hasRight('pdfform', 'read')
		$r++;
		$this->rights[$r][0] = $this->numero.sprintf('%02d', $r + 1);
		$this->rights[$r][1] = 'ManagePdfFormTemplates';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'write';	// Checked with $user->hasRight('pdfform', 'write')
		$r++;

		// Main menu entries
		$this->menu = [];
		$r = 0;

		$this->menu[$r] = ['fk_menu' => 'fk_mainmenu=tools',	// Use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy'
			'type' => 'left',	// This is a Left menu entry
			'titre' => 'PdfFormHome',
			'mainmenu' => 'tools',
			'leftmenu' => 'pdfform',
			'url' => '/pdfform/index.php',
			'langs' => 'pdfform@pdfform',	// Lang file to use (without .lang)
			'position' => 100,
			'enabled' => 'isModEnabled(\'pdfform\')',	// Condition to show or hide menu entry
			'perms' => '$user->rights->pdfform->read',
			'target' => '',
			'user' => 0];
		$r++;
	}

	/**
	 *  Function called when module is enabled.
	 *  The init function add constants, permissions and menus (defined in
	 *  constructor) into Dolibarr database. It also creates data
	 *  directories. The sql/ statements must stay idempotent: the
	 *  activation replays them on every off/on cycle.
	 *
	 *      @param      string	$options    Options when enabling module ('', 'noboxes')
	 *      @return     int             	1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		$sql = [];

		$result = $this->_load_tables('/pdfform/sql/');

		return $this->_init($sql, $options);
	}

	/**
	 *  Function called when module is disabled.
	 *  Remove from database constants, permissions and menus from
	 *  Dolibarr database. Data directories and uploaded templates are
	 *  kept (no data loss on an off/on cycle).
	 *
	 *      @param      string	$options    Options when disabling module ('', 'noboxes')
	 *      @return     int             	1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = [];

		return $this->_remove($sql, $options);
	}
}
