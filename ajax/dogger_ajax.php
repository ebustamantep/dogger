<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/ajax/dogger_ajax.php
 * \ingroup dogger
 * \brief   JSON AJAX controller for Dogger TakePOS frontend (channels, customization, delivery)
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

$res = 0;
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once __DIR__.'/../class/doggerpos.class.php';
require_once __DIR__.'/../class/doggerordermeta.class.php';
require_once __DIR__.'/../class/doggerkitchenorder.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

top_httphead('application/json');

if (!$user->hasRight('takepos', 'run')) {
	http_response_code(403);
	echo json_encode(array('result' => -1, 'error' => 'NotEnoughPermissions'));
	exit;
}

$action = GETPOST('action', 'aZ09');
$terminal = (!empty($_SESSION['takeposterminal']) ? (int) $_SESSION['takeposterminal'] : 1);
$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 'M1');

$pos = new DoggerPos($db);

/*
 * Actions
 */

if ($action === 'get_places_status') {
	$places = $pos->getPlacesStatus($terminal);
	echo json_encode(array(
		'result' => 1,
		'terminal' => $terminal,
		'places' => $places,
	));
	exit;
}

if ($action === 'get_customization_options') {
	$idproduct = GETPOSTINT('idproduct');
	$idline = GETPOSTINT('idline');
	$invoiceid = GETPOSTINT('invoiceid');

	if ($invoiceid <= 0) {
		$tmpInv = new Facture($db);
		if ($tmpInv->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')') > 0) {
			$invoiceid = (int) $tmpInv->id;
		}
	}

	$data = $pos->getProductCustomizationOptions($idproduct, $idline, $invoiceid);
	$data['result'] = 1;
	echo json_encode($data);
	exit;
}

if ($action === 'save_customization') {
	$idproduct = GETPOSTINT('idproduct');
	$idline = GETPOSTINT('idline');
	$invoiceid = GETPOSTINT('invoiceid');
	$applyMode = GETPOST('apply_mode', 'aZ09') === 'all' ? 'all' : 'split_one';
	$note = GETPOST('note', 'alphanohtml');

	$modifiersRaw = GETPOST('modifiers', 'array:alphanohtml');
	if (empty($modifiersRaw)) {
		$modJson = GETPOST('modifiers_json', 'nohtml');
		if ($modJson !== '') {
			$decoded = json_decode($modJson, true);
			if (is_array($decoded)) {
				foreach ($decoded as $mVal) {
					$cleanM = trim(dol_string_nohtmltag((string) $mVal));
					if ($cleanM !== '') {
						$modifiersRaw[] = $cleanM;
					}
				}
			}
		}
	}

	$extrasQty = array();
	$extrasArr = GETPOST('extras', 'array:int');
	if (is_array($extrasArr) && !empty($extrasArr)) {
		foreach ($extrasArr as $k => $v) {
			if ((int) $k > 0 && (int) $v > 0) {
				$extrasQty[(int) $k] = (int) $v;
			}
		}
	}
	if (empty($extrasQty)) {
		$extrasJson = GETPOST('extras_json', 'nohtml');
		if ($extrasJson !== '') {
			$decodedExtras = json_decode($extrasJson, true);
			if (is_array($decodedExtras)) {
				foreach ($decodedExtras as $k => $v) {
					if ((int) $k > 0 && (int) $v > 0) {
						$extrasQty[(int) $k] = (int) $v;
					}
				}
			}
		}
	}

	$invoice = null;
	if ($invoiceid > 0) {
		$invoice = new Facture($db);
		if ($invoice->fetch($invoiceid) <= 0) {
			$invoice = null;
		}
	}
	if (!$invoice) {
		$invoice = $pos->getOrCreateDraftInvoice($place, $terminal, $user);
	}

	if (!$invoice) {
		echo json_encode(array('result' => -1, 'error' => $pos->error));
		exit;
	}

	$res = $pos->saveLineCustomization(
		$invoice,
		$idproduct,
		$idline,
		is_array($modifiersRaw) ? $modifiersRaw : array(),
		$note,
		$extrasQty,
		$applyMode,
		$user
	);
	$res['invoiceid'] = (int) $invoice->id;
	echo json_encode($res);
	exit;
}

if ($action === 'get_delivery_meta') {
	$invoiceid = GETPOSTINT('invoiceid');
	$inv = new Facture($db);
	if ($invoiceid > 0) {
		$inv->fetch($invoiceid);
	} else {
		$inv->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')');
	}

	$meta = new DoggerOrderMeta($db);
	$parsed = DoggerOrderMeta::parsePlaceCode($place);
	$deliveryFee = 0.0;
	$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);

	if ($inv->id > 0) {
		$meta->fetchByInvoice($inv->id);
		if ($deliveryProdId > 0 && !empty($inv->lines)) {
			foreach ($inv->lines as $l) {
				if ((int) $l->fk_product === $deliveryProdId) {
					$deliveryFee = (float) $l->total_ttc;
					break;
				}
			}
		}
	}

	echo json_encode(array(
		'result' => 1,
		'invoiceid' => (int) $inv->id,
		'place' => $place,
		'channel_type' => ($meta->id > 0 ? $meta->channel_type : $parsed['channel_type']),
		'channel_code' => ($meta->id > 0 ? $meta->channel_code : $parsed['channel_code']),
		'channel_label' => ($meta->id > 0 ? $meta->channel_label : $parsed['channel_label']),
		'customer_name' => $meta->customer_name,
		'customer_phone' => $meta->customer_phone,
		'delivery_address' => $meta->delivery_address,
		'delivery_driver' => $meta->delivery_driver,
		'delivery_notes' => $meta->delivery_notes,
		'delivery_fee' => $deliveryFee,
	));
	exit;
}

if ($action === 'save_delivery_meta') {
	$metaData = array(
		'customer_name' => GETPOST('customer_name', 'alphanohtml'),
		'customer_phone' => GETPOST('customer_phone', 'alphanohtml'),
		'delivery_address' => GETPOST('delivery_address', 'alphanohtml'),
		'delivery_driver' => GETPOST('delivery_driver', 'alphanohtml'),
		'delivery_notes' => GETPOST('delivery_notes', 'alphanohtml'),
	);
	$deliveryFee = (float) price2num(GETPOST('delivery_fee', 'alpha'));
	$applyFee = (bool) GETPOSTINT('apply_fee');

	$res = $pos->saveDeliveryMeta($place, $terminal, $metaData, $deliveryFee, $applyFee, $user);
	echo json_encode($res);
	exit;
}

if ($action === 'clear_place_order') {
	$inv = new Facture($db);
	if ($inv->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')') > 0 && (int) $inv->status === Facture::STATUS_DRAFT) {
		$db->begin();
		$db->query("DELETE FROM ".$db->prefix()."facturedet_extrafields WHERE fk_object IN (SELECT rowid FROM ".$db->prefix()."facturedet WHERE fk_facture = ".((int) $inv->id).")");
		$db->query("DELETE FROM ".$db->prefix()."facturedet WHERE fk_facture = ".((int) $inv->id));
		$db->query("DELETE FROM ".$db->prefix()."dogger_order_meta WHERE fk_facture = ".((int) $inv->id));
		$db->query("DELETE FROM ".$db->prefix()."facture WHERE rowid = ".((int) $inv->id));
		$db->commit();
	}
	echo json_encode(array('result' => 1, 'place' => $place));
	exit;
}

if ($action === 'send_virtual_comanda') {
	$invoiceid = GETPOSTINT('invoiceid');
	$markPrinted = GETPOSTISSET('mark_printed') ? (bool) GETPOSTINT('mark_printed') : true;

	$inv = new Facture($db);
	if ($invoiceid > 0) {
		$inv->fetch($invoiceid);
	} else {
		$inv->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')');
	}
	if (empty($inv->id)) {
		echo json_encode(array('result' => 0, 'error' => 'NoOrder'));
		exit;
	}

	$ko = new DoggerKitchenOrder($db);
	$resId = $ko->createFromInvoice($inv, $place, $user, $markPrinted);
	if ($resId < 0) {
		echo json_encode(array('result' => -1, 'error' => $ko->error));
	} else {
		echo json_encode(array('result' => $resId > 0 ? 1 : 0, 'id' => (int) $resId));
	}
	exit;
}

if ($action === 'get_virtual_comandas') {
	$ko = new DoggerKitchenOrder($db);
	$orders = $ko->fetchPending();
	echo json_encode(array('result' => 1, 'orders' => $orders));
	exit;
}

if ($action === 'mark_comanda_processed') {
	$id = GETPOSTINT('id');
	$ko = new DoggerKitchenOrder($db);
	$res = $ko->markProcessed($id, $user);
	echo json_encode(array('result' => $res > 0 ? 1 : -1, 'error' => $ko->error));
	exit;
}

if ($action === 'get_comandas_history') {
	$date = GETPOST('date', 'aZ09');
	$ko = new DoggerKitchenOrder($db);
	$orders = $ko->fetchHistoryByDate($date);
	echo json_encode(array('result' => 1, 'orders' => $orders));
	exit;
}

echo json_encode(array('result' => -1, 'error' => 'UnknownAction'));
