<?php
/* Copyright (C) 2004-2018	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2018-2019	Nicolas ZABOURI				<info@inovea-conseil.com>
 * Copyright (C) 2019-2024	Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2026		Edgar Bustamante			<ebustamantep@gmail.com>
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
 * 	\defgroup   dogger     Module Dogger
 *  \brief      Dogger fast-food POS module descriptor.
 *
 *  \file       htdocs/dogger/core/modules/modDogger.class.php
 *  \ingroup    dogger
 *  \brief      Description and activation file for module Dogger
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';


/**
 *  Description and activation class for module Dogger
 */
class modDogger extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf, $langs;

		$this->db = $db;

		$this->numero = 658900;
		$this->rights_class = 'dogger';
		$this->family = "other";
		$this->module_position = '91';
		$this->name = preg_replace('/^mod/i', '', get_class($this));

		$this->description = "DoggerDescription";
		$this->descriptionlong = "DoggerDescriptionLong";

		$this->editor_name = 'Edgar Bustamante';
		$this->editor_url = '';
		$this->editor_squarred_logo = '';

		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-hamburger';

		$this->module_parts = array(
			'triggers' => 0,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(),
			'js' => array(),
			'hooks' => array(
				'main',
				'takeposfrontend',
				'takeposinvoice',
			),
			'moduleforexternal' => 0,
			'websitetemplates' => 0,
			'captcha' => 0
		);

		$this->dirs = array("/dogger/temp");
		$this->config_page_url = array("setup.php@dogger");

		$this->hidden = getDolGlobalInt('MODULE_DOGGER_DISABLED');
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();

		$this->langfiles = array("dogger@dogger");

		$this->phpmin = array(7, 2);
		$this->need_dolibarr_version = array(19, -3);
		$this->need_javascript_ajax = 0;

		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array(
			1 => array('DOGGER_NUM_TABLES', 'chaine', '6', 'Number of tables in TakePOS channel bar', 0, 'current', 0),
			2 => array('DOGGER_NUM_OCASIONAL', 'chaine', '4', 'Number of walk-in / to-go slots in TakePOS', 0, 'current', 0),
			3 => array('DOGGER_NUM_DELIVERY', 'chaine', '4', 'Number of delivery slots in TakePOS', 0, 'current', 0),
			4 => array('DOGGER_DELIVERY_FEES_PRESETS', 'chaine', '0,1,2,3', 'Preset delivery fee amounts separated by comma', 0, 'current', 0),
			5 => array('DOGGER_KITCHEN_MODE', 'chaine', 'both', 'Kitchen order mode: both, virtual, printer', 0, 'current', 0),
		);

		if (!isModEnabled("dogger")) {
			$conf->dogger = new stdClass();
			$conf->dogger->enabled = 0;
		}

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions provided by this module
		$this->rights = array();
		$r = 0;

		$this->rights[$r][0] = $this->numero + 1;
		$this->rights[$r][1] = 'DoggerPermRead';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'read';
		$this->rights[$r][5] = '';
		$r++;

		$this->rights[$r][0] = $this->numero + 2;
		$this->rights[$r][1] = 'DoggerPermWrite';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'write';
		$this->rights[$r][5] = '';
		$r++;

		$this->rights[$r][0] = $this->numero + 3;
		$this->rights[$r][1] = 'DoggerPermSetup';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'setup';
		$this->rights[$r][5] = '';
		$r++;

		// Main menu entries to add
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => '',
			'type' => 'top',
			'titre' => 'ModuleDoggerName',
			'prefix' => img_picto('', $this->picto, 'class="pictofixedwidth valignmiddle"'),
			'mainmenu' => 'dogger',
			'leftmenu' => '',
			'url' => '/dogger/doggerindex.php',
			'langs' => 'dogger@dogger',
			'position' => 1000 + $r,
			'enabled' => "isModEnabled('dogger')",
			'perms' => '1',
			'target' => '',
			'user' => 2,
		);
		$this->menu[$r++] = array(
			'fk_menu' => '',
			'type' => 'top',
			'titre' => 'VirtualComanda',
			'prefix' => img_picto('', 'fa-utensils', 'class="pictofixedwidth valignmiddle"'),
			'mainmenu' => 'virtualcomanda',
			'leftmenu' => '',
			'url' => '/dogger/virtualcomanda.php',
			'langs' => 'dogger@dogger',
			'position' => 1000 + $r,
			'enabled' => "isModEnabled('dogger')",
			'perms' => '1',
			'target' => '',
			'user' => 2,
		);
	}

	/**
	 *  Function called when module is enabled.
	 *
	 *  @param      string  $options    Options when enabling module ('', 'noboxes')
	 *  @return     int<-1,1>          	1 if OK, <=0 if KO
	 */
	public function init($options = '')
	{
		global $conf;

		$result = $this->_load_tables('/dogger/sql/');
		if ($result < 0) {
			return -1;
		}

		// Ensure order_notes extrafield on facturedet exists for native TakePOS compatibility
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$extrafields->fetch_name_optionals_label('facturedet');
		if (empty($extrafields->attributes['facturedet']['label']['order_notes'])) {
			$extrafields->addExtraField('order_notes', 'OrderNotes', 'varchar', 100, '255', 'facturedet', 0, 0, '', '', 1, '', 1, 0, '', '', 'dogger@dogger', '1');
		}

		$this->remove($options);

		$sql = array();

		return $this->_init($sql, $options);
	}

	/**
	 *	Function called when module is disabled.
	 *
	 *	@param	string		$options	Options when enabling module ('', 'noboxes')
	 *	@return	int<-1,1>				1 if OK, <=0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
