<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Bundle_Model_Product_Type::prepareForCartAdvanced()', function () {
    beforeEach(function (): void {
        /**
         * Add selection 50 of option $selectionOptionId, posted under option 1, to a bundle with the options in $required.
         *
         * @param array<int, bool> $required option ID => required
         */
        $this->prepare = function (array $required, int $selectionOptionId): array|string {
            $bundleOptions = [];
            foreach ($required as $optionId => $isRequired) {
                $option = new Mage_Bundle_Model_Option();
                $option->setIdFieldName('option_id')->setId($optionId)->setRequired($isRequired);
                $bundleOptions[$optionId] = $option;
            }

            $options = $this->createMock(Mage_Bundle_Model_Resource_Option_Collection::class);
            $options->method('getItems')->willReturn($bundleOptions);
            $options->method('getItemById')->willReturnCallback(fn(mixed $id) => $bundleOptions[(int) $id] ?? null);
            $options->method('appendSelections')->willReturn($bundleOptions);

            $selection = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
                ->setId(20)->setSelectionId(50)->setOptionId($selectionOptionId)->setIsSalable(true);
            $selections = $this->createMock(Mage_Bundle_Model_Resource_Selection_Collection::class);
            $selections->method('getItems')->willReturn([$selection]);

            $subject = $this->getMockBuilder(Mage_Bundle_Model_Product_Type::class)
                ->onlyMethods(['getOptionsCollection', 'getSelectionsByIds'])
                ->getMock();
            $subject->method('getOptionsCollection')->willReturn($options);
            $subject->method('getSelectionsByIds')->willReturn($selections);

            $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
                ->setId(10)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)->setStoreId(1);
            $product->setTypeInstance($subject, true);

            return $subject->prepareForCartAdvanced(
                new \Maho\DataObject(['qty' => 1, 'bundle_option' => [1 => '50']]),
                $product,
                Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
            );
        };
    });

    it('refuses a selection of another bundle', function (): void {
        expect(($this->prepare)([1 => false], 99))->toBe(Mage::helper('bundle')->__('Please specify product option(s).'));
    });

    it('refuses a selection that is posted under another option of the bundle', function (): void {
        expect(($this->prepare)([1 => true, 2 => false], 2))->toBe(Mage::helper('bundle')->__('Please specify product option(s).'));
    });
});
