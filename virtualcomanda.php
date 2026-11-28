<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       dogger/virtualcomanda.php
 * \ingroup    dogger
 * \brief      VirtualComanda (Kitchen Display System) with FIFO cards, live wait-time traffic light,
 *             "Procesada" button, and date-filtered order history.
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

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

if (!$user->hasRight('takepos', 'run') && !$user->hasRight('dogger', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array('dogger@dogger', 'main'));

$todayYmd = dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel');
$ajaxUrl = dol_buildpath('/dogger/ajax/dogger_ajax.php', 1);
$token = currentToken();

llxHeader('', $langs->trans('DoggerVirtualComandaTitle'), '', '', 0, 0, '', '', '', 'mod-dogger page-virtualcomanda');
?>

<style>
.vc-container {
	padding: 10px 14px;
	font-family: sans-serif;
}
.vc-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	flex-wrap: wrap;
	gap: 12px;
	margin-bottom: 14px;
	border-bottom: 2px solid #dfe6e9;
	padding-bottom: 10px;
}
.vc-tabs {
	display: inline-flex;
	gap: 8px;
}
.vc-tab-btn {
	padding: 9px 18px;
	font-size: 14px;
	font-weight: 700;
	border: 1px solid #b2bec3;
	border-radius: 6px;
	background: #f1f2f6;
	color: #2d3436;
	cursor: pointer;
}
.vc-tab-btn.active {
	background: #1e272e;
	color: #ffffff;
	border-color: #1e272e;
}
.vc-legend {
	display: inline-flex;
	align-items: center;
	gap: 10px;
	font-size: 12px;
	font-weight: 700;
}
.vc-dot {
	display: inline-block;
	width: 11px;
	height: 11px;
	border-radius: 50%;
	margin-right: 4px;
	vertical-align: middle;
}
.vc-dot.green { background: #27ae60; }
.vc-dot.yellow { background: #f39c12; }
.vc-dot.red { background: #d63031; }

.vc-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
	gap: 14px;
}
.vc-card {
	border-radius: 10px;
	border: 2px solid #dfe6e9;
	background: #ffffff;
	box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
	display: flex;
	flex-direction: column;
	overflow: hidden;
}
.vc-card.tl-green { border-color: #27ae60; }
.vc-card.tl-yellow { border-color: #f39c12; }
.vc-card.tl-red { border-color: #d63031; box-shadow: 0 4px 16px rgba(214, 48, 49, 0.25); }

.vc-card-head {
	padding: 10px 14px;
	color: #ffffff;
	display: flex;
	align-items: center;
	justify-content: space-between;
}
.vc-card.tl-green .vc-card-head { background: #27ae60; }
.vc-card.tl-yellow .vc-card-head { background: #e67e22; }
.vc-card.tl-red .vc-card-head { background: #d63031; }

.vc-channel-name {
	font-size: 18px;
	font-weight: 900;
	letter-spacing: 0.4px;
}
.vc-timer-badge {
	background: rgba(0, 0, 0, 0.28);
	padding: 4px 9px;
	border-radius: 6px;
	font-size: 15px;
	font-weight: 800;
	font-family: monospace;
}
.vc-card-sub {
	padding: 6px 14px;
	background: #f8f9fa;
	border-bottom: 1px solid #dfe6e9;
	font-size: 12px;
	color: #636e72;
	display: flex;
	justify-content: space-between;
}
.vc-delivery-box {
	padding: 6px 14px;
	background: #fff8e7;
	border-bottom: 1px solid #ffeaa7;
	font-size: 12px;
	color: #2d3436;
}
.vc-card-items {
	padding: 10px 14px;
	flex: 1;
}
.vc-item {
	padding: 6px 0;
	border-bottom: 1px dashed #dfe6e9;
}
.vc-item:last-child {
	border-bottom: none;
}
.vc-item-main {
	font-size: 15px;
	font-weight: 800;
	color: #2d3436;
}
.vc-item-notes {
	margin-top: 3px;
	margin-left: 14px;
	display: inline-block;
	background: #fff3cd;
	color: #856404;
	border-left: 3px solid #d63031;
	padding: 2px 6px;
	font-size: 12px;
	font-weight: 700;
}
.vc-item-extra {
	margin-top: 2px;
	margin-left: 16px;
	font-size: 13px;
	font-weight: 700;
	color: #0984e3;
}
.vc-card-foot {
	padding: 10px 14px;
	background: #f1f2f6;
	border-top: 1px solid #dfe6e9;
}
.vc-process-btn {
	width: 100%;
	padding: 11px;
	border: none;
	border-radius: 6px;
	background: #1e272e;
	color: #ffffff;
	font-size: 15px;
	font-weight: 800;
	cursor: pointer;
	transition: background 0.15s ease;
}
.vc-process-btn:hover {
	background: #0fb9b1;
}
.vc-empty {
	padding: 40px 20px;
	text-align: center;
	font-size: 16px;
	color: #636e72;
	background: #f8f9fa;
	border-radius: 8px;
	border: 1px dashed #b2bec3;
}
.vc-history-bar {
	display: flex;
	align-items: center;
	gap: 10px;
	margin-bottom: 12px;
}
.vc-header-right {
	display: flex;
	align-items: center;
	gap: 14px;
	flex-wrap: wrap;
}
.vc-fullscreen-btn {
	padding: 8px 14px;
	font-size: 13px;
	font-weight: 700;
	border: 1px solid #2d3436;
	border-radius: 6px;
	background: #ffffff;
	color: #2d3436;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
.vc-fullscreen-btn:hover {
	background: #dfe6e9;
}
body.vc-fullscreen {
	overflow: hidden;
}
body.vc-fullscreen .vc-container {
	position: fixed;
	inset: 0;
	z-index: 99999;
	background: #f4f6f9;
	overflow-y: auto;
	padding: 16px 22px;
}
</style>

<div class="vc-container">
	<div class="vc-header">
		<div class="vc-tabs">
			<button type="button" class="vc-tab-btn active" id="vc-tab-active" onclick="vcSwitchTab('active')">
				<span class="fa fa-utensils"></span> <?php echo dol_escape_htmltag($langs->trans('DoggerVirtualActiveTab')); ?>
				<span id="vc-active-count" class="badge marginleftonlyshort">0</span>
			</button>
			<button type="button" class="vc-tab-btn" id="vc-tab-history" onclick="vcSwitchTab('history')">
				<span class="fa fa-history"></span> <?php echo dol_escape_htmltag($langs->trans('DoggerVirtualHistoryTab')); ?>
			</button>
		</div>
		<div class="vc-header-right">
			<div class="vc-legend" id="vc-legend">
				<span><span class="vc-dot green"></span>&lt; 10 min</span>
				<span><span class="vc-dot yellow"></span>10 - 20 min</span>
				<span><span class="vc-dot red"></span>&gt; 20 min</span>
			</div>
			<button type="button" class="vc-fullscreen-btn" id="vc-fullscreen-btn" onclick="vcToggleFullscreen()">
				<span class="fa fa-expand"></span> <span id="vc-fullscreen-label">Pantalla completa</span>
			</button>
		</div>
	</div>

	<div id="vc-panel-active">
		<div id="vc-grid" class="vc-grid"></div>
		<div id="vc-empty" class="vc-empty" style="display:none;"><?php echo dol_escape_htmltag($langs->trans('DoggerVirtualNoPending')); ?></div>
	</div>

	<div id="vc-panel-history" style="display:none;">
		<div class="vc-history-bar">
			<label for="vc-history-date"><strong><?php echo dol_escape_htmltag($langs->trans('Date')); ?>:</strong></label>
			<input type="date" id="vc-history-date" class="flat" value="<?php echo dol_escape_htmltag($todayYmd); ?>" onchange="vcLoadHistory()">
		</div>
		<table class="noborder centpercent" id="vc-history-table">
			<thead>
				<tr class="liste_titre">
					<th style="width: 24%;"><?php echo dol_escape_htmltag($langs->trans('DoggerVirtualChannelCol')); ?></th>
					<th><?php echo dol_escape_htmltag($langs->trans('DoggerVirtualDetailsCol')); ?></th>
				</tr>
			</thead>
			<tbody id="vc-history-body"></tbody>
		</table>
	</div>
</div>

<script>
(function ($) {
	"use strict";

	var ajaxUrl = <?php echo json_encode($ajaxUrl); ?>;
	var token = <?php echo json_encode($token); ?>;
	var processedLabel = <?php echo json_encode($langs->transnoentities('DoggerVirtualProcessedBtn')); ?>;
	var emptyHistoryLabel = <?php echo json_encode($langs->transnoentities('DoggerVirtualHistoryEmpty')); ?>;
	var currentTab = "active";
	var activeOrders = [];

	function formatElapsed(sec) {
		sec = Math.max(0, parseInt(sec || 0, 10));
		var m = Math.floor(sec / 60);
		var s = sec % 60;
		return (m < 10 ? "0" : "") + m + ":" + (s < 10 ? "0" : "") + s;
	}

	function getTrafficClass(sec) {
		if (sec >= 1200) {
			return "tl-red";
		}
		if (sec >= 600) {
			return "tl-yellow";
		}
		return "tl-green";
	}

	function renderActiveOrders() {
		var grid = $("#vc-grid");
		var empty = $("#vc-empty");
		$("#vc-active-count").text(activeOrders.length);

		if (!activeOrders.length) {
			grid.empty().hide();
			empty.show();
			return;
		}

		empty.hide();
		grid.show().empty();

		activeOrders.forEach(function (ord) {
			var tlClass = getTrafficClass(ord.elapsed_seconds);
			var card = $('<div class="vc-card ' + tlClass + '"></div>')
				.attr("data-id", ord.id)
				.attr("data-elapsed", ord.elapsed_seconds);

			var head = $('<div class="vc-card-head"></div>');
			head.append($('<span class="vc-channel-name"></span>').text(String(ord.channel_label || ord.channel_code).toUpperCase()));
			head.append($('<span class="vc-timer-badge"></span>').text(formatElapsed(ord.elapsed_seconds)));
			card.append(head);

			var sub = $('<div class="vc-card-sub"></div>');
			sub.append($("<span></span>").text("#" + ord.id + " · " + (ord.order_ref || "")));
			sub.append($("<span></span>").text(ord.date_creation || ""));
			card.append(sub);

			if (ord.delivery && (ord.delivery.customer_name || ord.delivery.delivery_address)) {
				var dlv = $('<div class="vc-delivery-box"></div>');
				var parts = [];
				if (ord.delivery.customer_name) parts.push("👤 " + ord.delivery.customer_name);
				if (ord.delivery.customer_phone) parts.push("📞 " + ord.delivery.customer_phone);
				if (ord.delivery.delivery_address) parts.push("📍 " + ord.delivery.delivery_address);
				if (ord.delivery.delivery_driver) parts.push("🛵 " + ord.delivery.delivery_driver);
				dlv.text(parts.join(" · "));
				card.append(dlv);
			}

			var itemsBox = $('<div class="vc-card-items"></div>');
			(ord.items || []).forEach(function (it) {
				var row = $('<div class="vc-item"></div>');
				row.append($('<div class="vc-item-main"></div>').text((it.qty || 1) + "x " + String(it.label || "").toUpperCase()));
				if (it.notes) {
					row.append($('<div class="vc-item-notes"></div>').text(">> " + String(it.notes).toUpperCase()));
				}
				if (Array.isArray(it.extras)) {
					it.extras.forEach(function (ex) {
						row.append($('<div class="vc-item-extra"></div>').text("+ " + (ex.qty || 1) + "x " + String(ex.label || "").toUpperCase()));
					});
				}
				itemsBox.append(row);
			});
			card.append(itemsBox);

			var foot = $('<div class="vc-card-foot"></div>');
			var btn = $('<button type="button" class="vc-process-btn"></button>')
				.text("✓ " + processedLabel)
				.on("click", function () {
					btn.prop("disabled", true);
					$.post(ajaxUrl, {
						action: "mark_comanda_processed",
						id: ord.id,
						token: token
					}, function () {
						vcLoadActive();
					}, "json");
				});
			foot.append(btn);
			card.append(foot);

			grid.append(card);
		});
	}

	function vcLoadActive() {
		if (currentTab !== "active") {
			return;
		}
		$.getJSON(ajaxUrl, {
			action: "get_virtual_comandas",
			token: token
		}, function (resp) {
			if (resp && resp.result > 0 && Array.isArray(resp.orders)) {
				activeOrders = resp.orders;
				renderActiveOrders();
			}
		});
	}

	window.vcLoadHistory = function () {
		var d = $("#vc-history-date").val();
		$.getJSON(ajaxUrl, {
			action: "get_comandas_history",
			date: d,
			token: token
		}, function (resp) {
			var tbody = $("#vc-history-body");
			tbody.empty();
			var orders = (resp && Array.isArray(resp.orders)) ? resp.orders : [];
			if (!orders.length) {
				tbody.append($('<tr class="oddeven"><td colspan="2" class="opacitymedium center"></td></tr>').find("td").text(emptyHistoryLabel).end());
				return;
			}
			orders.forEach(function (ord) {
				var tr = $('<tr class="oddeven"></tr>');
				var tdChan = $('<td></td>').append($("<strong></strong>").text(ord.channel_label || ord.channel_code));
				var tdDet = $('<td></td>');
				(ord.items || []).forEach(function (it, idx) {
					if (idx > 0) tdDet.append("<br>");
					var lineTxt = (it.qty || 1) + "x " + (it.label || "");
					if (it.notes) lineTxt += " [" + it.notes + "]";
					if (Array.isArray(it.extras) && it.extras.length) {
						var exTxt = it.extras.map(function (ex) {
							return "+" + (ex.qty || 1) + "x " + ex.label;
						}).join(", ");
						lineTxt += " (" + exTxt + ")";
					}
					tdDet.append($("<span></span>").text(lineTxt));
				});
				tr.append(tdChan).append(tdDet);
				tbody.append(tr);
			});
		});
	};

	window.vcSwitchTab = function (tab) {
		currentTab = tab;
		if (tab === "active") {
			$("#vc-tab-active").addClass("active");
			$("#vc-tab-history").removeClass("active");
			$("#vc-panel-active, #vc-legend").show();
			$("#vc-panel-history").hide();
			vcLoadActive();
		} else {
			$("#vc-tab-history").addClass("active");
			$("#vc-tab-active").removeClass("active");
			$("#vc-panel-active, #vc-legend").hide();
			$("#vc-panel-history").show();
			window.vcLoadHistory();
		}
	};

	function applyFullscreenUI(isFs) {
		var btn = $("#vc-fullscreen-btn");
		if (isFs) {
			$("body").addClass("vc-fullscreen");
			btn.find(".fa").removeClass("fa-expand").addClass("fa-compress");
			$("#vc-fullscreen-label").text("Pantalla normal");
		} else {
			$("body").removeClass("vc-fullscreen");
			btn.find(".fa").removeClass("fa-compress").addClass("fa-expand");
			$("#vc-fullscreen-label").text("Pantalla completa");
		}
	}

	window.vcToggleFullscreen = function () {
		var willBeFs = !$("body").hasClass("vc-fullscreen");
		applyFullscreenUI(willBeFs);
		try {
			localStorage.setItem("dogger_vc_fullscreen", willBeFs ? "1" : "0");
		} catch (e) {}
		if (willBeFs) {
			if (document.documentElement.requestFullscreen && !document.fullscreenElement) {
				document.documentElement.requestFullscreen().catch(function () {});
			}
		} else {
			if (document.exitFullscreen && document.fullscreenElement) {
				document.exitFullscreen().catch(function () {});
			}
		}
	};

	$(document).ready(function () {
		try {
			if (localStorage.getItem("dogger_vc_fullscreen") === "1") {
				applyFullscreenUI(true);
			}
		} catch (e) {}
		vcLoadActive();
		// Auto-refresh active orders every 5 seconds
		setInterval(vcLoadActive, 5000);
		// Tick live timers every 1 second and update traffic-light colors smoothly
		setInterval(function () {
			if (currentTab !== "active") {
				return;
			}
			$(".vc-card").each(function () {
				var el = $(this);
				var sec = (parseInt(el.attr("data-elapsed") || "0", 10) || 0) + 1;
				el.attr("data-elapsed", sec);
				el.find(".vc-timer-badge").text(formatElapsed(sec));
				el.removeClass("tl-green tl-yellow tl-red").addClass(getTrafficClass(sec));
			});
		}, 1000);
	});
})(jQuery);
</script>

<?php
llxFooter();
$db->close();
