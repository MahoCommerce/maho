<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Set a website value in memory only, so that a test that dies leaves no configuration behind. The reference rows
 * of the test follow the new value, as after a rebuild.
 */
function priceHistoryWebsiteConfig(string $path, ?string $value, bool $rebuilt = true): void
{
    $website = Mage::app()->getWebsite(1);
    Mage::getConfig()->setNode('websites/' . $website->getCode() . '/' . $path, $value);
    new ReflectionProperty($website, '_configCache')->setValue($website, []);
    if ($rebuilt) {
        Mage::getSingleton('pricehistory/recorder')->saveComputedFingerprints(Mage::helper('pricehistory')->getSettingsFingerprints());
    }
}

function priceHistoryEnable(bool $enabled): void
{
    foreach (Mage::app()->getWebsite(1)->getStores() as $store) {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, $enabled ? '1' : '0');
    }
}

/**
 * @return list<array<string, mixed>>
 */
function priceHistoryRows(int $productId, int $customerGroupId = 0): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    return $adapter->fetchAll(
        $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('pricehistory/history'))
            ->where('product_id = ?', $productId)
            ->where('website_id = ?', 1)
            ->where('customer_group_id = ?', $customerGroupId)
            ->order(['recorded_at', 'history_id']),
    );
}

function priceHistoryReference(int $productId, int $customerGroupId = 0): Maho_PriceHistory_Model_Reference
{
    $references = Mage::getResourceSingleton('pricehistory/reference')->loadForProducts(1, $customerGroupId, [$productId]);
    expect($references)->toHaveKey($productId);
    return $references[$productId];
}

/**
 * Move every row of the product back in time, as if the history had run for $days.
 */
function priceHistoryAge(int $productId, int $days): void
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $table = $resource->getTableName('pricehistory/history');
    $rows = $adapter->fetchAll($adapter->select()->from($table, ['history_id', 'recorded_at'])->where('product_id = ?', $productId));
    foreach ($rows as $row) {
        $recordedAt = new DateTimeImmutable((string) $row['recorded_at'], new DateTimeZone('UTC'))->modify("-{$days} days");
        $adapter->update($table, ['recorded_at' => $recordedAt->format('Y-m-d H:i:s')], ['history_id = ?' => (int) $row['history_id']]);
    }
}

function priceHistorySetPrices(Mage_Catalog_Model_Product $product, array $data): void
{
    Mage::getModel('catalog/product')->setStoreId(0)->load($product->getId())->addData($data)->save();
}

beforeEach(function () {
    priceHistoryEnable(true);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, '0,1');
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'hide');
    $this->product = createPriceWebsiteProduct('price-history', 100.0);
});

afterEach(function () {
    if ($this->product?->getId()) {
        Mage::app()->setCurrentStore(Mage_Core_Model_Store::ADMIN_CODE);
        Mage::getModel('catalog/product')->load($this->product->getId())->delete();
    }
    priceHistoryEnable(false);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, null);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, null);
});

it('records the indexed price of a new product for each tracked customer group', function () {
    $id = (int) $this->product->getId();

    expect(priceHistoryRows($id, 0))->toHaveCount(1)
        ->and(priceHistoryRows($id, 1))->toHaveCount(1)
        ->and((float) priceHistoryRows($id, 0)[0]['final_price'])->toBe(100.0)
        ->and(priceHistoryReference($id)->getReferencePrice())->toBeNull();
});

it('adds a row only when a price changes', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['name' => 'Renamed Price History Product']);
    expect(priceHistoryRows($id))->toHaveCount(1);

    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[1]['final_price'])->toBe(80.0)
        ->and((float) $rows[1]['price'])->toBe(100.0);
});

it('hides the reduction until the history covers the period, then crosses out the lowest price', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    $reference = priceHistoryReference($id);
    expect($reference->getCoverageComplete())->toBeFalse()
        ->and($reference->getLowestPrice())->toBe(100.0)
        ->and($reference->getReferencePrice())->toBeNull();

    // The 100 row ended 40 days ago. The 80 row was in effect for the whole period before the new reduction.
    priceHistoryAge($id, 40);
    priceHistorySetPrices($this->product, ['special_price' => 70.0]);
    $reference = priceHistoryReference($id);
    expect($reference->getCoverageComplete())->toBeTrue()
        ->and($reference->getLowestPrice())->toBe(80.0)
        ->and($reference->getReferencePrice())->toBe(80.0)
        ->and($reference->getDiscountPercent())->toBe(13)
        ->and($reference->getIsNoncompliant())->toBeTrue();
});

it('uses the recorded part of the period when the store allows it', function () {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    $reference = priceHistoryReference((int) $this->product->getId());
    expect($reference->getReferencePrice())->toBe(100.0)
        ->and($reference->getDiscountPercent())->toBe(20);
});

it('records a special price when its start date arrives and the index runs again', function () {
    $id = (int) $this->product->getId();
    $tomorrow = Mage::app()->getLocale()->utcToStore()->modify('+1 day')->format('Y-m-d');
    priceHistorySetPrices($this->product, ['special_price' => 80.0, 'special_from_date' => $tomorrow]);
    expect(priceHistoryRows($id))->toHaveCount(1);

    $resource = Mage::getSingleton('core/resource');
    $attribute = Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'special_from_date');
    $resource->getConnection('core_write')->update(
        $attribute->getBackendTable(),
        ['value' => Mage::app()->getLocale()->utcToStore()->modify('-1 day')->format('Y-m-d 00:00:00')],
        ['entity_id = ?' => $id, 'attribute_id = ?' => (int) $attribute->getId()],
    );
    Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds([$id]);

    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[1]['final_price'])->toBe(80.0);
});

it('records a mass update of the price', function () {
    $id = (int) $this->product->getId();
    Mage::getSingleton('catalog/product_action')->updateAttributes([$id], ['price' => 120.0], 0);

    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[1]['price'])->toBe(120.0);
});

it('records nothing while the history is off', function () {
    priceHistoryEnable(false);
    $product = createPriceWebsiteProduct('price-history-off', 50.0);
    try {
        expect(priceHistoryRows((int) $product->getId()))->toBe([]);
    } finally {
        Mage::getModel('catalog/product')->load($product->getId())->delete();
    }
});

it('rebuilds the reference rows from the history after a change of the period', function () {
    $id = (int) $this->product->getId();
    priceHistoryAge($id, 10);
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    expect(priceHistoryReference($id)->getCoverageComplete())->toBeFalse();

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_PERIOD_DAYS, '7');
    try {
        Mage::getSingleton('pricehistory/indexer_reference')->reindexAll();
        expect(priceHistoryReference($id)->getCoverageComplete())->toBeTrue()
            ->and(priceHistoryReference($id)->getReferencePrice())->toBe(100.0);
    } finally {
        priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_PERIOD_DAYS, null);
    }
});

it('deletes old rows but keeps the row in effect at the start of the kept history', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    priceHistoryAge($id, 1000);
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    expect(priceHistoryRows($id))->toHaveCount(3);

    Mage::getSingleton('pricehistory/recorder')->cleanup();

    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[0]['final_price'])->toBe(90.0)
        ->and((float) $rows[1]['final_price'])->toBe(80.0);
});

function priceHistoryStorefrontProduct(int $productId, ?int $customerGroupId = null): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product')->setStoreId(1)->load($productId);
    if ($customerGroupId !== null) {
        // A load replaces every value, so the group is set after it and the history applied again
        $product->unsetData('crossed_out_price')
            ->unsetData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE)
            ->setCustomerGroupId($customerGroupId);
        Mage::getSingleton('pricehistory/applier')->apply([$product], Mage::app()->getStore(1));
    }
    return $product;
}

it('gives a product that a store view loads the crossed-out price of the history', function () {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    $product = priceHistoryStorefrontProduct((int) $this->product->getId(), 0);
    expect($product->getCrossedOutPrice())->toBe(100.0);

    $collection = Mage::getResourceModel('catalog/product_collection')
        ->setStoreId(1)
        ->addIdFilter([(int) $this->product->getId()])
        ->addPriceData(0, 1)
        ->load();
    expect($collection->getFirstItem()->getCrossedOutPrice())->toBe(100.0);
});

it('gives no crossed-out price while the history does not cover the period', function () {
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    expect(priceHistoryStorefrontProduct((int) $this->product->getId(), 0)->getCrossedOutPrice())->toBeNull();
});

it('keeps the native crossed-out price for a group that is not tracked, in report mode and in the admin', function () {
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $id = (int) $this->product->getId();

    expect(priceHistoryStorefrontProduct($id, 2)->getCrossedOutPrice())->toBe(100.0)
        ->and(Mage::getModel('catalog/product')->setStoreId(0)->load($id)->getCrossedOutPrice())->toBe(100.0);

    Mage::app()->getStore(1)->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE, 'report_only');
    try {
        expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(100.0);
    } finally {
        Mage::app()->getStore(1)->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE, 'override');
    }
});

it('fills the price fields of the product API from the history', function () {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $product = priceHistoryStorefrontProduct((int) $this->product->getId(), 0);

    $dto = new \Mage\Catalog\Api\Product();
    $dto->price = 100.0;
    $dto->finalPrice = 80.0;
    $event = new \Maho\Event\Observer();
    $event->setEvent(new \Maho\Event(['product' => $product, 'dto' => $dto, 'customer_group_id' => 0]));
    new Maho_PriceHistory_Model_Observer()->addApiFields($event);

    expect($dto->referencePrice)->toBe(100.0)
        ->and($dto->discountPercent)->toBe(20)
        ->and($dto->lowestPrice)->toBe(100.0)
        ->and($dto->lowestPricePeriodDays)->toBe(30);

    $dto = new \Mage\Catalog\Api\Product();
    $dto->price = 100.0;
    $dto->finalPrice = 80.0;
    $dto->referencePrice = 100.0;
    $event->setEvent(new \Maho\Event(['product' => $product, 'dto' => $dto, 'customer_group_id' => 2]));
    new Maho_PriceHistory_Model_Observer()->addApiFields($event);
    expect($dto->referencePrice)->toBe(100.0)
        ->and($dto->lowestPrice)->toBeNull();
});

it('lists a reduction in the admin report with its product, status and difference', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    priceHistoryAge($id, 40);
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    $collection = Mage::getResourceModel('pricehistory/reference_collection')->addProductData();
    $collection->getSelect()
        ->where('main_table.final_price < main_table.price')
        ->where(Maho_PriceHistory_Model_Source_Status::getExpression() . ' = ?', Maho_PriceHistory_Model_Source_Status::SHOWN)
        ->columns(['status' => Maho_PriceHistory_Model_Source_Status::getExpression()]);
    $collection->addFieldToFilter('main_table.product_id', $id)->addFieldToFilter('main_table.customer_group_id', 0);

    $row = $collection->getFirstItem();
    expect($row->getData('sku'))->toBe($this->product->getSku())
        ->and($row->getData('name'))->toBe('Price History Product')
        ->and($row->getData('status'))->toBe(Maho_PriceHistory_Model_Source_Status::SHOWN)
        ->and($row->getReferencePrice())->toBe(90.0)
        ->and($row->getIsNoncompliant())->toBeTrue()
        ->and(Maho_PriceHistory_Model_Source_Status::getStatus($row))->toBe(Maho_PriceHistory_Model_Source_Status::SHOWN);

    $history = Mage::getResourceModel('pricehistory/history_collection')->addProductData()
        ->addFieldToFilter('main_table.product_id', $id)
        ->addFieldToFilter('main_table.customer_group_id', 0);
    expect($history->getSize())->toBe(3)
        ->and($history->getFirstItem()->getData('sku'))->toBe($this->product->getSku());
});

it('asks for a rebuild only when a setting of the reference prices changed', function () {
    $process = static fn(): Mage_Index_Model_Process => Mage::getModel('index/process')->load('price_history', 'indexer_code');
    $recorder = Mage::getSingleton('pricehistory/recorder');

    Mage::getSingleton('pricehistory/indexer_reference')->reindexAll();
    $process()->changeStatus(Mage_Index_Model_Process::STATUS_PENDING);
    $recorder->checkSettings();
    expect($process()->getStatus())->toBe(Mage_Index_Model_Process::STATUS_PENDING);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known', rebuilt: false);
    $recorder->checkSettings();
    expect($process()->getStatus())->toBe(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);

    $process()->changeStatus(Mage_Index_Model_Process::STATUS_PENDING);
});

it('leaves a hidden reduction out of the lists of reduced products', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $filter = static function (int $customerGroupId) use ($id): array {
        $transport = new \Maho\DataObject(['product_ids' => [$id]]);
        $event = new \Maho\Event\Observer();
        $event->setEvent(new \Maho\Event(['transport' => $transport, 'store' => Mage::app()->getStore(1), 'customer_group_id' => $customerGroupId]));
        new Maho_PriceHistory_Model_Observer()->filterReductionIds($event);
        return $transport->getData('product_ids');
    };

    expect($filter(0))->toBe([])
        ->and($filter(2))->toBe([$id]);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    Mage::getSingleton('pricehistory/recorder')->recalculate(1, [$id]);
    expect($filter(0))->toBe([$id]);
});

it('deletes the history of a customer group that the store stops recording when its price changes', function () {
    $id = (int) $this->product->getId();
    expect(priceHistoryRows($id, 1))->toHaveCount(1);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, '0');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    expect(priceHistoryRows($id, 1))->toBe([])
        ->and(priceHistoryRows($id, 0))->toHaveCount(2);
});

it('shows no reduction while the settings changed after the last computation of the reference rows', function () {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $id = (int) $this->product->getId();
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(100.0);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'hide', rebuilt: false);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBeNull();
});

it('stores the settings of a website that the recorded settings do not know yet', function () {
    $recorder = Mage::getSingleton('pricehistory/recorder');
    $recorder->saveComputedFingerprints([]);

    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    expect($recorder->getComputedFingerprints())->toBe(Mage::helper('pricehistory')->getSettingsFingerprints());
});

it('clears the reference price of the product API when the store hides the reduction', function () {
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $product = priceHistoryStorefrontProduct((int) $this->product->getId(), 0);

    $dto = new \Mage\Catalog\Api\Product();
    $dto->price = 100.0;
    $dto->finalPrice = 80.0;
    $dto->referencePrice = 100.0;
    $dto->discountPercent = 20;
    $event = new \Maho\Event\Observer();
    $event->setEvent(new \Maho\Event(['product' => $product, 'dto' => $dto, 'customer_group_id' => 0]));
    new Maho_PriceHistory_Model_Observer()->addApiFields($event);

    expect($dto->referencePrice)->toBeNull()
        ->and($dto->discountPercent)->toBeNull()
        ->and($dto->lowestPrice)->toBe(100.0);
});

it('leaves a hidden reduction out of the RSS feed of special prices, and gives the others their crossed-out price', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $observe = static function (int $customerGroupId, string $typeId = Mage_Catalog_Model_Product_Type::TYPE_SIMPLE) use ($id): \Maho\DataObject {
        $product = new \Maho\DataObject(['allowed_in_rss' => true]);
        $event = new \Maho\Event\Observer();
        $event->setEvent(new \Maho\Event([
            'row' => ['entity_id' => $id, 'type_id' => $typeId],
            'product' => $product,
            'store_id' => 1,
            'customer_group_id' => $customerGroupId,
        ]));
        new Maho_PriceHistory_Model_Observer()->applyToRssRow($event);
        return $product;
    };

    expect($observe(0)->getData('allowed_in_rss'))->toBeFalse()
        ->and($observe(2)->getData('allowed_in_rss'))->toBeTrue()
        ->and($observe(2)->getData('crossed_out_price'))->toBeNull()
        ->and($observe(0, Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)->getData('allowed_in_rss'))->toBeTrue();

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    Mage::getSingleton('pricehistory/recorder')->recalculate(1, [$id]);
    $product = $observe(0);
    expect($product->getData('allowed_in_rss'))->toBeTrue()
        ->and($product->getData('crossed_out_price'))->toBe(100.0);
});

it('keeps the rows older than the retention while the period of the current reduction starts before it', function () {
    $id = (int) $this->product->getId();
    priceHistoryAge($id, 700);
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    priceHistoryAge($id, 500);
    $recorder = Mage::getSingleton('pricehistory/recorder');
    $recorder->recalculate(1, [$id]);

    $recorder->cleanup();
    $recorder->recalculate(1, [$id]);

    expect(priceHistoryRows($id))->toHaveCount(2)
        ->and(priceHistoryReference($id)->getReferencePrice())->toBe(100.0);
});

/**
 * Change the special price with no reindex, as when a dated price starts at midnight.
 */
function priceHistorySetLiveSpecialPrice(int $productId, float $price): void
{
    $attribute = Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'special_price');
    Mage::getSingleton('core/resource')->getConnection('core_write')->update(
        $attribute->getBackendTable(),
        ['value' => $price],
        ['entity_id = ?' => $productId, 'attribute_id = ?' => (int) $attribute->getId()],
    );
}

it('crosses out no price while the reference belongs to the previous final price', function () {
    $id = (int) $this->product->getId();
    priceHistoryAge($id, 40);
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(100.0);

    priceHistorySetLiveSpecialPrice($id, 80.0);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBeNull();

    Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds([$id]);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(90.0);
});

it('records the prices of a full reindex, as the nightly job runs it', function () {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    priceHistorySetLiveSpecialPrice($id, 80.0);

    Mage::getResourceSingleton('catalog/product_indexer_price')->reindexAll();

    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(3)
        ->and((float) $rows[2]['final_price'])->toBe(80.0);
});

it('trusts no reference after a price change under a setting that the admin takes back', function () {
    $id = (int) $this->product->getId();
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known', rebuilt: false);
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    expect(priceHistoryReference($id)->getReferencePrice())->toBe(100.0);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'hide', rebuilt: false);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBeNull();
});

it('deletes the history of a product whose price changes while the store records nothing', function () {
    $id = (int) $this->product->getId();
    priceHistoryEnable(false);
    priceHistorySetPrices($this->product, ['special_price' => 50.0]);

    expect(priceHistoryRows($id))->toBe([]);
});

it('says that a product was already reduced when its history started', function () {
    $product = createPriceWebsiteProduct('price-history-reduced', 100.0);
    $id = (int) $product->getId();
    try {
        priceHistoryEnable(false);
        priceHistorySetPrices($product, ['special_price' => 80.0]);
        priceHistoryEnable(true);
        Mage::getSingleton('pricehistory/recorder')->record([$id]);
        priceHistoryAge($id, 400);
        Mage::getSingleton('pricehistory/recorder')->recalculate(1, [$id]);

        $collection = Mage::getResourceModel('pricehistory/reference_collection')
            ->addFieldToFilter('main_table.product_id', $id)
            ->addFieldToFilter('main_table.customer_group_id', 0);
        $collection->getSelect()->columns(['status' => Maho_PriceHistory_Model_Source_Status::getExpression()]);
        $row = $collection->getFirstItem();
        expect($row->getData('status'))->toBe(Maho_PriceHistory_Model_Source_Status::HIDDEN_NO_PRIOR_PRICE)
            ->and(Maho_PriceHistory_Model_Source_Status::getStatus($row))->toBe(Maho_PriceHistory_Model_Source_Status::HIDDEN_NO_PRIOR_PRICE);
    } finally {
        Mage::getModel('catalog/product')->load($id)->delete();
    }
});

it('asks for a rebuild when the store records a customer group that has no price yet', function () {
    $process = static fn(): Mage_Index_Model_Process => Mage::getModel('index/process')->load('price_history', 'indexer_code');
    $recorder = Mage::getSingleton('pricehistory/recorder');
    $process()->changeStatus(Mage_Index_Model_Process::STATUS_PENDING);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, '0,1,3');

    priceHistoryEnable(false);
    $recorder->checkSettings();
    expect($process()->getStatus())->toBe(Mage_Index_Model_Process::STATUS_PENDING);

    priceHistoryEnable(true);
    $recorder->checkSettings();
    expect($process()->getStatus())->toBe(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);

    $process()->changeStatus(Mage_Index_Model_Process::STATUS_PENDING);
});

it('clears the product cache after a recorded price change and after a rebuild', function () {
    $id = (int) $this->product->getId();
    $cache = Mage::app()->getCache();
    $isKept = static fn(string $key): bool => $cache->load($key) !== false;
    $recorder = Mage::getSingleton('pricehistory/recorder');

    $cache->save('page', 'price_history_test_product', [Mage_Catalog_Model_Product::CACHE_TAG . '_' . $id]);
    $recorder->record([$id]);
    expect($isKept('price_history_test_product'))->toBeTrue();

    priceHistorySetLiveSpecialPrice($id, 70.0);
    priceHistorySetPrices($this->product, ['special_price' => 70.0]);
    $cache->save('widget', 'price_history_test_widget', [Mage_Catalog_Model_Product::CACHE_TAG]);
    $recorder->rebuild();
    expect($isKept('price_history_test_widget'))->toBeFalse();
});

it('reads the reference price of the RSS feed in the query of the collection', function () {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $id = (int) $this->product->getId();
    $collection = Mage::getResourceModel('catalog/product_collection')->setStoreId(1)->addIdFilter([$id]);

    Mage::getSingleton('pricehistory/applier')->joinReferencePrice($collection, Mage::app()->getStore(1), 0);

    $row = $collection->getConnection()->fetchRow($collection->getSelect());
    expect((float) $row[Maho_PriceHistory_Model_Applier::ROW_KEY_REFERENCE_PRICE])->toBe(100.0);
});
