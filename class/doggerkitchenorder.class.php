<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/class/doggerkitchenorder.class.php
 * \ingroup dogger
 * \brief   VirtualComanda (KDS) persistence and lifecycle class
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/dogger/class/doggerordermeta.class.php');
dol_include_once('/dogger/class/doggerpos.class.php');

/**
 * Class DoggerKitchenOrder
 */
class DoggerKitchenOrder extends CommonObject
{
	/** @var string */
	public $element = 'doggerkitchenorder';

	/** @var string */
	public $table_element = 'dogger_kitchen_order';

	const STATUS_PENDING = 0;
	const STATUS_PROCESSED = 1;

	/** @var int */
	public $id = 0;

	/** @var int */
	public $entity = 1;

	/** @var int */
	public $fk_facture = 0;

	/** @var string */
	public $order_ref = '';

	/** @var string */
	public $channel_type = 'MESA';

	/** @var string */
	public $channel_code = 'M1';

	/** @var string */
	public $channel_label = 'Mesa 1';

	/** @var string */
	public $delivery_json = '';

	/** @var string */
	public $items_json = '[]';

	/** @var int */
	public $status = 0;

	/** @var int|null */
	public $fk_user_author = null;

	/** @var int|null */
	public $fk_user_processed = null;

	/** @var int */
	public $date_creation = 0;

	/** @var int */
	public $date_processed = 0;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Create a new virtual kitchen order from an invoice's unsent lines (special_code != 4).
	 * Each call creates an independent kitchen order card (so second rounds appear in FIFO order).
	 *
	 * @param Facture $invoice     Invoice object
	 * @param string  $place       Place code
	 * @param User    $user        User sending the order
	 * @param bool    $markPrinted Whether to mark sent lines with special_code = 4
	 * @return int >0 created rowid, 0 if no unsent items, <0 if error
	 */
	public function createFromInvoice($invoice, $place, $user, $markPrinted = true)
	{
		global $conf;

		if (!is_object($invoice) || empty($invoice->id)) {
			$this->error = 'InvalidInvoice';
			return -1;
		}

		$invoice->fetch($invoice->id);
		$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);

		// Check if there is already a pending kitchen order for this invoice
		$pendingId = 0;
		$sqlPending = "SELECT rowid FROM ".$this->db->prefix().$this->table_element;
		$sqlPending .= " WHERE fk_facture = ".((int) $invoice->id);
		$sqlPending .= " AND status = ".self::STATUS_PENDING;
		$sqlPending .= " AND entity = ".((int) $conf->entity);
		$sqlPending .= " ORDER BY rowid DESC LIMIT 1";
		$resPending = $this->db->query($sqlPending);
		if ($resPending && ($objPending = $this->db->fetch_object($resPending))) {
			$pendingId = (int) $objPending->rowid;
		}

		$parents = array();
		$childrenByParent = array();
		if (is_array($invoice->lines)) {
			foreach ($invoice->lines as $line) {
				if ($deliveryProdId > 0 && (int) $line->fk_product === $deliveryProdId) {
					continue;
				}
				if (!empty($line->fk_parent_line) && (int) $line->fk_parent_line > 0) {
					$pid = (int) $line->fk_parent_line;
					if (!isset($childrenByParent[$pid])) {
						$childrenByParent[$pid] = array();
					}
					$childrenByParent[$pid][] = $line;
				} else {
					$parents[] = $line;
				}
			}
		}

		$items = array();
		$idsToMark = array();

		foreach ($parents as $pLine) {
			$pid = (int) $pLine->id;
			$kids = isset($childrenByParent[$pid]) ? $childrenByParent[$pid] : array();
			$hasNew = ($pendingId > 0) ? true : ((int) $pLine->special_code !== 4);
			$newKids = array();

			foreach ($kids as $k) {
				if ($pendingId > 0 || (int) $k->special_code !== 4) {
					$hasNew = true;
					$newKids[] = $k;
				}
			}

			if (!$hasNew) {
				continue;
			}

			$label = (!empty($pLine->product_label) ? $pLine->product_label : (!empty($pLine->label) ? $pLine->label : $pLine->desc));
			$notes = DoggerPos::getEffectiveLineNotes($pLine);

			$extrasList = array();
			$kidsToInclude = ($pendingId > 0 || (int) $pLine->special_code !== 4) ? $kids : $newKids;
			foreach ($kidsToInclude as $cLine) {
				$cLabel = (!empty($cLine->product_label) ? $cLine->product_label : (!empty($cLine->label) ? $cLine->label : $cLine->desc));
				$extrasList[] = array(
					'qty' => (float) $cLine->qty,
					'label' => (string) $cLabel,
				);
				$idsToMark[] = (int) $cLine->id;
			}

			$items[] = array(
				'qty' => (float) $pLine->qty,
				'label' => (string) $label,
				'notes' => (string) $notes,
				'extras' => $extrasList,
			);
			$idsToMark[] = $pid;
		}

		if (empty($items)) {
			return 0;
		}

		$parsed = DoggerOrderMeta::parsePlaceCode($place);
		$meta = new DoggerOrderMeta($this->db);
		$meta->fetchByInvoice($invoice->id);

		$channelType = ($meta->id > 0 && $meta->channel_type !== '') ? $meta->channel_type : $parsed['channel_type'];
		$channelCode = ($meta->id > 0 && $meta->channel_code !== '') ? $meta->channel_code : $parsed['channel_code'];
		$channelLabel = ($meta->id > 0 && $meta->channel_label !== '') ? $meta->channel_label : $parsed['channel_label'];

		$deliveryData = array();
		if ($channelType === 'DELIVERY' || $meta->customer_name !== '' || $meta->delivery_address !== '') {
			$deliveryData = array(
				'customer_name' => $meta->customer_name,
				'customer_phone' => $meta->customer_phone,
				'delivery_address' => $meta->delivery_address,
				'delivery_driver' => $meta->delivery_driver,
				'delivery_notes' => $meta->delivery_notes,
			);
		}

		$now = dol_now();
		$this->entity = (int) $conf->entity;
		$this->fk_facture = (int) $invoice->id;
		$this->order_ref = (string) $invoice->ref;
		$this->channel_type = $channelType;
		$this->channel_code = $channelCode;
		$this->channel_label = $channelLabel;
		$this->delivery_json = !empty($deliveryData) ? json_encode($deliveryData) : '';
		$this->items_json = json_encode($items);
		$this->status = self::STATUS_PENDING;
		$this->fk_user_author = (int) $user->id;
		$this->date_creation = $now;

		if ($pendingId > 0) {
			$sql = "UPDATE ".$this->db->prefix().$this->table_element." SET ";
			$sql .= "order_ref = '".$this->db->escape($this->order_ref)."', ";
			$sql .= "channel_type = '".$this->db->escape($this->channel_type)."', ";
			$sql .= "channel_code = '".$this->db->escape($this->channel_code)."', ";
			$sql .= "channel_label = '".$this->db->escape($this->channel_label)."', ";
			$sql .= "delivery_json = ".($this->delivery_json !== '' ? "'".$this->db->escape($this->delivery_json)."'" : "NULL").", ";
			$sql .= "items_json = '".$this->db->escape($this->items_json)."'";
			$sql .= " WHERE rowid = ".((int) $pendingId);
			$sql .= " AND entity = ".((int) $conf->entity);

			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$this->id = $pendingId;
		} else {
			$sql = "INSERT INTO ".$this->db->prefix().$this->table_element." (";
			$sql .= "entity, fk_facture, order_ref, channel_type, channel_code, channel_label,";
			$sql .= " delivery_json, items_json, status, fk_user_author, date_creation";
			$sql .= ") VALUES (";
			$sql .= ((int) $this->entity).", ";
			$sql .= ((int) $this->fk_facture).", ";
			$sql .= "'".$this->db->escape($this->order_ref)."', ";
			$sql .= "'".$this->db->escape($this->channel_type)."', ";
			$sql .= "'".$this->db->escape($this->channel_code)."', ";
			$sql .= "'".$this->db->escape($this->channel_label)."', ";
			$sql .= ($this->delivery_json !== '' ? "'".$this->db->escape($this->delivery_json)."'" : "NULL").", ";
			$sql .= "'".$this->db->escape($this->items_json)."', ";
			$sql .= ((int) $this->status).", ";
			$sql .= ((int) $this->fk_user_author).", ";
			$sql .= "'".$this->db->idate($now)."'";
			$sql .= ")";

			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}

			$this->id = (int) $this->db->last_insert_id($this->db->prefix().$this->table_element);
		}

		if ($markPrinted && !empty($idsToMark)) {
			$sqlMark = "UPDATE ".$this->db->prefix()."facturedet SET special_code = 4";
			$sqlMark .= " WHERE fk_facture = ".((int) $invoice->id);
			$sqlMark .= " AND rowid IN (".implode(',', array_map('intval', array_unique($idsToMark))).")";
			$this->db->query($sqlMark);
		}

		return $this->id;
	}

	/**
	 * Fetch all pending kitchen orders in FIFO order (oldest first)
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function fetchPending()
	{
		global $conf;

		$now = dol_now();
		$list = array();

		$sql = "SELECT rowid, fk_facture, order_ref, channel_type, channel_code, channel_label,";
		$sql .= " delivery_json, items_json, status, fk_user_author, date_creation";
		$sql .= " FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND status = ".self::STATUS_PENDING;
		$sql .= " ORDER BY date_creation ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$createdTs = $this->db->jdate($obj->date_creation);
				$elapsed = max(0, (int) ($now - $createdTs));
				$list[] = array(
					'id' => (int) $obj->rowid,
					'fk_facture' => (int) $obj->fk_facture,
					'order_ref' => (string) $obj->order_ref,
					'channel_type' => (string) $obj->channel_type,
					'channel_code' => (string) $obj->channel_code,
					'channel_label' => (string) $obj->channel_label,
					'delivery' => !empty($obj->delivery_json) ? json_decode((string) $obj->delivery_json, true) : null,
					'items' => json_decode((string) $obj->items_json, true) ?: array(),
					'date_creation' => dol_print_date($createdTs, '%H:%M:%S', 'tzuserrel'),
					'elapsed_seconds' => $elapsed,
				);
			}
		}

		return $list;
	}

	/**
	 * Mark a pending kitchen order as processed
	 *
	 * @param int  $id   Kitchen order rowid
	 * @param User $user User processing the order
	 * @return int >0 if OK, <0 if KO
	 */
	public function markProcessed($id, $user)
	{
		global $conf;

		$now = dol_now();
		$sql = "UPDATE ".$this->db->prefix().$this->table_element." SET ";
		$sql .= "status = ".self::STATUS_PROCESSED.", ";
		$sql .= "fk_user_processed = ".((int) $user->id).", ";
		$sql .= "date_processed = '".$this->db->idate($now)."'";
		$sql .= " WHERE rowid = ".((int) $id);
		$sql .= " AND entity = ".((int) $conf->entity);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Fetch processed kitchen orders for a given date (YYYY-MM-DD)
	 *
	 * @param string $dateYmd Date in YYYY-MM-DD format
	 * @return array<int,array<string,mixed>>
	 */
	public function fetchHistoryByDate($dateYmd)
	{
		global $conf;

		$list = array();
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
			$dateYmd = dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel');
		}

		$sql = "SELECT rowid, fk_facture, order_ref, channel_type, channel_code, channel_label,";
		$sql .= " delivery_json, items_json, date_creation, date_processed";
		$sql .= " FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND status = ".self::STATUS_PROCESSED;
		$sql .= " AND date_creation >= '".$this->db->escape($dateYmd)." 00:00:00'";
		$sql .= " AND date_creation <= '".$this->db->escape($dateYmd)." 23:59:59'";
		$sql .= " ORDER BY date_creation DESC, rowid DESC";

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$createdTs = $this->db->jdate($obj->date_creation);
				$processedTs = !empty($obj->date_processed) ? $this->db->jdate($obj->date_processed) : $createdTs;
				$list[] = array(
					'id' => (int) $obj->rowid,
					'channel_type' => (string) $obj->channel_type,
					'channel_code' => (string) $obj->channel_code,
					'channel_label' => (string) $obj->channel_label,
					'delivery' => !empty($obj->delivery_json) ? json_decode((string) $obj->delivery_json, true) : null,
					'items' => json_decode((string) $obj->items_json, true) ?: array(),
					'time_sent' => dol_print_date($createdTs, '%H:%M', 'tzuserrel'),
					'time_processed' => dol_print_date($processedTs, '%H:%M', 'tzuserrel'),
					'duration_minutes' => max(0, (int) round(($processedTs - $createdTs) / 60)),
				);
			}
		}

		return $list;
	}
}
