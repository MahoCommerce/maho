<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The super_attribute values select the child product in SQL, where MySQL reads '4x' as 4. The surcharge
 * comes from the stored value in PHP. So only plain option IDs of the configurable attributes of the
 * product are accepted, and the stored values are the values of the child that the cart adds.
 */
beforeEach(function (): void {
    $this->filters = [];

    $this->configurable = function (): array {
        $child = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
            ->setId(11)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)->setData('size', '4');

        $collection = $this->createMock(Mage_Catalog_Model_Resource_Product_Type_Configurable_Product_Collection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addAttributeToFilter')->willReturnCallback(function (mixed $attribute, mixed $condition) use ($collection) {
            $this->filters[] = [$attribute, $condition];
            return $collection;
        });
        // MySQL casts the value to an integer, as (int) does
        $collection->method('getFirstItem')->willReturnCallback(function () use ($child) {
            foreach ($this->filters as [, $condition]) {
                if (!is_array($condition) && (int) $condition !== 4) {
                    return Mage::getModel('catalog/product')->setIdFieldName('entity_id');
                }
            }
            return $child;
        });

        $subject = $this->getMockBuilder(Mage_Catalog_Model_Product_Type_Configurable::class)
            ->onlyMethods(['getConfigurableAttributes', 'getUsedProductCollection', 'getUsedProducts', 'setStoreFilter'])
            ->getMock();
        $subject->method('getConfigurableAttributes')->willReturn([
            new \Maho\DataObject([
                'attribute_id' => 134,
                'product_attribute' => new \Maho\DataObject(['id' => 134, 'attribute_code' => 'size']),
                'prices' => [
                    ['value_index' => '3', 'pricing_value' => '0.0000', 'is_percent' => '0'],
                    ['value_index' => '4', 'pricing_value' => '5.0000', 'is_percent' => '0'],
                ],
            ]),
        ]);
        $subject->method('getUsedProductCollection')->willReturn($collection);
        $subject->method('getUsedProducts')->willReturn([]);
        $subject->method('setStoreFilter')->willReturnSelf();

        $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
            ->setId(10)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)->setStoreId(1);
        $product->setTypeInstance($subject, true);

        return [$subject, $product, $child];
    };
});

dataset('malformed option IDs', [
    'trailing characters' => ['4x'],
    'trailing space' => ['4 '],
    'leading plus' => ['+4'],
    'decimal' => ['4.0'],
    'list' => ['4,5'],
    'negative' => ['-4'],
    'condition array' => [['notnull' => 1]],
    'value array' => [['4']],
]);

describe('Mage_Catalog_Model_Product_Type_Configurable::getProductByAttributes()', function () {
    it('refuses a malformed value before the SQL filter', function (mixed $value): void {
        [$subject, $product] = ($this->configurable)();

        expect($subject->getProductByAttributes([134 => $value], $product))->toBeNull()
            ->and($this->filters)->toBe([]);
    })->with('malformed option IDs');

    it('filters by the integer option ID', function (int|string $value): void {
        [$subject, $product] = ($this->configurable)();

        expect($subject->getProductByAttributes([134 => $value], $product))->toBeInstanceOf(Mage_Catalog_Model_Product::class)
            ->and($this->filters)->toBe([[134, 4]]);
    })->with(['string' => ['4'], 'integer' => [4], 'leading zero' => ['04']]);
});

describe('Mage_Catalog_Model_Product_Type_Configurable::prepareForCartAdvanced()', function () {
    it('refuses a malformed value', function (mixed $value): void {
        [$subject, $product] = ($this->configurable)();
        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['qty' => 1, 'super_attribute' => [134 => $value]]),
            $product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
        );

        expect($result)->toBe(Mage::helper('catalog')->__("Please specify the product's option(s)."));
    })->with('malformed option IDs');

    it('stores the values of the child that it adds, as strings, and drops other attributes', function (): void {
        [$subject, $product] = ($this->configurable)();
        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['qty' => 1, 'super_attribute' => [134 => '04', 999 => 'other']]),
            $product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
        );

        expect($result)->toBeArray()->toHaveCount(2)
            ->and(Mage::helper('core')->jsonDecode((string) $product->getCustomOption('attributes')?->getValue()))->toBe([134 => '4'])
            ->and($subject->getSelectedAttributeValues($product))->toBe([134 => 4]);
    });

    it('ignores a malformed value in lite mode, as the wishlist uses it', function (): void {
        [$subject, $product] = ($this->configurable)();
        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['qty' => 1, 'super_attribute' => [134 => '4x']]),
            $product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_LITE,
        );

        expect($result)->toBeArray()->toHaveCount(1)
            ->and($product->getCustomOption('attributes'))->toBeNull()
            ->and($this->filters)->toBe([]);
    });
});

describe('Mage_Catalog_Model_Product_Type_Configurable_Price::getTotalConfigurableItemsPrice()', function () {
    it('adds the surcharge of the child in the cart', function (mixed $storedValue, float $expected): void {
        [, $product, $child] = ($this->configurable)();
        $product->addCustomOption('attributes', Mage::helper('core')->jsonEncode([134 => $storedValue]));
        $product->addCustomOption('simple_product', '11', $child);

        expect((float) new Mage_Catalog_Model_Product_Type_Configurable_Price()->getTotalConfigurableItemsPrice($product, 20.0))
            ->toBe($expected);
    })->with([
        'plain ID' => ['4', 5.0],
        'integer ID' => [4, 5.0],
        'option without surcharge' => ['3', 0.0],
        'stored trailing characters' => ['4x', 5.0],
        'stored trailing space' => ['4 ', 5.0],
        'stored condition array' => [['notnull' => 1], 5.0],
    ]);
});
