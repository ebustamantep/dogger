<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/class/doggermodifier.class.php
 * \ingroup dogger
 * \brief   CRUD and lookup class for Dogger product modifiers (e.g. Sin cebolla, Sin salsa)
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Class DoggerModifier
 */
class DoggerModifier extends CommonObject
{
	/** @var string */
	public $element = 'doggermodifier';

	/** @var string */
	public $table_element = 'dogger_modifier';

	/** @var int */
	public $id = 0;

	/** @var int */
	public $entity = 1;

	/** @var string */
	public $code = '';

	/** @var string */
	public $label = '';

	/** @var int|null */
	public $fk_categorie = null;

	/** @var int */
	public $position = 10;

	/** @var int */
	public $active = 1;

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
	 * Create modifier in database
	 *
	 * @param User $user User creating record
	 * @return int <0 if KO, >0 if OK (rowid)
	 */
	public function create($user)
	{
		global $conf;

		$this->entity = (!empty($this->entity) ? (int) $this->entity : (int) $conf->entity);
		$this->code = strtoupper(trim((string) $this->code));
		$this->label = trim((string) $this->label);
		$this->position = (int) $this->position;
		$this->active = (int) $this->active;
		$fkCatSql = (!empty($this->fk_categorie) && (int) $this->fk_categorie > 0) ? (string) ((int) $this->fk_categorie) : 'NULL';

		$sql = "INSERT INTO ".$this->db->prefix().$this->table_element." (";
		$sql .= "entity, code, label, fk_categorie, position, active";
		$sql .= ") VALUES (";
		$sql .= ((int) $this->entity).", ";
		$sql .= "'".$this->db->escape($this->code)."', ";
		$sql .= "'".$this->db->escape($this->label)."', ";
		$sql .= $fkCatSql.", ";
		$sql .= ((int) $this->position).", ";
		$sql .= ((int) $this->active);
		$sql .= ")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$this->id = (int) $this->db->last_insert_id($this->db->prefix().$this->table_element);
		return $this->id;
	}

	/**
	 * Fetch modifier by rowid or code
	 *
	 * @param int    $id   Rowid
	 * @param string $code Code
	 * @return int <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetch($id, $code = '')
	{
		global $conf;

		$sql = "SELECT rowid, entity, code, label, fk_categorie, position, active";
		$sql .= " FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE entity IN (".getEntity('dogger').", ".((int) $conf->entity).")";
		if ($id > 0) {
			$sql .= " AND rowid = ".((int) $id);
		} elseif ($code !== '') {
			$sql .= " AND code = '".$this->db->escape(strtoupper(trim($code)))."'";
		} else {
			return 0;
		}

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
		$this->code = (string) $obj->code;
		$this->label = (string) $obj->label;
		$this->fk_categorie = ($obj->fk_categorie !== null && (int) $obj->fk_categorie > 0) ? (int) $obj->fk_categorie : null;
		$this->position = (int) $obj->position;
		$this->active = (int) $obj->active;

		return 1;
	}

	/**
	 * Update modifier in database
	 *
	 * @param User $user User updating record
	 * @return int <0 if KO, >0 if OK
	 */
	public function update($user)
	{
		$this->code = strtoupper(trim((string) $this->code));
		$this->label = trim((string) $this->label);
		$fkCatSql = (!empty($this->fk_categorie) && (int) $this->fk_categorie > 0) ? (string) ((int) $this->fk_categorie) : 'NULL';

		$sql = "UPDATE ".$this->db->prefix().$this->table_element." SET ";
		$sql .= "code = '".$this->db->escape($this->code)."', ";
		$sql .= "label = '".$this->db->escape($this->label)."', ";
		$sql .= "fk_categorie = ".$fkCatSql.", ";
		$sql .= "position = ".((int) $this->position).", ";
		$sql .= "active = ".((int) $this->active);
		$sql .= " WHERE rowid = ".((int) $this->id);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Delete modifier from database
	 *
	 * @param User $user User deleting record
	 * @return int <0 if KO, >0 if OK
	 */
	public function delete($user)
	{
		$sql = "DELETE FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE rowid = ".((int) $this->id);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Fetch all active modifiers (optionally matching a category or global NULL category)
	 *
	 * @param int|int[] $fk_categorie Category ID or array of category IDs (0 = all active modifiers)
	 * @param bool      $includeInactive Include inactive modifiers (for admin table)
	 * @return array<int,DoggerModifier>
	 */
	public function fetchAllActive($fk_categorie = 0, $includeInactive = false)
	{
		global $conf;

		$list = array();
		$sql = "SELECT rowid, entity, code, label, fk_categorie, position, active";
		$sql .= " FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE entity = ".((int) $conf->entity);
		if (!$includeInactive) {
			$sql .= " AND active = 1";
		}

		if (is_array($fk_categorie) && !empty($fk_categorie)) {
			$catIds = array_filter(array_map('intval', $fk_categorie));
			if (!empty($catIds)) {
				$sql .= " AND (fk_categorie IS NULL OR fk_categorie = 0 OR fk_categorie IN (".implode(',', $catIds)."))";
			}
		} elseif (is_numeric($fk_categorie) && (int) $fk_categorie > 0) {
			$sql .= " AND (fk_categorie IS NULL OR fk_categorie = 0 OR fk_categorie = ".((int) $fk_categorie).")";
		}

		$sql .= " ORDER BY position ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return $list;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			$item = new DoggerModifier($this->db);
			$item->id = (int) $obj->rowid;
			$item->entity = (int) $obj->entity;
			$item->code = (string) $obj->code;
			$item->label = (string) $obj->label;
			$item->fk_categorie = ($obj->fk_categorie !== null && (int) $obj->fk_categorie > 0) ? (int) $obj->fk_categorie : null;
			$item->position = (int) $obj->position;
			$item->active = (int) $obj->active;
			$list[] = $item;
		}

		return $list;
	}
}
