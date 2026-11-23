<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/kitchen_receipt.php
 * \ingroup dogger
 * \brief   80 mm thermal kitchen order ticket ("Comanda de Cocina") without prices,
 *          supporting incremental rounds (special_code = 4) and full reprints.
 */

if (!function_exists('dogger_render_kitchen_receipt')) {
	/**
	 * Build the 80 mm thermal kitchen order HTML and optionally mark printed lines as special_code = 4
	 *
	 * @param DoliDB       $db          Database handler
	 * @param Facture|null $invoice     Invoice object
	 * @param string       $place       Place code (M1, OC1, DL1...)
	 * @param string       $mode        'new' (only lines with special_code != 4) or 'all' (full reprint)
	 * @param bool         $markPrinted Whether to update printed lines to special_code = 4
	 * @return string HTML block
	 */
	function dogger_render_kitchen_receipt($db, $invoice, $place = 'M1', $mode = 'new', $markPrinted = true)
	{
		global $langs, $user;

		$langs->loadLangs(array('main', 'bills', 'cashdesk', 'dogger@dogger'));
		require_once __DIR__.'/class/doggerordermeta.class.php';

		$parsed = DoggerOrderMeta::parsePlaceCode($place);
		$meta = new DoggerOrderMeta($db);
		if (is_object($invoice) && !empty($invoice->id)) {
			$meta->fetchByInvoice($invoice->id);
		}

		$channelType = ($meta->id > 0 && $meta->channel_type !== '') ? $meta->channel_type : $parsed['channel_type'];
		$channelCode = ($meta->id > 0 && $meta->channel_code !== '') ? $meta->channel_code : $parsed['channel_code'];
		$channelLabel = ($meta->id > 0 && $meta->channel_label !== '') ? $meta->channel_label : $parsed['channel_label'];

		$deliveryProdId = getDolGlobalInt('DOGGER_DELIVERY_PRODUCT_ID', 0);

		$parents = array();
		$childrenByParent = array();

		if (is_object($invoice) && !empty($invoice->id)) {
			$invoice->fetch($invoice->id);
			if (is_array($invoice->lines)) {
				foreach ($invoice->lines as $line) {
					if ($deliveryProdId > 0 && (int) $line->fk_product === $deliveryProdId) {
						continue; // Do not print the delivery shipping fee as a kitchen dish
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
		}

		// Filter parent groups depending on mode ('new' vs 'all')
		$groupsToPrint = array();
		$autoSwitchedToAll = false;

		foreach ($parents as $pLine) {
			$pid = (int) $pLine->id;
			$kids = isset($childrenByParent[$pid]) ? $childrenByParent[$pid] : array();
			$hasNew = ((int) $pLine->special_code !== 4);
			if (!$hasNew) {
				foreach ($kids as $k) {
					if ((int) $k->special_code !== 4) {
						$hasNew = true;
						break;
					}
				}
			}
			if ($mode === 'all' || $hasNew) {
				$groupsToPrint[] = array(
					'parent' => $pLine,
					'children' => $kids,
					'is_new' => $hasNew,
				);
			}
		}

		// If mode === 'new' found 0 pending lines, but the order has items, automatically switch to full reprint
		if (empty($groupsToPrint) && !empty($parents) && $mode === 'new') {
			$autoSwitchedToAll = true;
			$mode = 'all';
			foreach ($parents as $pLine) {
				$pid = (int) $pLine->id;
				$groupsToPrint[] = array(
					'parent' => $pLine,
					'children' => isset($childrenByParent[$pid]) ? $childrenByParent[$pid] : array(),
					'is_new' => false,
				);
			}
		}

		// Mark printed lines as special_code = 4
		if ($markPrinted && is_object($invoice) && !empty($invoice->id) && !empty($groupsToPrint)) {
			$idsToMark = array();
			foreach ($groupsToPrint as $g) {
				$idsToMark[] = (int) $g['parent']->id;
				foreach ($g['children'] as $cLine) {
					$idsToMark[] = (int) $cLine->id;
				}
			}
			if (!empty($idsToMark)) {
				$sqlMark = "UPDATE ".$db->prefix()."facturedet SET special_code = 4";
				$sqlMark .= " WHERE fk_facture = ".((int) $invoice->id);
				$sqlMark .= " AND rowid IN (".implode(',', array_map('intval', $idsToMark)).")";
				$db->query($sqlMark);
			}
		}

		$operator = (!empty($user->login) ? $user->login : 'POS');
		$dateStr = dol_print_date(dol_now(), '%d/%m/%Y %I:%M %p', 'tzuserrel');
		$orderRef = (is_object($invoice) && !empty($invoice->ref)) ? $invoice->ref : $channelCode;

		$channelHeaderBg = '#000';
		$channelSubtitle = '';
		if ($channelType === 'OCASIONAL') {
			$channelSubtitle = 'PARA LLEVAR / BARRA';
		} elseif ($channelType === 'DELIVERY') {
			$channelSubtitle = 'ENVÍO A DOMICILIO';
		} else {
			$channelSubtitle = 'CONSUMO EN LOCAL';
		}

		$roundBanner = ($mode === 'all' || $autoSwitchedToAll)
			? $langs->trans('DoggerKitchenFullReprint')
			: $langs->trans('DoggerKitchenNewOrder');

		$out = '<div class="dogger-kt">';
		$out .= '<div class="kt-channel-box" style="background:'.$channelHeaderBg.';color:#fff;">';
		$out .= '<div class="kt-channel-main">'.dol_escape_htmltag(strtoupper($channelLabel)).'</div>';
		$out .= '<div class="kt-channel-sub">'.dol_escape_htmltag($channelSubtitle).'</div>';
		$out .= '</div>';

		$out .= '<div class="kt-round-title">*** '.dol_escape_htmltag(strtoupper($roundBanner)).' ***</div>';

		$out .= '<table class="kt-meta-table">';
		$out .= '<tr><td><b>ORDEN:</b> '.dol_escape_htmltag($orderRef).'</td><td class="r"><b>OP:</b> '.dol_escape_htmltag($operator).'</td></tr>';
		$out .= '<tr><td colspan="2"><b>FECHA/HORA:</b> '.dol_escape_htmltag($dateStr).'</td></tr>';
		$out .= '</table>';

		// Delivery details block when channel is DELIVERY or customer data is filled
		if ($channelType === 'DELIVERY' || $meta->customer_name !== '' || $meta->delivery_address !== '') {
			$out .= '<div class="kt-delivery-box">';
			if ($meta->customer_name !== '') {
				$out .= '<div><b>CLIENTE:</b> '.dol_escape_htmltag($meta->customer_name).'</div>';
			}
			if ($meta->customer_phone !== '') {
				$out .= '<div><b>TEL:</b> '.dol_escape_htmltag($meta->customer_phone).'</div>';
			}
			if ($meta->delivery_address !== '') {
				$out .= '<div><b>DIRECCIÓN:</b> '.nl2br(dol_escape_htmltag($meta->delivery_address)).'</div>';
			}
			if ($meta->delivery_driver !== '') {
				$out .= '<div><b>MOTORIZADO:</b> '.dol_escape_htmltag($meta->delivery_driver).'</div>';
			}
			if ($meta->delivery_notes !== '') {
				$out .= '<div><b>OBS:</b> '.dol_escape_htmltag($meta->delivery_notes).'</div>';
			}
			$out .= '</div>';
		}

		$out .= '<div class="kt-sep"></div>';

		if (empty($groupsToPrint)) {
			$out .= '<div class="kt-empty">'.dol_escape_htmltag($langs->trans('DoggerKitchenEmpty')).'</div>';
		} else {
			$out .= '<div class="kt-items">';
			foreach ($groupsToPrint as $g) {
				$p = $g['parent'];
				$qtyStr = price2num($p->qty, 'MS');
				$label = (!empty($p->product_label) ? $p->product_label : (!empty($p->label) ? $p->label : $p->desc));
				require_once __DIR__.'/class/doggerpos.class.php';
				$notes = DoggerPos::getEffectiveLineNotes($p);

				$out .= '<div class="kt-item-block">';
				$out .= '<div class="kt-item-parent"><span class="kt-qty">'.dol_escape_htmltag($qtyStr).'x</span> <span class="kt-name">'.dol_escape_htmltag(strtoupper((string) $label)).'</span></div>';

				if ($notes !== '') {
					$out .= '<div class="kt-item-notes">&gt;&gt; '.dol_escape_htmltag(strtoupper($notes)).'</div>';
				}

				if (!empty($g['children'])) {
					foreach ($g['children'] as $cLine) {
						if ($mode === 'new' && (int) $p->special_code === 4 && (int) $cLine->special_code === 4) {
							continue; // Do not reprint already-sent child extras when only a new extra was added
						}
						$cQty = price2num($cLine->qty, 'MS');
						$cLabel = (!empty($cLine->product_label) ? $cLine->product_label : (!empty($cLine->label) ? $cLine->label : $cLine->desc));
						$out .= '<div class="kt-item-extra">+ '.dol_escape_htmltag($cQty).'x '.dol_escape_htmltag(strtoupper((string) $cLabel)).'</div>';
					}
				}
				$out .= '</div>';
			}
			$out .= '</div>';
		}

		$out .= '<div class="kt-sep"></div>';
		$out .= '<div class="kt-footer">--- FIN DE COMANDA ---</div>';
		$out .= '</div>';

		return $out;
	}
}

// Standalone HTTP endpoint execution (skipped when included by CLI unit test)
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
	if (!defined('NOTOKENRENEWAL')) {
		define('NOTOKENRENEWAL', '1');
	}
	if (!defined('NOREQUIREMENU')) {
		define('NOREQUIREMENU', '1');
	}
	if (!defined('NOREQUIREHTML')) {
		define('NOREQUIREHTML', '1');
	}

	$res = 0;
	if (!$res && file_exists("../main.inc.php")) {
		$res = @include "../main.inc.php";
	}
	if (!$res && file_exists("../../main.inc.php")) {
		$res = @include "../../main.inc.php";
	}
	if (!$res) {
		die("Include of main fails");
	}

	require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';

	/**
	 * @var Conf $conf
	 * @var DoliDB $db
	 * @var Translate $langs
	 * @var User $user
	 */

	if (!$user->hasRight('takepos', 'run')) {
		accessforbidden();
	}

	$langs->loadLangs(array('main', 'bills', 'cashdesk', 'dogger@dogger'));

	$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 'M1');
	$facid = GETPOSTINT('facid');
	$mode = (GETPOST('mode', 'aZ09') === 'all' ? 'all' : 'new');
	$noprint = GETPOSTINT('noprint');
	$terminal = (!empty($_SESSION['takeposterminal']) ? (int) $_SESSION['takeposterminal'] : 1);

	$invoice = new Facture($db);
	if ($facid > 0) {
		$invoice->fetch($facid);
	} else {
		$invoice->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')');
	}

	top_htmlhead('', $langs->trans('DoggerKitchenReceiptTitle'), 2);
	?>
	<body>
	<style>
	body { margin: 0; padding: 8px; background: #fff; color: #000; font-family: "Courier New", Courier, monospace; }
	.noprint { text-align: center; margin-bottom: 10px; padding: 8px; background: #f4f6f9; border-bottom: 1px solid #ccc; font-family: sans-serif; }
	.noprint button, .noprint a { display: inline-block; margin: 0 4px; padding: 8px 14px; font-size: 14px; font-weight: bold; border-radius: 4px; border: 1px solid #333; background: #fff; color: #000; cursor: pointer; text-decoration: none; }
	.noprint button.primary { background: #1e7e34; color: #fff; border-color: #155724; }
	.dogger-kt { max-width: 76mm; margin: 0 auto; font-size: 13px; line-height: 1.35; color: #000; }
	.kt-channel-box { text-align: center; padding: 6px 4px; border: 2px solid #000; margin-bottom: 6px; }
	.kt-channel-main { font-size: 22px; font-weight: 900; letter-spacing: 1px; }
	.kt-channel-sub { font-size: 12px; font-weight: bold; }
	.kt-round-title { text-align: center; font-weight: bold; font-size: 13px; margin: 4px 0; }
	.kt-meta-table { width: 100%; border-collapse: collapse; font-size: 12px; margin-bottom: 4px; }
	.kt-meta-table td { padding: 1px 0; }
	.kt-meta-table td.r { text-align: right; }
	.kt-delivery-box { border: 1px solid #000; padding: 5px; margin: 5px 0; font-size: 12px; }
	.kt-sep { border-top: 2px dashed #000; margin: 6px 0; }
	.kt-item-block { padding: 5px 0; border-bottom: 1px dotted #000; }
	.kt-item-parent { font-size: 15px; font-weight: 900; }
	.kt-qty { display: inline-block; min-width: 24px; }
	.kt-item-notes { margin-left: 14px; margin-top: 2px; font-size: 13px; font-weight: bold; background: #eee; padding: 2px 4px; border-left: 3px solid #000; }
	.kt-item-extra { margin-left: 16px; margin-top: 2px; font-size: 13px; font-weight: bold; }
	.kt-empty { text-align: center; padding: 16px 0; font-weight: bold; }
	.kt-footer { text-align: center; font-weight: bold; font-size: 12px; margin-top: 6px; padding-bottom: 15px; }
	@media print {
		.noprint { display: none !important; }
		body { padding: 0; }
	}
	</style>

	<div class="noprint">
		<button type="button" class="primary" onclick="window.print();">🖨️ <?php echo dol_escape_htmltag($langs->trans('DoggerKitchenPrintBtn')); ?></button>
		<a href="<?php echo $_SERVER['PHP_SELF'].'?place='.urlencode($place).'&facid='.((int) $invoice->id).'&mode=all'; ?>">🔄 <?php echo dol_escape_htmltag($langs->trans('DoggerKitchenReprintAllBtn')); ?></a>
		<button type="button" onclick="if (parent && parent.jQuery && parent.jQuery.colorbox) { parent.jQuery.colorbox.close(); } else { window.close(); }">✖ <?php echo dol_escape_htmltag($langs->trans('DoggerKitchenCloseBtn')); ?></button>
	</div>

	<?php
	print dogger_render_kitchen_receipt($db, $invoice, $place, $mode, true);
	if (!$noprint && !empty($invoice->id)) {
		print '<script>
		window.onload = function() {
			if (parent && typeof parent.DoggerAfterKitchenPrint === "function") {
				parent.DoggerAfterKitchenPrint();
			}
			window.print();
		};
		</script>';
	}
	?>
	</body></html>
	<?php
}
