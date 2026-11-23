<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       dogger/doggerindex.php
 * \ingroup    dogger
 * \brief      Dashboard page of Dogger top menu
 */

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
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once __DIR__.'/lib/dogger.lib.php';
require_once __DIR__.'/class/doggermodifier.class.php';
require_once __DIR__.'/class/doggersampledata.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("dogger@dogger", "cashdesk", "bills"));
$action = GETPOST('action', 'aZ09');

if ($action === 'loadsampledata' && ($user->admin || $user->hasRight('dogger', 'setup'))) {
	$summary = DoggerSampleData::loadSampleData($db, $user);
	setEventMessages(
		$langs->trans('DoggerSampleDataLoaded', $summary['categories'], $summary['products'], $summary['modifiers'], $summary['tables']),
		null,
		'mesgs'
	);
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader("", $langs->trans("DoggerArea"), '', '', 0, 0, '', '', '', 'mod-dogger page-index');

$linkButtons = '<a class="butAction" href="'.DOL_URL_ROOT.'/takepos/index.php">'.img_picto('', 'fa-cash-register', 'class="pictofixedwidth"').$langs->trans('DoggerOpenTakePOS').'</a>';
if ($user->admin || $user->hasRight('dogger', 'setup')) {
	$linkButtons .= ' <a class="butAction" href="'.dol_buildpath('/dogger/admin/setup.php', 1).'">'.img_picto('', 'fa-cog', 'class="pictofixedwidth"').$langs->trans('DoggerSetup').'</a>';
	$linkButtons .= ' <a class="butAction" href="'.$_SERVER['PHP_SELF'].'?action=loadsampledata&token='.newToken().'">'.img_picto('', 'fa-magic', 'class="pictofixedwidth"').$langs->trans('DoggerLoadSampleDataBtn').'</a>';
}

print load_fiche_titre($langs->trans("DoggerArea"), $linkButtons, 'fa-hamburger');

$places = dogger_get_places_config($db);

print '<div class="fichecenter">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('DoggerChannelTables').' / '.$langs->trans('DoggerChannelOcasional').' / '.$langs->trans('DoggerChannelDelivery').'</th>';
print '<th>'.$langs->trans('Type').'</th>';
print '<th class="right">'.$langs->trans('Action').'</th>';
print '</tr>';

foreach ($places as $p) {
	print '<tr class="oddeven">';
	print '<td><strong>'.dol_escape_htmltag($p['label']).'</strong> (<code>'.dol_escape_htmltag($p['code']).'</code>)</td>';
	print '<td>'.dol_escape_htmltag($p['type']).'</td>';
	print '<td class="right"><a class="button small" href="'.DOL_URL_ROOT.'/takepos/index.php?place='.urlencode($p['code']).'">'.$langs->trans('DoggerOpenTakePOS').'</a></td>';
	print '</tr>';
}

print '</table>';
print '</div>';

llxFooter();
$db->close();
