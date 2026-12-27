<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoFrontendTestCase::class);

/**
 * @return array<int, list<int>> the indexed values, by product ID
 */
function lnarValuesByProduct(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): array
{
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $table = Mage::getSingleton('core/resource')->getTableName('catalog_product_index_eav');
    $select = $adapter->select()
        ->from($table, ['entity_id', 'value'])
        ->where('attribute_id = ?', $attribute->getId())
        ->where('store_id = ?', 1);

    $values = [];
    foreach ($adapter->fetchAll($select) as $row) {
        $values[(int) $row['entity_id']][] = (int) $row['value'];
    }

    return $values;
}

/**
 * A layer over a fixed set of products, so the test does not depend on a category.
 */
function lnarLayer(array $productIds, int $storeId = 1): Mage_Catalog_Model_Layer
{
    $collection = Mage::getResourceModel('catalog/product_collection')
        ->setStoreId($storeId)
        ->addAttributeToSelect('*')
        ->addAttributeToFilter('entity_id', ['in' => $productIds]);

    return new class ($collection) extends Mage_Catalog_Model_Layer {
        public function __construct(private Mage_Catalog_Model_Resource_Product_Collection $collection)
        {
            parent::__construct();
        }

        #[\Override]
        public function getProductCollection(): Mage_Catalog_Model_Resource_Product_Collection
        {
            return $this->collection;
        }
    };
}

function lnarFilter(Mage_Catalog_Model_Layer $layer, Mage_Catalog_Model_Resource_Eav_Attribute $attribute): Mage_Catalog_Model_Layer_Filter_Attribute
{
    return Mage::getModel('catalog/layer_filter_attribute')
        ->setLayer($layer)
        ->setAttributeModel($attribute);
}

beforeEach(function (): void {
    Mage::app()->setCurrentStore(1);

    $this->attribute = clone Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'connectivity');
    $this->attribute->setIsFilterableMultiple(1);
    $this->attribute->setFilterOperation('or');
    $this->attribute->setFilterSort('position');

    $byProduct = lnarValuesByProduct($this->attribute);
    $this->byProduct = $byProduct;

    $this->both = null;
    $this->values = [];
    foreach ($byProduct as $productId => $values) {
        if (count($values) >= 2) {
            $this->both = $productId;
            $this->values = [$values[0], $values[1]];
            break;
        }
    }
    expect($this->both)->not->toBeNull();

    $this->only = null;
    $this->neither = null;
    foreach ($byProduct as $productId => $values) {
        if ($productId === $this->both) {
            continue;
        }
        if ($this->only === null
            && in_array($this->values[0], $values, true)
            && !in_array($this->values[1], $values, true)
        ) {
            $this->only = $productId;
        }
        if ($this->neither === null
            && !in_array($this->values[0], $values, true)
            && !in_array($this->values[1], $values, true)
        ) {
            $this->neither = $productId;
        }
    }
    expect($this->only)->not->toBeNull();
    expect($this->neither)->not->toBeNull();

    $this->productIds = [$this->both, $this->only, $this->neither];
    $this->resource = Mage::getResourceModel('catalog/layer_filter_attribute');
});

describe('AND filtering', function (): void {
    beforeEach(function (): void {
        $this->attribute->setFilterOperation('and');
        $this->layer = lnarLayer($this->productIds);
        $this->filter = lnarFilter($this->layer, $this->attribute);
        $this->resource->applyValuesToCollection($this->layer->getProductCollection(), $this->attribute, $this->values);
    });

    test('a product must own every selected value', function (): void {
        expect(array_map(intval(...), $this->layer->getProductCollection()->getAllIds()))->toBe([$this->both]);
    });

    test('counts keep the selected values, so an impossible option counts zero', function (): void {
        $counts = $this->resource->getCount($this->filter);

        expect($counts[$this->values[0]] ?? 0)->toBe(1);
        expect($counts[$this->values[1]] ?? 0)->toBe(1);
    });

    test('sixty-five selected values stay inside the join limit', function (): void {
        $layer = lnarLayer($this->productIds);
        $this->resource->applyValuesToCollection($layer->getProductCollection(), $this->attribute, range(1, 65));

        expect($layer->getProductCollection()->getAllIds())->toBe([]);
    });

    test('two spellings of one option ID count as one value', function (): void {
        $layer = lnarLayer($this->productIds);
        $values = [(string) $this->values[0], '0' . $this->values[0], (string) $this->values[1]];
        $this->resource->applyValuesToCollection($layer->getProductCollection(), $this->attribute, $values);

        expect(array_map(intval(...), $layer->getProductCollection()->getAllIds()))->toBe([$this->both]);
    });
});

describe('OR filtering', function (): void {
    beforeEach(function (): void {
        $this->layer = lnarLayer($this->productIds);
        $this->filter = lnarFilter($this->layer, $this->attribute);
        $this->resource->applyFilterToCollection($this->filter, [$this->values[0]]);
    });

    test('a product with either value survives', function (): void {
        $ids = array_map(intval(...), $this->layer->getProductCollection()->getAllIds());
        $expected = [$this->both, $this->only];
        sort($ids);
        sort($expected);

        expect($ids)->toBe($expected);
    });

    test('counts leave the current facet, so an option of a product outside the selection still counts', function (): void {
        $value = $this->byProduct[$this->neither][0];
        $owners = array_filter($this->productIds, fn(int $id): bool => in_array($value, $this->byProduct[$id] ?? [], true));

        expect($this->resource->getCount($this->filter)[$value] ?? 0)->toBe(count($owners));
    });
});

describe('excluding filtering', function (): void {
    beforeEach(function (): void {
        $this->attribute->setFilterOperation('not');
        $this->layer = lnarLayer($this->productIds);
        $this->filter = lnarFilter($this->layer, $this->attribute);
        $this->resource->applyValuesToCollection($this->layer->getProductCollection(), $this->attribute, [$this->values[0]]);
    });

    test('a product with the excluded value is removed', function (): void {
        expect(array_map(intval(...), $this->layer->getProductCollection()->getAllIds()))->toBe([$this->neither]);
    });

    test('counts keep the exclusion, so the excluded value never returns', function (): void {
        $counts = $this->resource->getCount($this->filter);

        expect($counts[$this->values[0]] ?? 0)->toBe(0);
    });

    test('an option ID out of the integer range excludes nothing', function (): void {
        $layer = lnarLayer($this->productIds);
        $this->resource->applyValuesToCollection($layer->getProductCollection(), $this->attribute, ['99999999999999999999']);
        $ids = array_map(intval(...), $layer->getProductCollection()->getAllIds());
        $expected = $this->productIds;
        sort($ids);
        sort($expected);

        expect($ids)->toBe($expected);
    });
});

describe('apply()', function (): void {
    test('an AND filter keeps only the product that owns every value', function (): void {
        $this->attribute->setFilterOperation('and');
        $layer = lnarLayer($this->productIds);
        $request = new Mage_Core_Controller_Request_Http(
            SymfonyRequest::create('/?connectivity[]=' . $this->values[0] . '&connectivity[]=' . $this->values[1]),
        );
        lnarFilter($layer, $this->attribute)->apply($request, null);

        expect(array_map(intval(...), $layer->getProductCollection()->getAllIds()))->toBe([$this->both])
            ->and($layer->getState()->getFilters())->toHaveCount(2);
    });

    test('an excluding filter removes the products that have the value', function (): void {
        $this->attribute->setFilterOperation('not');
        $layer = lnarLayer($this->productIds);
        $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/?connectivity=' . $this->values[0]));
        lnarFilter($layer, $this->attribute)->apply($request, null);

        expect(array_map(intval(...), $layer->getProductCollection()->getAllIds()))->toBe([$this->neither]);
    });
});
