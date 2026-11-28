/* Copyright (C) 2026 Edgar Bustamante <ebustamantep@gmail.com>
 * Dogger Fast-Food POS Frontend Logic for TakePOS
 */
(function ($) {
	"use strict";

	function getCfg() {
		return window.DOGGER_CONFIG || null;
	}

	function formatPriceWithSecondary(amountMain) {
		var cfg = getCfg();
		var num = Number(amountMain || 0);
		var mainStr = num.toFixed(2) + " " + (cfg && cfg.currencySymbol ? cfg.currencySymbol : "$");
		if (typeof window.posplusMulticurrencyRate !== "undefined" && Number(window.posplusMulticurrencyRate) > 0 && typeof window.posplusFormatCurrency === "function") {
			var sec = Math.round((num * Number(window.posplusMulticurrencyRate) + Number.EPSILON) * 100) / 100;
			mainStr += " (" + window.posplusFormatCurrency(sec) + ")";
		}
		return mainStr;
	}

	function ensureDefaultPlace() {
		if (typeof window.place === "undefined" || window.place === "" || window.place === 0 || window.place === "0") {
			window.place = "M1";
			try { place = "M1"; } catch (e) {}
		} else if (/^[1-9][0-9]*$/.test(String(window.place))) {
			window.place = "M" + String(window.place);
			try { place = window.place; } catch (e) {}
		}
	}

	function syncTakePosPlace(newPlace, newInvoiceId) {
		window.place = newPlace;
		try { place = newPlace; } catch (e) {}
		if (typeof newInvoiceId !== "undefined") {
			window.invoiceid = newInvoiceId;
			try { invoiceid = newInvoiceId; } catch (e) {}
			$("#invoiceid").val(newInvoiceId > 0 ? String(newInvoiceId) : "");
		}
	}

	function reloadPosLines(forceInvoiceId) {
		var cfg = getCfg();
		ensureDefaultPlace();
		var invId = (typeof forceInvoiceId !== "undefined") ? forceInvoiceId : (parseInt($("#invoiceid").val() || "0", 10) || 0);
		if (invId > 0) {
			window.invoiceid = invId;
			try { invoiceid = invId; } catch (e) {}
		} else {
			window.invoiceid = 0;
			try { invoiceid = 0; } catch (e) {}
		}
		var url = cfg.invoiceUrl + "?place=" + encodeURIComponent(window.place) + "&invoiceid=" + encodeURIComponent(invId > 0 ? invId : 0);
		$("#poslines").load(url, function () {
			window.doggerRefreshPlacesStatus();
		});
	}

	/* ---- 1. Top Channel Bar (Mesas 1..N, Ocasional 1..M, Delivery 1..K) ---- */
	function renderChannelBar() {
		var cfg = getCfg();
		if (!cfg || !Array.isArray(cfg.places) || $("#dogger-channel-bar").length) {
			return;
		}

		ensureDefaultPlace();

		var groups = {
			MESA: { title: "🪑 " + cfg.i18n.tables, items: [] },
			OCASIONAL: { title: "🛍️ " + cfg.i18n.ocasional, items: [] },
			DELIVERY: { title: "🛵 " + cfg.i18n.delivery, items: [] }
		};

		cfg.places.forEach(function (p) {
			if (groups[p.type]) {
				groups[p.type].items.push(p);
			}
		});

		var bar = $('<div id="dogger-channel-bar"></div>');
		Object.keys(groups).forEach(function (gKey) {
			var g = groups[gKey];
			if (!g.items.length) {
				return;
			}
			var grpEl = $('<div class="dogger-channel-group"></div>');
			grpEl.append($('<span class="dogger-group-title"></span>').text(g.title + ":"));
			g.items.forEach(function (p) {
				var btn = $('<button type="button" class="dogger-place-btn"></button>')
					.attr("id", "dogger-place-" + p.code)
					.attr("data-code", p.code)
					.attr("data-type", p.type)
					.on("click", function () {
						window.DoggerSwitchPlace(p.code);
					});
				btn.append($('<span class="dogger-place-label"></span>').text(p.label));
				btn.append($('<span class="dogger-place-total" style="display:none;"></span>'));
				btn.append($('<span class="dogger-place-unsent" style="display:none;" title="Pendiente de enviar a cocina"></span>'));
				grpEl.append(btn);
			});
			bar.append(grpEl);
		});

		var container = $("div.container").first();
		if (container.length) {
			container.prepend(bar);
		} else {
			$("body").prepend(bar);
		}

		updateActivePlaceHighlight();
	}

	function updateActivePlaceHighlight() {
		ensureDefaultPlace();
		var cur = String(window.place).toUpperCase();
		if (/^[1-9][0-9]*$/.test(cur)) {
			cur = "M" + cur;
		}
		$(".dogger-place-btn").removeClass("active");
		$("#dogger-place-" + cur).addClass("active");
	}

	window.DoggerSwitchPlace = function (code) {
		window.invoiceid = 0;
		syncTakePosPlace(code, 0);
		updateActivePlaceHighlight();
		reloadPosLines(0);
	};

	window.doggerRefreshPlacesStatus = function () {
		var cfg = getCfg();
		if (!cfg) {
			return;
		}
		updateActivePlaceHighlight();
		$.getJSON(cfg.ajaxUrl, {
			action: "get_places_status",
			token: cfg.token
		}, function (resp) {
			if (!resp || resp.result <= 0 || !Array.isArray(resp.places)) {
				return;
			}
			resp.places.forEach(function (p) {
				var btn = $("#dogger-place-" + p.code);
				if (!btn.length) {
					return;
				}
				var totalSpan = btn.find(".dogger-place-total");
				var unsentSpan = btn.find(".dogger-place-unsent");

				if (p.occupied) {
					btn.addClass("occupied");
					var amtText = Number(p.total_ttc || 0).toFixed(2) + " " + (cfg.currencySymbol || "$");
					if (p.multicurrency_code && p.multicurrency_code !== cfg.currency && Number(p.multicurrency_total_ttc) > 0 && typeof window.posplusFormatCurrency === "function") {
						amtText = window.posplusFormatCurrency(p.multicurrency_total_ttc);
					}
					totalSpan.text(amtText).show();
				} else {
					btn.removeClass("occupied");
					totalSpan.text("").hide();
				}

				if (Number(p.unsent_kitchen_count) > 0) {
					unsentSpan.text("🍳" + p.unsent_kitchen_count).show();
				} else {
					unsentSpan.text("").hide();
				}
			});
		});
	};

	/* ---- 2. Product Grid Hybrid Customize Badge (div5) ---- */
	function decorateProductTiles() {
		var cfg = getCfg();
		if (!cfg || !Array.isArray(cfg.customizableProductIds)) {
			return;
		}
		var customMap = {};
		cfg.customizableProductIds.forEach(function (id) {
			customMap[String(id)] = true;
		});

		$(".div5 div.wrapper2[id^=prodiv]").not(".arrow").each(function () {
			var tile = $(this);
			tile.find(".dogger-tile-customize-btn").remove();

			var rowid = String(tile.attr("data-rowid") || "");
			var isCat = String(tile.attr("data-iscat") || "") === "1";
			if (isCat || !rowid || !customMap[rowid]) {
				return;
			}

			var badge = $('<button type="button" class="dogger-tile-customize-btn"></button>')
				.attr("title", cfg.i18n.customize)
				.html('<span class="fa fa-sliders-h"></span> ' + $("<span>").text(cfg.i18n.customize).html())
				.on("click", function (e) {
					e.preventDefault();
					e.stopPropagation();
					window.DoggerOpenCustomizeModal(parseInt(rowid, 10), 0);
				});

			tile.css("position", "relative");
			tile.prepend(badge);
		});
	}

	/* ---- 3. Hybrid Product Customization Modal ---- */
	window.DoggerOpenCustomizeModal = function (productId, lineId) {
		var cfg = getCfg();
		if (!cfg) {
			return;
		}
		ensureDefaultPlace();
		var invoiceId = parseInt($("#invoiceid").val() || "0", 10) || 0;

		$.getJSON(cfg.ajaxUrl, {
			action: "get_customization_options",
			idproduct: productId,
			idline: lineId || 0,
			invoiceid: invoiceId,
			place: window.place,
			token: cfg.token
		}, function (data) {
			if (!data || data.result <= 0) {
				return;
			}
			showCustomizeModalDom(data);
		});
	};

	function showCustomizeModalDom(data) {
		var cfg = getCfg();
		$(".dogger-modal-overlay").remove();

		var selectedMods = {};
		if (Array.isArray(data.selected_modifiers)) {
			data.selected_modifiers.forEach(function (m) {
				selectedMods[String(m).toUpperCase()] = m;
			});
		}

		var selectedExtras = {};
		if (data.selected_extras && typeof data.selected_extras === "object") {
			Object.keys(data.selected_extras).forEach(function (k) {
				selectedExtras[String(k)] = parseInt(data.selected_extras[k], 10) || 0;
			});
		}

		var applyMode = (data.line_id > 0 && Number(data.line_qty) > 1) ? "split_one" : "all";

		var overlay = $('<div class="dogger-modal-overlay"></div>');
		var card = $('<div class="dogger-modal-card"></div>');

		var header = $('<div class="dogger-modal-header"></div>');
		header.append($("<h3></h3>").text("🍔 " + cfg.i18n.customizeTitle + ": " + (data.product_label || "")));
		var closeBtn = $('<button type="button" class="dogger-modal-close">&times;</button>').on("click", function () {
			overlay.remove();
		});
		header.append(closeBtn);
		card.append(header);

		var body = $('<div class="dogger-modal-body"></div>');

		// If editing an existing line with qty > 1, show split selector
		if (data.line_id > 0 && Number(data.line_qty) > 1) {
			body.append($('<div class="dogger-section-label"></div>').text(cfg.i18n.applyToLabel));
			var splitBox = $('<div class="dogger-split-selector"></div>');
			var optOne = $('<div class="dogger-split-option selected"></div>')
				.text("1️⃣ " + cfg.i18n.applySplitOne)
				.on("click", function () {
					applyMode = "split_one";
					optOne.addClass("selected");
					optAll.removeClass("selected");
				});
			var allLabel = String(cfg.i18n.applyAllUnits).replace("%s", data.line_qty);
			var optAll = $('<div class="dogger-split-option"></div>')
				.text("🔢 " + allLabel)
				.on("click", function () {
					applyMode = "all";
					optAll.addClass("selected");
					optOne.removeClass("selected");
				});
			splitBox.append(optOne).append(optAll);
			body.append(splitBox);
		}

		// Exclusions / Preparation Chips
		body.append($('<div class="dogger-section-label"></div>').text(cfg.i18n.exclusionsTitle));
		var chipsGrid = $('<div class="dogger-chips-grid"></div>');
		if (Array.isArray(data.modifiers)) {
			data.modifiers.forEach(function (mod) {
				var key = String(mod.label).toUpperCase();
				var chip = $('<button type="button" class="dogger-chip"></button>')
					.text(mod.label)
					.attr("data-label", mod.label);
				if (selectedMods[key]) {
					chip.addClass("selected");
				}
				chip.on("click", function () {
					if (selectedMods[key]) {
						delete selectedMods[key];
						chip.removeClass("selected");
					} else {
						selectedMods[key] = mod.label;
						chip.addClass("selected");
					}
				});
				chipsGrid.append(chip);
			});
		}
		body.append(chipsGrid);

		var noteInput = $('<input type="text" class="dogger-note-input">')
			.attr("placeholder", cfg.i18n.notePlaceholder)
			.val(data.note || "");
		body.append(noteInput);

		// Paid Extras Grid
		if (Array.isArray(data.extras) && data.extras.length > 0) {
			body.append($('<div class="dogger-section-label"></div>').text(cfg.i18n.extrasTitle));
			var extrasGrid = $('<div class="dogger-extras-grid"></div>');

			data.extras.forEach(function (ex) {
				var exId = String(ex.id);
				var initQty = selectedExtras[exId] || 0;
				var exCard = $('<div class="dogger-extra-card"></div>').toggleClass("active", initQty > 0);
				var info = $('<div class="dogger-extra-info"></div>');
				info.append($('<span class="dogger-extra-name"></span>').text(ex.label));
				info.append($('<span class="dogger-extra-price"></span>').text("+" + formatPriceWithSecondary(ex.price_ttc)));

				var stepper = $('<div class="dogger-extra-stepper"></div>');
				var qtyBadge = $('<span class="dogger-stepper-qty"></span>').text(initQty);
				var minusBtn = $('<button type="button" class="dogger-stepper-btn minus">-</button>').on("click", function () {
					var cur = selectedExtras[exId] || 0;
					if (cur > 0) {
						cur--;
						selectedExtras[exId] = cur;
						qtyBadge.text(cur);
						exCard.toggleClass("active", cur > 0);
					}
				});
				var plusBtn = $('<button type="button" class="dogger-stepper-btn plus">+</button>').on("click", function () {
					var cur = (selectedExtras[exId] || 0) + 1;
					selectedExtras[exId] = cur;
					qtyBadge.text(cur);
					exCard.toggleClass("active", cur > 0);
				});

				stepper.append(minusBtn).append(qtyBadge).append(plusBtn);
				exCard.append(info).append(stepper);
				extrasGrid.append(exCard);
			});

			body.append(extrasGrid);
		}

		card.append(body);

		// Footer buttons
		var footer = $('<div class="dogger-modal-footer"></div>');
		var cancelBtn = $('<button type="button" class="dogger-btn dogger-btn-cancel"></button>')
			.text(cfg.i18n.cancel)
			.on("click", function () {
				overlay.remove();
			});
		var clearBtn = $('<button type="button" class="dogger-btn dogger-btn-clear"></button>')
			.text(cfg.i18n.clearSelection)
			.on("click", function () {
				selectedMods = {};
				selectedExtras = {};
				chipsGrid.find(".dogger-chip").removeClass("selected");
				noteInput.val("");
				card.find(".dogger-extra-card").removeClass("active");
				card.find(".dogger-stepper-qty").text("0");
			});
		var saveBtn = $('<button type="button" class="dogger-btn dogger-btn-save"></button>')
			.text("✓ " + cfg.i18n.saveCustomization)
			.on("click", function () {
				saveBtn.prop("disabled", true);
				var modList = Object.keys(selectedMods).map(function (k) {
					return selectedMods[k];
				});
				var invoiceId = parseInt($("#invoiceid").val() || "0", 10) || 0;

				$.post(cfg.ajaxUrl, {
					action: "save_customization",
					token: cfg.token,
					place: window.place,
					invoiceid: invoiceId,
					idproduct: data.product_id,
					idline: data.line_id || 0,
					apply_mode: applyMode,
					modifiers: modList,
					modifiers_json: JSON.stringify(modList),
					extras: selectedExtras,
					extras_json: JSON.stringify(selectedExtras),
					note: noteInput.val()
				}, function (resp) {
					overlay.remove();
					var savedInvId = (resp && resp.invoiceid) ? parseInt(resp.invoiceid, 10) : invoiceId;
					reloadPosLines(savedInvId);
				}, "json");
			});

		footer.append(cancelBtn).append(clearBtn).append(saveBtn);
		card.append(footer);
		overlay.append(card);
		$("body").append(overlay);
	}

	/* ---- 4. Delivery Information & Fee Modal ---- */
	window.DoggerOpenDeliveryModal = function () {
		var cfg = getCfg();
		if (!cfg) {
			return;
		}
		ensureDefaultPlace();
		var invoiceId = parseInt($("#invoiceid").val() || "0", 10) || 0;

		$.getJSON(cfg.ajaxUrl, {
			action: "get_delivery_meta",
			place: window.place,
			invoiceid: invoiceId,
			token: cfg.token
		}, function (data) {
			if (!data || data.result <= 0) {
				return;
			}
			showDeliveryModalDom(data);
		});
	};

	function showDeliveryModalDom(data) {
		var cfg = getCfg();
		$(".dogger-modal-overlay").remove();

		var overlay = $('<div class="dogger-modal-overlay"></div>');
		var card = $('<div class="dogger-modal-card"></div>');

		var header = $('<div class="dogger-modal-header"></div>');
		header.append($("<h3></h3>").text("🛵 " + cfg.i18n.deliveryModalTitle + " (" + (data.channel_label || window.place) + ")"));
		var closeBtn = $('<button type="button" class="dogger-modal-close">&times;</button>').on("click", function () {
			overlay.remove();
		});
		header.append(closeBtn);
		card.append(header);

		var body = $('<div class="dogger-modal-body"></div>');
		var formGrid = $('<div class="dogger-form-grid"></div>');

		var inName = $('<input type="text">').val(data.customer_name || "").attr("placeholder", "Ej. Juan Pérez");
		var inPhone = $('<input type="text">').val(data.customer_phone || "").attr("placeholder", "Ej. 0414-1234567");
		var inAddr = $('<textarea rows="2"></textarea>').val(data.delivery_address || "").attr("placeholder", "Urbanización, calle, casa/edificio y punto de referencia...");
		var inDriver = $('<input type="text">').val(data.delivery_driver || "").attr("placeholder", "Ej. Pedro (Moto 1)");
		var inNotes = $('<input type="text">').val(data.delivery_notes || "").attr("placeholder", "Ej. Llamar al llegar / Pago móvil");
		var inFee = $('<input type="number" step="0.01" min="0">').val(Number(data.delivery_fee || 0).toFixed(2));

		formGrid.append($('<div class="dogger-form-group"></div>').append($("<label></label>").text(cfg.i18n.customerName)).append(inName));
		formGrid.append($('<div class="dogger-form-group"></div>').append($("<label></label>").text(cfg.i18n.customerPhone)).append(inPhone));
		formGrid.append($('<div class="dogger-form-group full"></div>').append($("<label></label>").text(cfg.i18n.deliveryAddress)).append(inAddr));
		formGrid.append($('<div class="dogger-form-group"></div>').append($("<label></label>").text(cfg.i18n.deliveryDriver)).append(inDriver));
		formGrid.append($('<div class="dogger-form-group"></div>').append($("<label></label>").text(cfg.i18n.deliveryNotes)).append(inNotes));

		var feeGroup = $('<div class="dogger-form-group full"></div>');
		feeGroup.append($("<label></label>").text(cfg.i18n.deliveryFee + " (" + (cfg.currencySymbol || "$") + ")"));
		feeGroup.append(inFee);

		if (Array.isArray(cfg.deliveryFeePresets) && cfg.deliveryFeePresets.length > 0) {
			var presetsRow = $('<div class="dogger-fee-presets"></div>');
			cfg.deliveryFeePresets.forEach(function (amt) {
				var pBtn = $('<button type="button" class="dogger-fee-btn"></button>')
					.text(formatPriceWithSecondary(amt))
					.on("click", function () {
						inFee.val(Number(amt).toFixed(2));
					});
				presetsRow.append(pBtn);
			});
			feeGroup.append(presetsRow);
		}
		formGrid.append(feeGroup);
		body.append(formGrid);
		card.append(body);

		var footer = $('<div class="dogger-modal-footer"></div>');
		var cancelBtn = $('<button type="button" class="dogger-btn dogger-btn-cancel"></button>')
			.text(cfg.i18n.cancel)
			.on("click", function () {
				overlay.remove();
			});
		var saveBtn = $('<button type="button" class="dogger-btn dogger-btn-save"></button>')
			.text("✓ " + cfg.i18n.saveDelivery)
			.on("click", function () {
				saveBtn.prop("disabled", true);
				$.post(cfg.ajaxUrl, {
					action: "save_delivery_meta",
					token: cfg.token,
					place: window.place,
					customer_name: inName.val(),
					customer_phone: inPhone.val(),
					delivery_address: inAddr.val(),
					delivery_driver: inDriver.val(),
					delivery_notes: inNotes.val(),
					delivery_fee: inFee.val(),
					apply_fee: 1
				}, function (resp) {
					overlay.remove();
					var savedInvId = (resp && resp.invoiceid) ? parseInt(resp.invoiceid, 10) : (parseInt($("#invoiceid").val() || "0", 10) || 0);
					reloadPosLines(savedInvId);
				}, "json");
			});

		footer.append(cancelBtn).append(saveBtn);
		card.append(footer);
		overlay.append(card);
		$("body").append(overlay);
	}

	/* ---- 5. Thermal Kitchen Order & VirtualComanda Trigger ---- */
	function showDoggerToast(msg, isWarn) {
		var toast = $('<div class="dogger-toast"></div>')
			.text(msg)
			.css({
				position: "fixed",
				top: "18px",
				right: "18px",
				zIndex: 999999,
				padding: "12px 18px",
				borderRadius: "8px",
				fontWeight: "700",
				fontSize: "14px",
				color: "#fff",
				background: isWarn ? "#e67e22" : "#27ae60",
				boxShadow: "0 6px 18px rgba(0,0,0,0.3)"
			});
		$("body").append(toast);
		setTimeout(function () {
			toast.fadeOut(300, function () {
				toast.remove();
			});
		}, 2600);
	}

	window.DoggerPrintKitchenOrder = function (mode) {
		var cfg = getCfg();
		if (!cfg) {
			return;
		}
		ensureDefaultPlace();
		var invoiceId = parseInt($("#invoiceid").val() || "0", 10) || 0;
		var kitchenMode = cfg.kitchenMode || "both";

		function openThermalPrinter() {
			var url = cfg.kitchenUrl + "?place=" + encodeURIComponent(window.place) + "&facid=" + encodeURIComponent(invoiceId) + "&mode=" + encodeURIComponent(mode || "new") + "&token=" + encodeURIComponent(cfg.token);
			if ($.colorbox) {
				$.colorbox({
					href: url,
					width: "440px",
					height: "85%",
					transition: "none",
					iframe: true,
					title: cfg.i18n.kitchenOrder,
					onClosed: function () {
						window.DoggerAfterKitchenPrint();
					}
				});
			} else {
				window.open(url, "dogger_kitchen", "width=420,height=700,scrollbars=yes");
			}
		}

		if (kitchenMode === "printer") {
			openThermalPrinter();
			return;
		}

		var markPrinted = (kitchenMode === "virtual") ? 1 : 0;
		$.post(cfg.ajaxUrl, {
			action: "send_virtual_comanda",
			token: cfg.token,
			place: window.place,
			invoiceid: invoiceId,
			mark_printed: markPrinted
		}, function (resp) {
			if (kitchenMode === "virtual") {
				if (resp && resp.result > 0) {
					showDoggerToast("✓ " + (cfg.i18n.virtualSentOk || "Comanda enviada a VirtualComanda"), false);
					reloadPosLines(invoiceId);
				} else {
					showDoggerToast(cfg.i18n.virtualNoNewItems || "No hay productos nuevos pendientes por enviar", true);
				}
			} else {
				// 'both': virtual order created (if new items existed), now open thermal printer which marks special_code = 4
				openThermalPrinter();
			}
		}, "json");
	};

	window.DoggerAfterKitchenPrint = function () {
		var cfg = getCfg();
		reloadPosLines(0);
	};

	/* ---- 6. New / Clear Sale Button (Replaces redundant "Lugar / Floors()" button) ---- */
	window.DoggerNewOrClearSale = function () {
		var cfg = getCfg();
		if (!cfg) {
			return;
		}
		ensureDefaultPlace();

		// Check if we are currently viewing a closed/paid invoice (history after payment) or have draft lines
		var hasLines = $("table.postablelines tr.posinvoiceline").length > 0;
		var hasHistoryBanner = $("table.postablelines #buttonprint").length > 0;

		if (hasHistoryBanner && !hasLines) {
			// Just paid an order: reset view to a clean empty order on the current channel
			syncTakePosPlace(window.place, 0);
			reloadPosLines(0);
			return;
		}

		if (!hasLines) {
			syncTakePosPlace(window.place, 0);
			reloadPosLines(0);
			return;
		}

		if (!window.confirm(cfg.i18n.confirmClearOrder || "¿Desea vaciar / descartar el pedido actual de esta cuenta?")) {
			return;
		}

		$.post(cfg.ajaxUrl, {
			action: "clear_place_order",
			place: window.place,
			token: cfg.token
		}, function () {
			syncTakePosPlace(window.place, 0);
			reloadPosLines(0);
		}, "json");
	};

	function replaceRedundantButtons() {
		var cfg = getCfg();
		if (!cfg) {
			return;
		}
		// Replace the redundant "Lugar" (Floors()) or native "New()" button with Dogger "Nueva / Vaciar"
		var placeBtn = $("button[onclick*=\"Floors()\"], button[onclick*=\"New()\"]").first();
		if (placeBtn.length) {
			placeBtn.attr("onclick", "DoggerNewOrClearSale();");
			placeBtn.html('<span class="fa fa-plus-circle paddingrightonly"></span><div class="trunc">' + $("<span>").text(cfg.i18n.newSale || "Nueva / Vaciar").html() + '</div>');
		}
		// Hide the redundant native "Suplementos" button (supplements are managed inside the Dogger Customize modal)
		$("button[onclick*=\"LoadProducts('supplements')\"]").hide();
		// Hide the redundant upper shoppingcart parallel sales icons so the operator only uses the Dogger Channel Bar
		$("#shoppingcart").hide();
	}

	/* ---- Init & AJAX Listeners ---- */
	$(document).ready(function () {
		ensureDefaultPlace();
		// Override native TakePOS Refresh() so it never calls invoice.php with place=0 or a stale invoiceid
		window.Refresh = function () {
			ensureDefaultPlace();
			var invId = parseInt($("#invoiceid").val() || "0", 10) || 0;
			reloadPosLines(invId);
		};
		renderChannelBar();
		replaceRedundantButtons();
		decorateProductTiles();
		window.doggerRefreshPlacesStatus();

		$(document).ajaxComplete(function (event, xhr, settings) {
			var url = (settings && settings.url) ? String(settings.url) : "";
			if (url.indexOf("/takepos/ajax/ajax.php") >= 0 && (/[?&]action=getProducts(&|$)/.test(url) || /[?&]action=search(&|$)/.test(url))) {
				decorateProductTiles();
			}
			if (url.indexOf("/takepos/invoice.php") >= 0) {
				$("#shoppingcart").hide();
				window.doggerRefreshPlacesStatus();
			}
		});
	});
})(jQuery);
