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
 * A save of custom options takes an option_id only when it is an option of the product, and a save of option values
 * takes an option_type_id only when it is a value of the option. Any other ID makes a new row.
 */
beforeEach(function (): void {
    /**
     * Return $model with the IDs that it saves in $saved, and with $ownIds as the rows of its parent.
     *
     * @param int[] $ownIds
     * @param array<int|null> $saved
     */
    $this->prepare = function (Option|Value $model, string $idField, array $ownIds, array &$saved): void {
        if ($model instanceof Option) {
            $collection = $this->createMock(Mage_Catalog_Model_Resource_Product_Option_Collection::class);
            $collection->method('addProductToFilter')->willReturnSelf();
        } else {
            $collection = $this->createMock(Mage_Catalog_Model_Resource_Product_Option_Value_Collection::class);
            $collection->method('addOptionToFilter')->willReturnSelf();
        }
        $collection->method('getAllIds')->willReturn(array_map(strval(...), $ownIds));
        $model->method('getCollection')->willReturn($collection);
        $model->method('setId')->willReturnCallback(static fn($id) => $model->setData($idField, $id));
        $model->method('getId')->willReturnCallback(static fn() => $model->getData($idField));
        $model->method('save')->willReturnCallback(static function () use ($model, &$saved) {
            $saved[] = $model->getId();
            return $model;
        });
    };
});

it('updates an own option and makes a new option for any other ID', function (): void {
    $option = $this->createPartialMock(Option::class, ['getCollection', 'setId', 'getId', 'save', 'delete']);
    $saved = [];
    ($this->prepare)($option, 'option_id', [9], $saved);
    $option->setProduct(Mage::getModel('catalog/product')->setData(['entity_id' => 5, 'store_id' => 0]));
    $option->expects($this->never())->method('delete');
    $option->setOptions([
        ['option_id' => '9', 'type' => 'field', 'title' => 'Own'],
        ['option_id' => '12', 'type' => 'field', 'title' => 'Option of another product'],
        ['option_id' => '12', 'is_delete' => '1'],
        ['option_id' => '0', 'type' => 'field', 'title' => 'New'],
    ]);

    $option->saveOptions();

    expect($saved)->toBe([9, null, null]);
});

it('updates an own value and makes a new value for any other ID', function (): void {
    $value = $this->createPartialMock(Value::class, ['getCollection', 'setId', 'getId', 'save', 'delete', 'deleteValues']);
    $saved = [];
    ($this->prepare)($value, 'option_type_id', [11], $saved);
    $value->setOption(Mage::getModel('catalog/product_option')->setData(['option_id' => 9, 'store_id' => 0]));
    $value->expects($this->never())->method('delete');
    $value->setValues([
        ['option_type_id' => '11', 'title' => 'Own'],
        ['option_type_id' => '14', 'title' => 'Value of another option'],
        ['option_type_id' => '14', 'is_delete' => '1'],
        ['option_type_id' => '-1', 'title' => 'New'],
    ]);

    $value->saveValues();

    expect($saved)->toBe([11, null, null]);
});
