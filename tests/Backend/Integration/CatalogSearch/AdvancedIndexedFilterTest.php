<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Return the id of an attribute and two of its values in the EAV index of $storeId, both on one product.
 *
 * @return array{int, list<string>}
 */
function indexedAttributeWithTwoValues(int $storeId): array
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $table = $resource->getTableName('catalog/product_index_eav');

    $row = $adapter->fetchRow(
        $adapter->select()
            ->from($table, ['entity_id', 'attribute_id'])
            ->where('store_id = ?', $storeId)
            ->group(['entity_id', 'attribute_id'])
            ->having('COUNT(*) >= 2')
            ->order(['attribute_id', 'entity_id'])
            ->limit(1),
    );

    $values = $adapter->fetchCol(
        $adapter->select()
            ->from($table, ['value'])
            ->where('store_id = ?', $storeId)
            ->where('attribute_id = ?', (int) $row['attribute_id'])
            ->where('entity_id = ?', (int) $row['entity_id'])
            ->order('value')
            ->limit(2),
    );

    return [(int) $row['attribute_id'], array_map(strval(...), $values)];
}

/**
 * Return a product collection of $storeId with the advanced search filter on $attributeId for $values.
 *
 * @param list<string>|array{from: string, to: string} $values
 */
function advancedFilteredCollection(int $storeId, int $attributeId, array $values): Mage_Catalog_Model_Resource_Product_Collection
{
    $collection = Mage::getResourceModel('catalog/product_collection')->setStoreId($storeId);
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeId);
    Mage::getResourceSingleton('catalogsearch/advanced')->addIndexableAttributeModifiedFilter($collection, $attribute, $values);
    return $collection;
}

beforeEach(function (): void {
    $this->previousStore = Mage::app()->getStore()->getId();
    $this->storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    Mage::app()->setCurrentStore($this->storeId);
});

afterEach(function (): void {
    Mage::app()->setCurrentStore($this->previousStore);
});

it('returns each matching product once', function (): void {
    [$attributeId, $values] = indexedAttributeWithTwoValues($this->storeId);
    expect($values)->toHaveCount(2);

    $collection = advancedFilteredCollection($this->storeId, $attributeId, $values);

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

    $ids = array_map(intval(...), $collection->getAllIds());
    expect($ids)->toBe(array_values(array_unique($ids)));

    sort($ids);
    $expected = array_map(intval(...), $expected);
    sort($expected);
    expect($ids)->toBe($expected);
});

it('sorts by a store scoped attribute that the collection casts to an integer', function (string $kind): void {
    [$attributeId, $values] = indexedAttributeWithTwoValues($this->storeId);
    $filter = $kind === 'range' ? ['from' => $values[0], 'to' => $values[1]] : $values;

    $code = 'pest_digits_' . uniqid();
    Mage::getResourceModel('catalog/setup', 'catalog_setup')->addAttribute(Mage_Catalog_Model_Product::ENTITY, $code, [
        'type' => 'varchar',
        'input' => 'text',
        'label' => $code,
        'frontend_class' => 'validate-digits',
        'global' => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE,
        'required' => false,
        'user_defined' => true,
    ]);
    Mage::getSingleton('eav/config')->clear();

    try {
        $ids = array_map(intval(...), advancedFilteredCollection($this->storeId, $attributeId, $filter)->getAllIds());
        sort($ids);
        expect(count($ids))->toBeGreaterThanOrEqual(2);

        $numbers = [];
        foreach ($ids as $index => $id) {
            $numbers[$id] = ($index + 1) * 7;
            $product = Mage::getModel('catalog/product')
                ->setId($id)
                ->setStoreId($this->storeId)
                ->setData($code, (string) $numbers[$id]);
            $product->getResource()->saveAttribute($product, $code);
        }
        arsort($numbers);

        $collection = advancedFilteredCollection($this->storeId, $attributeId, $filter);
        $collection->addAttributeToSelect($code)->addAttributeToSort($code, 'desc');

        expect(array_map(intval(...), array_keys($collection->getItems())))->toBe(array_keys($numbers));
    } finally {
        Mage::getModel('catalog/resource_eav_attribute')
            ->loadByCode(Mage_Catalog_Model_Product::ENTITY, $code)
            ->delete();
        Mage::getSingleton('eav/config')->clear();
    }
})->with(['list', 'range']);
