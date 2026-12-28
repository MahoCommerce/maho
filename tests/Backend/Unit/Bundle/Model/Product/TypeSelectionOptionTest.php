<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Bundle_Model_Product_Type::prepareForCartAdvanced()', function (): void {
    beforeEach(function (): void {
        /**
         * Add selection 50 of option $selectionOptionId to a bundle with the options in $required. The request posts
         * $posted, and only selection 50 exists.
         *
         * @param array<int, bool> $required option ID => required
         * @param array<int, string> $posted option ID => selection ID
         */
        $this->prepare = function (array $required, int $selectionOptionId, array $posted = [1 => '50']): array|string {
            $bundleOptions = [];
            foreach ($required as $optionId => $isRequired) {
                $option = new Mage_Bundle_Model_Option();
                $option->setIdFieldName('option_id')->setId($optionId)->setRequired($isRequired);
                $bundleOptions[$optionId] = $option;
            }

            $options = $this->createMock(Mage_Bundle_Model_Resource_Option_Collection::class);
            $options->method('getItems')->willReturn($bundleOptions);
            $options->method('getItemById')->willReturnCallback(fn(mixed $id): ?Mage_Bundle_Model_Option => $bundleOptions[(int) $id] ?? null);
            $options->method('appendSelections')->willReturn($bundleOptions);

            $selection = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
                ->setId(20)->setSelectionId(50)->setOptionId($selectionOptionId)->setIsSalable(true)
                ->setOption($bundleOptions[$selectionOptionId] ?? null);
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
                new \Maho\DataObject(['qty' => 1, 'bundle_option' => $posted]),
                $product,
                Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
            );
        };
    });

    it('refuses a required option whose posted selection belongs to another option', function (): void {
        expect(($this->prepare)([1 => true, 2 => false], 2))
            ->toBe(Mage::helper('bundle')->__('Required options are not selected.'));
    });

    it('refuses a required option whose posted selection does not exist', function (): void {
        expect(($this->prepare)([1 => true, 2 => false], 2, [1 => '999', 2 => '50']))
            ->toBe(Mage::helper('bundle')->__('Required options are not selected.'));
    });

    it('stores the option of the posted selection, not the option that the request names', function (): void {
        $result = ($this->prepare)([1 => true, 2 => false], 1, [2 => '50']);

        expect($result)->toBeArray()
            ->and($result[0]->getCustomOption('bundle_option_ids')->getValue())->toBe('[1]');
    });

    it('loads only the selections of the bundle', function (): void {
        $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
            ->setId(10)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)->setStoreId(0);
        $selections = Mage::getModel('bundle/product_type')->getSelectionsByIds([50], $product);

        expect((string) $selections->getSelect())->toMatch("/selection\\.parent_product_id = '?10'?\\)/");
    });
});
