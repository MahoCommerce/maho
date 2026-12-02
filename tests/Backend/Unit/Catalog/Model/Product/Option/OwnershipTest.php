<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage_Catalog_Model_Product_Option as Option;
use Mage_Catalog_Model_Product_Option_Value as Value;
use Mage_Catalog_Model_Resource_Product_Option as OptionResource;
use Mage_Catalog_Model_Resource_Product_Option_Value as ValueResource;

uses(Tests\MahoBackendTestCase::class);

/**
 * The option and the option value models took a posted option_id or option_type_id as the row to update or to
 * delete, on any product. The models now refuse an ID of another product or option, and an ID that is malformed.
 */
describe('the owner of a custom option and of an option value', function () {
    beforeEach(function (): void {
        $this->option = function (array $owners): Option {
            $resource = $this->createMock(OptionResource::class);
            $resource->method('getProductId')->willReturnCallback(static fn(int $id): ?int => $owners[$id] ?? null);
            $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['getId', 'getStoreId']);
            $product->method('getId')->willReturn(5);
            $product->method('getStoreId')->willReturn(0);

            $option = $this->createPartialMock(
                Option::class,
                ['getResource', 'save', 'delete', 'deletePrices', 'deleteTitles', 'getValueInstance', 'setId', 'getId'],
            );
            $option->method('getResource')->willReturn($resource);
            $option->method('setId')->willReturnCallback(static fn($id) => $option->setData('option_id', $id));
            $option->method('getId')->willReturnCallback(static fn() => $option->getData('option_id'));
            $option->setProduct($product);
            return $option;
        };

        $this->value = function (array $owners): Value {
            $resource = $this->createMock(ValueResource::class);
            $resource->method('getOptionId')->willReturnCallback(static fn(int $id): ?int => $owners[$id] ?? null);
            $option = $this->createPartialMock(Option::class, ['getId']);
            $option->method('getId')->willReturn(9);
            $option->setData('store_id', 0);

            $value = $this->createPartialMock(Value::class, ['getResource', 'save', 'delete', 'deleteValues', 'setId', 'getId']);
            $value->method('getResource')->willReturn($resource);
            $value->method('setId')->willReturnCallback(static fn($id) => $value->setData('option_type_id', $id));
            $value->method('getId')->willReturnCallback(static fn() => $value->getData('option_type_id'));
            $value->setOption($option);
            return $value;
        };
    });

    it('refuses an option of another product', function (array $row): void {
        $option = ($this->option)([9 => 6]);
        $option->expects($this->never())->method('save');
        $option->expects($this->never())->method('delete');
        $option->expects($this->never())->method('deletePrices');
        $option->setOptions([$row]);

        expect(fn() => $option->saveOptions())->toThrow(Mage_Core_Exception::class, 'belongs to another product')
            ->and($option->getOptions())->toBe([]);
    })->with([
        'update' => [['option_id' => '9', 'type' => 'field', 'title' => 'Moved']],
        'delete' => [['option_id' => '9', 'is_delete' => '1']],
    ]);

    it('refuses an option_id that is not a plain ID', function (mixed $optionId): void {
        $option = ($this->option)([9 => 5]);
        $option->expects($this->never())->method('save');
        $option->setOptions([['option_id' => $optionId, 'type' => 'field']]);

        expect(fn() => $option->saveOptions())->toThrow(Mage_Core_Exception::class, 'Invalid custom option(s).');
    })->with([
        'text after the ID' => ['9x'],
        'array' => [[9]],
    ]);

    it('saves the own options and the new options', function (): void {
        $option = ($this->option)([9 => 5]);
        $option->expects($this->exactly(2))->method('save')->willReturnSelf();
        $option->setOptions([
            ['option_id' => '9', 'type' => 'field', 'title' => 'Own'],
            ['option_id' => '0', 'type' => 'field', 'title' => 'New'],
        ]);

        expect($option->saveOptions())->toBe($option)
            ->and($option->getOptions())->toBe([]);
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

    it('refuses a value of another option', function (array $row): void {
        $value = ($this->value)([11 => 10]);
        $value->expects($this->never())->method('save');
        $value->expects($this->never())->method('delete');
        $value->expects($this->never())->method('deleteValues');
        $value->setValues([$row]);

        expect(fn() => $value->saveValues())->toThrow(Mage_Core_Exception::class, 'belongs to another option');
    })->with([
        'update' => [['option_type_id' => '11', 'title' => 'Moved']],
        'delete' => [['option_type_id' => '11', 'is_delete' => '1']],
    ]);

    it('saves the own values and the new values', function (): void {
        $value = ($this->value)([11 => 9]);
        $value->expects($this->exactly(2))->method('save')->willReturnSelf();
        $value->setValues([
            ['option_type_id' => '11', 'title' => 'Own'],
            ['option_type_id' => '-1', 'title' => 'New'],
        ]);

        expect($value->saveValues())->toBe($value);
    });
});
