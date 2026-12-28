<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $prices = [5 => -10.0, 6 => 2.5];

    // The option has the values 5 and 6. The lookup reads each ID as an integer, as MySQL does with an integer column.
    $this->subject = function (string $type) use ($prices): Mage_Catalog_Model_Product_Option_Type_Select {
        $option = $this->getMockBuilder(Mage_Catalog_Model_Product_Option::class)
            ->onlyMethods(['getOptionValuesByOptionId'])
            ->getMock();
        $option->setId(7)->setType($type)->setTitle('Extras')->setIsRequire(false);
        $option->method('getOptionValuesByOptionId')->willReturnCallback(function (mixed $valueIds) use ($prices): Mage_Catalog_Model_Resource_Product_Option_Value_Collection {
            $collection = Mage::getResourceModel('catalog/product_option_value_collection');
            (fn() => $this->_setIsLoaded())->call($collection);
            $found = [];
            foreach ((array) $valueIds as $valueId) {
                $valueId = is_scalar($valueId) ? (int) $valueId : 0;
                if (isset($prices[$valueId]) && !isset($found[$valueId])) {
                    $found[$valueId] = true;
                    $collection->addItem((new Mage_Catalog_Model_Product_Option_Value())->setId($valueId));
                }
            }
            return $collection;
        });
        foreach ($prices as $valueId => $price) {
            $value = new Mage_Catalog_Model_Product_Option_Value();
            $value->setId($valueId)->setPrice($price)->setPriceType('fixed')->setSku('SKU-' . $valueId)->setTitle('Value ' . $valueId);
            $option->addValue($value);
        }

        $subject = new Mage_Catalog_Model_Product_Option_Type_Select();
        $subject->setOption($option)->setProduct(Mage::getModel('catalog/product')->setStoreId(1));
        return $subject;
    };
});

/**
 * The lookup reads '5x' or '5,5' as 5, as MySQL does. The cart must store the same IDs, so that the price uses them.
 */
describe('Mage_Catalog_Model_Product_Option_Type_Select::validateUserValue()', function (): void {
    it('stores the IDs that the lookup checked', function (string $type, mixed $submitted, string $expected): void {
        $subject = ($this->subject)($type);
        $subject->validateUserValue([7 => $submitted]);

        expect($subject->getIsValid())->toBeTrue()
            ->and((string) $subject->prepareForCart())->toBe($expected)
            ->and($subject->getOptionPrice((string) $subject->prepareForCart(), 100.0))
            ->toBe((float) array_sum(array_map(fn(string $id): float => [5 => -10.0, 6 => 2.5][(int) $id] ?? 0.0, array_filter(explode(',', $expected)))));
    })->with([
        'checkbox, two IDs' => ['checkbox', ['5', '6'], '5,6'],
        'checkbox, comma-separated form' => ['checkbox', '5,6', '5,6'],
        'checkbox, empty element' => ['checkbox', ['5', ''], '5'],
        'checkbox, nothing selected' => ['checkbox', [], ''],
        'checkbox, repeated ID in one element' => ['checkbox', ['5,5,5'], '5'],
        'checkbox, repeated ID as string' => ['checkbox', '5,5', '5'],
        'checkbox, repeated elements' => ['checkbox', ['5', '5'], '5'],
        'checkbox, text after the ID' => ['checkbox', ['5x'], '5'],
        'multiple select, repeated ID in one element' => ['multiple', ['6,6'], '6'],
        'drop-down, text after the ID' => ['drop_down', '5x', '5'],
        'drop-down, nothing selected' => ['drop_down', '', ''],
        'drop-down, one ID in a list' => ['drop_down', ['5'], '5'],
        'drop-down, two IDs in a list' => ['drop_down', ['5', '6'], ''],
    ]);
});
