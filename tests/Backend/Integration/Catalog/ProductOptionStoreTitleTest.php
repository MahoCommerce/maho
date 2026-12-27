<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

// A custom option has a title in each store view, as in the admin product form. A write in a store view changes
// only the titles.

beforeEach(function (): void {
    $this->storeId = (int) Mage::getModel('core/store')->load('default-de', 'code')->getId();
    if ($this->storeId === 0) {
        $this->markTestSkipped('The store has no store view default-de');
    }
    $this->productId = (int) Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setOrder('entity_id', 'ASC')
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();
    $this->service = Mage::getService('catalog/product_option');
    $this->before = optionStoreTitleOptionIds($this->productId);
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $this->flags = $adapter->fetchRow($adapter->select()
        ->from(Mage::getSingleton('core/resource')->getTableName('catalog/product'), ['has_options', 'required_options'])
        ->where('entity_id = ?', $this->productId));
});

afterEach(function (): void {
    // A test that beforeEach skips has nothing to clean up
    if (!isset($this->flags)) {
        return;
    }
    foreach (array_diff(optionStoreTitleOptionIds($this->productId), $this->before) as $optionId) {
        Mage::getModel('catalog/product_option')->load($optionId)->delete();
    }
    // Deleting an option model leaves the option flags of the product as the saves set them
    Mage::getSingleton('core/resource')->getConnection('core_write')->update(
        Mage::getSingleton('core/resource')->getTableName('catalog/product'),
        $this->flags,
        ['entity_id = ?' => $this->productId],
    );
});

/**
 * @return list<int>
 */
function optionStoreTitleOptionIds(int $productId): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    return array_map(intval(...), $adapter->fetchCol(
        $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('catalog/product_option'), ['option_id'])
            ->where('product_id = ?', $productId),
    ));
}

/**
 * @return array<int, string> the title of each store view, by store ID
 */
function optionStoreTitleRows(string $table, string $idField, int $id): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $rows = $adapter->fetchPairs(
        $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName($table), ['store_id', 'title'])
            ->where("{$idField} = ?", $id)
            ->order('store_id'),
    );
    return array_combine(array_map(intval(...), array_keys($rows)), array_values($rows));
}

function optionStoreTitleProduct(int $productId, int $storeId): Mage_Catalog_Model_Product
{
    return Mage::getService('catalog/product')->getById($productId, $storeId);
}

function optionStoreTitleNew(string $title, string $type = Mage_Catalog_Model_Product_Option::OPTION_TYPE_FIELD): Mage_Catalog_Model_Product_Option
{
    return Mage::getModel('catalog/product_option')
        ->setTitle($title)
        ->setType($type)
        ->setIsRequire(false)
        ->setSortOrder(0);
}

it('saves the title of an option in a store view and keeps the default title', function (): void {
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Engraving'))->getId();
    $other = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Gift note'))->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);

    $saved = $this->service->save($product, $this->service->getById($product, $optionId)->setTitle('Gravur'));

    expect($saved->getTitle())->toBe('Gravur')
        ->and(optionStoreTitleRows('catalog/product_option_title', 'option_id', $optionId))->toBe([0 => 'Engraving', $this->storeId => 'Gravur'])
        ->and(optionStoreTitleRows('catalog/product_option_title', 'option_id', $other))->toBe([0 => 'Gift note'])
        ->and($this->service->getById(optionStoreTitleProduct($this->productId, 0), $optionId)->getTitle())->toBe('Engraving');
});

it('writes no attribute of the product in the store view', function (): void {
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Engraving'))->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $count = fn(): int => (int) $adapter->fetchOne(
        $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName(['catalog/product', 'varchar']), ['COUNT(*)'])
            ->where('entity_id = ?', $this->productId)
            ->where('store_id = ?', $this->storeId),
    );
    $before = $count();

    $this->service->save($product, $this->service->getById($product, $optionId)->setTitle('Gravur'));

    expect($count())->toBe($before);
});

it('saves the titles of the values of a select option in a store view', function (): void {
    $option = optionStoreTitleNew('Size', Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)->setData('values', [
        ['title' => 'Small', 'price' => 0.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 0],
        ['title' => 'Large', 'price' => 2.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 1],
    ]);
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), $option)->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);
    $option = $this->service->getById($product, $optionId);
    [$small, $large] = array_map(fn($value): int => (int) $value->getId(), array_values($option->getValuesCollection()->getItems()));

    $saved = $this->service->save($product, $option->setTitle('Größe')->setData('values', [
        ['option_type_id' => $small, 'title' => 'Klein'],
    ]));

    expect(array_map(fn($value) => $value->getTitle(), array_values($saved->getValuesCollection()->getItems())))->toBe(['Klein', 'Large'])
        ->and(optionStoreTitleRows('catalog/product_option_type_title', 'option_type_id', $small))->toBe([0 => 'Small', $this->storeId => 'Klein'])
        ->and(optionStoreTitleRows('catalog/product_option_type_title', 'option_type_id', $large))->toBe([0 => 'Large'])
        ->and(optionStoreTitleRows('catalog/product_option_title', 'option_id', $optionId))->toBe([0 => 'Size', $this->storeId => 'Größe']);
});

it('refuses a change of a field other than the title in a store view', function (): void {
    $option = optionStoreTitleNew('Size', Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)->setData('values', [
        ['title' => 'Small', 'price' => 0.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 0],
    ]);
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), $option)->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);
    $option = $this->service->getById($product, $optionId);
    $small = (int) $option->getValuesCollection()->getFirstItem()->getId();

    $errors = [];
    try {
        $this->service->save($product, $option->setTitle('Größe')->setIsRequire(true)->setSortOrder(5)->setData('values', [
            ['option_type_id' => $small, 'title' => 'Klein', 'price' => 1.0],
            ['option_type_id' => 999999999, 'title' => 'Mittel'],
        ]));
    } catch (Mage_Core_Exception_Input $e) {
        $errors = $e->getErrors();
    }

    expect(array_column($errors, 'field'))->toBe(['is_require', 'sort_order', 'values', 'values'])
        ->and($errors[0]['message'])->toBe('Only the title can be changed in a store view. Change this field without a store view.')
        ->and($errors[2]['message'])->toBe('Value at index 0: only the title can be changed in a store view. Change the other fields without a store view.')
        ->and(optionStoreTitleRows('catalog/product_option_title', 'option_id', $optionId))->toBe([0 => 'Size'])
        ->and(optionStoreTitleRows('catalog/product_option_type_title', 'option_type_id', $small))->toBe([0 => 'Small']);
});

it('accepts in a store view a field other than the title when it keeps its value', function (): void {
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Engraving'))->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);

    $saved = $this->service->save($product, $this->service->getById($product, $optionId)
        ->setTitle('Gravur')->setType(Mage_Catalog_Model_Product_Option::OPTION_TYPE_FIELD)->setIsRequire(false)->setSortOrder(0));

    expect($saved->getTitle())->toBe('Gravur');
});

it('deletes only the title rows of the store view with use_default', function (): void {
    $option = optionStoreTitleNew('Size', Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)->setData('values', [
        ['title' => 'Small', 'price' => 0.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 0],
    ]);
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), $option)->getId();
    $otherStoreId = (int) Mage::getModel('core/store')->load('default', 'code')->getId();
    foreach ([$this->storeId => ['Größe', 'Klein'], $otherStoreId => ['Taille', 'Petit']] as $storeId => [$title, $valueTitle]) {
        $product = optionStoreTitleProduct($this->productId, $storeId);
        $option = $this->service->getById($product, $optionId);
        $small = (int) $option->getValuesCollection()->getFirstItem()->getId();
        $this->service->save($product, $option->setTitle($title)->setData('values', [['option_type_id' => $small, 'title' => $valueTitle]]));
    }
    $product = optionStoreTitleProduct($this->productId, $this->storeId);

    $saved = $this->service->save($product, $this->service->getById($product, $optionId)
        ->setData('use_default', ['title'])
        ->setData('values', [['option_type_id' => $small, 'use_default' => ['title']]]));

    expect($saved->getTitle())->toBe('Size')
        ->and(optionStoreTitleRows('catalog/product_option_title', 'option_id', $optionId))->toBe([0 => 'Size', $otherStoreId => 'Taille'])
        ->and(optionStoreTitleRows('catalog/product_option_type_title', 'option_type_id', $small))->toBe([0 => 'Small', $otherStoreId => 'Petit']);
});

it('refuses use_default in the default scope', function (): void {
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Engraving'))->getId();
    $product = optionStoreTitleProduct($this->productId, 0);

    expect(fn() => $this->service->save($product, $this->service->getById($product, $optionId)->setData('use_default', ['title'])))
        ->toThrow(Mage_Core_Exception_Input::class, 'Only a store view can use the default value: the default scope holds the default value.');
});

it('adds an option in a store view with its title as the default and the store view title', function (): void {
    $saved = $this->service->save(optionStoreTitleProduct($this->productId, $this->storeId), optionStoreTitleNew('Gravur'));

    expect(optionStoreTitleRows('catalog/product_option_title', 'option_id', (int) $saved->getId()))->toBe([0 => 'Gravur', $this->storeId => 'Gravur']);
});

it('adds no option in a store view when the title write fails', function (): void {
    $before = optionStoreTitleOptionIds($this->productId);
    $registryKey = '_resource_singleton/catalog/product_option';
    $resource = Mage::registry($registryKey);
    Mage::unregister($registryKey);
    Mage::register($registryKey, new class extends Mage_Catalog_Model_Resource_Product_Option {
        #[\Override]
        public function saveTitle(Mage_Catalog_Model_Product_Option $object): void
        {
            throw new RuntimeException('The title write failed');
        }
    });

    try {
        expect(fn() => $this->service->save(optionStoreTitleProduct($this->productId, $this->storeId), optionStoreTitleNew('Gravur')))
            ->toThrow(RuntimeException::class, 'The title write failed');
    } finally {
        Mage::unregister($registryKey);
        Mage::register($registryKey, $resource);
    }

    expect(optionStoreTitleOptionIds($this->productId))->toBe($before);
});

it('accepts in a store view the prices that the store view shows, as GET returns them', function (): void {
    $option = optionStoreTitleNew('Size', Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)->setData('values', [
        ['title' => 'Small', 'price' => 10.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 0],
    ]);
    $selectId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), $option)->getId();
    $fieldId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Engraving')->setData('price', 10.0))->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);
    $small = (int) $this->service->getById($product, $selectId)->getValuesCollection()->getFirstItem()->getId();
    // With the website price scope, a save writes the default price in the currency of each store view: 10 at a rate of 0.9
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->insert(Mage::getSingleton('core/resource')->getTableName('catalog/product_option_price'), [
        'option_id' => $fieldId, 'store_id' => $this->storeId, 'price' => 9.0, 'price_type' => 'fixed',
    ]);
    $adapter->insert(Mage::getSingleton('core/resource')->getTableName('catalog/product_option_type_price'), [
        'option_type_id' => $small, 'store_id' => $this->storeId, 'price' => 9.0, 'price_type' => 'fixed',
    ]);
    $provider = new Mage\Catalog\Api\ProductCustomOptionProvider();
    $field = $provider->mapOption($this->service->getById($product, $fieldId));
    $select = $provider->mapOption($this->service->getById($product, $selectId));

    $savedField = $this->service->save($product, $this->service->getById($product, $fieldId)
        ->setTitle('Gravur')->setData('price', $field->price));
    $savedSelect = $this->service->save($product, $this->service->getById($product, $selectId)
        ->setTitle('Größe')->setData('values', [['option_type_id' => $small, 'title' => 'Klein', 'price' => $select->values[0]['price']]]));

    expect($field->price)->toBe(9.0)
        ->and($select->values[0]['price'])->toBe(9.0)
        ->and($savedField->getTitle())->toBe('Gravur')
        ->and($savedSelect->getValuesCollection()->getFirstItem()->getTitle())->toBe('Klein');
});

it('accepts in a store view the converted prices that GET returns when the store view has no price row', function (): void {
    requireUsdBaseStore($this->storeId);
    $store = Mage::app()->getStore($this->storeId);
    $config = [
        Mage_Core_Model_Store::XML_PATH_PRICE_SCOPE => (string) $store->getConfig(Mage_Core_Model_Store::XML_PATH_PRICE_SCOPE),
        Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE => (string) $store->getConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE),
    ];
    $rate = (float) Mage::helper('directory')->getRate('USD', 'EUR');
    if ($rate <= 0 || $rate === 1.0) {
        $this->markTestSkipped('USD to EUR rate not available or 1');
    }
    $option = optionStoreTitleNew('Size', Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)->setData('values', [
        ['title' => 'Small', 'price' => 10.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 0],
    ]);
    $selectId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), $option)->getId();
    $fieldId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('Engraving')->setData('price', 10.0))->getId();

    try {
        $store->setConfig(Mage_Core_Model_Store::XML_PATH_PRICE_SCOPE, (string) Mage_Core_Model_Store::PRICE_SCOPE_WEBSITE);
        $store->setConfig(Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE, 'EUR');
        $store->unsetData('base_currency');
        $product = optionStoreTitleProduct($this->productId, $this->storeId);
        $small = (int) $this->service->getById($product, $selectId)->getValuesCollection()->getFirstItem()->getId();
        $provider = new Mage\Catalog\Api\ProductCustomOptionProvider();
        $field = $provider->mapOption($this->service->getById($product, $fieldId));
        $select = $provider->mapOption($this->service->getById($product, $selectId));

        $savedField = $this->service->save($product, $this->service->getById($product, $fieldId)
            ->setTitle('Gravur')->setData('price', $field->price));
        $savedSelect = $this->service->save($product, $this->service->getById($product, $selectId)
            ->setTitle('Größe')->setData('values', [['option_type_id' => $small, 'title' => 'Klein', 'price' => $select->values[0]['price']]]));

        expect($field->price)->toBe(round(10.0 * $rate, 4))
            ->and($select->values[0]['price'])->toBe(round(10.0 * $rate, 4))
            ->and($savedField->getTitle())->toBe('Gravur')
            ->and($savedSelect->getValuesCollection()->getFirstItem()->getTitle())->toBe('Klein');
    } finally {
        foreach ($config as $path => $value) {
            $store->setConfig($path, $value);
        }
        $store->unsetData('base_currency');
    }
});

it('writes no store view title when the title equals the one the store view shows', function (): void {
    $option = optionStoreTitleNew('Size', Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN)->setData('values', [
        ['title' => 'Small', 'price' => 0.0, 'price_type' => 'fixed', 'sku' => '', 'sort_order' => 0],
    ]);
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), $option)->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);
    $option = $this->service->getById($product, $optionId);
    $small = (int) $option->getValuesCollection()->getFirstItem()->getId();

    $this->service->save($product, $option->setTitle('Size')->setData('values', [['option_type_id' => $small, 'title' => 'Small']]));

    expect(optionStoreTitleRows('catalog/product_option_title', 'option_id', $optionId))->toBe([0 => 'Size'])
        ->and(optionStoreTitleRows('catalog/product_option_type_title', 'option_type_id', $small))->toBe([0 => 'Small']);
});

it('saves a store view title that differs only as a string, as 01 from 1', function (): void {
    $optionId = (int) $this->service->save(optionStoreTitleProduct($this->productId, 0), optionStoreTitleNew('1'))->getId();
    $product = optionStoreTitleProduct($this->productId, $this->storeId);

    $saved = $this->service->save($product, $this->service->getById($product, $optionId)->setTitle('01'));

    expect($saved->getTitle())->toBe('01')
        ->and(optionStoreTitleRows('catalog/product_option_title', 'option_id', $optionId))->toBe([0 => '1', $this->storeId => '01']);
});
