<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A radio or drop-down option of a bundle takes one selection, and each required option needs a selection of its own.
 */
beforeEach(function (): void {
    $this->bundleOptions = [];
    foreach ([1 => ['radio', true], 2 => ['checkbox', false], 3 => ['select', true]] as $optionId => [$type, $required]) {
        $option = new Mage_Bundle_Model_Option();
        $option->setIdFieldName('option_id')->setId($optionId)->setType($type)->setRequired($required);
        $this->bundleOptions[$optionId] = $option;
    }
    $this->bundleOptionsCollection = $this->createMock(Mage_Bundle_Model_Resource_Option_Collection::class);
    $this->bundleOptionsCollection->method('getItems')->willReturn($this->bundleOptions);
    $this->bundleOptionsCollection->method('getItemById')->willReturnCallback(fn(mixed $id) => $this->bundleOptions[(int) $id] ?? null);
    $this->bundleOptionsCollection->method('appendSelections')->willReturn($this->bundleOptions);

    // Selection ID => option ID
    $this->selections = [];
    foreach ([50 => 1, 51 => 1, 60 => 2, 61 => 2, 70 => 3] as $selectionId => $optionId) {
        $this->selections[$selectionId] = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
            ->setId($selectionId + 1000)->setSelectionId($selectionId)->setOptionId($optionId)->setIsSalable(true)
            ->setOption($this->bundleOptions[$optionId]);
    }

    $this->product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(10)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)->setStoreId(1);
});

describe('Mage_Bundle_Model_Product_Type::prepareForCartAdvanced()', function (): void {
    it('refuses two selections of a radio option', function (): void {
        $selections = $this->createMock(Mage_Bundle_Model_Resource_Selection_Collection::class);
        $selections->method('getItems')->willReturn(array_map(fn(int $selectionId) => $this->selections[$selectionId], [50, 51, 60, 61, 70]));
        $subject = $this->getMockBuilder(Mage_Bundle_Model_Product_Type::class)
            ->onlyMethods(['getOptionsCollection', 'getSelectionsByIds'])
            ->getMock();
        $subject->method('getOptionsCollection')->willReturn($this->bundleOptionsCollection);
        $subject->method('getSelectionsByIds')->willReturn($selections);
        $this->product->setTypeInstance($subject, true);

        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['qty' => 1, 'bundle_option' => [1 => ['50', '51'], 2 => ['60', '61'], 3 => '70']]),
            $this->product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
        );

        expect($result)->toBe(Mage::helper('bundle')->__('Please specify product option(s).'));
    });
});

describe('Mage_Bundle_Model_Product_Type::checkProductBuyState()', function (): void {
    beforeEach(function (): void {
        $this->check = function (array $selectionIds): void {
            $productSelections = $this->createMock(Mage_Bundle_Model_Resource_Selection_Collection::class);
            $productSelections->method('getItemById')->willReturnCallback(fn(mixed $id) => $this->selections[(int) $id] ?? null);
            $subject = $this->getMockBuilder(Mage_Bundle_Model_Product_Type::class)
                ->onlyMethods(['getOptionsCollection', 'getOptionsIds', 'getSelectionsCollection'])
                ->getMock();
            $subject->method('getOptionsCollection')->willReturn($this->bundleOptionsCollection);
            $subject->method('getOptionsIds')->willReturn(array_keys($this->bundleOptions));
            $subject->method('getSelectionsCollection')->willReturn($productSelections);
            $this->product->setTypeInstance($subject, true);
            $this->product->addCustomOption('bundle_selection_ids', Mage::helper('core')->jsonEncode($selectionIds));
            $this->product->addCustomOption('info_buyRequest', Mage::helper('core')->jsonEncode(['bundle_option' => [1 => '50', 3 => '70']]));

            $subject->checkProductBuyState($this->product);
        };
    });

    it('accepts one selection for each required option', function (): void {
        ($this->check)([50, 60, 61, 70]);
    })->throwsNoExceptions();

    it('refuses two selections of a radio option', function (): void {
        expect(fn() => ($this->check)([50, 51, 70]))
            ->toThrow(Mage_Core_Exception::class, Mage::helper('bundle')->__('Please specify product option(s).'));
    });

    it('refuses an item without a selection of a required option', function (): void {
        expect(fn() => ($this->check)([50, 60]))
            ->toThrow(Mage_Core_Exception::class, Mage::helper('bundle')->__('Required options are not selected.'));
    });
});
