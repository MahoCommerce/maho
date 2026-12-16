<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\ApiPlatform\Service\StoreContext;
use Tests\MahoBackendTestCase;

uses(MahoBackendTestCase::class);

beforeEach(function (): void {
    StoreContext::ensureStore();

    require_once Mage::getBaseDir() . '/app/code/core/Mage/Catalog/Api/ProductProvider.php';
    require_once Mage::getBaseDir() . '/app/code/core/Mage/Catalog/Api/Product.php';

    $this->attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'color');
    expect($this->attribute->isIndexable())->toBeTrue();

    // A configurable parent that has no color of its own: only the index gives it the colors of its children
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $row = $adapter->fetchRow(
        $adapter->select()
            ->from(['e' => Mage::getSingleton('core/resource')->getTableName('catalog_product_entity')], ['sku'])
            ->join(
                ['i' => Mage::getSingleton('core/resource')->getTableName('catalog_product_index_eav')],
                'i.entity_id = e.entity_id',
                ['value'],
            )
            ->joinLeft(
                ['v' => $this->attribute->getBackendTable()],
                'v.entity_id = e.entity_id AND v.attribute_id = i.attribute_id',
                [],
            )
            ->where('e.type_id = ?', Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)
            ->where('i.attribute_id = ?', $this->attribute->getId())
            ->where('i.store_id = ?', 1)
            ->where('v.value IS NULL')
            ->limit(1),
    );
    expect($row)->toBeArray();

    $this->sku = (string) $row['sku'];
    $this->color = (string) $row['value'];
});

/**
 * @return list<string>
 */
function layeredIndexFilterSkus(string $sku, string $color): array
{
    // The list cache has no key for the filter mode, so a mode set without a save reads a stale list
    Mage::app()->getCache()->clean(['API_PRODUCTS']);

    $provider = new Mage\Catalog\Api\ProductProvider(null);
    $groupProp = new ReflectionProperty(Maho\ApiPlatform\Provider::class, 'customerGroupId');
    $groupProp->setValue($provider, Mage_Customer_Model_Group::NOT_LOGGED_IN_ID);

    $method = new ReflectionMethod(Mage\Catalog\Api\ProductProvider::class, 'getCollection');
    $paginator = $method->invoke($provider, ['filters' => ['attr_sku' => $sku, 'attr_color' => $color, 'pageSize' => 10]]);

    $skus = [];
    foreach ($paginator as $product) {
        $skus[] = $product->sku;
    }
    return $skus;
}

it('matches a configurable by the color of a child with OR, as the storefront does', function (): void {
    expect(layeredIndexFilterSkus($this->sku, $this->color))->toBe([$this->sku]);
});

it('gives the same result for one value with OR and with AND', function (): void {
    $or = layeredIndexFilterSkus($this->sku, $this->color);

    $operation = $this->attribute->getFilterOperation();
    $this->attribute->setFilterOperation('and');
    try {
        $and = layeredIndexFilterSkus($this->sku, $this->color);
    } finally {
        $this->attribute->setFilterOperation($operation);
    }

    expect($and)->toBe($or);
});
