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
    foreach (['pricehistory/history' => 'history_id', 'pricehistory/option' => 'option_history_id'] as $entity => $key) {
        $table = $resource->getTableName($entity);
        $rows = $adapter->fetchAll($adapter->select()->from($table, [$key, 'recorded_at'])->where('product_id = ?', $productId));
        foreach ($rows as $row) {
            $recordedAt = new DateTimeImmutable((string) $row['recorded_at'], new DateTimeZone('UTC'))->modify("-{$days} days");
            $adapter->update($table, ['recorded_at' => $recordedAt->format('Y-m-d H:i:s')], ["{$key} = ?" => (int) $row[$key]]);
        }
    }
}

function priceHistorySetPrices(Mage_Catalog_Model_Product $product, array $data): void
{
    Mage::getModel('catalog/product')->setStoreId(0)->load($product->getId())->addData($data)->save();
}

beforeEach(function (): void {
    priceHistoryEnable(true);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, '0,1');
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'hide');
    $this->product = createPriceWebsiteProduct('price-history', 100.0);
});

afterEach(function (): void {
    if ($this->product?->getId()) {
        Mage::app()->setCurrentStore(Mage_Core_Model_Store::ADMIN_CODE);
        Mage::getModel('catalog/product')->load($this->product->getId())->delete();
    }
    priceHistoryEnable(false);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, null);
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, null);
});

it('records the indexed price of a new product for each tracked customer group', function (): void {
    $id = (int) $this->product->getId();

    expect(priceHistoryRows($id, 0))->toHaveCount(1)
        ->and(priceHistoryRows($id, 1))->toHaveCount(1)
        ->and((float) priceHistoryRows($id, 0)[0]['final_price'])->toBe(100.0)
        ->and(priceHistoryReference($id)->getReferencePrice())->toBeNull();
});

it('adds a row only when a price changes', function (): void {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['name' => 'Renamed Price History Product']);
    expect(priceHistoryRows($id))->toHaveCount(1);

    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[1]['final_price'])->toBe(80.0)
        ->and((float) $rows[1]['price'])->toBe(100.0);
});

it('hides the reduction until the history covers the period, then crosses out the lowest price', function (): void {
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

it('uses the recorded part of the period when the store allows it', function (): void {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    $reference = priceHistoryReference((int) $this->product->getId());
    expect($reference->getReferencePrice())->toBe(100.0)
        ->and($reference->getDiscountPercent())->toBe(20);
});

it('records a special price when its start date arrives and the index runs again', function (): void {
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

it('records a mass update of the price', function (): void {
    $id = (int) $this->product->getId();
    Mage::getSingleton('catalog/product_action')->updateAttributes([$id], ['price' => 120.0], 0);

    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(2)
        ->and((float) $rows[1]['price'])->toBe(120.0);
});

it('records nothing while the history is off', function (): void {
    priceHistoryEnable(false);
    $product = createPriceWebsiteProduct('price-history-off', 50.0);
    try {
        expect(priceHistoryRows((int) $product->getId()))->toBe([]);
    } finally {
        Mage::getModel('catalog/product')->load($product->getId())->delete();
    }
});

it('rebuilds the reference rows from the history after a change of the period', function (): void {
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

it('deletes old rows but keeps the row in effect at the start of the kept history', function (): void {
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

it('gives a product that a store view loads the crossed-out price of the history', function (): void {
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

it('gives no crossed-out price while the history does not cover the period', function (): void {
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    expect(priceHistoryStorefrontProduct((int) $this->product->getId(), 0)->getCrossedOutPrice())->toBeNull();
});

it('keeps the native crossed-out price for a group that is not tracked, in report mode and in the admin', function (): void {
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

it('fills the price fields of the product API from the history', function (): void {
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
        // The history is shorter than the period, so the API must not name 30 days
        ->and($dto->lowestPricePeriodDays)->toBeNull();

    $dto = new \Mage\Catalog\Api\Product();
    $dto->price = 100.0;
    $dto->finalPrice = 80.0;
    $dto->referencePrice = 100.0;
    $event->setEvent(new \Maho\Event(['product' => $product, 'dto' => $dto, 'customer_group_id' => 2]));
    new Maho_PriceHistory_Model_Observer()->addApiFields($event);
    expect($dto->referencePrice)->toBe(100.0)
        ->and($dto->lowestPrice)->toBeNull();
});

it('lists a reduction in the admin report with its product, status and difference', function (): void {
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

it('asks for a rebuild only when a setting of the reference prices changed', function (): void {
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

it('leaves a hidden reduction out of the lists of reduced products', function (): void {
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

it('deletes the history of a customer group that the store stops recording when its price changes', function (): void {
    $id = (int) $this->product->getId();
    expect(priceHistoryRows($id, 1))->toHaveCount(1);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_CUSTOMER_GROUPS, '0');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    expect(priceHistoryRows($id, 1))->toBe([])
        ->and(priceHistoryRows($id, 0))->toHaveCount(2);
});

it('shows no reduction while the settings changed after the last computation of the reference rows', function (): void {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $id = (int) $this->product->getId();
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(100.0);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'hide', rebuilt: false);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBeNull();
});

it('stores the settings of a website that the recorded settings do not know yet', function (): void {
    $recorder = Mage::getSingleton('pricehistory/recorder');
    $recorder->saveComputedFingerprints([]);

    priceHistorySetPrices($this->product, ['special_price' => 80.0]);

    expect($recorder->getComputedFingerprints())->toBe(Mage::helper('pricehistory')->getSettingsFingerprints());
});

it('clears the reference price of the product API when the store hides the reduction', function (): void {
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

it('leaves a hidden reduction out of the RSS feed of special prices, and gives the others their crossed-out price', function (): void {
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
        ->and($observe(0, Mage_Catalog_Model_Product_Type::TYPE_GROUPED)->getData('allowed_in_rss'))->toBeTrue();

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    Mage::getSingleton('pricehistory/recorder')->recalculate(1, [$id]);
    $product = $observe(0);
    expect($product->getData('allowed_in_rss'))->toBeTrue()
        ->and($product->getData('crossed_out_price'))->toBe(100.0);
});

it('keeps the rows older than the retention while the period of the current reduction starts before it', function (): void {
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

it('crosses out no price while the reference belongs to the previous final price', function (): void {
    $id = (int) $this->product->getId();
    priceHistoryAge($id, 40);
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(100.0);

    priceHistorySetLiveSpecialPrice($id, 80.0);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBeNull();

    Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds([$id]);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBe(90.0);
});

it('records the prices of a full reindex, as the nightly job runs it', function (): void {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    priceHistorySetLiveSpecialPrice($id, 80.0);

    Mage::getResourceSingleton('catalog/product_indexer_price')->reindexAll();

    $rows = priceHistoryRows($id);
    expect($rows)->toHaveCount(3)
        ->and((float) $rows[2]['final_price'])->toBe(80.0);
});

it('trusts no reference after a price change under a setting that the admin takes back', function (): void {
    $id = (int) $this->product->getId();
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known', rebuilt: false);
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    expect(priceHistoryReference($id)->getReferencePrice())->toBe(100.0);

    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'hide', rebuilt: false);
    expect(priceHistoryStorefrontProduct($id, 0)->getCrossedOutPrice())->toBeNull();
});

it('deletes the history of a product whose price changes while the store records nothing', function (): void {
    $id = (int) $this->product->getId();
    priceHistoryEnable(false);
    priceHistorySetPrices($this->product, ['special_price' => 50.0]);

    expect(priceHistoryRows($id))->toBe([]);
});

it('says that a product was already reduced when its history started', function (): void {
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

it('asks for a rebuild when the store records a customer group that has no price yet', function (): void {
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

it('clears the product cache after a recorded price change and after a rebuild', function (): void {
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

it('reads the reference price of the RSS feed in the query of the collection', function (): void {
    priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_INCOMPLETE_HISTORY, 'known');
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $id = (int) $this->product->getId();
    $collection = Mage::getResourceModel('catalog/product_collection')->setStoreId(1)->addIdFilter([$id]);

    Mage::getSingleton('pricehistory/applier')->joinReferencePrice($collection, Mage::app()->getStore(1), 0);

    $row = $collection->getConnection()->fetchRow($collection->getSelect());
    expect((float) $row[Maho_PriceHistory_Model_Applier::ROW_KEY_REFERENCE_PRICE])->toBe(100.0);
});

/**
 * A configurable product of 100 with two variants. The first option value has the price $optionPrice, the second is free.
 *
 * @return array{parent: Mage_Catalog_Model_Product, children: list<Mage_Catalog_Model_Product>, super_attribute_id: int, value: int, code: string}
 */
function priceHistoryConfigurable(float $optionPrice): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $sample = Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)->setPageSize(1)->getFirstItem();
    if (!$sample->getId()) {
        test()->markTestSkipped('The store has no configurable product to copy the attribute from');
    }
    $sample = Mage::getModel('catalog/product')->load($sample->getId());
    $attributeId = (int) $sample->getTypeInstance(true)->getConfigurableAttributesAsArray($sample)[0]['attribute_id'];
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($attributeId);
    $values = array_slice(array_values(array_filter(array_column($attribute->getSource()->getAllOptions(false), 'value'))), 0, 2);

    $create = static fn(string $type, array $data): Mage_Catalog_Model_Product => Mage::getModel('catalog/product')
        ->addData($data + ['weight' => 1, 'tax_class_id' => 0, 'stock_data' => ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1]])
        ->setStoreId(0)->setTypeId($type)->setAttributeSetId((int) $sample->getAttributeSetId())->setWebsiteIds([1])
        ->setSku('price-history-' . $type . '-' . uniqid())->setName('Price History ' . $type)->setPrice(100.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->save();
    $children = array_map(static fn(mixed $value): Mage_Catalog_Model_Product => $create('simple', [$attribute->getAttributeCode() => $value]), $values);
    $parent = $create('configurable', [
        'can_save_configurable_attributes' => true,
        'configurable_attributes_data' => [[
            'id' => null, 'label' => 'Option', 'use_default' => 1, 'position' => 0, 'attribute_id' => $attributeId,
            'attribute_code' => $attribute->getAttributeCode(), 'values' => [],
        ]],
        'configurable_products_data' => array_fill_keys(array_map(static fn(Mage_Catalog_Model_Product $child): int => (int) $child->getId(), $children), []),
    ]);
    $resource = Mage::getSingleton('core/resource');
    $superAttributeId = (int) $adapter->fetchOne(
        $adapter->select()->from($resource->getTableName('catalog/product_super_attribute'), ['product_super_attribute_id'])
            ->where('product_id = ?', (int) $parent->getId()),
    );
    $adapter->insert($resource->getTableName('catalog/product_super_attribute_pricing'), [
        'product_super_attribute_id' => $superAttributeId, 'value_index' => $values[0], 'is_percent' => 0,
        'pricing_value' => $optionPrice, 'website_id' => 0,
    ]);
    $adapter->delete($resource->getTableName('pricehistory/option'), ['product_id = ?' => (int) $parent->getId()]);
    Mage::getSingleton('pricehistory/recorder')->record([(int) $parent->getId()]);
    return ['parent' => $parent, 'children' => $children, 'super_attribute_id' => $superAttributeId, 'value' => (int) $values[0], 'code' => $attribute->getAttributeCode()];
}

it('finds the crossed-out price of each variant from the history of its option price', function (): void {
    $setup = priceHistoryConfigurable(10.0);
    $id = (int) $setup['parent']->getId();
    [$first, $second] = array_map(static fn(Mage_Catalog_Model_Product $child): int => (int) $child->getId(), $setup['children']);
    $prices = static function () use ($id, $setup): array {
        $parent = priceHistoryStorefrontProduct($id, 0);
        return $parent->getPriceModel()->getVariantCrossedOutPrices($parent, $setup['children']);
    };
    try {
        // 40 days ago the first variant cost 110. 5 days ago its option price went up, so it cost 130.
        priceHistoryAge($id, 35);
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('catalog/product_super_attribute_pricing'),
            ['pricing_value' => 30.0],
            ['product_super_attribute_id = ?' => $setup['super_attribute_id'], 'value_index = ?' => $setup['value']],
        );
        Mage::getSingleton('pricehistory/recorder')->record([$id]);
        priceHistoryAge($id, 5);

        // The reduction of 20 brings the first variant back to 110, which is not below its lowest price
        priceHistorySetPrices($setup['parent'], ['special_price' => 80.0]);
        expect(priceHistoryReference($id)->getReferencePrice())->toBe(100.0)
            ->and($prices())->toBe([$first => null, $second => 100.0]);

        // The first variant now costs 90
        priceHistoryAge($id, 1);
        priceHistorySetPrices($setup['parent'], ['special_price' => 60.0]);
        expect($prices())->toBe([$first => 110.0, $second => 80.0]);

        $block = Mage::app()->getLayout()->createBlock('catalog/product_view_type_configurable')
            ->setProduct(priceHistoryStorefrontProduct($id, 0));
        expect(Mage::helper('core')->jsonDecode($block->getJsonConfig())['variantOldPrices'])->toEqual([$first => '110', $second => '80']);

        expect(priceHistoryStorefrontProduct($id, 2)->getPriceModel()->getVariantCrossedOutPrices(priceHistoryStorefrontProduct($id, 2), $setup['children']))->toBe([]);
    } finally {
        foreach ([$setup['parent'], ...$setup['children']] as $product) {
            Mage::getModel('catalog/product')->load($product->getId())->delete();
        }
    }
});

it('records an option price only when it changes, and deletes the rows that the cleanup no longer needs', function (): void {
    $setup = priceHistoryConfigurable(10.0);
    $id = (int) $setup['parent']->getId();
    $rows = static fn(): array => Mage::getResourceSingleton('pricehistory/option')->getRows(1, [$id], 0);
    try {
        expect($rows())->toHaveCount(2);
        Mage::getSingleton('pricehistory/recorder')->record([$id]);
        expect($rows())->toHaveCount(2);

        priceHistoryAge($id, 1000);
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('catalog/product_super_attribute_pricing'),
            ['pricing_value' => 30.0],
            ['product_super_attribute_id = ?' => $setup['super_attribute_id'], 'value_index = ?' => $setup['value']],
        );
        Mage::getSingleton('pricehistory/recorder')->record([$id]);
        expect($rows())->toHaveCount(3);

        // The price of the parent never changes, and the old option price must go all the same
        priceHistoryAge($id, 900);
        Mage::getSingleton('pricehistory/recorder')->cleanup();
        expect($rows())->toHaveCount(2)
            ->and(max(array_column($rows(), 'final_price')))->toBe(30.0);
    } finally {
        foreach ([$setup['parent'], ...$setup['children']] as $product) {
            Mage::getModel('catalog/product')->load($product->getId())->delete();
        }
    }
});

it('crosses out the lowest configuration price of a bundle while its special price runs', function (int $priceType): void {
    $child = createPriceWebsiteProduct('price-history-selection', 50.0, data: ['stock_data' => ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1]]);
    $isFixed = $priceType === Mage_Bundle_Model_Product_Price::PRICE_TYPE_FIXED;
    $bundle = Mage::getModel('catalog/product')->addData([
        'price' => $isFixed ? 30.0 : null, 'price_type' => $priceType, 'sku_type' => 0, 'weight_type' => 0, 'shipment_type' => 0, 'price_view' => 0,
        'tax_class_id' => 0, 'can_save_bundle_selections' => true, 'stock_data' => ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1],
        'bundle_options_data' => [['title' => 'Option', 'option_id' => '', 'delete' => '', 'type' => 'select', 'required' => 1, 'position' => 0]],
        'bundle_selections_data' => [[[
            'product_id' => (int) $child->getId(), 'delete' => '', 'selection_price_value' => $isFixed ? 20.0 : 0, 'selection_price_type' => 0,
            'selection_qty' => 1, 'selection_can_change_qty' => 0, 'position' => 0, 'is_default' => 1,
        ]]],
    ])->setStoreId(0)->setTypeId('bundle')->setAttributeSetId(4)->setWebsiteIds([1])->setSku('price-history-bundle-' . uniqid())->setName('Price History Bundle')
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->save();
    $id = (int) $bundle->getId();
    try {
        expect((float) priceHistoryRows($id)[0]['min_price'])->toBe(50.0)
            ->and(priceHistoryReference($id)->getIsReduced())->toBeFalse();
        priceHistoryAge($id, 40);
        Mage::unregister('product');
        priceHistorySetPrices($bundle, ['special_price' => 80.0]);

        $reference = priceHistoryReference($id);
        expect($reference->getIsReduced())->toBeTrue()
            ->and($reference->getComparedPrice())->toBe(40.0)
            ->and($reference->getReferencePrice())->toBe(50.0)
            ->and($reference->getIsNoncompliant())->toBeFalse();

        $product = priceHistoryStorefrontProduct($id, 0);
        expect($product->getCrossedOutMinimalPrice())->toBe(50.0)
            ->and($product->getCrossedOutPrice())->toBeNull();

        // A read of one product has no index price, so the API computes the lowest configuration price
        $dto = \Mage\Catalog\Api\Product::fromModel($product);
        Mage::getSingleton('pricehistory/observer')->addApiFields(new \Maho\Event\Observer(['event' => new \Maho\Event(['product' => $product, 'dto' => $dto, 'customer_group_id' => 0])]));
        expect($dto->minimalPrice)->toBe(40.0)
            ->and($dto->referencePrice)->toBe(50.0)
            ->and($dto->discountPercent)->toBe(20);

        $originalStore = Mage::app()->getStore();
        Mage::app()->setCurrentStore(1);
        try {
            $html = Mage::app()->getLayout()->createBlock('bundle/catalog_product_price')
                ->setTemplate('bundle/catalog/product/price.phtml')->setProduct($product);
            Mage::getDesign()->setArea('frontend');
            $html = $html->toHtml();
        } finally {
            Mage::getDesign()->setArea('adminhtml');
            Mage::app()->setCurrentStore($originalStore);
        }
        expect($html)->toContain('old-price')->toContain('-20%');
    } finally {
        Mage::getModel('catalog/product')->load($id)->delete();
        Mage::getModel('catalog/product')->load($child->getId())->delete();
    }
})->with(['dynamic price' => [0], 'fixed price' => [1]]);

it('warns about a special price that gives no reduction', function (): void {
    $id = (int) $this->product->getId();
    priceHistoryAge($id, 40);
    priceHistorySetPrices($this->product, ['special_price' => 90.0]);
    priceHistoryAge($id, 10);
    priceHistorySetPrices($this->product, ['special_price' => null]);
    $limits = static fn(): array => Mage::app()->getLayout()->createBlock('pricehistory/adminhtml_catalog_product_specialPrice')
        ->setProduct(Mage::getModel('catalog/product')->load($id))->getLimits();

    expect(array_column($limits(), 'limit'))->toBe([90.0])
        ->and($limits()[0]['message'])->toContain('Enter a lower price');

    // The history is now shorter than the period, so no price gives a reduction
    $product = createPriceWebsiteProduct('price-history-new', 50.0);
    try {
        $block = Mage::app()->getLayout()->createBlock('pricehistory/adminhtml_catalog_product_specialPrice')->setProduct($product);
        expect(array_column($block->getLimits(), 'limit'))->toBe([0.0]);
    } finally {
        Mage::getModel('catalog/product')->load($product->getId())->delete();
    }
});

it('warns next to the special price only while the store hides reductions', function (): void {
    $block = Mage::app()->getLayout()->createBlock('pricehistory/adminhtml_catalog_product_specialPrice')
        ->setProduct(Mage::getModel('catalog/product')->load($this->product->getId()));
    expect($block->getLimits())->toHaveCount(1);

    $stores = Mage::app()->getWebsite(1)->getStores();
    try {
        foreach ($stores as $store) {
            $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE, 'report_only');
        }
        expect($block->getLimits())->toBe([]);
    } finally {
        foreach ($stores as $store) {
            $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE, 'override');
        }
    }
});

it('reports the reductions in Analytics and counts a product one time', function (): void {
    $id = (int) $this->product->getId();
    $run = static fn(array $data, ?array $storeIds = null): array => Mage::getService('reports/analytics')->run(Maho\Report\Request::fromArray($data + [
        'dataset' => 'price_reductions', 'metrics' => ['products', 'allowed_products', 'not_allowed_products', 'average_discount'],
        'filters' => [['field' => 'product_id', 'operator' => 'eq', 'value' => $id]],
    ]), new Mage_Reports_Model_Analytics_Access(null, true, $storeIds));
    $values = static fn(?array $storeIds = null): array => array_map(floatval(...), $run([], $storeIds)['totals']['values']);

    Mage::app()->getCacheInstance()->banUse(Mage_Reports_Model_Analytics_Runner::CACHE_TYPE);
    expect($values()['products'])->toBe(0.0);

    // The history is too short, so the rule allows no reduction yet
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    expect($values())->toMatchArray(['products' => 1.0, 'allowed_products' => 0.0, 'not_allowed_products' => 1.0]);

    priceHistorySetPrices($this->product, ['special_price' => null]);
    priceHistoryAge($id, 40);
    priceHistorySetPrices($this->product, ['special_price' => 60.0]);
    $reference = priceHistoryReference($id);
    expect($reference->getReferencePrice())->not->toBeNull()
        ->and($values())->toMatchArray(['products' => 1.0, 'allowed_products' => 1.0, 'not_allowed_products' => 0.0, 'average_discount' => (float) $reference->getDiscountPercent()])
        ->and($run(['dimensions' => ['status']])['rows'])->toHaveCount(1)
        ->and($values([1])['products'])->toBe(1.0)
        // A caller without a store view of the website reads nothing
        ->and($values([999])['products'])->toBe(0.0);
});

it('runs each ready-made report of the price reductions', function (): void {
    $dataset = Mage::getSingleton('reports/analytics_registry')->getDataset('price_reductions');
    expect($dataset->getPresets())->toHaveCount(2);
    foreach ($dataset->getPresets() as $preset) {
        $report = Mage::getService('reports/analytics')->run(
            Maho\Report\Request::fromArray($preset->request + ['dataset' => $dataset->code]),
            Mage_Reports_Model_Analytics_Access::full(),
        );
        expect($report)->toHaveKey('rows');
    }
});

it('guards the price history pages with the resources of the Reports menu', function (string $resource, bool $seesReductions): void {
    $user = Tests\Helpers\AdminRoleFixture::login([$resource]);
    try {
        $access = Mage_Reports_Model_Analytics_Access::forAdmin(Mage::getSingleton('admin/session'));
        $dataset = Mage::getSingleton('reports/analytics_registry')->getDataset('price_reductions');
        expect($access->allowsDataset($dataset))->toBe($seesReductions)
            ->and(Mage::getSingleton('admin/session')->isAllowed('report/products/price_history'))->toBe(!$seesReductions);
    } finally {
        Tests\Helpers\AdminRoleFixture::delete($user);
    }
})->with([
    'reductions only' => ['admin/report/products/price_reductions', true],
    'history only' => ['admin/report/products/price_history', false],
]);

it('loads the history for the notice in report mode, and does not change the prices', function (): void {
    $id = (int) $this->product->getId();
    priceHistorySetPrices($this->product, ['special_price' => 80.0]);
    $store = Mage::app()->getWebsite(1)->getDefaultStore();
    $paths = [
        Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE => Maho_PriceHistory_Helper_Data::DISPLAY_MODE_REPORT_ONLY,
        Maho_PriceHistory_Helper_Data::XML_PATH_SHOW_NOTICE_IN_REPORT_MODE => '1',
    ];
    $original = array_map($store->getConfig(...), array_combine(array_keys($paths), array_keys($paths)));
    $load = static fn(int $groupId): Mage_Catalog_Model_Product => Mage::getModel('catalog/product')
        ->setStoreId((int) $store->getId())->setCustomerGroupId($groupId)->load($id);
    $key = Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE;

    try {
        foreach ($paths as $path => $value) {
            $store->setConfig($path, $value);
        }
        $product = $load(0);
        expect($product->getData($key)?->getLowestPrice())->toBe(100.0)
            ->and($product->hasData('crossed_out_price'))->toBeFalse()
            ->and($product->getCrossedOutPrice())->toBe(100.0)
            ->and($load(2)->hasData($key))->toBeFalse();

        // A new period makes the history outdated until the index runs
        priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_PERIOD_DAYS, '60', rebuilt: false);
        expect($load(0)->hasData($key))->toBeFalse();
    } finally {
        priceHistoryWebsiteConfig(Maho_PriceHistory_Helper_Data::XML_PATH_PERIOD_DAYS, null);
        foreach ($original as $path => $value) {
            $store->setConfig($path, $value);
        }
    }
});
