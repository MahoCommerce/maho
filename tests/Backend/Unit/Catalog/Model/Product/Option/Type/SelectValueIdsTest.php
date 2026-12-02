<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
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
        $option->method('getOptionValuesByOptionId')->willReturnCallback(function (mixed $valueIds) use ($prices): \Maho\Data\Collection {
            $collection = new \Maho\Data\Collection();
            $found = [];
            foreach ((array) $valueIds as $valueId) {
                $valueId = is_scalar($valueId) ? (int) $valueId : 0;
                if (isset($prices[$valueId]) && !isset($found[$valueId])) {
                    $found[$valueId] = true;
                    $collection->addItem(new \Maho\DataObject(['id' => $valueId]));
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

describe('Mage_Catalog_Model_Product_Option_Type_Select::validateUserValue()', function () {
    it('accepts plain and distinct value IDs', function (string $type, mixed $submitted, string $expected): void {
        $subject = ($this->subject)($type);
        $subject->validateUserValue([7 => $submitted]);

        expect($subject->getIsValid())->toBeTrue()
            ->and((string) $subject->prepareForCart())->toBe($expected);
    })->with([
        'checkbox, one ID' => ['checkbox', ['5'], '5'],
        'checkbox, two IDs' => ['checkbox', ['5', '6'], '5,6'],
        'checkbox, integer ID' => ['checkbox', [5], '5'],
        'checkbox, empty element' => ['checkbox', ['5', ''], '5'],
        'checkbox, stored comma-separated form' => ['checkbox', '5,6', '5,6'],
        'multiple select, one ID' => ['multiple', ['6'], '6'],
        'checkbox, nothing selected' => ['checkbox', [], ''],
        'drop-down, ID' => ['drop_down', '5', '5'],
        'radio, integer ID' => ['radio', 6, '6'],
        'drop-down, nothing selected' => ['drop_down', '', ''],
    ]);

    it('refuses a malformed, repeated or unknown value ID', function (string $type, mixed $submitted): void {
        $subject = ($this->subject)($type);

        expect(fn() => $subject->validateUserValue([7 => $submitted]))
            ->toThrow(Mage_Core_Exception::class, Mage::helper('catalog')->__('Please specify the product required option "%s".', 'Extras'))
            ->and($subject->getIsValid())->toBeFalse();
    })->with([
        'checkbox, repeated ID in one element' => ['checkbox', ['5,5,5']],
        'checkbox, two IDs in one element' => ['checkbox', ['5,6']],
        'checkbox, repeated ID as string' => ['checkbox', '5,5'],
        'checkbox, trailing characters' => ['checkbox', ['5x']],
        'checkbox, trailing space' => ['checkbox', ['5 ']],
        'checkbox, repeated elements' => ['checkbox', ['5', '5']],
        'checkbox, repeated with leading zero' => ['checkbox', ['05', '5']],
        'checkbox, negative ID' => ['checkbox', ['-5']],
        'checkbox, nested array' => ['checkbox', [['5']]],
        'checkbox, unknown ID' => ['checkbox', ['5', '999']],
        'multiple select, repeated ID in one element' => ['multiple', ['6,6']],
        'drop-down, trailing characters' => ['drop_down', '5x'],
        'drop-down, unknown ID' => ['drop_down', '999'],
        'drop-down, array' => ['drop_down', ['5']],
        'radio, trailing space' => ['radio', '6 '],
    ]);
});

describe('Mage_Catalog_Model_Product_Option_Type_Select stored values', function () {
    it('prices a stored repeated value ID once and marks the item as an error', function (): void {
        $subject = ($this->subject)('checkbox');
        expect($subject->getOptionPrice('5,5,5', 100.0))->toBe(-10.0);

        $subject->setListener(new \Maho\DataObject());
        expect($subject->getOptionSku('5,5', '-'))->toBe('SKU-5')
            ->and((bool) $subject->getListener()->getHasError())->toBeTrue()
            ->and($subject->getListener()->getMessage())
            ->toBe(Mage::helper('catalog')->__('Some of the selected item options are not currently available.'));

        $subject->setListener(new \Maho\DataObject());
        expect($subject->getOptionSku('5,6', '-'))->toBe('SKU-5-SKU-6')
            ->and($subject->getListener()->getHasError())->toBeNull();
    });
});
