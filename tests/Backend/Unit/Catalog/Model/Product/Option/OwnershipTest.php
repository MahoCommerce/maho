<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage_Catalog_Model_Product_Option as Option;
use Mage_Catalog_Model_Product_Option_Value as Value;

uses(Tests\MahoBackendTestCase::class);

/**
 * The option and the option value models took a posted option_id or option_type_id as the row to update or to
 * delete, on any product. They now take only an ID of their own product or option, and make a new row for any
 * other ID.
 */
describe('the IDs that a save of custom options and option values takes', function () {
    beforeEach(function (): void {
        /** @param int[] $ownIds */
        $this->option = function (array $ownIds): Option {
            $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['getId', 'getStoreId']);
            $product->method('getId')->willReturn(5);
            $product->method('getStoreId')->willReturn(0);

            $option = $this->createPartialMock(
                Option::class,
                ['getOwnOptionIds', 'save', 'delete', 'deletePrices', 'deleteTitles', 'getValueInstance', 'setId', 'getId'],
            );
            $option->method('getOwnOptionIds')->willReturn($ownIds);
            $option->method('setId')->willReturnCallback(static fn($id) => $option->setData('option_id', $id));
            $option->method('getId')->willReturnCallback(static fn() => $option->getData('option_id'));
            $option->setProduct($product);
            return $option;
        };

        /** @param int[] $ownIds */
        $this->value = function (array $ownIds): Value {
            $option = $this->createPartialMock(Option::class, ['getId']);
            $option->method('getId')->willReturn(9);
            $option->setData('store_id', 0);

            $value = $this->createPartialMock(Value::class, ['getOwnValueIds', 'save', 'delete', 'deleteValues', 'setId', 'getId']);
            $value->method('getOwnValueIds')->willReturn($ownIds);
            $value->method('setId')->willReturnCallback(static fn($id) => $value->setData('option_type_id', $id));
            $value->method('getId')->willReturnCallback(static fn() => $value->getData('option_type_id'));
            $value->setOption($option);
            return $value;
        };
    });

    it('updates an option of the own product', function (): void {
        $option = ($this->option)([9]);
        $savedIds = [];
        $option->expects($this->once())->method('save')->willReturnCallback(function () use ($option, &$savedIds) {
            $savedIds[] = $option->getId();
            return $option;
        });
        $option->setOptions([['option_id' => '9', 'type' => 'field', 'title' => 'Own']]);

        $option->saveOptions();

        expect($savedIds)->toBe([9])
            ->and($option->getOptions())->toBe([]);
    });

    it('makes a new option for an ID that is not an option of the product', function (mixed $optionId): void {
        $option = ($this->option)([9]);
        $savedIds = [];
        $option->expects($this->once())->method('save')->willReturnCallback(function () use ($option, &$savedIds) {
            $savedIds[] = $option->getId();
            return $option;
        });
        $option->setOptions([['option_id' => $optionId, 'type' => 'field', 'title' => 'New']]);

        $option->saveOptions();

        expect($savedIds)->toBe([null]);
    })->with([
        'option of another product' => ['12'],
        'new option' => ['0'],
        'text after an own ID' => ['9x'],
        'array' => [[9]],
    ]);

    it('does not delete an option of another product', function (): void {
        $option = ($this->option)([9]);
        $option->expects($this->never())->method('delete');
        $option->expects($this->never())->method('deletePrices');
        $option->expects($this->never())->method('deleteTitles');
        $option->setOptions([['option_id' => '12', 'is_delete' => '1']]);

        $option->saveOptions();
    });

    it('ignores the values of an option type without values', function (string $type): void {
        $values = $this->createPartialMock(Value::class, ['saveValues']);
        $values->expects($this->never())->method('saveValues');
        $option = $this->createPartialMock(Option::class, ['getValueInstance']);
        $option->method('getValueInstance')->willReturn($values);
        $option->setData([
            'type' => $type,
            'values' => [['option_type_id' => '11', 'is_delete' => '1'], ['option_type_id' => '12', 'title' => 'Moved']],
        ]);

        (new ReflectionMethod($option, '_afterSave'))->invoke($option);

        expect($values->getValues())->toBe([]);
    })->with(['field', 'area', 'file', 'date', 'date_time', 'time']);

    it('saves the values of a select option', function (): void {
        $values = $this->createPartialMock(Value::class, ['saveValues']);
        $values->expects($this->once())->method('saveValues')->willReturnSelf();
        $option = $this->createPartialMock(Option::class, ['getValueInstance']);
        $option->method('getValueInstance')->willReturn($values);
        $option->setData(['type' => 'drop_down', 'values' => [['option_type_id' => '-1', 'title' => 'Red']]]);

        (new ReflectionMethod($option, '_afterSave'))->invoke($option);

        expect($values->getValues())->toHaveCount(1);
    });

    it('updates a value of the own option and makes a new value for any other ID', function (): void {
        $value = ($this->value)([11]);
        $savedIds = [];
        $value->expects($this->exactly(3))->method('save')->willReturnCallback(function () use ($value, &$savedIds) {
            $savedIds[] = $value->getId();
            return $value;
        });
        $value->setValues([
            ['option_type_id' => '11', 'title' => 'Own'],
            ['option_type_id' => '14', 'title' => 'Value of another option'],
            ['option_type_id' => '-1', 'title' => 'New'],
        ]);

        $value->saveValues();

        expect($savedIds)->toBe([11, null, null]);
    });

    it('does not delete a value of another option', function (): void {
        $value = ($this->value)([11]);
        $value->expects($this->never())->method('delete');
        $value->expects($this->never())->method('deleteValues');
        $value->setValues([['option_type_id' => '14', 'is_delete' => '1']]);

        $value->saveValues();
    });
});
