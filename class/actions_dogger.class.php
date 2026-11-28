<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/class/actions_dogger.class.php
 * \ingroup dogger
 * \brief   TakePOS hooks for Dogger fast-food POS: channel bar, hybrid customization,
 *          kitchen thermal comanda, delivery details, and POSPlus receipt enhancement.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
dol_include_once('/dogger/lib/dogger.lib.php');
dol_include_once('/dogger/class/doggerordermeta.class.php');
dol_include_once('/dogger/class/doggerpos.class.php');

/**
 * Class ActionsDogger
 */
class ActionsDogger extends CommonHookActions
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var mixed[] */
	public $results = array();

	/** @var ?string */
	public $resprints = '';

	/**
	 * @var int Priority 60 so ActionsDogger always executes after ActionsPosplus (priority 50)
	 */
	public $priority = 60;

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
	 * actionButtons. Appends "Comanda Cocina" and "Datos Delivery" buttons to TakePOS action bar
	 * while preserving any replacement array returned by POSPlus when POSPLUS_CASHCOUNT is enabled.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0 to append or 1 to replace
	 */
	public function actionButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$langs->load('dogger@dogger');

		$doggerButtons = array(
			array(
				'title' => '<span class="fa fa-utensils paddingrightonly"></span><div class="trunc">'.$langs->trans("DoggerKitchenOrder").'</div>',
				'action' => "DoggerPrintKitchenOrder('new');",
			),
			array(
				'title' => '<span class="fa fa-motorcycle paddingrightonly"></span><div class="trunc">'.$langs->trans("DoggerDeliveryData").'</div>',
				'action' => "DoggerOpenDeliveryModal();",
			),
		);

		// HookManager::executeHooks merges $this->results via array_merge_recursive when returning 0,
		// whether ActionsPosplus returned 0 (POSPLUS_CASHCOUNT = 0) or 1 (POSPLUS_CASHCOUNT = 1).
		$this->results = array($doggerButtons);
		return 0;
	}

	/**
	 * addHtmlHeader. Injects Dogger CSS, configuration JSON, and JS on the TakePOS frontend.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs;

		$this->resprints = '';

		$script = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '';
		if (strpos($script, '/takepos/index.php') === false) {
			return 0;
		}

		$langs->load('dogger@dogger');

		$presetsRaw = getDolGlobalString('DOGGER_DELIVERY_FEES_PRESETS', '0,1,2,3');
		$feePresets = array();
		foreach (explode(',', $presetsRaw) as $p) {
			$val = trim($p);
			if ($val !== '' && is_numeric($val)) {
				$feePresets[] = (float) $val;
			}
		}

		$cfg = array(
			'ajaxUrl' => dol_buildpath('/dogger/ajax/dogger_ajax.php', 1),
			'kitchenUrl' => dol_buildpath('/dogger/kitchen_receipt.php', 1),
			'invoiceUrl' => DOL_URL_ROOT.'/takepos/invoice.php',
			'token' => currentToken(),
			'currency' => $conf->currency,
			'currencySymbol' => $langs->getCurrencySymbol($conf->currency),
			'places' => dogger_get_places_config($this->db),
			'customizableCategoryIds' => dogger_get_customizable_category_ids($this->db),
			'customizableProductIds' => dogger_get_customizable_product_ids($this->db),
			'extrasCategoryId' => getDolGlobalInt('DOGGER_EXTRAS_CATEGORY_ID', 0),
			'deliveryProductId' => getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0),
			'deliveryFeePresets' => $feePresets,
			'kitchenMode' => getDolGlobalString('DOGGER_KITCHEN_MODE', 'both'),
			'i18n' => array(
				'tables' => $langs->transnoentities('DoggerChannelTables'),
				'ocasional' => $langs->transnoentities('DoggerChannelOcasional'),
				'delivery' => $langs->transnoentities('DoggerChannelDelivery'),
				'customize' => $langs->transnoentities('DoggerCustomize'),
				'customizeTitle' => $langs->transnoentities('DoggerCustomizeTitle'),
				'exclusionsTitle' => $langs->transnoentities('DoggerExclusionsTitle'),
				'extrasTitle' => $langs->transnoentities('DoggerExtrasTitle'),
				'notePlaceholder' => $langs->transnoentities('DoggerCustomNotePlaceholder'),
				'applyToLabel' => $langs->transnoentities('DoggerApplyToLabel'),
				'applySplitOne' => $langs->transnoentities('DoggerApplySplitOne'),
				'applyAllUnits' => $langs->transnoentities('DoggerApplyAllUnits'),
				'saveCustomization' => $langs->transnoentities('DoggerSaveCustomization'),
				'clearSelection' => $langs->transnoentities('DoggerClearSelection'),
				'cancel' => $langs->transnoentities('Cancel'),
				'kitchenOrder' => $langs->transnoentities('DoggerKitchenOrder'),
				'deliveryData' => $langs->transnoentities('DoggerDeliveryData'),
				'deliveryModalTitle' => $langs->transnoentities('DoggerDeliveryModalTitle'),
				'customerName' => $langs->transnoentities('DoggerCustomerName'),
				'customerPhone' => $langs->transnoentities('DoggerCustomerPhone'),
				'deliveryAddress' => $langs->transnoentities('DoggerDeliveryAddress'),
				'deliveryDriver' => $langs->transnoentities('DoggerDeliveryDriver'),
				'deliveryNotes' => $langs->transnoentities('DoggerDeliveryNotes'),
				'deliveryFee' => $langs->transnoentities('DoggerDeliveryFee'),
				'saveDelivery' => $langs->transnoentities('DoggerSaveDelivery'),
				'newSale' => $langs->transnoentities('DoggerNewSale'),
				'confirmClearOrder' => $langs->transnoentities('DoggerConfirmClearOrder'),
				'virtualSentOk' => $langs->transnoentities('DoggerVirtualSentOk'),
				'virtualNoNewItems' => $langs->transnoentities('DoggerVirtualNoNewItems'),
			),
		);

		$cssFile = dol_buildpath('/dogger/css/dogger_pos.css', 0);
		$jsFile = dol_buildpath('/dogger/js/dogger_pos.js', 0);
		$cssv = file_exists($cssFile) ? (int) @filemtime($cssFile) : 1;
		$jsv = file_exists($jsFile) ? (int) @filemtime($jsFile) : 1;
		$jsonflags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

		$this->resprints = '<link rel="stylesheet" type="text/css" href="'.dol_buildpath('/dogger/css/dogger_pos.css', 1).'?v='.$cssv.'">'."\n";
		$this->resprints .= '<script>window.DOGGER_CONFIG = '.json_encode($cfg, $jsonflags).';</script>'."\n";
		$this->resprints .= '<script src="'.dol_buildpath('/dogger/js/dogger_pos.js', 1).'?v='.$jsv.'"></script>'."\n";

		return 0;
	}

	/**
	 * doActions. Syncs channel metadata when an invoice is loaded in takepos/invoice.php
	 * and prevents TAKEPOS_GROUP_SAME_PRODUCT from merging normal taps into already-customized lines.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Invoice object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $conf;

		$contexts = explode(':', isset($parameters['context']) ? $parameters['context'] : '');
		if (!in_array('takeposinvoice', $contexts)) {
			return 0;
		}

		$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 'M1');

		if (is_object($object) && !empty($object->id) && $object->element === 'facture') {
			$meta = new DoggerOrderMeta($this->db);
			$meta->upsertForInvoice($object->id, array('place' => $place));

			// If adding a product normally, do not allow TAKEPOS_GROUP_SAME_PRODUCT to merge into a line that has exclusions or child extras
			if ($action === 'addline' && getDolGlobalString('TAKEPOS_GROUP_SAME_PRODUCT')) {
				$idproduct = GETPOSTINT('idproduct');
				if ($idproduct > 0 && !empty($object->lines)) {
					$hasChildByParent = array();
					foreach ($object->lines as $l) {
						if (!empty($l->fk_parent_line)) {
							$hasChildByParent[(int) $l->fk_parent_line] = true;
						}
					}
					$uncustomizedLines = array();
					$otherLines = array();
					$hasMatchingCustomized = false;

					foreach ($object->lines as $l) {
						if ((int) $l->fk_product === $idproduct && (int) $l->special_code !== 4 && empty($l->fk_parent_line)) {
							$effNotes = DoggerPos::getEffectiveLineNotes($l);
							$hasKids = !empty($hasChildByParent[(int) $l->id]);
							if ($effNotes !== '' || $hasKids) {
								$hasMatchingCustomized = true;
								$otherLines[] = $l;
							} else {
								$uncustomizedLines[] = $l;
							}
						} else {
							$otherLines[] = $l;
						}
					}

					if ($hasMatchingCustomized) {
						if (!empty($uncustomizedLines)) {
							// Place uncustomized line first so native invoice.php merges into the uncustomized line
							$object->lines = array_merge($uncustomizedLines, $otherLines);
						} else {
							// All existing lines of this product are customized: create a new uncustomized line
							$conf->global->TAKEPOS_GROUP_SAME_PRODUCT = 0;
						}
					}
				}
			}
		}

		return 0;
	}

	/**
	 * completeTakePosAddLine. Clears the default product catalog description on newly added
	 * TakePOS invoice lines so only explicit kitchen/customization notes live in facturedet.description.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata ('prod' => Product, 'line' => array)
	 * @param CommonObject        $object      Invoice object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function completeTakePosAddLine($parameters, &$object, &$action, $hookmanager)
	{
		if (empty($parameters['line']) || !is_array($parameters['line'])) {
			return 0;
		}
		$line = $parameters['line'];
		if (!empty($parameters['prod']) && is_object($parameters['prod'])) {
			$prodDesc = trim((string) $parameters['prod']->description);
			if (isset($line['description']) && trim((string) $line['description']) === $prodDesc) {
				$line['description'] = '';
			}
		}
		$this->results = $line;
		return 0;
	}

	/**
	 * completeTakePosInvoiceHeader. Renders the active channel banner (Mesa 1..N / Ocasional / Delivery),
	 * delivery summary card, and quick Comanda / Delivery buttons at the top of the ticket.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Invoice object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function completeTakePosInvoiceHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$this->resprints = '';
		$langs->load('dogger@dogger');

		$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 'M1');
		$parsed = DoggerOrderMeta::parsePlaceCode($place);
		$meta = new DoggerOrderMeta($this->db);

		$unsentCount = 0;
		$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);

		if (is_object($object) && !empty($object->id) && $object->element === 'facture') {
			if ($meta->fetchByInvoice($object->id) <= 0) {
				$meta->upsertForInvoice($object->id, array('place' => $place));
			}
			if (!empty($object->lines)) {
				foreach ($object->lines as $l) {
					if ((int) $l->special_code !== 4 && ((int) $l->fk_product !== $deliveryProdId || $deliveryProdId <= 0)) {
						$unsentCount++;
					}
				}
			}
		}

		$channelType = ($meta->id > 0 && $meta->channel_type !== '') ? $meta->channel_type : $parsed['channel_type'];
		$channelCode = ($meta->id > 0 && $meta->channel_code !== '') ? $meta->channel_code : $parsed['channel_code'];
		$channelLabel = ($meta->id > 0 && $meta->channel_label !== '') ? $meta->channel_label : $parsed['channel_label'];

		$icon = 'fa-chair';
		$badgeClass = 'dogger-badge-mesa';
		if ($channelType === 'OCASIONAL') {
			$icon = 'fa-shopping-bag';
			$badgeClass = 'dogger-badge-ocasional';
		} elseif ($channelType === 'DELIVERY') {
			$icon = 'fa-motorcycle';
			$badgeClass = 'dogger-badge-delivery';
		}

		$deliveryInfoParts = array();
		if ($meta->customer_name !== '') {
			$deliveryInfoParts[] = '👤 '.dol_escape_htmltag($meta->customer_name);
		}
		if ($meta->customer_phone !== '') {
			$deliveryInfoParts[] = '📞 '.dol_escape_htmltag($meta->customer_phone);
		}
		if ($meta->delivery_address !== '') {
			$deliveryInfoParts[] = '📍 '.dol_escape_htmltag(dol_trunc($meta->delivery_address, 36));
		}
		if ($meta->delivery_driver !== '') {
			$deliveryInfoParts[] = '🛵 '.dol_escape_htmltag($meta->delivery_driver);
		}
		$deliverySummaryHtml = implode(' &middot; ', $deliveryInfoParts);

		$bannerHtml = '<div id="dogger-invoice-banner" class="dogger-invoice-banner '.$badgeClass.'" data-place="'.dol_escape_htmltag($channelCode).'" data-type="'.dol_escape_htmltag($channelType).'">';
		$bannerHtml .= '<div class="dogger-banner-main">';
		$bannerHtml .= '<span class="fa '.$icon.'"></span> <strong>'.dol_escape_htmltag(strtoupper($channelLabel)).'</strong>';
		$bannerHtml .= '<div class="dogger-banner-actions">';
		if ($channelType === 'DELIVERY' || $deliverySummaryHtml !== '') {
			$bannerHtml .= '<button type="button" class="dogger-mini-btn dogger-btn-delivery" onclick="event.stopPropagation(); DoggerOpenDeliveryModal();"><span class="fa fa-motorcycle"></span> '.dol_escape_htmltag($langs->trans('DoggerDeliveryData')).'</button>';
		}
		$bannerHtml .= '<button type="button" class="dogger-mini-btn dogger-btn-kitchen'.($unsentCount > 0 ? ' has-unsent' : '').'" onclick="event.stopPropagation(); DoggerPrintKitchenOrder(\'new\');"><span class="fa fa-utensils"></span> '.dol_escape_htmltag($langs->trans('DoggerKitchenOrder')).($unsentCount > 0 ? ' <span class="dogger-unsent-pill">'.$unsentCount.'</span>' : '').'</button>';
		$bannerHtml .= '</div></div>';

		if ($deliverySummaryHtml !== '') {
			$bannerHtml .= '<div class="dogger-banner-delivery-details" onclick="event.stopPropagation(); DoggerOpenDeliveryModal();">'.$deliverySummaryHtml.'</div>';
		} elseif ($channelType === 'DELIVERY') {
			$bannerHtml .= '<div class="dogger-banner-delivery-prompt" onclick="event.stopPropagation(); DoggerOpenDeliveryModal();"><span class="fa fa-exclamation-circle"></span> Toque aquí para registrar Cliente, Dirección, Motorizado y Tarifa de Delivery</div>';
		}
		$bannerHtml .= '</div>';

		$jsonflags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$this->resprints = '<script>
	$(document).ready(function() {
		var bannerHtml = '.json_encode($bannerHtml, $jsonflags).';
		var firstCell = $("table.postablelines tr.liste_titre td.linecoldescription").first();
		if (firstCell.length) {
			// Remove any previous Dogger banner AND any native TakePOS Place / Floor elements inside the description header cell
			firstCell.find("#dogger-invoice-banner, .dogger-invoice-banner").remove();
			firstCell.contents().filter(function() {
				return this.nodeType === 3 || (this.nodeType === 1 && this.tagName !== "INPUT");
			}).remove();
			firstCell.prepend(bannerHtml);
		}
		if (typeof window.doggerRefreshPlacesStatus === "function") {
			window.doggerRefreshPlacesStatus();
		}
	});
	</script>';

		return 0;
	}

	/**
	 * completeTakePosInvoiceLine. Enhances parent invoice lines in #poslines with visible
	 * customization tags (e.g. SIN CEBOLLA, SIN SALSA), kitchen status badge, and the
	 * "Personalizar" button.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata ('line' => FactureLigne)
	 * @param CommonObject        $object      Invoice object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function completeTakePosInvoiceLine($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$this->resprints = '';
		if (empty($parameters['line']) || !is_object($parameters['line'])) {
			return 0;
		}

		$langs->load('dogger@dogger');
		$line = $parameters['line'];
		$lineId = (int) $line->id;
		$prodId = (int) $line->fk_product;
		$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);

		if ($prodId <= 0 || ($deliveryProdId > 0 && $prodId === $deliveryProdId)) {
			return 0;
		}

		$notes = DoggerPos::getEffectiveLineNotes($line);

		$isSent = ((int) $line->special_code === 4);
		$statusHtml = $isSent
			? '<span class="dogger-line-kitchen-status sent" title="Enviado a cocina">✓ '.dol_escape_htmltag($langs->trans('DoggerKitchenSentBadge')).'</span>'
			: '<span class="dogger-line-kitchen-status pending" title="Pendiente de enviar a cocina">● '.dol_escape_htmltag($langs->trans('DoggerKitchenPendingBadge')).'</span>';

		$customHtml = '<div class="dogger-line-controls">';
		if ($notes !== '') {
			$customHtml .= '<span class="dogger-line-notes-tag"><span class="fa fa-ban"></span> '.dol_escape_htmltag($notes).'</span> ';
		}
		$customHtml .= '<button type="button" class="dogger-line-customize-btn" onclick="event.stopPropagation(); DoggerOpenCustomizeModal('.$prodId.', '.$lineId.');"><span class="fa fa-sliders-h"></span> '.dol_escape_htmltag($langs->trans('DoggerCustomize')).'</button> ';
		$customHtml .= $statusHtml;
		$customHtml .= '</div>';

		$jsonflags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$this->resprints = '<script>
	$(document).ready(function() {
		var row = $("table.postablelines tr.posinvoiceline#'.$lineId.'");
		if (row.length) {
			var td = row.children("td").first();
			td.find(".dogger-line-controls").remove();
			td.append('.json_encode($customHtml, $jsonflags).');
		}
	});
	</script>';

		return 0;
	}

	/**
	 * TakeposReceipt. Runs at priority 60 (after ActionsPosplus::TakeposReceipt at priority 50)
	 * and enriches the 80 mm fiscal receipt in $hookmanager->resPrint with:
	 *  1. The Channel Banner (MESA X / OCASIONAL X / DELIVERY X) and Delivery Details (Customer, Phone, Address, Driver).
	 *  2. The parent line customization notes (e.g. [SIN CEBOLLA, SIN SALSA]) and child extra indentation (+ EXTRA TOCINETA).
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Invoice object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function TakeposReceipt($parameters, &$object, &$action, $hookmanager)
	{
		$this->resprints = '';

		if (!is_object($object) || empty($object->element) || $object->element !== 'facture' || empty($object->id)) {
			return 0;
		}
		if (empty($hookmanager->resPrint)) {
			return 0;
		}

		$html = (string) $hookmanager->resPrint;

		$meta = new DoggerOrderMeta($this->db);
		$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 'M1');
		$parsed = DoggerOrderMeta::parsePlaceCode($place);
		$hasMeta = ($meta->fetchByInvoice($object->id) > 0);

		$channelType = ($hasMeta && $meta->channel_type !== '') ? $meta->channel_type : $parsed['channel_type'];
		$channelLabel = ($hasMeta && $meta->channel_label !== '') ? $meta->channel_label : $parsed['channel_label'];

		$channelBlock = '<div class="sep" style="text-align:center;font-weight:bold;padding:3px 0;margin:3px 0;border-bottom:1px dashed #000;">';
		$channelBlock .= 'CANAL: '.dol_escape_htmltag(strtoupper($channelLabel));
		if ($channelType === 'DELIVERY' || ($hasMeta && ($meta->customer_name !== '' || $meta->delivery_address !== ''))) {
			$channelBlock .= '<div style="text-align:left;font-weight:normal;margin-top:2px;">';
			if ($meta->customer_name !== '') {
				$channelBlock .= '<b>RECIBE:</b> '.dol_escape_htmltag($meta->customer_name).'<br>';
			}
			if ($meta->customer_phone !== '') {
				$channelBlock .= '<b>TEL DELIVERY:</b> '.dol_escape_htmltag($meta->customer_phone).'<br>';
			}
			if ($meta->delivery_address !== '') {
				$channelBlock .= '<b>DIRECCIÓN:</b> '.nl2br(dol_escape_htmltag($meta->delivery_address)).'<br>';
			}
			if ($meta->delivery_driver !== '') {
				$channelBlock .= '<b>MOTORIZADO:</b> '.dol_escape_htmltag($meta->delivery_driver).'<br>';
			}
			if ($meta->delivery_notes !== '') {
				$channelBlock .= '<b>NOTA:</b> '.dol_escape_htmltag($meta->delivery_notes).'<br>';
			}
			$channelBlock .= '</div>';
		}
		$channelBlock .= '</div>';

		// Inject channelBlock right after <table class="title">...</table> in POSPlus receipt
		$posTitleEnd = strpos($html, '</table>');
		if ($posTitleEnd !== false) {
			$html = substr($html, 0, $posTitleEnd + 8).$channelBlock.substr($html, $posTitleEnd + 8);
		}

		// Enrich parent lines that have exclusions/notes ($line->desc) and indent child extra lines in document order
		if (!empty($object->lines)) {
			$searchOffset = 0;
			foreach ($object->lines as $line) {
				$label = (!empty($line->product_label) ? $line->product_label : $line->desc);
				$escapedLabel = dol_escape_htmltag(dol_string_nohtmltag((string) $label));
				if ($escapedLabel === '') {
					continue;
				}

				$notes = DoggerPos::getEffectiveLineNotes($line);

				$searchSpan = '<span class="upper">'.$escapedLabel.'</span>';
				$p = strpos($html, $searchSpan, $searchOffset);
				if ($p === false) {
					continue;
				}

				if (!empty($line->fk_parent_line) && (int) $line->fk_parent_line > 0) {
					$replaceSpan = '<span class="upper">&nbsp;&nbsp;+ '.$escapedLabel.'</span>';
					$html = substr_replace($html, $replaceSpan, $p, strlen($searchSpan));
					$searchOffset = $p + strlen($replaceSpan);
				} elseif ($notes !== '') {
					$replaceSpan = '<span class="upper">'.$escapedLabel.' ['.dol_escape_htmltag($notes).']</span>';
					$html = substr_replace($html, $replaceSpan, $p, strlen($searchSpan));
					$searchOffset = $p + strlen($replaceSpan);
				} else {
					$searchOffset = $p + strlen($searchSpan);
				}
			}
		}

		$hookmanager->resPrint = $html;
		return 0;
	}
}
