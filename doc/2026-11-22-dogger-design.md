# Dogger Module — Design Specification

## 1. Intent and Why
`dogger` is an external Dolibarr 24.0.2 module (`custom/dogger`) that adapts TakePOS for a fast-food restaurant (hot dogs, hamburgers, soft drinks, juices, and simple desserts) while staying 100% configurable and reusable for future fast-food or restaurant clients.

Customers eat at tables, order at the counter to go ("Ocasional"), or order via "Delivery", and **pay at the end**. Kitchen staff prepare orders from an **80 mm thermal kitchen order ticket ("Comanda")**. The cashier uses **POSPlus** (`custom/posplus`) for multicurrency display, shift cash counting, and final payment/fiscal receipt printing, so `dogger` must integrate seamlessly with `posplus` and native TakePOS without collisions or core file edits.

## 2. Goals, Non-Goals, and Anti-Goals

### Goals
- **Multi-Channel / Multi-Table Bar in TakePOS**: Fast switching between **Tables (`Mesa 1..N`)**, **Walk-in / To-Go slots (`Ocasional 1..M`)**, and **Delivery slots (`Delivery 1..K`)**, with `N`, `M`, `K` configurable in `dogger` setup (`N=6` by default, expandable at any time). Each button shows live occupation state and draft total.
- **Hybrid Product Customization**:
  - **Normal tap on a product tile**: Adds the item immediately to the ticket (zero friction).
  - **Customize trigger**: A `⚙️` badge on customizable product tiles AND a **"Personalizar"** button on any ticket line open a touch-friendly modal with:
    1. **Exclusions / Preparation options (no extra cost)**: Selectable chips (e.g., *Sin cebolla*, *Sin salsa*, *Sin repollo*, *Sin papitas*, *Sin mayonesa*, *Sin mostaza*, or beverage options like *Sin hielo*, *Sin azúcar*) plus an optional free-text note. Stored cleanly on the parent invoice line (`desc` and `options_order_notes` if present).
    2. **Paid Extras / Supplements**: Selectable extra products from a configured Extras category (e.g., *Extra Tocineta*, *Extra Queso Amarillo*, *Extra Queso de Mano*, *Extra Carne*, *Extra Huevo*, *Extra Papas*). Added/updated as **child invoice lines (`fk_parent_line = <parent_line_id>`)**.
    3. **Line Splitting on Partial Customization**: If an existing line has `qty > 1` (e.g., `3x Perro Caliente`) and the cashier customizes `1` unit, `dogger` decrements the original line to `2` and creates a new line of `1` with its modifiers and child extras.
- **Delivery Metadata & Shipping Fee**:
  - For Delivery slots (or any order switched to Delivery), a quick modal captures: **Customer Name, Phone/WhatsApp, Delivery Address / Reference, Rider/Driver Name, and Delivery Fee** (quick preset buttons or custom amount, added/updated as a "Servicio Delivery" service line on the invoice, and optionally linked/synced to the invoice metadata so it prints on both the Kitchen Comanda and the POSPlus receipt).
- **Thermal Kitchen Order Ticket ("Comanda Cocina" — 80 mm)**:
  - Dedicated button in TakePOS that opens an 80 mm thermal layout (`custom/dogger/kitchen_receipt.php`) and triggers `window.print()`.
  - Displays a prominent channel banner (**MESA 1..N**, **OCASIONAL**, or **DELIVERY** + delivery details), order number/ref, timestamp, operator, and grouped parent lines with their exclusions (`SIN CEBOLLA`) and indented child extras (`+ EXTRA TOCINETA`), **without prices**.
  - Tracks sent lines via `facturedet.special_code = 4` (native TakePOS convention): printing sends **only new/unsent lines** by default ("NUEVA COMANDA / ADICIONAL"), with a toggle/button to **Reprint Full Kitchen Order** ("REIMPRESIÓN COMPLETA").
- **100% Adaptable Admin Setup & Idempotent Sample Data Loader**:
  - Setup page (`custom/dogger/admin/setup.php`) to configure:
    - Number of Tables (`DOGGER_NUM_TABLES`, default `6`), Ocasional slots (`DOGGER_NUM_OCASIONAL`, default `4`), Delivery slots (`DOGGER_NUM_DELIVERY`, default `4`).
    - Customizable product categories and Extras/Supplements category (`DOGGER_EXTRAS_CATEGORY_ID`).
    - Delivery fee service product (`DOGGER_DELIVERY_PRODUCT_ID`) and default delivery fee presets.
    - Manageable table of modifiers (`llx_dogger_modifier`: label, type/group, optional category filter, sort order, active flag).
  - One-click **"Cargar / Restaurar Menú de Ejemplo"** button (with CSRF token and confirmation) that idempotently creates/updates categories, products (Hot Dogs, Hamburgers, Soft Drinks, Juices, Desserts, Extras, Delivery Service), and default modifiers by `ref` (`DOG-*`), suitable for testing and production demos.

### Non-Goals
- Full delivery fleet GPS tracking or external delivery app API integration.
- Recipe/BOM raw-ingredient decomposition for base dishes (stock is tracked at product and paid-extra product level).

### Anti-Goals (Failure Conditions)
- **Modifying Dolibarr core files (`takepos/*`) or `custom/posplus/*` files**: All integration must live inside `custom/dogger` using hooks, endpoints, JS, and CSS.
- **Colliding with `posplus` hooks**:
  - Must not overwrite `posplus`'s `ActionButtons` replacement when `POSPLUS_CASHCOUNT` is enabled.
  - Must not break `posplus`'s `TakeposReceipt` fiscal ticket, multicurrency price display (`completeJSProductDisplay`), payment modal (`PosplusPayPlus()`), or numpad keyboard handler.
  - Must work even when `posplus` disables `MODIFICAR_PRECIO` (hence paid extras are child product lines with their own product price, not manual price overrides).

## 3. Constraints & Dolibarr Conventions
- Target: Dolibarr 24.0.2, PHP >= 7.2 compatible syntax, PSR-12 with **Tab indentation**.
- Database tables prefixed with `llx_` (`llx_dogger_modifier`, `llx_dogger_order_meta`), created automatically in `modDogger::init()` via `_load_tables('/dogger/sql/')`.
- Use `$db->query()`, `$db->escape()`, `(int)` / `(float)` casts, `GETPOST()` with type filters, `newToken()` / `currentToken()`, and `$langs->trans()` (`en_US` and `es_ES` / `es_VE` translation files).
- No commits or pushes unless explicitly requested by the user.

## 4. Approaches Considered

### Approach 1: Hook-Based TakePOS Integration + Dedicated `dogger` Tables (`llx_dogger_modifier`, `llx_dogger_order_meta`) + Child Lines for Paid Extras (Selected)
- **How it works**:
  - Registers hooks in `modDogger` for `main`, `takeposfrontend`, and `takeposinvoice` with hook priority `60` (runs after `posplus` priority `50` so it can append or bind cleanly without being wiped by `posplus`).
  - Uses alphanumeric `place` codes accepted natively by TakePOS (`GETPOST('place', 'aZ09')`):
    - Tables: `M1` .. `M{N}` (or numeric IDs synced with `llx_takepos_floor_tables` so native `floors.php` also stays consistent).
    - Ocasional: `OC1` .. `OC{M}`
    - Delivery: `DL1` .. `DL{K}`
  - Stores modifiers in `llx_dogger_modifier` (configurable per category or global) and per-invoice channel/delivery metadata in `llx_dogger_order_meta` (linked to `fk_facture`).
  - Stores exclusions/notes in the parent line's `description` (`facturedet.description`) and paid extras as child lines (`facturedet.fk_parent_line`), which native `takepos/invoice.php` already renders indented with `rightarrow.png` and deletes cascade-style via `takeposDeleteLineWithChildren()`.
- **Trade-offs**: Adds two lightweight SQL tables in `custom/dogger/sql/`, in exchange for structured multi-client configuration, zero core changes, and full compatibility with `posplus`.

### Approach 2: Constants + Extrafields Only (Rejected)
- **How it works**: Stores modifiers as comma-separated strings in `llx_const` and delivery details in `note_public`.
- **Why rejected**: Harder to maintain category-specific modifiers for different restaurant clients and mixes structured delivery fields with free invoice notes.

## 5. Detailed Design (What We Decided)

### 5.1 Database Schema (`custom/dogger/sql/`)
1. `llx_dogger_modifier`:
   - `rowid` INT AUTO_INCREMENT PRIMARY KEY
   - `entity` INT DEFAULT 1 NOT NULL
   - `code` VARCHAR(64) NOT NULL
   - `label` VARCHAR(128) NOT NULL (e.g., `"Sin cebolla"`, `"Sin salsa"`)
   - `fk_categorie` INT DEFAULT NULL (NULL = applies to all customizable food categories; or specific category ID, e.g., Burgers vs Juices)
   - `position` INT DEFAULT 10
   - `active` TINYINT DEFAULT 1
2. `llx_dogger_order_meta`:
   - `rowid` INT AUTO_INCREMENT PRIMARY KEY
   - `entity` INT DEFAULT 1 NOT NULL
   - `fk_facture` INT NOT NULL UNIQUE
   - `channel_type` VARCHAR(16) NOT NULL (`'MESA'`, `'OCASIONAL'`, `'DELIVERY'`)
   - `channel_code` VARCHAR(16) NOT NULL (e.g., `'M1'`, `'OC1'`, `'DL1'`)
   - `channel_label` VARCHAR(64) NOT NULL (e.g., `'Mesa 1'`, `'Ocasional 1'`, `'Delivery 1'`)
   - `customer_name` VARCHAR(128) DEFAULT NULL
   - `customer_phone` VARCHAR(64) DEFAULT NULL
   - `delivery_address` TEXT DEFAULT NULL
   - `delivery_driver` VARCHAR(128) DEFAULT NULL
   - `delivery_notes` VARCHAR(255) DEFAULT NULL
   - `tms` TIMESTAMP

### 5.2 Channel & Table Selector Bar in TakePOS
- Injected at the top of the TakePOS interface via `ActionsDogger::addHtmlHeader()` + `custom/dogger/js/dogger_pos.js` and `custom/dogger/css/dogger_pos.css`.
- Displays three grouped sections of compact, touch-friendly pill buttons:
  - **Mesas**: `Mesa 1` .. `Mesa N` (`DOGGER_NUM_TABLES`, default 6).
  - **Ocasional (Para Llevar)**: `Ocasional 1` .. `Ocasional M` (`DOGGER_NUM_OCASIONAL`, default 4).
  - **Delivery**: `Delivery 1` .. `Delivery K` (`DOGGER_NUM_DELIVERY`, default 4).
- Polling / Refresh on every `#poslines` reload (`ajaxComplete` on `takepos/invoice.php`): queries `custom/dogger/ajax/dogger_ajax.php?action=get_places_status` to highlight occupied places (red/amber badge with item count and total in active currency) vs free places (green/neutral), and marks the currently active `place`.
- Clicking any button switches TakePOS `place` (`place = code; Refresh();`) and automatically records/ensures the channel metadata for that draft invoice.
- Also syncs the invoice header in `#poslines` (`completeTakePosInvoiceHeader`) to display a clear badge: e.g., **`[MESA 3]`**, **`[OCASIONAL 1 - PARA LLEVAR]`**, or **`[DELIVERY 1 - Juan Pérez | 📞 0414-... | 🛵 Pedro]`** with a quick **"Datos Delivery"** edit button.

### 5.3 Hybrid Product Customization Workflow
- **Category Classification**:
  - Customizable categories (`DOGGER_CUSTOMIZABLE_CATEGORIES`): defaults to the created *Perros Calientes*, *Hamburguesas*, and optionally *Jugos* categories (all configurable in setup).
  - Non-customizable categories (*Refrescos*, *Postres*): never show the `⚙️` customization badge on the product tile (though any ticket line can still have a note added via the line button).
- **On the Product Grid (`div5`)**:
  - Normal click on the product tile calls TakePOS native `ClickProduct()` / `AddProduct()` immediately.
  - Customizable products get a top-left touch badge `⚙️ Personalizar` injected on `ajaxComplete` (`getProducts` / `search`). Tapping `⚙️` (`event.stopPropagation()`) opens the Dogger Customization Modal to add the item pre-customized.
- **On the Invoice Lines (`#poslines`)**:
  - Injected via `completeTakePosInvoiceLine` / JS on parent product lines: a compact **`⚙️ Personalizar`** button right on the line (and a toolbar button for the currently `selectedline`).
  - Clicking it opens the Dogger Customization Modal for that line:
    - Shows current exclusions/notes and current child extras (`fk_parent_line = line.id`).
    - If `line.qty > 1`, displays a selector: *"Aplicar a: [1 unidad (separar línea)] / [Todas las X unidades]"* (defaulting to **1 unidad (separar línea)** when `qty > 1`).
    - **Exclusions / Preparation chips**: Loaded from `llx_dogger_modifier` matching the product's category (or global). Toggling chips builds a clean uppercase tag list in the parent line's `description`, e.g. `SIN CEBOLLA, SIN SALSA | Nota: bien caliente`.
    - **Extras with cost**: Loaded from products in `DOGGER_EXTRAS_CATEGORY_ID`, showing each extra's price in main currency (and secondary currency if `posplusMulticurrencyRate` is active). Cashier can tap `+` / `-` on any extra.
    - On **Save (`action=save_customization` in `dogger_ajax.php`)**:
      - Prevents `TAKEPOS_GROUP_SAME_PRODUCT` from merging distinct customized items.
      - Updates or splits the parent line, updates `description` (and sets `special_code = 0` if modified after printing so kitchen knows), and syncs child `FactureLigne` rows (`fk_parent_line = $parentLineId`) using Dolibarr's native `$invoice->addline()` / `$invoice->updateline()` / `$invoice->deleteline()` and `$invoice->update_price(1)`.

### 5.4 Delivery Details Modal & POSPlus Receipt Integration
- When a `DL*` (Delivery) place is active—or when the cashier clicks **"🛵 Datos Delivery"** in the invoice header—a modal allows entering:
  - **Cliente (Nombre)** & **Teléfono**
  - **Dirección de Entrega / Referencia**
  - **Motorizado / Repartidor**
  - **Tarifa de Delivery**: Quick preset buttons (e.g., `Gratis`, `$1.00`, `$2.00`, `$3.00`, or custom amount) which automatically add/update the "Servicio Delivery" product line on the invoice.
- **Integration with `posplus` Fiscal Ticket (`TakeposReceipt`)**:
  - `posplus` prints `$line->product_label` and `$line->desc` on `takepos/receipt.php`.
  - When `dogger` saves exclusions on a parent line, it formats `facturedet.description` (or appends to label/desc when rendered) and ensures child extra lines have clear labels (`+ Extra Tocineta`).
  - Furthermore, in `ActionsDogger::TakeposReceipt` (or via a before/after hook on `receipt.php`), since `ActionsPosplus::TakeposReceipt` sets `$this->resprints` and returns `0` (and `receipt.php` prints `$hookmanager->resPrint`), `ActionsDogger` (running at priority `60`, after `ActionsPosplus` at `50`) inspects `$hookmanager->resPrint` and injects the **Channel Banner (`MESA X` / `OCASIONAL` / `DELIVERY` + Delivery Address, Phone & Driver)** and the parent line's customization notes (`SIN CEBOLLA...`) directly into the 80 mm ticket HTML if not already shown by `$line->product_label`. This guarantees 0 changes to `posplus` files while making the fiscal ticket show every detail!

### 5.5 Kitchen Order Thermal Ticket (`custom/dogger/kitchen_receipt.php`)
- Added to TakePOS via `ActionButtons` hook (compatible with `posplus`: appends the **"🍔 Comanda Cocina"** button whether `POSPLUS_CASHCOUNT` is on or off) and also placed as a quick action button in the channel bar.
- Clicking **"Comanda Cocina"** opens `custom/dogger/kitchen_receipt.php?place=...&facid=...` in a popup/print window:
  - 80 mm high-contrast thermal monospace layout (`max-width: 76mm`).
  - Huge inverted/bordered header with **`MESA 1`** / **`OCASIONAL 1 (PARA LLEVAR)`** / **`DELIVERY 1`**.
  - If **Delivery**, prints Customer Name, Phone, Address, Driver, and Notes box.
  - Prints Date, Hour (operator timezone), Order/Draft Ref, and Operator.
  - Filters lines:
    - By default (`mode=new`), prints parent lines (and their child extras) where `special_code != 4` (or where a child extra has `special_code != 4`). If all lines were already sent (`special_code == 4`), automatically offers/switches to **`REIMPRESIÓN COMPLETA` (`mode=all`)**.
    - Marks printed lines with `special_code = 4` so subsequent rounds on the same table only print newly added items.
    - Excludes the "Servicio Delivery" fee line from the kitchen preparation list.
  - Auto-triggers `window.print()` on load, with on-screen buttons `[🖨️ Imprimir]`, `[🔄 Reimprimir Todo]`, `[✖ Cerrar]`.

### 5.6 Sample Data Catalog (`Cargar / Restaurar Data de Ejemplo`)
Accessible from `custom/dogger/admin/setup.php` (and `doggerindex.php`). Creates/updates idempotently:
- **Categories**:
  1. `Perros Calientes` (Customizable)
  2. `Hamburguesas` (Customizable)
  3. `Refrescos` (Direct)
  4. `Jugos Naturales` (Customizable with drink modifiers)
  5. `Postres` (Direct)
  6. `Extras y Adicionales` (Linked to `DOGGER_EXTRAS_CATEGORY_ID`)
- **Products (with realistic base prices in main currency)**:
  - *Perros Calientes*: `DOG-PC01` Perro Caliente Sencillo (\$1.50), `DOG-PC02` Perro Caliente Especial con Queso y Tocineta (\$2.50), `DOG-PC03` Super Perro Jumbo (\$3.50), `DOG-PC04` Choripán Clásico (\$3.00).
  - *Hamburguesas*: `DOG-HB01` Hamburguesa Clásica de Carne (\$3.50), `DOG-HB02` Cheeseburger Especial (\$4.50), `DOG-HB03` Hamburguesa Doble Bacon (\$6.00), `DOG-HB04` Hamburguesa Crispy Pollo (\$4.50), `DOG-HB05` Hamburguesa Mixta Todoterreno (\$6.50).
  - *Refrescos*: `DOG-RF01` Coca-Cola 355ml (\$1.00), `DOG-RF02` Pepsi 355ml (\$1.00), `DOG-RF03` Chinotto / Seven Up 355ml (\$1.00), `DOG-RF04` Malta 355ml (\$1.20), `DOG-RF05` Agua Mineral 500ml (\$0.80), `DOG-RF06` Refresco Familiar 1.5L (\$2.50).
  - *Jugos Naturales*: `DOG-JG01` Jugo de Parchita (Maracuyá) (\$1.50), `DOG-JG02` Jugo de Fresa (\$2.00), `DOG-JG03` Jugo de Mango (\$1.50), `DOG-JG04` Papelón con Limón (\$1.20), `DOG-JG05` Cocada Pequeña (\$2.50).
  - *Postres*: `DOG-PS01` Barquilla / Cono de Helado (\$1.20), `DOG-PS02` Sundae de Chocolate (\$2.00), `DOG-PS03` Porción de Quesillo (\$2.50), `DOG-PS04` Brownie con Helado (\$3.00), `DOG-PS05` Ración de Tequeños Dulces / Churros (\$2.50).
  - *Extras y Adicionales*: `DOG-EX01` Extra Tocineta (\$1.00), `DOG-EX02` Extra Queso Amarillo (\$0.75), `DOG-EX03` Extra Queso de Mano / Guayanés (\$1.00), `DOG-EX04` Extra Carne de Hamburguesa (\$2.00), `DOG-EX05` Extra Salchicha (\$1.00), `DOG-EX06` Extra Huevo Frito (\$0.50), `DOG-EX07` Extra Papas Fritas (\$1.50).
  - *Servicio*: `DOG-DLV01` Servicio de Delivery (\$2.00, service type).
- **Default Modifiers (`llx_dogger_modifier`)**:
  - Food modifiers (*Perros Calientes* & *Hamburguesas*): `Sin cebolla`, `Sin salsa de tomate`, `Sin mayonesa`, `Sin mostaza`, `Sin repollo / ensalada`, `Sin papitas`, `Salsas aparte`, `Bien cocido`.
  - Juice modifiers (*Jugos Naturales*): `Sin azúcar`, `Poco hielo`, `Sin hielo`, `Para llevar sellado`.

## 6. Left to the Builder
- Exact CSS styling of the channel bar and customization modal to match Dolibarr/TakePOS dark & light themes cleanly.
- SVG/generated placeholder images or icons for sample categories and products if desired.
- Internal helper class organization under `custom/dogger/class/` (`dogger.class.php`, `actions_dogger.class.php`, `doggersetup.class.php`).
