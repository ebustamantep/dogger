<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/lib/dogger.lib.php
 * \ingroup dogger
 * \brief   Library files with common functions for Dogger
 */

/**
 * Prepare admin pages header
 *
 * @return array<array{string,string,string}>
 */
function doggerAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("dogger@dogger");

	$h = 0;
	$head = array();

	$head[$h][0] = dolBuildUrl(dol_buildpath("/dogger/admin/setup.php", 1));
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dolBuildUrl(dol_buildpath("/dogger/admin/about.php", 1));
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'dogger@dogger');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'dogger@dogger', 'remove');

	return $head;
}

/**
 * Return configured POS places (Mesa 1..N, Ocasional 1..M, Delivery 1..K)
 *
 * @param DoliDB $db Database handler
 * @return array<int,array{code:string,type:string,label:string,number:int}>
 */
function dogger_get_places_config($db)
{
	$numTables = max(1, getDolGlobalInt('DOGGER_NUM_TABLES', 6));
	$numOcasional = max(1, getDolGlobalInt('DOGGER_NUM_OCASIONAL', 4));
	$numDelivery = max(1, getDolGlobalInt('DOGGER_NUM_DELIVERY', 4));

	$places = array();

	for ($i = 1; $i <= $numTables; $i++) {
		$places[] = array(
			'code' => 'M'.$i,
			'type' => 'MESA',
			'label' => 'Mesa '.$i,
			'number' => $i,
		);
	}

	for ($i = 1; $i <= $numOcasional; $i++) {
		$places[] = array(
			'code' => 'OC'.$i,
			'type' => 'OCASIONAL',
			'label' => 'Ocasional '.$i,
			'number' => $i,
		);
	}

	for ($i = 1; $i <= $numDelivery; $i++) {
		$places[] = array(
			'code' => 'DL'.$i,
			'type' => 'DELIVERY',
			'label' => 'Delivery '.$i,
			'number' => $i,
		);
	}

	return $places;
}

/**
 * Return array of customizable product category IDs configured in Dogger
 *
 * @param DoliDB $db Database handler
 * @return int[]
 */
function dogger_get_customizable_category_ids($db)
{
	$raw = getDolGlobalString('DOGGER_CUSTOMIZABLE_CATEGORIES', '');
	if ($raw === '') {
		return array();
	}

	// FormSetup multiselect can store JSON or comma/semicolon-separated values
	$decoded = json_decode($raw, true);
	if (is_array($decoded)) {
		$parts = $decoded;
	} else {
		$parts = preg_split('/[,;]+/', $raw);
	}

	$ids = array();
	if (is_array($parts)) {
		foreach ($parts as $p) {
			$val = (int) trim((string) $p);
			if ($val > 0) {
				$ids[$val] = $val;
			}
		}
	}

	return array_values($ids);
}

/**
 * Return active products from the configured Extras / Supplements category
 *
 * @param DoliDB $db Database handler
 * @return array<int,array{id:int,ref:string,label:string,price_ht:float,price_ttc:float,tva_tx:float}>
 */
function dogger_get_extras_products($db)
{
	global $conf;

	$catId = getDolGlobalInt('DOGGER_EXTRAS_CATEGORY_ID', 0);
	if ($catId <= 0) {
		return array();
	}

	$extras = array();
	$sql = "SELECT p.rowid, p.ref, p.label, p.price, p.price_ttc, p.tva_tx";
	$sql .= " FROM ".$db->prefix()."product as p";
	$sql .= " INNER JOIN ".$db->prefix()."categorie_product as cp ON cp.fk_product = p.rowid";
	$sql .= " WHERE cp.fk_categorie = ".((int) $catId);
	$sql .= " AND p.tosell = 1";
	$sql .= " AND p.entity IN (".getEntity('product').", ".((int) $conf->entity).")";
	$sql .= " ORDER BY p.ref ASC, p.label ASC";

	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$extras[] = array(
				'id' => (int) $obj->rowid,
				'ref' => (string) $obj->ref,
				'label' => (string) $obj->label,
				'price_ht' => (float) $obj->price,
				'price_ttc' => (float) $obj->price_ttc,
				'tva_tx' => (float) $obj->tva_tx,
			);
		}
	}

	return $extras;
}

/**
 * Return array of product IDs that belong to any of the customizable categories
 *
 * @param DoliDB $db Database handler
 * @return int[]
 */
function dogger_get_customizable_product_ids($db)
{
	$catIds = dogger_get_customizable_category_ids($db);
	if (empty($catIds)) {
		return array();
	}

	$prodIds = array();
	$sql = "SELECT DISTINCT fk_product FROM ".$db->prefix()."categorie_product";
	$sql .= " WHERE fk_categorie IN (".implode(',', array_map('intval', $catIds)).")";

	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$pid = (int) $obj->fk_product;
			if ($pid > 0) {
				$prodIds[$pid] = $pid;
			}
		}
	}

	return array_values($prodIds);
}

/**
 * Sync llx_takepos_floor_tables on floor 1 so native TakePOS has M1..MN tables
 *
 * @param DoliDB $db        Database handler
 * @param int    $numTables Number of tables
 * @return int Number of tables ensured
 */
function dogger_sync_takepos_floor_tables($db, $numTables = 6)
{
	global $conf;

	$numTables = max(1, (int) $numTables);
	$existing = array();

	$sql = "SELECT rowid, label FROM ".$db->prefix()."takepos_floor_tables";
	$sql .= " WHERE floor = 1 AND entity = ".((int) $conf->entity);
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$existing[strtoupper(trim((string) $obj->label))] = (int) $obj->rowid;
		}
	}

	$count = 0;
	for ($i = 1; $i <= $numTables; $i++) {
		$label = 'M'.$i;
		$col = ($i - 1) % 3;
		$row = intdiv($i - 1, 3);
		$left = 15 + ($col * 30);
		$top = min(85, 20 + ($row * 25));

		if (!isset($existing[$label])) {
			$ins = "INSERT INTO ".$db->prefix()."takepos_floor_tables (entity, label, leftpos, toppos, floor)";
			$ins .= " VALUES (".((int) $conf->entity).", '".$db->escape($label)."', ".((int) $left).", ".((int) $top).", 1)";
			$db->query($ins);
		}
		$count++;
	}

	return $count;
}
