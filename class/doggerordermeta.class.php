<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/class/doggerordermeta.class.php
 * \ingroup dogger
 * \brief   Per-invoice channel (Mesa 1..N, Ocasional 1..M, Delivery 1..K) and delivery metadata
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Class DoggerOrderMeta
 */
class DoggerOrderMeta extends CommonObject
{
	/** @var string */
	public $element = 'doggerordermeta';

	/** @var string */
	public $table_element = 'dogger_order_meta';

	/** @var int */
	public $id = 0;

	/** @var int */
	public $entity = 1;

	/** @var int */
	public $fk_facture = 0;

	/** @var string 'MESA'|'OCASIONAL'|'DELIVERY' */
	public $channel_type = 'MESA';

	/** @var string e.g. 'M1', 'OC1', 'DL1' */
	public $channel_code = 'M1';

	/** @var string e.g. 'Mesa 1', 'Ocasional 1', 'Delivery 1' */
	public $channel_label = 'Mesa 1';

	/** @var string */
	public $customer_name = '';

	/** @var string */
	public $customer_phone = '';

	/** @var string */
	public $delivery_address = '';

	/** @var string */
	public $delivery_driver = '';

	/** @var string */
	public $delivery_notes = '';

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
	 * Parse a TakePOS place code into structured channel metadata
	 *
	 * @param string $place Place code (e.g. 'M1', 'OC2', 'DL1', '3', '0', '')
	 * @return array{channel_type:string,channel_code:string,channel_label:string,slot_number:int}
	 */
	public static function parsePlaceCode($place)
	{
		$raw = strtoupper(trim((string) $place));

		if (preg_match('/^DL([0-9]+)$/', $raw, $m)) {
			$num = max(1, (int) $m[1]);
			return array(
				'channel_type' => 'DELIVERY',
				'channel_code' => 'DL'.$num,
				'channel_label' => 'Delivery '.$num,
				'slot_number' => $num,
			);
		}

		if (preg_match('/^OC([0-9]+)$/', $raw, $m)) {
			$num = max(1, (int) $m[1]);
			return array(
				'channel_type' => 'OCASIONAL',
				'channel_code' => 'OC'.$num,
				'channel_label' => 'Ocasional '.$num,
				'slot_number' => $num,
			);
		}

		if (preg_match('/^M([0-9]+)$/', $raw, $m)) {
			$num = max(1, (int) $m[1]);
			return array(
				'channel_type' => 'MESA',
				'channel_code' => 'M'.$num,
				'channel_label' => 'Mesa '.$num,
				'slot_number' => $num,
			);
		}

		if (preg_match('/^[1-9][0-9]*$/', $raw)) {
			$num = (int) $raw;
			return array(
				'channel_type' => 'MESA',
				'channel_code' => 'M'.$num,
				'channel_label' => 'Mesa '.$num,
				'slot_number' => $num,
			);
		}

		return array(
			'channel_type' => 'OCASIONAL',
			'channel_code' => 'OC1',
			'channel_label' => 'Ocasional 1',
			'slot_number' => 1,
		);
	}

	/**
	 * Fetch metadata by invoice ID
	 *
	 * @param int $fk_facture Invoice ID
	 * @return int <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetchByInvoice($fk_facture)
	{
		global $conf;

		if ((int) $fk_facture <= 0) {
			return 0;
		}

		$sql = "SELECT rowid, entity, fk_facture, channel_type, channel_code, channel_label,";
		$sql .= " customer_name, customer_phone, delivery_address, delivery_driver, delivery_notes";
		$sql .= " FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE fk_facture = ".((int) $fk_facture);
		$sql .= " AND entity = ".((int) $conf->entity);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return 0;
		}

		$this->id = (int) $obj->rowid;
		$this->entity = (int) $obj->entity;
		$this->fk_facture = (int) $obj->fk_facture;
		$this->channel_type = (string) $obj->channel_type;
		$this->channel_code = (string) $obj->channel_code;
		$this->channel_label = (string) $obj->channel_label;
		$this->customer_name = (string) $obj->customer_name;
		$this->customer_phone = (string) $obj->customer_phone;
		$this->delivery_address = (string) $obj->delivery_address;
		$this->delivery_driver = (string) $obj->delivery_driver;
		$this->delivery_notes = (string) $obj->delivery_notes;

		return 1;
	}

	/**
	 * Insert or update metadata for an invoice
	 *
	 * @param int                  $fk_facture Invoice ID
	 * @param array<string,string> $data       Fields (place, channel_type, channel_code, channel_label, customer_name, customer_phone, delivery_address, delivery_driver, delivery_notes)
	 * @return int <0 if KO, >0 if OK
	 */
	public function upsertForInvoice($fk_facture, $data = array())
	{
		global $conf;

		$fk_facture = (int) $fk_facture;
		if ($fk_facture <= 0) {
			return -1;
		}

		$exists = $this->fetchByInvoice($fk_facture);
		if ($exists < 0) {
			return -1;
		}

		if (!empty($data['place'])) {
			$parsed = self::parsePlaceCode($data['place']);
			$this->channel_type = $parsed['channel_type'];
			$this->channel_code = $parsed['channel_code'];
			$this->channel_label = $parsed['channel_label'];
		}
		if (!empty($data['channel_type'])) {
			$this->channel_type = trim((string) $data['channel_type']);
		}
		if (!empty($data['channel_code'])) {
			$this->channel_code = trim((string) $data['channel_code']);
		}
		if (!empty($data['channel_label'])) {
			$this->channel_label = trim((string) $data['channel_label']);
		}
		if (empty($this->channel_code)) {
			$parsed = self::parsePlaceCode('M1');
			$this->channel_type = $parsed['channel_type'];
			$this->channel_code = $parsed['channel_code'];
			$this->channel_label = $parsed['channel_label'];
		}

		if (array_key_exists('customer_name', $data)) {
			$this->customer_name = trim((string) $data['customer_name']);
		}
		if (array_key_exists('customer_phone', $data)) {
			$this->customer_phone = trim((string) $data['customer_phone']);
		}
		if (array_key_exists('delivery_address', $data)) {
			$this->delivery_address = trim((string) $data['delivery_address']);
		}
		if (array_key_exists('delivery_driver', $data)) {
			$this->delivery_driver = trim((string) $data['delivery_driver']);
		}
		if (array_key_exists('delivery_notes', $data)) {
			$this->delivery_notes = trim((string) $data['delivery_notes']);
		}

		$this->entity = (int) $conf->entity;
		$this->fk_facture = $fk_facture;

		if ($exists > 0 && $this->id > 0) {
			$sql = "UPDATE ".$this->db->prefix().$this->table_element." SET ";
			$sql .= "channel_type = '".$this->db->escape($this->channel_type)."', ";
			$sql .= "channel_code = '".$this->db->escape($this->channel_code)."', ";
			$sql .= "channel_label = '".$this->db->escape($this->channel_label)."', ";
			$sql .= "customer_name = '".$this->db->escape($this->customer_name)."', ";
			$sql .= "customer_phone = '".$this->db->escape($this->customer_phone)."', ";
			$sql .= "delivery_address = '".$this->db->escape($this->delivery_address)."', ";
			$sql .= "delivery_driver = '".$this->db->escape($this->delivery_driver)."', ";
			$sql .= "delivery_notes = '".$this->db->escape($this->delivery_notes)."'";
			$sql .= " WHERE rowid = ".((int) $this->id);

			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			return $this->id;
		}

		$sql = "INSERT INTO ".$this->db->prefix().$this->table_element." (";
		$sql .= "entity, fk_facture, channel_type, channel_code, channel_label,";
		$sql .= " customer_name, customer_phone, delivery_address, delivery_driver, delivery_notes";
		$sql .= ") VALUES (";
		$sql .= ((int) $this->entity).", ";
		$sql .= ((int) $this->fk_facture).", ";
		$sql .= "'".$this->db->escape($this->channel_type)."', ";
		$sql .= "'".$this->db->escape($this->channel_code)."', ";
		$sql .= "'".$this->db->escape($this->channel_label)."', ";
		$sql .= "'".$this->db->escape($this->customer_name)."', ";
		$sql .= "'".$this->db->escape($this->customer_phone)."', ";
		$sql .= "'".$this->db->escape($this->delivery_address)."', ";
		$sql .= "'".$this->db->escape($this->delivery_driver)."', ";
		$sql .= "'".$this->db->escape($this->delivery_notes)."'";
		$sql .= ")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$this->id = (int) $this->db->last_insert_id($this->db->prefix().$this->table_element);
		return $this->id;
	}
}
