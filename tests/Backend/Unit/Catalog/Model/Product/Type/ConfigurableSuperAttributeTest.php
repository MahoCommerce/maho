<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The super_attribute values select the child product in SQL, where MySQL reads '4x' as 4. The surcharge comes from
 * the stored value in PHP. So the cart must store the same ID that selected the child.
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

describe('Mage_Catalog_Model_Product_Type_Configurable::prepareForCartAdvanced()', function () {
    it('stores the ID that selected the child, so the surcharge applies', function (mixed $value): void {
        [$subject, $product, $child] = ($this->configurable)();
        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['qty' => 1, 'super_attribute' => [134 => $value]]),
            $product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
        );

        expect($result)->toBeArray()->toHaveCount(2)
            ->and(Mage::helper('core')->jsonDecode((string) $product->getCustomOption('attributes')?->getValue()))->toBe([134 => '4'])
            ->and((float) new Mage_Catalog_Model_Product_Type_Configurable_Price()->getTotalConfigurableItemsPrice($product, 20.0))
            ->toBe(5.0);
    })->with([
        'plain ID' => ['4'],
        'integer ID' => [4],
        'leading zero' => ['04'],
        'trailing characters' => ['4x'],
        'trailing space' => ['4 '],
    ]);
});
