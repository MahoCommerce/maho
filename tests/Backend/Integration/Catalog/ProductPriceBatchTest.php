<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Three products with a price of 40. For a guest, the first has a group price of 30, the second a catalog rule
 * price of 25, and the third a tier price of 20 from a quantity of 5.
 */
beforeEach(function (): void {
    Mage::app()->setCurrentStore(1);
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();

    $this->createProduct = fn(string $type, array $data = []): int => (int) Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setTypeId($type)
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('price-batch-' . uniqid())
        ->setName('Price batch product')
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)
        ->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->addData($data)
        ->save()
        ->getId();

    $this->childIds = [];
    for ($i = 0; $i < 3; $i++) {
        $this->childIds[] = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE, ['price' => 40.0, 'weight' => 1.0]);
    }
    [$groupPriceId, $rulePriceId, $tierPriceId] = $this->childIds;
    $this->groupedId = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_GROUPED, [
        'grouped_link_data' => [
            $groupPriceId => ['qty' => 1, 'position' => 1],
            $rulePriceId => ['qty' => 1, 'position' => 2],
            $tierPriceId => ['qty' => 1, 'position' => 3],
        ],
    ]);

    $resource = Mage::getSingleton('core/resource');
    $guest = Mage_Customer_Model_Group::NOT_LOGGED_IN_ID;
    $row = ['all_groups' => 0, 'customer_group_id' => $guest, 'website_id' => 0];
    $this->db->insert($resource->getTableName('catalog/product_attribute_group_price'), $row + ['entity_id' => $groupPriceId, 'value' => 30]);
    $this->db->insert($resource->getTableName('catalog/product_attribute_tier_price'), $row + ['entity_id' => $tierPriceId, 'qty' => 5, 'value' => 20]);
    $today = Mage::app()->getLocale()->utcToStore(1);
    foreach ([$today, $today->modify('+1 day')] as $date) {
        $this->db->insert($resource->getTableName('catalogrule/rule_product_price'), [
            'product_id' => $rulePriceId,
            'website_id' => 1,
            'customer_group_id' => $guest,
            'rule_date' => $date->format(Mage_Core_Model_Locale::DATE_FORMAT),
            'rule_price' => 25,
        ]);
    }

    $this->counter = new class {
        /** @var array<string, int> */
        public array $queries = [];

        public function record(string $sql, array $bind): void
        {
            foreach (['catalog_product_entity_group_price', 'catalog_product_entity_tier_price', 'catalogrule_product_price'] as $table) {
                if (str_starts_with($sql, 'SELECT') && str_contains($sql, $table)) {
                    $this->queries[$table] = ($this->queries[$table] ?? 0) + 1;
                }
            }
        }
    };
    $this->previousHook = $this->db->setQueryHook(['object' => $this->counter, 'method' => 'record']);
});

afterEach(function (): void {
    $this->db->setQueryHook($this->previousHook);
    $this->db->rollBack();
});

it('reads each price table once for all associated products of a grouped product', function (string $area): void {
    Mage::app()->loadAreaPart($area, Mage_Core_Model_App_Area::PART_EVENTS);
    $grouped = Mage::getModel('catalog/product')->setStoreId(1)->load($this->groupedId);
    $this->counter->queries = [];

    $finalPrices = [];
    $tierPrices = [];
    foreach ($grouped->getTypeInstance(true)->getAssociatedProducts($grouped) as $child) {
        $finalPrices[(int) $child->getId()] = (float) $child->getFinalPrice();
        $tierPrices[(int) $child->getId()] = array_map(
            fn(array $tier): array => [(float) $tier['price_qty'], (float) $tier['price']],
            array_values($child->getTierPrice()),
        );
    }

    expect($finalPrices)->toBe(array_combine($this->childIds, [30.0, 25.0, 40.0]))
        ->and($tierPrices)->toBe(array_combine($this->childIds, [[], [], [[5.0, 20.0]]]))
        ->and($this->counter->queries)->toEqual([
            'catalog_product_entity_group_price' => 1,
            'catalog_product_entity_tier_price' => 1,
            'catalogrule_product_price' => 1,
        ]);
})->with([Mage_Core_Model_App_Area::AREA_FRONTEND, Mage_Core_Model_App_Area::AREA_API]);

it('reads the group prices of all cart items with one query', function (): void {
    Mage::app()->loadAreaPart(Mage_Core_Model_App_Area::AREA_FRONTEND, Mage_Core_Model_App_Area::PART_EVENTS);
    $quote = Mage::getModel('sales/quote')->setStoreId(1)->setIsActive(true);
    $quote->getBillingAddress();
    $quote->getShippingAddress();
    foreach ($this->childIds as $childId) {
        $quote->addProduct(Mage::getModel('catalog/product')->setStoreId(1)->load($childId), 1);
    }
    $quote->collectTotals()->save();
    $this->counter->queries = [];

    $quote = Mage::getModel('sales/quote')->setStoreId(1)->load($quote->getId());
    $quote->setTotalsCollectedFlag(false)->collectTotals();

    $prices = [];
    foreach ($quote->getAllItems() as $item) {
        $prices[(int) $item->getProductId()] = (float) $item->getPrice();
    }
    expect($prices)->toBe(array_combine($this->childIds, [30.0, 25.0, 40.0]))
        ->and($this->counter->queries['catalog_product_entity_group_price'])->toBe(1);
});

it('reads the group prices of all selections of a bundle product with one query', function (): void {
    Mage::app()->loadAreaPart(Mage_Core_Model_App_Area::AREA_FRONTEND, Mage_Core_Model_App_Area::PART_EVENTS);
    $bundleId = ($this->createProduct)(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE, [
        'price_type' => Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC,
    ]);
    $option = Mage::getModel('bundle/option')->setParentId($bundleId)->setStoreId(0)->setType('checkbox')->setTitle('Items')->save();
    $bundle = Mage::getModel('catalog/product')->setStoreId(1)->load($bundleId);
    $selectionIds = [];
    foreach ($this->childIds as $childId) {
        // The stock index runs after the commit, and this test never commits
        Mage::getSingleton('cataloginventory/stock_status')->updateStatus($childId);
        $selectionIds[] = $selectionId = (int) Mage::getModel('bundle/selection')
            ->setOptionId((int) $option->getId())
            ->setParentProductId($bundleId)
            ->setProductId($childId)
            ->setSelectionQty(1)
            ->save()
            ->getSelectionId();
        $bundle->addCustomOption('selection_qty_' . $selectionId, '1');
    }
    $bundle->addCustomOption('bundle_selection_ids', serialize($selectionIds));
    $this->counter->queries = [];

    $total = Mage::helper('bundle')->getPriceModel($bundle)->getTotalBundleItemsPrice($bundle);

    expect($total)->toBe(30.0 + 25.0 + 40.0)
        ->and($this->counter->queries['catalog_product_entity_group_price'])->toBe(1);
});
