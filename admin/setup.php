<?php
/* Copyright (C) 2004-2017  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026       Edgar Bustamante        <ebustamantep@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/admin/setup.php
 * \ingroup dogger
 * \brief   Dogger setup page: channels, customizable categories, modifiers, and sample data loader.
 */

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Libraries
require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT."/categories/class/categorie.class.php";
require_once '../lib/dogger.lib.php';
require_once '../class/doggermodifier.class.php';
require_once '../class/doggersampledata.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("admin", "categories", "products", "dogger@dogger"));

$hookmanager->initHooks(array('doggersetup', 'globalsetup'));

$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$modulepart = GETPOST('modulepart', 'aZ09');

if (!$user->admin && !$user->hasRight('dogger', 'setup')) {
	accessforbidden();
}

// Fetch all product categories for multiselect & modifier form
$catStatic = new Categorie($db);
$allProdCats = $catStatic->get_full_arbo(Categorie::TYPE_PRODUCT);
$catOptions = array();
if (is_array($allProdCats)) {
	foreach ($allProdCats as $c) {
		$catOptions[(int) $c['id']] = $c['fulllabel'];
	}
}

if (!class_exists('FormSetup')) {
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
}
$formSetup = new FormSetup($db);

// Section 1: Channels & Tables
$formSetup->newItem('DoggerChannelsSection')->setAsTitle();

$item = $formSetup->newItem('DOGGER_NUM_TABLES');
$item->defaultFieldValue = '6';
$item->helpText = $langs->transnoentities('DOGGER_NUM_TABLESHelp');

$item = $formSetup->newItem('DOGGER_NUM_OCASIONAL');
$item->defaultFieldValue = '4';
$item->helpText = $langs->transnoentities('DOGGER_NUM_OCASIONALHelp');

$item = $formSetup->newItem('DOGGER_NUM_DELIVERY');
$item->defaultFieldValue = '4';
$item->helpText = $langs->transnoentities('DOGGER_NUM_DELIVERYHelp');

$kitchenModes = array(
	'both' => $langs->transnoentities('DoggerKitchenModeBoth'),
	'virtual' => $langs->transnoentities('DoggerKitchenModeVirtual'),
	'printer' => $langs->transnoentities('DoggerKitchenModePrinter'),
);
$item = $formSetup->newItem('DOGGER_KITCHEN_MODE');
$item->setAsSelect($kitchenModes);
$item->defaultFieldValue = 'both';
$item->helpText = $langs->transnoentities('DOGGER_KITCHEN_MODEHelp');

// Section 2: Catalog, Extras & Delivery Service
$formSetup->newItem('DoggerCatalogSection')->setAsTitle();

$item = $formSetup->newItem('DOGGER_CUSTOMIZABLE_CATEGORIES');
$item->setAsMultiSelect($catOptions);
$item->helpText = $langs->transnoentities('DOGGER_CUSTOMIZABLE_CATEGORIESHelp');

$item = $formSetup->newItem('DOGGER_EXTRAS_CATEGORY_ID');
$item->setAsCategory('product');
$item->helpText = $langs->transnoentities('DOGGER_EXTRAS_CATEGORY_IDHelp');

$item = $formSetup->newItem('DOGGER_DELIVERY_PRODUCT_ID');
$item->setAsProduct();
$item->helpText = $langs->transnoentities('DOGGER_DELIVERY_PRODUCT_IDHelp');

$item = $formSetup->newItem('DOGGER_DELIVERY_FEES_PRESETS');
$item->defaultFieldValue = '0,1,2,3';
$item->helpText = $langs->transnoentities('DOGGER_DELIVERY_FEES_PRESETSHelp');

$setupnotempty = count($formSetup->items);


/*
 * Actions
 */

include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';

if ($action === 'update') {
	$numTables = max(1, getDolGlobalInt('DOGGER_NUM_TABLES', 6));
	dogger_sync_takepos_floor_tables($db, $numTables);
	$extrasCat = getDolGlobalInt('DOGGER_EXTRAS_CATEGORY_ID', 0);
	if ($extrasCat > 0) {
		dolibarr_set_const($db, 'TAKEPOS_SUPPLEMENTS_CATEGORY', (string) $extrasCat, 'chaine', 0, '', $conf->entity);
	}
}

if ($action === 'loadsampledata') {
	$summary = DoggerSampleData::loadSampleData($db, $user);
	if (!empty($summary['errors'])) {
		setEventMessages('', $summary['errors'], 'errors');
	}
	setEventMessages(
		$langs->trans('DoggerSampleDataLoaded', $summary['categories'], $summary['products'], $summary['modifiers'], $summary['tables']),
		null,
		'mesgs'
	);
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action === 'add_modifier') {
	$modCode = strtoupper(trim(GETPOST('mod_code', 'alphanohtml')));
	$modLabel = trim(GETPOST('mod_label', 'alphanohtml'));
	$modCat = GETPOSTINT('mod_fk_categorie');
	$modPos = GETPOSTINT('mod_position') > 0 ? GETPOSTINT('mod_position') : 10;

	if ($modCode === '' && $modLabel !== '') {
		$modCode = strtoupper(preg_replace('/[^A-Z0-9]+/i', '_', dol_string_unaccent($modLabel)));
	}

	if ($modLabel === '' || $modCode === '') {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('DoggerModifierLabel')), null, 'errors');
	} else {
		$modObj = new DoggerModifier($db);
		$existing = $modObj->fetch(0, $modCode);
		$modObj->code = $modCode;
		$modObj->label = $modLabel;
		$modObj->fk_categorie = ($modCat > 0 ? $modCat : null);
		$modObj->position = $modPos;
		$modObj->active = 1;
		if ($existing > 0) {
			$res = $modObj->update($user);
		} else {
			$res = $modObj->create($user);
		}
		if ($res > 0) {
			setEventMessages($langs->trans('DoggerModifierAdded'), null, 'mesgs');
		} else {
			setEventMessages($modObj->error, null, 'errors');
		}
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action === 'toggle_modifier') {
	$modId = GETPOSTINT('mod_id');
	$modObj = new DoggerModifier($db);
	if ($modId > 0 && $modObj->fetch($modId) > 0) {
		$modObj->active = ($modObj->active ? 0 : 1);
		$modObj->update($user);
		setEventMessages($langs->trans('DoggerModifierUpdated'), null, 'mesgs');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action === 'delete_modifier') {
	$modId = GETPOSTINT('mod_id');
	$modObj = new DoggerModifier($db);
	if ($modId > 0 && $modObj->fetch($modId) > 0) {
		$modObj->delete($user);
		setEventMessages($langs->trans('DoggerModifierDeleted'), null, 'mesgs');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

$action = 'edit';


/*
 * View
 */

$form = new Form($db);
$title = "DoggerSetup";

llxHeader('', $langs->trans($title), '', '', 0, 0, '', '', '', 'mod-dogger page-admin');

$linkback = '<a href="'.dol_escape_htmltag($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

$head = doggerAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($title), -1, "dogger@dogger");

print '<span class="opacitymedium">'.$langs->trans("DoggerSetupPage").'</span><br><br>';

// Sample Data Loader Card at Top for fast setup
print '<div class="info" style="padding: 12px 16px; margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">';
print '<div><strong>'.img_picto('', 'fa-hamburger', 'class="pictofixedwidth"').$langs->trans('DoggerSampleDataSection').'</strong><br>';
print '<span class="opacitymedium">'.$langs->trans('DoggerSampleDataHelp').'</span></div>';
print '<div><a class="butAction" href="'.$_SERVER['PHP_SELF'].'?action=loadsampledata&token='.newToken().'">'.img_picto('', 'fa-magic', 'class="pictofixedwidth"').$langs->trans('DoggerLoadSampleDataBtn').'</a></div>';
print '</div>';

if (!empty($formSetup->items)) {
	print $formSetup->generateOutput(true);
	print '<br>';
}

// Section 3: Modifiers Manager Table
print load_fiche_titre($langs->trans('DoggerModifiersSection'), '', 'fa-Sliders-h');
print '<span class="opacitymedium">'.$langs->trans('DoggerModifiersHelp').'</span><br><br>';

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="add_modifier">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('DoggerModifierCode').'</th>';
print '<th>'.$langs->trans('DoggerModifierLabel').'</th>';
print '<th>'.$langs->trans('DoggerModifierCategory').'</th>';
print '<th class="center">'.$langs->trans('DoggerModifierPosition').'</th>';
print '<th class="center">'.$langs->trans('DoggerModifierActive').'</th>';
print '<th class="right"></th>';
print '</tr>';

// Add modifier row
print '<tr class="oddeven">';
print '<td><input type="text" name="mod_code" class="flat width150" placeholder="SIN_CEBOLLA"></td>';
print '<td><input type="text" name="mod_label" class="flat minwidth200" placeholder="Sin cebolla" required></td>';
print '<td><select name="mod_fk_categorie" class="flat minwidth200">';
print '<option value="0">-- '.dol_escape_htmltag($langs->trans('DoggerModifierAllCategories')).' --</option>';
foreach ($catOptions as $cid => $clabel) {
	print '<option value="'.((int) $cid).'">'.dol_escape_htmltag($clabel).'</option>';
}
print '</select></td>';
print '<td class="center"><input type="number" name="mod_position" value="10" class="flat width50 center"></td>';
print '<td class="center">'.img_picto($langs->trans('Enabled'), 'switch_on').'</td>';
print '<td class="right"><input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Add')).'"></td>';
print '</tr>';

$modFinder = new DoggerModifier($db);
$allModifiers = $modFinder->fetchAllActive(0, true);
foreach ($allModifiers as $m) {
	$catName = ($m->fk_categorie && isset($catOptions[$m->fk_categorie])) ? $catOptions[$m->fk_categorie] : $langs->trans('DoggerModifierAllCategories');
	print '<tr class="oddeven">';
	print '<td><code>'.dol_escape_htmltag($m->code).'</code></td>';
	print '<td><strong>'.dol_escape_htmltag($m->label).'</strong></td>';
	print '<td>'.dol_escape_htmltag($catName).'</td>';
	print '<td class="center">'.((int) $m->position).'</td>';
	print '<td class="center"><a href="'.$_SERVER['PHP_SELF'].'?action=toggle_modifier&mod_id='.((int) $m->id).'&token='.newToken().'">';
	print img_picto($langs->trans($m->active ? 'Enabled' : 'Disabled'), $m->active ? 'switch_on' : 'switch_off');
	print '</a></td>';
	print '<td class="right"><a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=delete_modifier&mod_id='.((int) $m->id).'&token='.newToken().'">';
	print img_delete();
	print '</a></td>';
	print '</tr>';
}

print '</table>';
print '</form><br>';

print dol_get_fiche_end();

llxFooter();
$db->close();
