# Dogger Fast-Food POS Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the `dogger` external module for Dolibarr 24.0.2 to adapt TakePOS for a fast-food restaurant with configurable tables (`Mesa 1..N`), walk-in orders (`Ocasional 1..M`), and `Delivery 1..K` slots, hybrid product customization (free exclusions/notes + paid extras as child lines), delivery metadata & fee management, 80 mm thermal kitchen order printing ("Comanda Cocina"), and an idempotent sample menu loader, coexisting seamlessly with `posplus`.

**Architecture:** `dogger` lives entirely in `custom/dogger`, registers TakePOS hooks (`main`, `takeposfrontend`, `takeposinvoice`) at priority `60` (running right after `posplus` at `50`), and stores configurable modifiers and per-order channel/delivery metadata in two module tables (`llx_dogger_modifier`, `llx_dogger_order_meta`). A dedicated AJAX endpoint (`custom/dogger/ajax/dogger_ajax.php`), frontend assets (`custom/dogger/js/dogger_pos.js`, `custom/dogger/css/dogger_pos.css`), and thermal kitchen ticket renderer (`custom/dogger/kitchen_receipt.php`) drive the POS workflow without modifying any Dolibarr core or `posplus` files.

**Tech Stack:** PHP (compatible with PHP >= 7.2, PSR-12 with Tab indentation), Dolibarr 24.0.2 (`DoliDB`, `Facture`, `Product`, `Categorie`, `FormSetup`, `CommonHookActions`), jQuery / TakePOS frontend, MySQL (`llx_` tables).

**Spec:** `custom/dogger/doc/2026-11-22-dogger-design.md`

## Global Constraints

- Target Dolibarr 24.0.2 (`phpmin = array(7, 2)`), PSR-12 with **Tab indentation** (never spaces for indentation).
- Do not modify any Dolibarr core file (`takepos/*`) or any `custom/posplus/*` file.
- Use Dolibarr database methods (`$db->query()`, `$db->escape()`, `(int)` / `(float)` casts), `GETPOST()` with type filters, and `newToken()` / `currentToken()` CSRF tokens.
- All database tables must use the `llx_` prefix (`llx_dogger_modifier`, `llx_dogger_order_meta`).
- All user-facing strings must use `$langs->trans()` with PascalCase keys in `custom/dogger/langs/en_US/dogger.lang` and `custom/dogger/langs/es_ES/dogger.lang` (plus `es_VE/dogger.lang` copy/fallback).
- Never commit or push anything unless the user explicitly asks for it (`AGENTS.md` critical rule).
- Never coexist in conflict with `posplus`: preserve `posplus`'s `ActionButtons` array (even when `POSPLUS_CASHCOUNT` is enabled and returns `1`), preserve `posplus` multicurrency formatting, and work when `MODIFICAR_PRECIO` is `0`.

## Review Focus

1. **Grouping collision (`TAKEPOS_GROUP_SAME_PRODUCT`)**: When a cashier adds a customized product (or customizes 1 unit out of a line with `qty > 1`), TakePOS must not merge the customized line back into an uncustomized line of the same product.
2. **Splitting a line with `qty > 1` on partial customization**: Customizing 1 unit of a `3x Perro Caliente` line must reduce the original line to `qty = 2` and create a separate `1x Perro Caliente` line with the selected exclusions and child extra lines, keeping invoice totals accurate.
3. **`ActionButtons` coexistence when `POSPLUS_CASHCOUNT = 1`**: `ActionsPosplus::actionButtons()` returns `1` and puts its replacement menu list in `$this->results = array($menus)`. `ActionsDogger::actionButtons()` (running at priority `60`) must read the already-populated `$hookmanager->resArray` (or `$parameters['menus']` when `resArray` is empty), append the `Comanda Cocina` button, and return `1` so both `posplus` shift buttons and `dogger` kitchen button appear.
4. **Re-sending a kitchen order after adding a second round**: Lines already printed to kitchen have `facturedet.special_code = 4`. Adding a new item or a new extra to an existing table must print only the lines with `special_code != 4` in default `mode=new`, while `mode=all` reprints the entire order.
5. **Idempotent sample data loading (`Cargar / Restaurar Data de Ejemplo`)**: Clicking the loader button twice in production/testing must update or reuse existing `DOG-*` products, categories, and modifiers by `ref`/`code` without creating duplicate products, duplicate categories, or duplicate modifiers.

---

### Task 1: Module Descriptor, SQL Schema, Translations, and Core Data Classes

**Files:**
- Create: `custom/dogger/sql/llx_dogger_modifier.sql`
- Create: `custom/dogger/sql/llx_dogger_modifier.key.sql`
- Create: `custom/dogger/sql/llx_dogger_order_meta.sql`
- Create: `custom/dogger/sql/llx_dogger_order_meta.key.sql`
- Create: `custom/dogger/class/doggermodifier.class.php`
- Create: `custom/dogger/class/doggerordermeta.class.php`
- Modify: `custom/dogger/core/modules/modDogger.class.php`
- Modify: `custom/dogger/langs/en_US/dogger.lang`
- Create: `custom/dogger/langs/es_ES/dogger.lang`
- Create: `custom/dogger/langs/es_VE/dogger.lang`

**Interfaces:**
- Produces:
  - SQL tables `llx_dogger_modifier` and `llx_dogger_order_meta`
  - `DoggerModifier` (`custom/dogger/class/doggermodifier.class.php`):
    - `create(User $user): int`
    - `fetch(int $id, string $code = ''): int`
    - `update(User $user): int`
    - `delete(User $user): int`
    - `fetchAllActive(int $fk_categorie = 0): array<int,DoggerModifier>`
  - `DoggerOrderMeta` (`custom/dogger/class/doggerordermeta.class.php`):
    - `fetchByInvoice(int $fk_facture): int`
    - `upsertForInvoice(int $fk_facture, array $data): int`
    - `parsePlaceCode(string $place): array{channel_type:string,channel_code:string,channel_label:string,slot_number:int}`

- [ ] **Step 1: Create SQL table definitions in `custom/dogger/sql/`**

Create `llx_dogger_modifier.sql`, `llx_dogger_modifier.key.sql`, `llx_dogger_order_meta.sql`, and `llx_dogger_order_meta.key.sql` matching Section 5.1 of the spec, with unique index `(entity, code)` on `llx_dogger_modifier` and unique index `(entity, fk_facture)` on `llx_dogger_order_meta`.

- [ ] **Step 2: Configure `modDogger.class.php` hooks, constants, permissions, and menu**

Update `custom/dogger/core/modules/modDogger.class.php`:
- Set `$this->picto = 'fa-hotdog';` (or `'fa-hamburger'`)
- Register hooks in `$this->module_parts['hooks']`: `array('main', 'takeposfrontend', 'takeposinvoice')`
- Define default constants in `$this->const`:
  - `DOGGER_NUM_TABLES` = `6`
  - `DOGGER_NUM_OCASIONAL` = `4`
  - `DOGGER_NUM_DELIVERY` = `4`
  - `DOGGER_DELIVERY_FEES_PRESETS` = `'0,1,2,3'`
- Define permissions `dogger->read`, `dogger->write`, `dogger->setup`.

- [ ] **Step 3: Implement `DoggerModifier` and `DoggerOrderMeta` classes**

Implement `custom/dogger/class/doggermodifier.class.php` and `custom/dogger/class/doggerordermeta.class.php`.
In `DoggerOrderMeta::parsePlaceCode($place)`:
- `'M1'..'M99'` (or numeric `'1'..'99'`) -> `channel_type = 'MESA'`, `channel_code = 'M'.$n`, `channel_label = 'Mesa '.$n`
- `'OC1'..'OC99'` -> `channel_type = 'OCASIONAL'`, `channel_code = 'OC'.$n`, `channel_label = 'Ocasional '.$n`
- `'DL1'..'DL99'` -> `channel_type = 'DELIVERY'`, `channel_code = 'DL'.$n`, `channel_label = 'Delivery '.$n`
- Empty or `'0'` -> defaults to `channel_type = 'OCASIONAL'`, `channel_code = 'OC1'`, `channel_label = 'Ocasional 1'`.

- [ ] **Step 4: Populate translation files (`en_US`, `es_ES`, `es_VE`)**

Add all PascalCase translation keys for setup, channels, customization modal, delivery modal, kitchen receipt, and sample data loader in `custom/dogger/langs/en_US/dogger.lang`, `custom/dogger/langs/es_ES/dogger.lang`, and `custom/dogger/langs/es_VE/dogger.lang`.

- [ ] **Step 5: Verify syntax and SQL loading via CLI test script**

Run: `php -l custom/dogger/core/modules/modDogger.class.php custom/dogger/class/doggermodifier.class.php custom/dogger/class/doggerordermeta.class.php`
And execute a quick CLI verification with `php -r` bootstrapping `master.inc.php` to instantiate `modDogger($db)`, call `$mod->init()`, and test `DoggerOrderMeta::parsePlaceCode('M3')`, `parsePlaceCode('OC2')`, `parsePlaceCode('DL1')`.
Expected: `No syntax errors detected`, `modDogger::init()` returns `1`, and tables `llx_dogger_modifier` and `llx_dogger_order_meta` exist in the database.

---

### Task 2: Idempotent Sample Data Loader, Library Helpers, and Admin Setup Page

**Files:**
- Create: `custom/dogger/class/doggersampledata.class.php`
- Modify: `custom/dogger/lib/dogger.lib.php`
- Modify: `custom/dogger/admin/setup.php`
- Modify: `custom/dogger/doggerindex.php`

**Interfaces:**
- Consumes: `DoggerModifier`, `DoggerOrderMeta` from Task 1.
- Produces:
  - `DoggerSampleData::loadSampleData(DoliDB $db, User $user): array{categories:int,products:int,modifiers:int,tables:int,errors:string[]}`
  - `dogger_get_places_config(DoliDB $db): array<int,array{code:string,type:string,label:string,number:int}>`
  - `dogger_get_customizable_category_ids(DoliDB $db): int[]`
  - `dogger_get_extras_products(DoliDB $db): array<int,array{id:int,ref:string,label:string,price_ht:float,price_ttc:float,tva_tx:float}>`

- [ ] **Step 1: Implement `dogger.lib.php` helper functions**

In `custom/dogger/lib/dogger.lib.php`, add:
- `dogger_get_places_config($db)`: returns the ordered list of configured places (`M1..M{N}`, `OC1..OC{M}`, `DL1..DL{K}`) based on `DOGGER_NUM_TABLES` (default 6), `DOGGER_NUM_OCASIONAL` (default 4), `DOGGER_NUM_DELIVERY` (default 4).
- `dogger_get_customizable_category_ids($db)`: reads `DOGGER_CUSTOMIZABLE_CATEGORIES` (comma/semicolon-separated category IDs).
- `dogger_get_extras_products($db)`: loads all active products belonging to category `getDolGlobalInt('DOGGER_EXTRAS_CATEGORY_ID')`.
- `dogger_sync_takepos_floor_tables($db, $numTables)`: ensures `llx_takepos_floor_tables` on floor 1 has at least `M1..M{$numTables}` so native TakePOS floor queries remain valid.

- [ ] **Step 2: Implement `DoggerSampleData::loadSampleData($db, $user)` in `custom/dogger/class/doggersampledata.class.php`**

Implement idempotent creation/update of:
1. Root POS category (if `TAKEPOS_ROOT_CATEGORY_ID` is set, create subcategories under it; otherwise create top-level categories and set `TAKEPOS_ROOT_CATEGORY_ID` if empty) for the 6 categories in Section 5.6 of the spec:
   - `Perros Calientes`, `Hamburguesas`, `Refrescos`, `Jugos Naturales`, `Postres`, `Extras y Adicionales`.
2. All 27 sample products + `DOG-DLV01` (`Servicio de Delivery`) from Section 5.6 of the spec, looked up by `ref` (`Product::fetch(0, $ref)`): if found, update label/price/selling status and ensure category link (`Categorie::add_type`); if not found, create via `$prod->create($user)` and `$prod->updatePrice(...)`.
3. Default modifiers in `llx_dogger_modifier` by `code`:
   - Food modifiers (`SIN_CEBOLLA`, `SIN_SALSA`, `SIN_MAYONESA`, `SIN_MOSTAZA`, `SIN_REPOLLO`, `SIN_PAPITAS`, `SALSAS_APARTE`, `BIEN_COCIDO`) linked to *Perros Calientes* and *Hamburguesas* (or global food).
   - Drink modifiers (`SIN_AZUCAR`, `POCO_HIELO`, `SIN_HIELO`, `PARA_LLEVAR_SELLADO`) linked to *Jugos Naturales*.
4. Save module constants automatically:
   - `DOGGER_EXTRAS_CATEGORY_ID` = ID of `Extras y Adicionales`
   - `DOGGER_DELIVERY_PRODUCT_ID` = ID of `DOG-DLV01`
   - `DOGGER_CUSTOMIZABLE_CATEGORIES` = IDs of `Perros Calientes`, `Hamburguesas`, `Jugos Naturales`
   - `TAKEPOS_SUPPLEMENTS_CATEGORY` = ID of `Extras y Adicionales`
   - Sync `M1..M{N}` in `llx_takepos_floor_tables`.

- [ ] **Step 3: Build `custom/dogger/admin/setup.php` and `custom/dogger/doggerindex.php`**

In `custom/dogger/admin/setup.php`:
- Section 1 (FormSetup):
  - `DOGGER_NUM_TABLES` (int, default 6)
  - `DOGGER_NUM_OCASIONAL` (int, default 4)
  - `DOGGER_NUM_DELIVERY` (int, default 4)
  - `DOGGER_CUSTOMIZABLE_CATEGORIES` (multiselect of product categories)
  - `DOGGER_EXTRAS_CATEGORY_ID` (category selector)
  - `DOGGER_DELIVERY_PRODUCT_ID` (product selector)
  - `DOGGER_DELIVERY_FEES_PRESETS` (string, e.g. `0,1,2,3`)
- Section 2 (Modifiers Manager Table):
  - Form to add/edit/toggle/delete modifiers in `llx_dogger_modifier` (Code, Label, Category filter, Position, Active) so any restaurant client can customize their options without code changes.
- Section 3 (Sample Data Loader Card):
  - Button **"🍔 Cargar / Restaurar Menú de Ejemplo (Perros, Hamburguesas, Bebidas, Postres y Extras)"** (`action=loadsampledata&token=...`) showing a summary of created/updated items.
In `custom/dogger/doggerindex.php`:
- Show a clean dashboard of active POS channels (Tables, Ocasional, Delivery currently occupied), quick link to TakePOS, quick link to Setup, and the button to load sample data if not loaded yet.

- [ ] **Step 4: Test `DoggerSampleData::loadSampleData` twice for idempotency**

Run a CLI test via `php -r` calling `DoggerSampleData::loadSampleData($db, $user)` twice in a row.
Expected: Both runs return `errors: []`, `categories: 6`, `products: 28`, `modifiers: 12`, and querying `llx_product WHERE ref LIKE 'DOG-%'` returns exactly 28 distinct rows (no duplicates).

---

### Task 3: POS AJAX Backend (`dogger_ajax.php`) — Channels, Customization, Line Splitting, and Delivery

**Files:**
- Create: `custom/dogger/ajax/dogger_ajax.php`
- Create: `custom/dogger/class/doggerpos.class.php`

**Interfaces:**
- Consumes: `DoggerModifier`, `DoggerOrderMeta`, `dogger.lib.php` from Tasks 1–2.
- Produces:
  - `DoggerPos` (`custom/dogger/class/doggerpos.class.php`):
    - `getPlacesStatus(int $terminal): array`
    - `getOrCreateDraftInvoice(string $place, int $terminal, User $user): Facture|null`
    - `getProductCustomizationOptions(int $fk_product, int $fk_line = 0, int $fk_facture = 0): array`
    - `saveLineCustomization(Facture $invoice, int $idproduct, int $idline, array $modifiers, string $note, array $extrasQty, string $applyMode, User $user): array{result:int,lineid:int,error:string}`
    - `saveDeliveryMeta(string $place, int $terminal, array $meta, float $deliveryFee, bool $applyFee, User $user): array{result:int,invoiceid:int,error:string}`
  - JSON endpoint `custom/dogger/ajax/dogger_ajax.php` supporting actions:
    - `get_places_status`
    - `get_customization_options`
    - `save_customization`
    - `get_delivery_meta`
    - `save_delivery_meta`

- [ ] **Step 1: Implement `DoggerPos` business logic in `custom/dogger/class/doggerpos.class.php`**

Implement the 5 methods on `DoggerPos`:
1. `getPlacesStatus($terminal)`:
   - Calls `dogger_get_places_config($this->db)`.
   - Batch-queries `llx_facture` for all draft refs `(PROV-POS{$terminal}-%)` in current entity, joined with `llx_dogger_order_meta`.
   - Returns each place with `occupied` (bool), `invoice_id`, `total_ttc`, `multicurrency_total_ttc`, `multicurrency_code`, `lines_count`, `unsent_kitchen_count` (lines with `special_code != 4`), and `meta` (delivery customer/driver summary).
2. `getProductCustomizationOptions($fk_product, $fk_line = 0, $fk_facture = 0)`:
   - Determines the product's categories and fetches matching active modifiers from `DoggerModifier::fetchAllActive()`.
   - Fetches available paid extras via `dogger_get_extras_products($this->db)`.
   - If `$fk_line > 0` and `$fk_facture > 0`, reads the existing parent line's `qty`, parses currently active modifiers and free note from `$line->desc`, and reads current child lines (`fk_parent_line == $fk_line`) to pre-fill extra quantities.
3. `saveLineCustomization($invoice, $idproduct, $idline, $modifiers, $note, $extrasQty, $applyMode, $user)`:
   - Builds formatted note string, e.g. `SIN CEBOLLA, SIN SALSA` + (`Nota: ...` if `$note !== ''`).
   - **Case A (`$idline <= 0` — adding a brand new pre-customized product from the product grid)**:
     - Creates the parent line via `$invoice->addline(...)` with `$description = $formattedNote` (never grouping with existing lines!).
   - **Case B (`$idline > 0` — customizing an existing line on the ticket)**:
     - Fetches the target line from `$invoice->lines`.
     - If `$line->qty > 1` and `$applyMode === 'split_one'`:
       - Decrements the original line's quantity to `$line->qty - 1` via `$invoice->updateline(...)`.
       - Creates a new line of `qty = 1` for `$line->fk_product` with `$description = $formattedNote`.
       - Sets `$targetLineId` to the newly created line ID.
     - Else (`qty == 1` or `$applyMode === 'all'`):
       - Updates the existing line's `$description = $formattedNote` via `$invoice->updateline(...)` and resets `special_code = 0` so kitchen sees the modification.
       - Deletes or updates previous child lines (`fk_parent_line == $idline`).
   - **Child Extras Sync**:
     - For each extra `$extraProductId => $eQty` where `$eQty > 0`:
       - Multiplies `$eQty` by the parent line's target quantity (1 if split, or `$parentQty` if applied to all).
       - Adds the child line via `$invoice->addline($extraProd->description, $pu_ht, $totalExtraQty, $tva_tx, $localtax1_tx, $localtax2_tx, $extraProductId, 0, '', 0, 0, 0, 0, $price_base_type, $pu_ttc, $extraProd->type, -1, 0, '', 0, $targetLineId, ...)` with `$fk_parent_line = $targetLineId`.
   - Calls `$invoice->update_price(1)` and ensures `DoggerOrderMeta` exists for `$invoice->id`.
4. `saveDeliveryMeta($place, $terminal, $meta, $deliveryFee, $applyFee, $user)`:
   - Ensures draft invoice exists for `($place, $terminal)` (or uses current `$invoiceid` if passed).
   - Upserts `llx_dogger_order_meta` with `customer_name`, `customer_phone`, `delivery_address`, `delivery_driver`, `delivery_notes`.
   - If `$applyFee` is true and `DOGGER_DELIVERY_PRODUCT_ID > 0`:
     - Looks for an existing line on `$invoice` with `fk_product == DOGGER_DELIVERY_PRODUCT_ID`.
     - If `$deliveryFee <= 0`, removes that line if present; if `$deliveryFee > 0`, adds or updates the delivery service line at `$deliveryFee` (handling TTC/HT and multicurrency rate via `$invoice->multicurrency_tx`) and sets its `special_code = 4` so it doesn't trigger kitchen food preparation by itself.

- [ ] **Step 2: Create `custom/dogger/ajax/dogger_ajax.php`**

Create the JSON controller checking `$user->hasRight('takepos', 'run')`, validating CSRF tokens on POST requests, dispatching the 5 actions to `DoggerPos`, and returning `application/json`.

- [ ] **Step 3: Test `DoggerPos` customization, line splitting, child extras, and delivery metadata**

Run a CLI verification script with `php -r` that:
1. Creates a test draft POS invoice `(PROV-POS1-M1)`.
2. Adds `3x` `DOG-PC01` (Perro Caliente Sencillo).
3. Calls `saveLineCustomization()` on that line with `applyMode = 'split_one'`, modifiers `['SIN CEBOLLA', 'SIN SALSA']`, and extra `DOG-EX01` (Extra Tocineta) `qty = 1`.
4. Verifies that the invoice now has:
   - Line 1: `qty = 2`, `DOG-PC01` (no modifiers)
   - Line 2: `qty = 1`, `DOG-PC01`, `desc = 'SIN CEBOLLA, SIN SALSA'`
   - Line 3: `qty = 1`, `DOG-EX01`, `fk_parent_line = Line 2 ID`
5. Cleans up the test draft invoice.
Expected: All assertions pass and `$invoice->total_ttc` equals `2 * 1.50 + 1 * 1.50 + 1 * 1.00 = 5.50`.

---

### Task 4: Kitchen Order Thermal Receipt (`custom/dogger/kitchen_receipt.php`)

**Files:**
- Create: `custom/dogger/kitchen_receipt.php`

**Interfaces:**
- Consumes: `DoggerOrderMeta`, `DoggerPos` from Tasks 1–3.
- Produces:
  - `custom/dogger/kitchen_receipt.php?place=<place>&facid=<id>&mode=<new|all>`

- [ ] **Step 1: Implement `custom/dogger/kitchen_receipt.php`**

Build the 80 mm thermal kitchen order page:
- Access control: `$user->hasRight('takepos', 'run')`.
- Resolves invoice by `facid` or `(PROV-POS{$terminal}-{$place})`.
- Loads `DoggerOrderMeta` for the invoice (falling back to `DoggerOrderMeta::parsePlaceCode($place)`).
- Separates parent lines (`empty($line->fk_parent_line)`) and child extra lines (`$childrenByParent[$line->fk_parent_line][] = $line`), skipping `DOGGER_DELIVERY_PRODUCT_ID`.
- Determines lines to print:
  - In `mode=new` (default): includes any parent line where `$parent->special_code != 4` OR any of its children has `$child->special_code != 4`.
  - If no lines are pending in `mode=new`, automatically switches to `mode=all` and displays a banner **`*** REIMPRESIÓN COMPLETA ***`**, or if the invoice has 0 lines, shows a friendly "Sin productos en la cuenta actual" message.
- Renders 80 mm thermal layout (`max-width: 76mm; font-family: "Courier New", Courier, monospace;`):
  - High-contrast black-on-white / bordered channel header: e.g. **`MESA 1`**, **`OCASIONAL 1 - PARA LLEVAR`**, or **`DELIVERY 1`**.
  - When `channel_type === 'DELIVERY'` (or delivery meta fields are filled), prints a bordered block with **Cliente, Teléfono, Dirección, Motorizado, Notas**.
  - Prints Ref, Date/Hour (using operator timezone), and Operator login.
  - For each parent line:
    - Large bold quantity and product label: **`1x PERRO CALIENTE SENCILLO`**
    - If `$line->desc` or `$line->array_options['options_order_notes']` has exclusions/notes: prints a bold highlighted block **`  >> SIN CEBOLLA, SIN SALSA`**.
    - For each child extra line attached to this parent: prints **`  + 1x EXTRA TOCINETA`**.
  - **No prices** anywhere on the kitchen comanda.
- Marks printed lines (`special_code = 4`) in `llx_facturedet` when `$markprinted` is enabled (default true on print).
- Includes non-printable top bar (`@media print { .noprint { display: none; } }`) with `[🖨️ Imprimir]`, `[🔄 Reimprimir Todo]`, and `[✖ Cerrar]`, and triggers `window.print()` automatically unless `noprint=1`.

- [ ] **Step 2: Verify `kitchen_receipt.php` output and `special_code = 4` state transition**

Run a CLI test via `php -r` against a draft invoice with 1 customized parent line + 1 extra line:
- Render `kitchen_receipt.php` output buffer in `mode=new`.
- Verify HTML contains the channel label (`MESA 1`), the parent product, `SIN CEBOLLA`, `+ 1x Extra Tocineta`, and does NOT contain prices.
- Verify `llx_facturedet.special_code` is updated to `4` for both lines.
- Add a second product to the invoice and run `mode=new` again: verify only the second product is listed as new, while `mode=all` lists both.

---

### Task 5: TakePOS Hooks (`ActionsDogger`), Frontend Bar & Modals (`dogger_pos.js`, `dogger_pos.css`), and `posplus` Coexistence

**Files:**
- Create: `custom/dogger/class/actions_dogger.class.php`
- Create: `custom/dogger/js/dogger_pos.js`
- Create: `custom/dogger/css/dogger_pos.css`

**Interfaces:**
- Consumes: `DoggerModifier`, `DoggerOrderMeta`, `DoggerPos`, `dogger_ajax.php`, `kitchen_receipt.php` from Tasks 1–4.
- Produces:
  - `ActionsDogger` (`custom/dogger/class/actions_dogger.class.php`) with `$priority = 60`:
    - `actionButtons($parameters, &$object, &$action, $hookmanager)`
    - `addHtmlHeader($parameters, &$object, &$action, $hookmanager)`
    - `doActions($parameters, &$object, &$action, $hookmanager)`
    - `completeTakePosAddLine($parameters, &$object, &$action, $hookmanager)`
    - `completeTakePosInvoiceHeader($parameters, &$object, &$action, $hookmanager)`
    - `completeTakePosInvoiceLine($parameters, &$object, &$action, $hookmanager)`
    - `completeTakePosInvoiceParentLine($parameters, &$object, &$action, $hookmanager)`
    - `TakeposReceipt($parameters, &$object, &$action, $hookmanager)`

- [ ] **Step 1: Implement `ActionsDogger` in `custom/dogger/class/actions_dogger.class.php`**

Set `public $priority = 60;` so `ActionsDogger` always runs after `ActionsPosplus` (`priority = 50`).
Implement:
1. `actionButtons`:
   - Compatible with `posplus`: checks if `$hookmanager->resArray` already contains a replaced menus array from `ActionsPosplus` (when `POSPLUS_CASHCOUNT` is enabled). If so, takes that array, appends the **`🍔 Comanda Cocina`** button (`action => 'DoggerPrintKitchenOrder();'`) and **`🛵 Delivery`** button (`action => 'DoggerOpenDeliveryModal();'`), sets `$this->results = array($menus)`, and returns `1`. Otherwise returns `0` with `$this->results = array(array($comandaBtn, $deliveryBtn))`.
2. `addHtmlHeader`:
   - Only on `/takepos/index.php`.
   - Injects `custom/dogger/css/dogger_pos.css?v=...`, `window.DOGGER_CONFIG = {...}` (with places config, customizable category IDs, extras category ID, product-to-category map for customizable products, delivery fee presets, URLs for `dogger_ajax.php` and `kitchen_receipt.php`, CSRF token, and localized strings), and `custom/dogger/js/dogger_pos.js?v=...`.
3. `doActions` (context `takeposinvoice`):
   - Whenever an invoice is created or modified in `takepos/invoice.php` for a `$place`, automatically ensures `DoggerOrderMeta` is synced for `($invoice->id, $place)`.
   - If `GETPOST('dogger_custom', 'int')` is set or the product belongs to a customizable category and an existing line already has customization (`desc != ''` or has child lines), prevents `TAKEPOS_GROUP_SAME_PRODUCT` from merging into customized lines.
4. `completeTakePosInvoiceHeader` (context `takeposinvoice`):
   - Renders the channel badge inside `#poslines` header (`[🪑 MESA X]`, `[🛍️ OCASIONAL X]`, or `[🛵 DELIVERY X]`) + quick buttons:
     - **`🖨️ Comanda`** (with badge count of unsent kitchen items if `> 0`)
     - **`🛵 Datos Delivery`** (always visible on `DL*` slots, and available as a button on any slot; shows Customer Name, Phone, Address, and Driver summary when filled).
5. `completeTakePosInvoiceLine` & `completeTakePosInvoiceParentLine` (context `takeposinvoice`):
   - Notice: in `takepos/invoice.php`, parent line `$line->desc` is only shown by core if `TAKEPOS_SHOW_N_FIRST_LINES` is set or inside tooltip. So in `completeTakePosInvoiceLine` (or via a clean inline script/DOM enhancer on `#poslines`), `dogger` renders:
     - Any exclusions/notes from `$line->desc` right below the product label as visible orange/red tags (e.g. `SIN CEBOLLA · SIN SALSA`), PLUS
     - A touch button **`⚙️ Personalizar`** (`onclick="event.stopPropagation(); DoggerOpenCustomizeModal(productId, lineId);"`).
     - Status pill (`✓ Cocina` when `special_code == 4`, or `Pendiente` when `special_code != 4`).
   - Also ensures child extra lines (`fk_parent_line > 0`) display their converted secondary currency price when `posplus` multicurrency is active.
6. `TakeposReceipt` (context `takeposfrontend`):
   - Enhances the 80 mm receipt generated by `ActionsPosplus::TakeposReceipt` (stored in `$hookmanager->resPrint`) without modifying `posplus`:
     - Injects the Channel Banner (`MESA X` / `OCASIONAL X` / `DELIVERY X`) and Delivery Details (`Cliente`, `Teléfono`, `Dirección`, `Motorizado`) right after the document title table.
     - For any parent line that has customization notes (`$line->desc`) or is a child extra (`$line->fk_parent_line > 0`), formats the line description in `$hookmanager->resPrint` so exclusions (`[SIN CEBOLLA, SIN SALSA]`) and child indentation (`  + EXTRA TOCINETA`) appear crystal clear on the customer's fiscal receipt.

- [ ] **Step 2: Implement `custom/dogger/js/dogger_pos.js` and `custom/dogger/css/dogger_pos.css`**

In `custom/dogger/js/dogger_pos.js`:
1. **Top Channel Bar (`#dogger-channel-bar`)**:
   - Injected at the top of `.container` in TakePOS.
   - Groups buttons into **🪑 Mesas (`M1..MN`)**, **🛍️ Ocasional (`OC1..OCM`)**, and **🛵 Delivery (`DL1..DLK`)**.
   - On initial load, sets `place = 'M1'` if `place === 0 || place === '0' || place === ''` and calls `Refresh()`.
   - Hooks `$(document).ajaxComplete` when `takepos/invoice.php` finishes loading to call `doggerRefreshPlacesStatus()` and update occupied badges, totals, and unsent kitchen counts.
   - Clicking any channel button sets global `place = code`, updates active button state, and reloads `#poslines`. If a `DL*` slot is clicked and has no delivery data yet, shows a prominent prompt/button in the ticket header to fill Delivery Details.
2. **Product Grid Hybrid Badge (`⚙️`)**:
   - Hooks `$(document).ajaxComplete` on `takepos/ajax/ajax.php` (`getProducts` and `search`).
   - For every product tile `.div5 div.wrapper2[id^=prodiv]` whose `data-rowid` is in `DOGGER_CONFIG.customizableProductIds`:
     - Appends a touch-friendly `.dogger-tile-customize-btn` (`⚙️ Personalizar`) at the top-left of the tile.
     - Clicking the tile body behaves 100% natively (instant add to ticket); clicking `⚙️ Personalizar` stops propagation and opens `DoggerOpenCustomizeModal(rowid, 0)`.
3. **Touch Customization Modal (`DoggerOpenCustomizeModal(productId, lineId)`)**:
   - Fetches options from `dogger_ajax.php?action=get_customization_options`.
   - Displays:
     - When `lineId > 0 && lineQty > 1`: radio toggle **Aplicar a: `1 unidad (separar línea)`** (default) vs **`Todas las X unidades`**.
     - **Características / Sin (Gratis)**: large toggleable chip buttons (`Sin cebolla`, `Sin salsa`, etc.) + free text input (`Nota adicional...`).
     - **Extras / Adicionales (Con costo)**: grid of extra products with `-`, quantity badge, `+` buttons, showing price in main currency and secondary currency (`posplusFormatCurrency` when `window.posplusMulticurrencyRate > 0`).
     - Action buttons: `[Cancelar]`, `[Limpiar]`, `[✓ Guardar Personalización]`.
   - On save, POSTs to `dogger_ajax.php?action=save_customization`, reloads `#poslines`, and refreshes the channel bar.
4. **Delivery Details Modal (`DoggerOpenDeliveryModal()`)**:
   - Loads current metadata from `dogger_ajax.php?action=get_delivery_meta`.
   - Inputs: **Nombre del Cliente**, **Teléfono / WhatsApp**, **Dirección / Punto de Referencia**, **Motorizado / Repartidor**, **Notas de Entrega**, and **Tarifa de Delivery** (preset buttons `$0`, `$1`, `$2`, `$3` + custom input, with secondary currency preview).
   - On save, POSTs to `dogger_ajax.php?action=save_delivery_meta` and reloads `#poslines`.
5. **Kitchen Print Trigger (`DoggerPrintKitchenOrder(mode)`)**:
   - Opens `custom/dogger/kitchen_receipt.php?place=...&mode=...` in a popup/colorbox or print window and refreshes `#poslines` after printing so the `✓ Cocina` badges update.

- [ ] **Step 3: Verify hook coexistence with `posplus` and full workflow**

Run a PHP verification script that loads `HookManager`, initializes hooks for `main`, `takeposfrontend`, and `takeposinvoice` with both `posplus` and `dogger` enabled:
1. Execute `ActionButtons` with `POSPLUS_CASHCOUNT = 1`: verify the resulting menu array contains `PosplusCashCount`, `PosplusCashMovementTitle`, AND `DoggerKitchenOrder`.
2. Execute `TakeposReceipt` on a sample invoice with `DoggerOrderMeta` (`DELIVERY 1`, customer `"Carlos Perez"`, driver `"Motorizado 1"`), a parent line (`Perro Caliente Sencillo`, `desc = "SIN CEBOLLA"`), and a child line (`Extra Tocineta`): verify `$hookmanager->resPrint` includes the `posplus` fiscal structure AND the `DELIVERY 1` header, customer/address/driver info, `SIN CEBOLLA`, and `+ EXTRA TOCINETA`.
Expected: All hook integration checks pass with 0 PHP warnings or errors.
