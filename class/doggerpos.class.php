<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/class/doggerpos.class.php
 * \ingroup dogger
 * \brief   POS business logic for Dogger: channel status, hybrid product customization, line splitting, extras sub-lines, and delivery metadata
 */

require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/dogger/lib/dogger.lib.php');
dol_include_once('/dogger/class/doggermodifier.class.php');
dol_include_once('/dogger/class/doggerordermeta.class.php');

/**
 * Class DoggerPos
 */
class DoggerPos
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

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
	 * Return status of all configured POS places (Mesa 1..N, Ocasional 1..M, Delivery 1..K)
	 *
	 * @param int $terminal TakePOS terminal number
	 * @return array<int,array<string,mixed>>
	 */
	public function getPlacesStatus($terminal = 1)
	{
		global $conf;

		$terminal = max(1, (int) $terminal);
		$places = dogger_get_places_config($this->db);

		$prefix = '(PROV-POS'.$terminal.'-';
		$draftsByCode = array();
		$invoiceIds = array();

		$sql = "SELECT f.rowid, f.ref, f.total_ttc, f.multicurrency_total_ttc, f.multicurrency_code";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " WHERE f.fk_statut = 0";
		$sql .= " AND f.entity IN (".getEntity('invoice').", ".((int) $conf->entity).")";
		$sql .= " AND f.ref LIKE '".$this->db->escape($this->db->escapeforlike($prefix))."%)'";

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$ref = (string) $obj->ref;
				$code = substr($ref, strlen($prefix), -1);
				$parsed = DoggerOrderMeta::parsePlaceCode($code);
				$normCode = $parsed['channel_code'];
				$invId = (int) $obj->rowid;
				$invoiceIds[] = $invId;
				$draftsByCode[$normCode] = array(
					'invoice_id' => $invId,
					'raw_place' => $code,
					'total_ttc' => (float) $obj->total_ttc,
					'multicurrency_total_ttc' => (float) $obj->multicurrency_total_ttc,
					'multicurrency_code' => (string) $obj->multicurrency_code,
					'lines_count' => 0,
					'unsent_kitchen_count' => 0,
					'meta' => null,
				);
			}
		}

		if (!empty($invoiceIds)) {
			$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);
			$sqlLines = "SELECT fk_facture, fk_parent_line, fk_product, qty, special_code";
			$sqlLines .= " FROM ".$this->db->prefix()."facturedet";
			$sqlLines .= " WHERE fk_facture IN (".implode(',', array_map('intval', $invoiceIds)).")";
			$resLines = $this->db->query($sqlLines);
			$statsByInv = array();
			if ($resLines) {
				while ($l = $this->db->fetch_object($resLines)) {
					$fid = (int) $l->fk_facture;
					if (!isset($statsByInv[$fid])) {
						$statsByInv[$fid] = array('lines_count' => 0, 'unsent' => 0);
					}
					if (empty($l->fk_parent_line)) {
						$statsByInv[$fid]['lines_count'] += (float) $l->qty;
					}
					if ((int) $l->special_code !== 4 && ((int) $l->fk_product !== $deliveryProdId || $deliveryProdId <= 0)) {
						$statsByInv[$fid]['unsent']++;
					}
				}
			}

			$sqlMeta = "SELECT fk_facture, customer_name, customer_phone, delivery_address, delivery_driver, delivery_notes";
			$sqlMeta .= " FROM ".$this->db->prefix()."dogger_order_meta";
			$sqlMeta .= " WHERE fk_facture IN (".implode(',', array_map('intval', $invoiceIds)).")";
			$resMeta = $this->db->query($sqlMeta);
			$metaByInv = array();
			if ($resMeta) {
				while ($m = $this->db->fetch_object($resMeta)) {
					$metaByInv[(int) $m->fk_facture] = array(
						'customer_name' => (string) $m->customer_name,
						'customer_phone' => (string) $m->customer_phone,
						'delivery_address' => (string) $m->delivery_address,
						'delivery_driver' => (string) $m->delivery_driver,
						'delivery_notes' => (string) $m->delivery_notes,
					);
				}
			}

			foreach ($draftsByCode as $c => &$d) {
				$fid = $d['invoice_id'];
				if (isset($statsByInv[$fid])) {
					$d['lines_count'] = $statsByInv[$fid]['lines_count'];
					$d['unsent_kitchen_count'] = $statsByInv[$fid]['unsent'];
				}
				if (isset($metaByInv[$fid])) {
					$d['meta'] = $metaByInv[$fid];
				}
			}
			unset($d);
		}

		foreach ($places as &$p) {
			$code = $p['code'];
			if (isset($draftsByCode[$code]) && ($draftsByCode[$code]['lines_count'] > 0 || !empty($draftsByCode[$code]['meta']['customer_name']))) {
				$p['occupied'] = true;
				$p['invoice_id'] = $draftsByCode[$code]['invoice_id'];
				$p['total_ttc'] = $draftsByCode[$code]['total_ttc'];
				$p['multicurrency_total_ttc'] = $draftsByCode[$code]['multicurrency_total_ttc'];
				$p['multicurrency_code'] = $draftsByCode[$code]['multicurrency_code'];
				$p['lines_count'] = $draftsByCode[$code]['lines_count'];
				$p['unsent_kitchen_count'] = $draftsByCode[$code]['unsent_kitchen_count'];
				$p['meta'] = $draftsByCode[$code]['meta'];
			} else {
				$p['occupied'] = false;
				$p['invoice_id'] = isset($draftsByCode[$code]) ? $draftsByCode[$code]['invoice_id'] : 0;
				$p['total_ttc'] = 0.0;
				$p['multicurrency_total_ttc'] = 0.0;
				$p['multicurrency_code'] = '';
				$p['lines_count'] = 0;
				$p['unsent_kitchen_count'] = 0;
				$p['meta'] = isset($draftsByCode[$code]) ? $draftsByCode[$code]['meta'] : null;
			}
		}
		unset($p);

		return $places;
	}

	/**
	 * Fetch or create a draft POS invoice for ($place, $terminal)
	 *
	 * @param string $place    Place code (e.g. M1, OC1, DL1)
	 * @param int    $terminal Terminal number
	 * @param User   $user     User
	 * @return Facture|null
	 */
	public function getOrCreateDraftInvoice($place, $terminal, $user)
	{
		global $conf;

		$terminal = max(1, (int) $terminal);
		$place = trim((string) $place);
		if ($place === '' || $place === '0') {
			$place = 'M1';
		}

		$ref = '(PROV-POS'.$terminal.'-'.$place.')';
		$invoice = new Facture($this->db);
		if ($invoice->fetch(0, $ref) > 0) {
			$meta = new DoggerOrderMeta($this->db);
			$meta->upsertForInvoice($invoice->id, array('place' => $place));
			return $invoice;
		}

		$socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$terminal);
		if ($socid <= 0) {
			$socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY1');
		}
		if ($socid <= 0) {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."societe WHERE client IN (1, 3) AND entity IN (".getEntity('societe').", ".((int) $conf->entity).") ORDER BY rowid ASC LIMIT 1";
			$res = $this->db->query($sql);
			if ($res && ($o = $this->db->fetch_object($res))) {
				$socid = (int) $o->rowid;
			}
		}
		if ($socid <= 0) {
			$this->error = 'No default POS customer configured';
			return null;
		}

		$invoice = new Facture($this->db);
		$invoice->socid = $socid;
		$invoice->date = dol_now();
		$invoice->module_source = 'takepos';
		$invoice->pos_source = (string) $terminal;
		$invoice->entity = !empty($_SESSION["takeposinvoiceentity"]) ? (int) $_SESSION["takeposinvoiceentity"] : (int) $conf->entity;

		if (isModEnabled('multicurrency') && !empty($_SESSION["takeposcustomercurrency"])) {
			$invoice->multicurrency_code = $_SESSION["takeposcustomercurrency"];
		}

		$this->db->begin();
		$placeid = $invoice->create($user);
		if ($placeid <= 0) {
			$this->error = $invoice->error;
			$this->db->rollback();
			return null;
		}

		$sql = "UPDATE ".$this->db->prefix()."facture SET ref = '".$this->db->escape($ref)."' WHERE rowid = ".((int) $placeid);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return null;
		}
		$this->db->commit();

		$invoice->fetch($placeid);

		$meta = new DoggerOrderMeta($this->db);
		$meta->upsertForInvoice($invoice->id, array('place' => $place));

		return $invoice;
	}

	/**
	 * Return modifiers, paid extras, and current line state for the customization modal
	 *
	 * @param int $fk_product Product ID
	 * @param int $fk_line    Optional existing invoice line ID
	 * @param int $fk_facture Optional existing invoice ID
	 * @return array<string,mixed>
	 */
	public function getProductCustomizationOptions($fk_product, $fk_line = 0, $fk_facture = 0)
	{
		$fk_product = (int) $fk_product;
		$fk_line = (int) $fk_line;
		$fk_facture = (int) $fk_facture;

		$prod = new Product($this->db);
		if ($fk_product > 0) {
			$prod->fetch($fk_product);
		}

		$cat = new Categorie($this->db);
		$prodCats = ($fk_product > 0) ? $cat->containing($fk_product, Categorie::TYPE_PRODUCT, 'id') : array();
		if (!is_array($prodCats)) {
			$prodCats = array();
		}

		// Check if product is in a drink-only category (no paid food extras like bacon on a juice unless allowed)
		$modFinder = new DoggerModifier($this->db);
		$modObjects = $modFinder->fetchAllActive($prodCats, false);
		$modifiers = array();
		foreach ($modObjects as $m) {
			$modifiers[] = array(
				'id' => (int) $m->id,
				'code' => (string) $m->code,
				'label' => (string) $m->label,
				'fk_categorie' => $m->fk_categorie,
			);
		}

		$extras = dogger_get_extras_products($this->db);

		$selectedModifiers = array();
		$customNote = '';
		$selectedExtras = array();
		$lineQty = 1.0;

		if ($fk_line > 0 && $fk_facture > 0) {
			$inv = new Facture($this->db);
			if ($inv->fetch($fk_facture) > 0) {
				$parentLine = null;
				foreach ($inv->lines as $l) {
					if ((int) $l->id === $fk_line) {
						$parentLine = $l;
						break;
					}
				}
				if ($parentLine) {
					$lineQty = (float) $parentLine->qty;
					if ($fk_product <= 0 && (int) $parentLine->fk_product > 0) {
						$fk_product = (int) $parentLine->fk_product;
						$prod->fetch($fk_product);
					}
					$effNotes = self::getEffectiveLineNotes($parentLine);
					$parsed = self::parseLineNotes($effNotes, $modifiers);
					$selectedModifiers = $parsed['modifiers'];
					$customNote = $parsed['note'];

					// Read child lines (fk_parent_line == $fk_line)
					$parentDivisor = ($lineQty > 0 ? $lineQty : 1.0);
					foreach ($inv->lines as $child) {
						if ((int) $child->fk_parent_line === $fk_line && (int) $child->fk_product > 0) {
							$perUnitQty = max(1, (int) round((float) $child->qty / $parentDivisor));
							$selectedExtras[(int) $child->fk_product] = $perUnitQty;
						}
					}
				}
			}
		}

		return array(
			'product_id' => (int) $prod->id,
			'product_ref' => (string) $prod->ref,
			'product_label' => (string) $prod->label,
			'price_ttc' => (float) $prod->price_ttc,
			'line_id' => $fk_line,
			'line_qty' => $lineQty,
			'modifiers' => $modifiers,
			'selected_modifiers' => $selectedModifiers,
			'note' => $customNote,
			'extras' => $extras,
			'selected_extras' => $selectedExtras,
		);
	}

	/**
	 * Extract effective kitchen/customization notes from a FactureLigne, ignoring
	 * the product's default catalog description ($line->product_desc) or product label.
	 *
	 * @param FactureLigne $line Invoice line
	 * @return string
	 */
	public static function getEffectiveLineNotes($line)
	{
		if (!is_object($line)) {
			return '';
		}
		$notes = trim(dol_string_nohtmltag((string) $line->desc));
		$prodLabel = trim(dol_string_nohtmltag((string) ($line->product_label ?? '')));
		$prodDesc = trim(dol_string_nohtmltag((string) ($line->product_desc ?? '')));

		if ($notes !== '' && ($notes === $prodLabel || ($prodDesc !== '' && $notes === $prodDesc))) {
			$notes = '';
		}
		if ($notes === '' && !empty($line->array_options['options_order_notes'])) {
			$optNotes = trim(dol_string_nohtmltag((string) $line->array_options['options_order_notes']));
			if ($optNotes !== $prodLabel && ($prodDesc === '' || $optNotes !== $prodDesc)) {
				$notes = $optNotes;
			}
		}
		return $notes;
	}

	/**
	 * Format exclusions and free-text note into a clean uppercase string for line description
	 *
	 * @param string[] $modifiers Array of modifier labels
	 * @param string   $note      Free text note
	 * @return string
	 */
	public static function formatLineNotes($modifiers, $note)
	{
		$cleanMods = array();
		if (is_array($modifiers)) {
			foreach ($modifiers as $m) {
				$t = strtoupper(trim(dol_string_nohtmltag((string) $m)));
				if ($t !== '') {
					$cleanMods[$t] = $t;
				}
			}
		}

		$parts = array();
		if (!empty($cleanMods)) {
			$parts[] = implode(', ', array_values($cleanMods));
		}

		$cleanNote = trim(dol_string_nohtmltag((string) $note));
		if ($cleanNote !== '') {
			$parts[] = 'Nota: '.$cleanNote;
		}

		return implode(' | ', $parts);
	}

	/**
	 * Parse a line description back into selected modifier labels and free note
	 *
	 * @param string                    $desc      Line description
	 * @param array<int,array<string,mixed>> $available Available modifiers
	 * @return array{modifiers:string[],note:string}
	 */
	public static function parseLineNotes($desc, $available = array())
	{
		$desc = trim(dol_string_nohtmltag((string) $desc));
		if ($desc === '') {
			return array('modifiers' => array(), 'note' => '');
		}

		$knownUpper = array();
		foreach ($available as $m) {
			$lbl = (string) $m['label'];
			$knownUpper[strtoupper($lbl)] = $lbl;
		}

		$selected = array();
		$note = '';

		$blocks = explode('|', $desc);
		foreach ($blocks as $block) {
			$b = trim($block);
			if (stripos($b, 'Nota:') === 0) {
				$note = trim(substr($b, 5));
				continue;
			}
			$tokens = explode(',', $b);
			foreach ($tokens as $tok) {
				$t = trim($tok);
				if ($t === '') {
					continue;
				}
				$u = strtoupper($t);
				if (isset($knownUpper[$u])) {
					$selected[] = $knownUpper[$u];
				} else {
					$selected[] = $t;
				}
			}
		}

		return array(
			'modifiers' => array_values(array_unique($selected)),
			'note' => $note,
		);
	}

	/**
	 * Save customization on a new or existing invoice line, splitting if qty > 1 and applyMode === 'split_one',
	 * and synchronizing paid extras as child lines (fk_parent_line).
	 *
	 * @param Facture           $invoice   Draft invoice
	 * @param int               $idproduct Product ID
	 * @param int               $idline    Existing line ID (0 to create new line)
	 * @param string[]          $modifiers Selected modifier labels
	 * @param string            $note      Free text note
	 * @param array<int,int>    $extrasQty Map of extra product ID => qty per unit
	 * @param string            $applyMode 'split_one' or 'all'
	 * @param User              $user      User
	 * @return array{result:int,lineid:int,error:string}
	 */
	public function saveLineCustomization($invoice, $idproduct, $idline, $modifiers, $note, $extrasQty, $applyMode, $user)
	{
		global $mysoc;

		if (!is_object($invoice) || empty($invoice->id) || (int) $invoice->status !== Facture::STATUS_DRAFT) {
			return array('result' => -1, 'lineid' => 0, 'error' => 'Invalid or non-draft invoice');
		}

		$invoice->fetch($invoice->id);
		$invoice->fetch_thirdparty();
		$customer = $invoice->thirdparty;
		if (!is_object($customer) || empty($customer->id)) {
			$customer = new Societe($this->db);
			$customer->fetch($invoice->socid);
		}

		$formattedNotes = self::formatLineNotes($modifiers, $note);
		$idline = (int) $idline;
		$idproduct = (int) $idproduct;
		$targetLineId = 0;
		$targetParentQty = 1.0;

		if ($idline > 0) {
			$existingLine = null;
			foreach ($invoice->lines as $l) {
				if ((int) $l->id === $idline) {
					$existingLine = $l;
					break;
				}
			}
			if (!$existingLine) {
				return array('result' => -1, 'lineid' => 0, 'error' => 'Line not found');
			}

			if ($idproduct <= 0) {
				$idproduct = (int) $existingLine->fk_product;
			}

			if ((float) $existingLine->qty > 1.0 && $applyMode === 'split_one') {
				// 1. Reduce original line by 1 unit
				$oldQty = (float) $existingLine->qty;
				$newOrigQty = $oldQty - 1.0;
				$resUpd = $invoice->updateline(
					$existingLine->id,
					$existingLine->desc,
					$existingLine->subprice,
					$newOrigQty,
					$existingLine->remise_percent,
					$existingLine->date_start,
					$existingLine->date_end,
					$existingLine->tva_tx,
					$existingLine->localtax1_tx,
					$existingLine->localtax2_tx,
					'HT',
					$existingLine->info_bits,
					$existingLine->product_type,
					$existingLine->fk_parent_line,
					0,
					$existingLine->fk_fournprice,
					$existingLine->pa_ht,
					$existingLine->label,
					$existingLine->special_code,
					$existingLine->array_options,
					$existingLine->situation_percent,
					$existingLine->fk_unit,
					$existingLine->multicurrency_subprice
				);
				if ($resUpd < 0) {
					return array('result' => -1, 'lineid' => 0, 'error' => $invoice->error);
				}

				// 1b. Scale down any existing child extras attached to the original line proportionally to $newOrigQty
				foreach ($invoice->lines as $child) {
					if ((int) $child->fk_parent_line === (int) $existingLine->id) {
						$perUnit = ((float) $child->qty) / $oldQty;
						$newChildQty = round($perUnit * $newOrigQty, 2);
						if ($newChildQty > 0) {
							$invoice->updateline(
								$child->id,
								$child->desc,
								$child->subprice,
								$newChildQty,
								$child->remise_percent,
								$child->date_start,
								$child->date_end,
								$child->tva_tx,
								$child->localtax1_tx,
								$child->localtax2_tx,
								'HT',
								$child->info_bits,
								$child->product_type,
								$child->fk_parent_line,
								0,
								$child->fk_fournprice,
								$child->pa_ht,
								$child->label,
								$child->special_code,
								$child->array_options,
								$child->situation_percent,
								$child->fk_unit,
								$child->multicurrency_subprice
							);
						} else {
							$invoice->deleteLine((int) $child->id);
						}
					}
				}

				// 2. Create a separate 1-unit line for the customized unit
				$prod = new Product($this->db);
				$prod->fetch($idproduct);
				$dataprice = $prod->getSellPrice($mysoc, $customer, 0);
				$price_base_type = empty($dataprice['price_base_type']) ? 'HT' : $dataprice['price_base_type'];
				$array_options = array();

				$targetLineId = $invoice->addline(
					$formattedNotes,
					$dataprice['pu_ht'],
					1,
					$dataprice['tva_tx'],
					get_localtax($dataprice['tva_tx'], 1, $customer, $mysoc, (int) $dataprice['tva_npr']),
					get_localtax($dataprice['tva_tx'], 2, $customer, $mysoc, (int) $dataprice['tva_npr']),
					$prod->id,
					(float) $customer->remise_percent,
					'',
					0,
					0,
					0,
					0,
					$price_base_type,
					$dataprice['pu_ttc'],
					$prod->type,
					-1,
					0,
					'',
					0,
					0,
					null,
					'',
					'',
					$array_options,
					100,
					0,
					$prod->fk_unit
				);
				if ($targetLineId <= 0) {
					return array('result' => -1, 'lineid' => 0, 'error' => $invoice->error);
				}
				$targetParentQty = 1.0;
			} else {
				// Update existing line in place and clear its old child extras
				$targetLineId = (int) $existingLine->id;
				$targetParentQty = (float) $existingLine->qty;
				$array_options = is_array($existingLine->array_options) ? $existingLine->array_options : array();
				unset($array_options['options_order_notes']);

				$resUpd = $invoice->updateline(
					$existingLine->id,
					$formattedNotes,
					$existingLine->subprice,
					$existingLine->qty,
					$existingLine->remise_percent,
					$existingLine->date_start,
					$existingLine->date_end,
					$existingLine->tva_tx,
					$existingLine->localtax1_tx,
					$existingLine->localtax2_tx,
					'HT',
					$existingLine->info_bits,
					$existingLine->product_type,
					$existingLine->fk_parent_line,
					0,
					$existingLine->fk_fournprice,
					$existingLine->pa_ht,
					$existingLine->label,
					0, // Reset special_code to 0 so kitchen reprints modified item
					$array_options,
					$existingLine->situation_percent,
					$existingLine->fk_unit,
					$existingLine->multicurrency_subprice
				);
				if ($resUpd < 0) {
					return array('result' => -1, 'lineid' => 0, 'error' => $invoice->error);
				}

				// Remove existing child lines attached to this parent line
				foreach ($invoice->lines as $child) {
					if ((int) $child->fk_parent_line === $targetLineId) {
						$invoice->deleteLine((int) $child->id);
					}
				}
			}
		} else {
			// Adding a brand new pre-customized product line
			$prod = new Product($this->db);
			if ($prod->fetch($idproduct) <= 0) {
				return array('result' => -1, 'lineid' => 0, 'error' => 'Product not found');
			}
			$dataprice = $prod->getSellPrice($mysoc, $customer, 0);
			$price_base_type = empty($dataprice['price_base_type']) ? 'HT' : $dataprice['price_base_type'];
			$array_options = array();

			$targetLineId = $invoice->addline(
				$formattedNotes,
				$dataprice['pu_ht'],
				1,
				$dataprice['tva_tx'],
				get_localtax($dataprice['tva_tx'], 1, $customer, $mysoc, (int) $dataprice['tva_npr']),
				get_localtax($dataprice['tva_tx'], 2, $customer, $mysoc, (int) $dataprice['tva_npr']),
				$prod->id,
				(float) $customer->remise_percent,
				'',
				0,
				0,
				0,
				0,
				$price_base_type,
				$dataprice['pu_ttc'],
				$prod->type,
				-1,
				0,
				'',
				0,
				0,
				null,
				'',
				'',
				$array_options,
				100,
				0,
				$prod->fk_unit
			);
			if ($targetLineId <= 0) {
				return array('result' => -1, 'lineid' => 0, 'error' => $invoice->error);
			}
			$targetParentQty = 1.0;
		}

		// Sync child extras (fk_parent_line = $targetLineId)
		if (is_array($extrasQty) && $targetLineId > 0) {
			foreach ($extrasQty as $extraProdId => $eQty) {
				$extraProdId = (int) $extraProdId;
				$eQty = (int) $eQty;
				if ($extraProdId <= 0 || $eQty <= 0) {
					continue;
				}
				$extraProd = new Product($this->db);
				if ($extraProd->fetch($extraProdId) <= 0) {
					continue;
				}
				$epPrice = $extraProd->getSellPrice($mysoc, $customer, 0);
				$epBase = empty($epPrice['price_base_type']) ? 'HT' : $epPrice['price_base_type'];
				$totalExtraQty = (float) ($eQty * max(1.0, $targetParentQty));

				$invoice->addline(
					'',
					$epPrice['pu_ht'],
					$totalExtraQty,
					$epPrice['tva_tx'],
					get_localtax($epPrice['tva_tx'], 1, $customer, $mysoc, (int) $epPrice['tva_npr']),
					get_localtax($epPrice['tva_tx'], 2, $customer, $mysoc, (int) $epPrice['tva_npr']),
					$extraProd->id,
					(float) $customer->remise_percent,
					'',
					0,
					0,
					0,
					0,
					$epBase,
					$epPrice['pu_ttc'],
					$extraProd->type,
					-1,
					0,
					'',
					0,
					$targetLineId,
					null,
					'',
					'',
					array(),
					100,
					0,
					$extraProd->fk_unit
				);
			}
		}

		$invoice->fetch($invoice->id);
		if (isModEnabled('multicurrency') && (float) $invoice->multicurrency_tx > 0) {
			$invoice->setMulticurrencyRate((float) $invoice->multicurrency_tx, 2);
		}
		$invoice->update_price(1);
		$invoice->fetch($invoice->id);

		return array(
			'result' => 1,
			'lineid' => (int) $targetLineId,
			'error' => '',
		);
	}

	/**
	 * Save delivery metadata and optional delivery fee service line for an order
	 *
	 * @param string               $place       Place code (e.g. DL1)
	 * @param int                  $terminal    Terminal number
	 * @param array<string,string> $meta        Metadata fields
	 * @param float                $deliveryFee Fee amount in main currency
	 * @param bool                 $applyFee    Whether to add/update/remove the delivery service line
	 * @param User                 $user        User
	 * @return array{result:int,invoiceid:int,error:string}
	 */
	public function saveDeliveryMeta($place, $terminal, $meta, $deliveryFee, $applyFee, $user)
	{
		global $mysoc;

		$invoice = $this->getOrCreateDraftInvoice($place, $terminal, $user);
		if (!is_object($invoice) || empty($invoice->id)) {
			return array('result' => -1, 'invoiceid' => 0, 'error' => $this->error);
		}

		$meta['place'] = $place;
		$metaObj = new DoggerOrderMeta($this->db);
		$resMeta = $metaObj->upsertForInvoice($invoice->id, $meta);
		if ($resMeta < 0) {
			return array('result' => -1, 'invoiceid' => $invoice->id, 'error' => $metaObj->error);
		}

		if ($applyFee) {
			$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);
			if ($deliveryProdId > 0) {
				$invoice->fetch($invoice->id);
				$existingFeeLine = null;
				foreach ($invoice->lines as $l) {
					if ((int) $l->fk_product === $deliveryProdId) {
						$existingFeeLine = $l;
						break;
					}
				}

				if ($deliveryFee <= 0) {
					if ($existingFeeLine) {
						$invoice->deleteLine((int) $existingFeeLine->id);
					}
				} else {
					$dlvProd = new Product($this->db);
					if ($dlvProd->fetch($deliveryProdId) > 0) {
						$invoice->fetch_thirdparty();
						$customer = $invoice->thirdparty;
						$tva_tx = (float) $dlvProd->tva_tx;
						$pu_ht = $deliveryFee / (1 + ($tva_tx / 100));
						$pu_ttc = $deliveryFee;
						$desc = (!empty($meta['delivery_address']) ? 'Destino: '.$meta['delivery_address'] : '');

						if ($existingFeeLine) {
							$mcSubprice = ((float) $invoice->multicurrency_tx > 0) ? ($pu_ht * (float) $invoice->multicurrency_tx) : 0;
							$invoice->updateline(
								$existingFeeLine->id,
								$desc,
								$pu_ht,
								1,
								0,
								$existingFeeLine->date_start,
								$existingFeeLine->date_end,
								$tva_tx,
								0,
								0,
								'HT',
								0,
								$dlvProd->type,
								0,
								0,
								null,
								'',
								$dlvProd->label,
								4, // special_code = 4 so delivery fee does not trigger kitchen food printing
								array(),
								100,
								$dlvProd->fk_unit,
								$mcSubprice
							);
						} else {
							$invoice->addline(
								$desc,
								$pu_ht,
								1,
								$tva_tx,
								0,
								0,
								$dlvProd->id,
								0,
								'',
								0,
								0,
								0,
								0,
								'TTC',
								$pu_ttc,
								$dlvProd->type,
								-1,
								4, // special_code = 4
								'',
								0,
								0,
								null,
								'',
								$dlvProd->label
							);
						}
					}
				}
				$invoice->fetch($invoice->id);
				if (isModEnabled('multicurrency') && (float) $invoice->multicurrency_tx > 0) {
					$invoice->setMulticurrencyRate((float) $invoice->multicurrency_tx, 2);
				}
				$invoice->update_price(1);
			}
		}

		return array(
			'result' => 1,
			'invoiceid' => (int) $invoice->id,
			'error' => '',
		);
	}
}
