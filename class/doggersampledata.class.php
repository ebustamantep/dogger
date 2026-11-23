<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    dogger/class/doggersampledata.class.php
 * \ingroup dogger
 * \brief   Idempotent loader for Dogger fast-food sample menu, categories, modifiers, and POS configuration
 */

require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dogger/class/doggermodifier.class.php');
dol_include_once('/dogger/lib/dogger.lib.php');

/**
 * Class DoggerSampleData
 */
class DoggerSampleData
{
	/**
	 * Idempotently create or update the Dogger fast-food sample menu, categories, modifiers, and settings
	 *
	 * @param DoliDB $db   Database handler
	 * @param User   $user User executing the import
	 * @return array{categories:int,products:int,modifiers:int,tables:int,errors:string[]}
	 */
	public static function loadSampleData($db, $user)
	{
		global $conf;

		$summary = array(
			'categories' => 0,
			'products' => 0,
			'modifiers' => 0,
			'tables' => 0,
			'errors' => array(),
		);

		$rootCatId = getDolGlobalInt('TAKEPOS_ROOT_CATEGORY_ID', 0);
		if ($rootCatId > 0) {
			$chkCat = new Categorie($db);
			if ($chkCat->fetch($rootCatId) <= 0) {
				$rootCatId = 0;
			}
		}

		// 1. Categories definition
		$categoriesDef = array(
			'PERROS' => array(
				'label' => 'Perros Calientes',
				'description' => 'Perros calientes clásicos, especiales y choripanes',
				'color' => 'e67e22',
				'customizable' => true,
			),
			'HAMBURGUESAS' => array(
				'label' => 'Hamburguesas',
				'description' => 'Hamburguesas de carne, pollo, dobles y mixtas',
				'color' => 'd35400',
				'customizable' => true,
			),
			'REFRESCOS' => array(
				'label' => 'Refrescos',
				'description' => 'Refrescos, maltas y agua mineral',
				'color' => '2980b9',
				'customizable' => false,
			),
			'JUGOS' => array(
				'label' => 'Jugos Naturales',
				'description' => 'Jugos de frutas naturales, papelón y cocadas',
				'color' => '27ae60',
				'customizable' => true,
			),
			'POSTRES' => array(
				'label' => 'Postres',
				'description' => 'Helados, quesillo, brownies y churros',
				'color' => '8e44ad',
				'customizable' => false,
			),
			'EXTRAS' => array(
				'label' => 'Extras y Adicionales',
				'description' => 'Ingredientes adicionales para perros calientes y hamburguesas',
				'color' => 'c0392b',
				'customizable' => false,
			),
		);

		$catIdsByKey = array();
		$customizableCatIds = array();

		foreach ($categoriesDef as $key => $cdef) {
			$catId = self::upsertCategory($db, $user, $cdef['label'], $cdef['description'], $cdef['color'], $rootCatId, $err);
			if ($catId <= 0) {
				$summary['errors'][] = 'Category '.$cdef['label'].': '.$err;
				continue;
			}
			$catIdsByKey[$key] = $catId;
			if (!empty($cdef['customizable'])) {
				$customizableCatIds[] = $catId;
			}
			$summary['categories']++;
		}

		// 2. Products definition (27 catalog items + 1 delivery service = 28)
		$productsDef = array(
			// Perros Calientes
			array('ref' => 'DOG-PC01', 'label' => 'Perro Caliente Sencillo', 'desc' => 'Pan suave, salchicha, repollo, cebolla, papitas y salsas tradicionales', 'price' => 1.50, 'cat' => 'PERROS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PC02', 'label' => 'Perro Caliente Especial', 'desc' => 'Con queso amarillo rallado, tocineta crocante y todas las salsas', 'price' => 2.50, 'cat' => 'PERROS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PC03', 'label' => 'Super Perro Jumbo', 'desc' => 'Salchicha polaca jumbo, doble queso, tocineta, maíz y papitas', 'price' => 3.50, 'cat' => 'PERROS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PC04', 'label' => 'Choripán Clásico', 'desc' => 'Chorizo parrillero ahumado, vegetales frescos, queso y chimichurri', 'price' => 3.00, 'cat' => 'PERROS', 'type' => Product::TYPE_PRODUCT),

			// Hamburguesas
			array('ref' => 'DOG-HB01', 'label' => 'Hamburguesa Clásica de Carne', 'desc' => 'Carne 150g a la plancha, lechuga, tomate, cebolla, papitas y salsas', 'price' => 3.50, 'cat' => 'HAMBURGUESAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-HB02', 'label' => 'Cheeseburger Especial', 'desc' => 'Carne 150g, queso cheddar fundido, tocineta, vegetales y papitas', 'price' => 4.50, 'cat' => 'HAMBURGUESAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-HB03', 'label' => 'Hamburguesa Doble Bacon', 'desc' => 'Doble carne 300g, doble queso amarillo, doble tocineta y salsa especial', 'price' => 6.00, 'cat' => 'HAMBURGUESAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-HB04', 'label' => 'Hamburguesa Crispy Pollo', 'desc' => 'Filete de pollo crujiente, queso, lechuga, tomate y aderezo de la casa', 'price' => 4.50, 'cat' => 'HAMBURGUESAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-HB05', 'label' => 'Hamburguesa Mixta Todoterreno', 'desc' => 'Carne, pollo, chuleta ahumada, huevo frito, queso de mano, tocineta y papas', 'price' => 6.50, 'cat' => 'HAMBURGUESAS', 'type' => Product::TYPE_PRODUCT),

			// Refrescos
			array('ref' => 'DOG-RF01', 'label' => 'Coca-Cola 355ml', 'desc' => 'Refresco Coca-Cola bien frío 355ml', 'price' => 1.00, 'cat' => 'REFRESCOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-RF02', 'label' => 'Pepsi 355ml', 'desc' => 'Refresco Pepsi bien frío 355ml', 'price' => 1.00, 'cat' => 'REFRESCOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-RF03', 'label' => 'Chinotto / Seven Up 355ml', 'desc' => 'Refresco sabor lima-limón 355ml', 'price' => 1.00, 'cat' => 'REFRESCOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-RF04', 'label' => 'Malta 355ml', 'desc' => 'Malta tradicional bien fría 355ml', 'price' => 1.20, 'cat' => 'REFRESCOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-RF05', 'label' => 'Agua Mineral 500ml', 'desc' => 'Botella de agua mineral natural 500ml', 'price' => 0.80, 'cat' => 'REFRESCOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-RF06', 'label' => 'Refresco Familiar 1.5L', 'desc' => 'Botella de refresco familiar 1.5 litros para compartir', 'price' => 2.50, 'cat' => 'REFRESCOS', 'type' => Product::TYPE_PRODUCT),

			// Jugos Naturales
			array('ref' => 'DOG-JG01', 'label' => 'Jugo de Parchita (Maracuyá)', 'desc' => 'Jugo natural de parchita recién preparado 16oz', 'price' => 1.50, 'cat' => 'JUGOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-JG02', 'label' => 'Jugo de Fresa Natural', 'desc' => 'Jugo natural de fresas frescas 16oz', 'price' => 2.00, 'cat' => 'JUGOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-JG03', 'label' => 'Jugo de Mango', 'desc' => 'Jugo natural de mango frío 16oz', 'price' => 1.50, 'cat' => 'JUGOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-JG04', 'label' => 'Papelón con Limón', 'desc' => 'Guarapo de papelón con limón bien frío 16oz', 'price' => 1.20, 'cat' => 'JUGOS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-JG05', 'label' => 'Cocada Tradicional', 'desc' => 'Cocada cremosa preparada al momento con leche condensada y canela', 'price' => 2.50, 'cat' => 'JUGOS', 'type' => Product::TYPE_PRODUCT),

			// Postres
			array('ref' => 'DOG-PS01', 'label' => 'Barquilla / Cono de Helado', 'desc' => 'Cono crujiente con helado cremoso de vainilla o chocolate', 'price' => 1.20, 'cat' => 'POSTRES', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PS02', 'label' => 'Sundae de Chocolate', 'desc' => 'Helado de vainilla con sirope de chocolate, maní y lluvia de colores', 'price' => 2.00, 'cat' => 'POSTRES', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PS03', 'label' => 'Porción de Quesillo Casero', 'desc' => 'Quesillo tradicional venezolano con caramelo', 'price' => 2.50, 'cat' => 'POSTRES', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PS04', 'label' => 'Brownie con Helado', 'desc' => 'Brownie tibio de chocolate acompañado de una bola de helado', 'price' => 3.00, 'cat' => 'POSTRES', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-PS05', 'label' => 'Ración de Churros con Arequipe', 'desc' => 'Churros recién hechos espolvoreados con azúcar y topping de arequipe', 'price' => 2.50, 'cat' => 'POSTRES', 'type' => Product::TYPE_PRODUCT),

			// Extras y Adicionales
			array('ref' => 'DOG-EX01', 'label' => 'Extra Tocineta', 'desc' => 'Porción adicional de tocineta ahumada crocante', 'price' => 1.00, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-EX02', 'label' => 'Extra Queso Amarillo', 'desc' => 'Porción adicional de queso amarillo / cheddar', 'price' => 0.75, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-EX03', 'label' => 'Extra Queso de Mano', 'desc' => 'Porción adicional de queso de mano / guayanés', 'price' => 1.00, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-EX04', 'label' => 'Extra Carne de Hamburguesa', 'desc' => 'Croqueta adicional de carne 150g a la plancha', 'price' => 2.00, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-EX05', 'label' => 'Extra Salchicha', 'desc' => 'Salchicha adicional para perro caliente o hamburguesa', 'price' => 1.00, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-EX06', 'label' => 'Extra Huevo Frito', 'desc' => 'Huevo frito adicional a la plancha', 'price' => 0.50, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),
			array('ref' => 'DOG-EX07', 'label' => 'Extra Ración de Papas Fritas', 'desc' => 'Porción adicional de papas fritas crocantes', 'price' => 1.50, 'cat' => 'EXTRAS', 'type' => Product::TYPE_PRODUCT),

			// Delivery Service
			array('ref' => 'DOG-DLV01', 'label' => 'Servicio de Delivery', 'desc' => 'Cargo por envío a domicilio', 'price' => 2.00, 'cat' => '', 'type' => Product::TYPE_SERVICE),
		);

		$deliveryProductId = 0;

		foreach ($productsDef as $pdef) {
			$catId = (!empty($pdef['cat']) && isset($catIdsByKey[$pdef['cat']])) ? (int) $catIdsByKey[$pdef['cat']] : 0;
			$prodId = self::upsertProduct($db, $user, $pdef['ref'], $pdef['label'], $pdef['desc'], (float) $pdef['price'], (int) $pdef['type'], $catId, $err);
			if ($prodId <= 0) {
				$summary['errors'][] = 'Product '.$pdef['ref'].': '.$err;
				continue;
			}
			if ($pdef['ref'] === 'DOG-DLV01') {
				$deliveryProductId = $prodId;
			}
			$summary['products']++;
		}

		// 3. Default Modifiers (12 items)
		$jugosCatId = isset($catIdsByKey['JUGOS']) ? (int) $catIdsByKey['JUGOS'] : null;
		$modifiersDef = array(
			// Global food exclusions/preparations (fk_categorie = null so they appear on Perros Calientes, Hamburguesas, and any new food category)
			array('code' => 'SIN_CEBOLLA', 'label' => 'Sin cebolla', 'cat' => null, 'pos' => 10),
			array('code' => 'SIN_SALSA', 'label' => 'Sin salsa de tomate', 'cat' => null, 'pos' => 20),
			array('code' => 'SIN_MAYONESA', 'label' => 'Sin mayonesa', 'cat' => null, 'pos' => 30),
			array('code' => 'SIN_MOSTAZA', 'label' => 'Sin mostaza', 'cat' => null, 'pos' => 40),
			array('code' => 'SIN_REPOLLO', 'label' => 'Sin repollo / ensalada', 'cat' => null, 'pos' => 50),
			array('code' => 'SIN_PAPITAS', 'label' => 'Sin papitas', 'cat' => null, 'pos' => 60),
			array('code' => 'SALSAS_APARTE', 'label' => 'Salsas aparte', 'cat' => null, 'pos' => 70),
			array('code' => 'BIEN_COCIDO', 'label' => 'Bien cocido', 'cat' => null, 'pos' => 80),

			// Drink modifiers specific to Jugos Naturales
			array('code' => 'SIN_AZUCAR', 'label' => 'Sin azúcar', 'cat' => $jugosCatId, 'pos' => 100),
			array('code' => 'POCO_HIELO', 'label' => 'Poco hielo', 'cat' => $jugosCatId, 'pos' => 110),
			array('code' => 'SIN_HIELO', 'label' => 'Sin hielo', 'cat' => $jugosCatId, 'pos' => 120),
			array('code' => 'PARA_LLEVAR_SELLADO', 'label' => 'Para llevar sellado', 'cat' => $jugosCatId, 'pos' => 130),
		);

		foreach ($modifiersDef as $mdef) {
			$modObj = new DoggerModifier($db);
			$found = $modObj->fetch(0, $mdef['code']);
			$modObj->code = $mdef['code'];
			$modObj->label = $mdef['label'];
			$modObj->fk_categorie = $mdef['cat'];
			$modObj->position = (int) $mdef['pos'];
			$modObj->active = 1;

			if ($found > 0) {
				$r = $modObj->update($user);
			} else {
				$r = $modObj->create($user);
			}
			if ($r > 0) {
				$summary['modifiers']++;
			} else {
				$summary['errors'][] = 'Modifier '.$mdef['code'].': '.$modObj->error;
			}
		}

		// 4. Configure Dogger & TakePOS constants automatically
		if (!empty($catIdsByKey['EXTRAS'])) {
			dolibarr_set_const($db, 'DOGGER_EXTRAS_CATEGORY_ID', (string) $catIdsByKey['EXTRAS'], 'chaine', 0, '', $conf->entity);
			dolibarr_set_const($db, 'TAKEPOS_SUPPLEMENTS_CATEGORY', (string) $catIdsByKey['EXTRAS'], 'chaine', 0, '', $conf->entity);
		}
		if ($deliveryProductId > 0) {
			dolibarr_set_const($db, 'DOGGER_DELIVERY_PRODUCT_ID', (string) $deliveryProductId, 'chaine', 0, '', $conf->entity);
		}
		if (!empty($customizableCatIds)) {
			dolibarr_set_const($db, 'DOGGER_CUSTOMIZABLE_CATEGORIES', implode(',', $customizableCatIds), 'chaine', 0, '', $conf->entity);
		}
		if (!getDolGlobalInt('DOGGER_NUM_TABLES')) {
			dolibarr_set_const($db, 'DOGGER_NUM_TABLES', '6', 'chaine', 0, '', $conf->entity);
		}
		if (!getDolGlobalInt('DOGGER_NUM_OCASIONAL')) {
			dolibarr_set_const($db, 'DOGGER_NUM_OCASIONAL', '4', 'chaine', 0, '', $conf->entity);
		}
		if (!getDolGlobalInt('DOGGER_NUM_DELIVERY')) {
			dolibarr_set_const($db, 'DOGGER_NUM_DELIVERY', '4', 'chaine', 0, '', $conf->entity);
		}
		if (getDolGlobalString('DOGGER_DELIVERY_FEES_PRESETS') === '') {
			dolibarr_set_const($db, 'DOGGER_DELIVERY_FEES_PRESETS', '0,1,2,3', 'chaine', 0, '', $conf->entity);
		}

		// Enable Bar/Restaurant features in TakePOS
		dolibarr_set_const($db, 'TAKEPOS_BAR_RESTAURANT', '1', 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'TAKEPOS_SUPPLEMENTS', '1', 'chaine', 0, '', $conf->entity);

		// Sync tables M1..MN in llx_takepos_floor_tables
		$numTables = getDolGlobalInt('DOGGER_NUM_TABLES', 6);
		$summary['tables'] = dogger_sync_takepos_floor_tables($db, $numTables);

		return $summary;
	}

	/**
	 * Create or update a product category idempotently by label
	 *
	 * @param DoliDB $db          Database handler
	 * @param User   $user        User
	 * @param string $label       Category label
	 * @param string $description Category description
	 * @param string $color       Hex color
	 * @param int    $fk_parent   Optional parent category ID
	 * @param string $error       Output error message
	 * @return int Category ID or <0 on error
	 */
	protected static function upsertCategory($db, $user, $label, $description, $color, $fk_parent, &$error)
	{
		global $conf;

		$error = '';
		$sql = "SELECT rowid FROM ".$db->prefix()."categorie";
		$sql .= " WHERE label = '".$db->escape($label)."'";
		$sql .= " AND type = ".((int) Categorie::TYPE_PRODUCT);
		$sql .= " AND entity = ".((int) $conf->entity);
		if ($fk_parent > 0) {
			$sql .= " AND fk_parent = ".((int) $fk_parent);
		}

		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$cat = new Categorie($db);
			if ($cat->fetch((int) $obj->rowid) > 0) {
				$cat->description = $description;
				$cat->color = $color;
				if ($fk_parent > 0) {
					$cat->fk_parent = $fk_parent;
				}
				$cat->update($user);
				return (int) $cat->id;
			}
		}

		$cat = new Categorie($db);
		$cat->label = $label;
		$cat->description = $description;
		$cat->color = $color;
		$cat->type = Categorie::TYPE_PRODUCT;
		$cat->fk_parent = ($fk_parent > 0 ? (int) $fk_parent : 0);
		$cat->visible = 1;

		$id = $cat->create($user);
		if ($id <= 0) {
			$error = $cat->error;
			return -1;
		}

		return (int) $id;
	}

	/**
	 * Create or update a product idempotently by reference
	 *
	 * @param DoliDB $db          Database handler
	 * @param User   $user        User
	 * @param string $ref         Product reference (e.g. DOG-PC01)
	 * @param string $label       Product label
	 * @param string $description Product description
	 * @param float  $priceTtc    Price TTC in main currency
	 * @param int    $type        Product::TYPE_PRODUCT or Product::TYPE_SERVICE
	 * @param int    $catId       Category ID to link (0 if none)
	 * @param string $error       Output error message
	 * @return int Product ID or <0 on error
	 */
	protected static function upsertProduct($db, $user, $ref, $label, $description, $priceTtc, $type, $catId, &$error)
	{
		$error = '';
		$prod = new Product($db);
		$found = $prod->fetch(0, $ref);

		if ($found > 0) {
			$prod->label = $label;
			$prod->description = $description;
			$prod->status = 1;
			$prod->status_buy = 0;
			$prod->type = $type;
			$res = $prod->update($prod->id, $user);
			if ($res < 0) {
				$error = $prod->error;
				return -1;
			}
			$prod->updatePrice($priceTtc, 'TTC', $user, 0, 0);
		} else {
			$prod = new Product($db);
			$prod->ref = $ref;
			$prod->label = $label;
			$prod->description = $description;
			$prod->type = $type;
			$prod->status = 1;
			$prod->status_buy = 0;
			$prod->price = $priceTtc;
			$prod->price_ttc = $priceTtc;
			$prod->price_base_type = 'TTC';
			$prod->tva_tx = 0;

			$id = $prod->create($user);
			if ($id <= 0) {
				$error = $prod->error;
				return -1;
			}
			$prod->updatePrice($priceTtc, 'TTC', $user, 0, 0);
		}

		if ($catId > 0 && $prod->id > 0) {
			$cat = new Categorie($db);
			if ($cat->fetch($catId) > 0) {
				$cat->add_type($prod, Categorie::TYPE_PRODUCT);
			}
		}

		return (int) $prod->id;
	}
}
