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
 * delete, on any product. The models and their resource models now refuse an ID of another product or option.
 */
describe('the owner of a custom option and of an option value', function () {
    beforeEach(function (): void {
        $this->option = function (array $owners): Option {
            $resource = $this->createMock(OptionResource::class);
            $resource->method('getProductIdsByOptionIds')->willReturn($owners);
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
            $resource->method('getOptionIdsByValueIds')->willReturn($owners);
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

    it('refuses an option of another product before the first save', function (array $row): void {
        $option = ($this->option)([9 => 6]);
        $option->expects($this->never())->method('save');
        $option->expects($this->never())->method('delete');
        $option->expects($this->never())->method('deletePrices');
        $option->setOptions([['option_id' => 0, 'type' => 'field', 'title' => 'New'], $row]);

        expect(fn() => $option->saveOptions())->toThrow(Mage_Core_Exception::class, 'belongs to another product')
            ->and($option->getOptions())->toBe([]);
    })->with([
        'update' => [['option_id' => '9', 'type' => 'field', 'title' => 'Moved']],
        'delete' => [['option_id' => '9', 'is_delete' => '1']],
        'ID with text after it' => [['option_id' => '9x', 'type' => 'field']],
    ]);

    it('refuses an option_id that is not scalar', function (): void {
        $option = ($this->option)([]);
        $option->expects($this->never())->method('save');
        $option->setOptions([['option_id' => [9], 'type' => 'field']]);

        expect(fn() => $option->saveOptions())->toThrow(Mage_Core_Exception::class);
    });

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

    it('refuses a value of another option before the first save', function (array $row): void {
        $value = ($this->value)([11 => 10]);
        $value->expects($this->never())->method('save');
        $value->expects($this->never())->method('delete');
        $value->expects($this->never())->method('deleteValues');
        $value->setValues([['option_type_id' => '-1', 'title' => 'New'], $row]);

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

    it('does not let a save of an option move it to another product', function (): void {
        $resource = $this->createPartialMock(OptionResource::class, ['getProductIdsByOptionIds']);
        $resource->method('getProductIdsByOptionIds')->willReturn([9 => 6]);
        $option = $this->createPartialMock(Option::class, ['getId']);
        $option->method('getId')->willReturn(9);
        $option->setData('product_id', '5');

        expect(fn() => (new ReflectionMethod($resource, '_beforeSave'))->invoke($resource, $option))
            ->toThrow(Mage_Core_Exception::class, 'belongs to another product');
    });

    it('saves an option of the own product', function (): void {
        $resource = $this->createPartialMock(OptionResource::class, ['getProductIdsByOptionIds']);
        $resource->method('getProductIdsByOptionIds')->willReturn([9 => 5]);
        $option = $this->createPartialMock(Option::class, ['getId']);
        $option->method('getId')->willReturn(9);
        $option->setData('product_id', '5');

        expect((new ReflectionMethod($resource, '_beforeSave'))->invoke($resource, $option))->toBe($resource);
    });

    it('does not let a save of a value move it to another option', function (): void {
        $resource = $this->createPartialMock(ValueResource::class, ['getOptionIdsByValueIds']);
        $resource->method('getOptionIdsByValueIds')->willReturn([11 => 10]);
        $value = $this->createPartialMock(Value::class, ['getId']);
        $value->method('getId')->willReturn(11);
        $value->setData('option_id', '9');

        expect(fn() => (new ReflectionMethod($resource, '_beforeSave'))->invoke($resource, $value))
            ->toThrow(Mage_Core_Exception::class, 'belongs to another option');
    });

    it('saves a value of the own option', function (): void {
        $resource = $this->createPartialMock(ValueResource::class, ['getOptionIdsByValueIds']);
        $resource->method('getOptionIdsByValueIds')->willReturn([11 => 9]);
        $value = $this->createPartialMock(Value::class, ['getId']);
        $value->method('getId')->willReturn(11);
        $value->setData('option_id', '9');

        expect((new ReflectionMethod($resource, '_beforeSave'))->invoke($resource, $value))->toBe($resource);
    });
});
