<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Pins that the advanced search filter on an indexed attribute returns each product once and
 * keeps every sort order valid, also a sort by an attribute that the collection casts to an integer.
 */

/**
 * Return the id of an attribute with at least two values in the EAV index of $storeId, and two of those values.
 *
 * @return array{int, list<string>}
 */
function indexedAttributeWithTwoValues(int $storeId): array
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $table = $resource->getTableName('catalog/product_index_eav');

    $attributeId = (int) $adapter->fetchOne(
        $adapter->select()
            ->from($table, ['attribute_id'])
            ->where('store_id = ?', $storeId)
            ->group('attribute_id')
            ->having('COUNT(DISTINCT value) >= 2')
            ->order('attribute_id')
            ->limit(1),
    );

    $values = $adapter->fetchCol(
        $adapter->select()
            ->distinct(true)
            ->from($table, ['value'])
            ->where('store_id = ?', $storeId)
            ->where('attribute_id = ?', $attributeId)
            ->order('value')
            ->limit(2),
    );

    return [$attributeId, array_map('strval', $values)];
}

/**
 * Return a product collection of $storeId with the advanced search filter on $attributeId for $values.
 *
 * @param list<string> $values
 */
function advancedFilteredCollection(int $storeId, int $attributeId, array $values): Mage_Catalog_Model_Resource_Product_Collection
{
    $collection = Mage::getResourceModel('catalog/product_collection')->setStoreId($storeId);
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeId);
    Mage::getResourceSingleton('catalogsearch/advanced')->addIndexableAttributeModifiedFilter($collection, $attribute, $values);
    return $collection;
}

beforeEach(function () {
    $this->previousStore = Mage::app()->getStore()->getId();
    $this->storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    Mage::app()->setCurrentStore($this->storeId);
});

afterEach(function () {
    Mage::app()->setCurrentStore($this->previousStore);
});

it('returns each matching product once without SELECT DISTINCT', function () {
    [$attributeId, $values] = indexedAttributeWithTwoValues($this->storeId);
    expect($values)->toHaveCount(2);

    $collection = advancedFilteredCollection($this->storeId, $attributeId, $values);
    expect($collection->getSelect()->getPart(Maho\Db\Select::DISTINCT))->toBeFalse();

    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $expected = $adapter->fetchCol(
        $adapter->select()
            ->distinct(true)
            ->from($resource->getTableName('catalog/product_index_eav'), ['entity_id'])
            ->where('store_id = ?', $this->storeId)
            ->where('attribute_id = ?', $attributeId)
            ->where('value IN(?)', $values),
    );

    $ids = $collection->getAllIds();
    sort($ids);
    sort($expected);
    expect(array_map('intval', $ids))->toBe(array_map('intval', $expected));
});

it('sorts by a store scoped attribute that the collection casts to an integer', function () {
    [$attributeId, $values] = indexedAttributeWithTwoValues($this->storeId);

    $name = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'name');
    $frontendClass = $name->getFrontendClass();
    $name->setFrontendClass('validate-digits');

    try {
        $collection = advancedFilteredCollection($this->storeId, $attributeId, $values);
        $collection->addAttributeToSelect('name')->addAttributeToSort('name', 'desc');
        expect(fn() => $collection->load())->not->toThrow(Throwable::class);
        expect($collection->count())->toBeGreaterThan(0);
    } finally {
        $name->setFrontendClass($frontendClass);
    }
});
