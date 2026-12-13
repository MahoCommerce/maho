<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

/**
 * Attribute double for the filter mode, sort and display settings.
 */
function layerFilterAttributeStub(array $data = []): Maho\DataObject
{
    return new class ($data) extends Maho\DataObject {
        public function __construct(array $data)
        {
            parent::__construct($data);
        }

        public function getAttributeCode(): string
        {
            return 'connectivity';
        }

        public function getFilterOperation(): ?string
        {
            return $this->getData('filter_operation');
        }

        public function getFilterReverse(): ?bool
        {
            $value = $this->getData('filter_reverse');
            return $value === null ? null : (bool) $value;
        }

        public function getFilterSort(): ?string
        {
            return $this->getData('filter_sort');
        }

        public function getFilterDisplay(): ?string
        {
            return $this->getData('filter_display');
        }

        public function getIsFilterableMultiple(): int
        {
            return (int) $this->getData('is_filterable_multiple');
        }
    };
}

function layerFilterWith(array $data): Mage_Catalog_Model_Layer_Filter_Attribute
{
    return Mage::getModel('catalog/layer_filter_attribute')
        ->setAttributeModel(layerFilterAttributeStub($data));
}

describe('filter mode', function () {
    test('the operation defaults to OR', function () {
        expect(layerFilterWith([])->getOperation())->toBe('or');
    });

    test('the operation is AND when the attribute says AND', function () {
        expect(layerFilterWith(['filter_operation' => 'and'])->getOperation())->toBe('and');
    });

    test('the reverse flag comes from the attribute', function () {
        expect(layerFilterWith(['filter_reverse' => 1])->isReverse())->toBeTrue();
        expect(layerFilterWith(['filter_reverse' => 0])->isReverse())->toBeFalse();
    });

    test('AND accepts several values even without the multiple flag', function () {
        expect(layerFilterWith(['filter_operation' => 'and'])->isMultipleSelect())->toBeTrue();
    });

    test('a single-select reverse filter stays single-select', function () {
        $filter = layerFilterWith(['filter_reverse' => 1, 'is_filterable_multiple' => 0]);

        expect($filter->isMultipleSelect())->toBeFalse();
        expect($filter->isReverse())->toBeTrue();
    });

    test('checkbox display needs a multi-select filter', function () {
        expect(layerFilterWith(['filter_display' => 'checkbox', 'is_filterable_multiple' => 1])->getDisplayMode())
            ->toBe('checkbox');
        expect(layerFilterWith(['filter_display' => 'checkbox', 'is_filterable_multiple' => 0])->getDisplayMode())
            ->toBe('list');
    });
});

describe('value sorting', function () {
    beforeEach(function () {
        $this->items = [
            ['label' => 'Beta', 'value' => '2', 'count' => 5, 'position' => 0],
            ['label' => 'Alpha', 'value' => '1', 'count' => 2, 'position' => 1],
            ['label' => 'Gamma', 'value' => '3', 'count' => 5, 'position' => 2],
        ];
        $this->sort = new ReflectionMethod(Mage_Catalog_Model_Layer_Filter_Attribute::class, '_sortItems');
        $this->sort->setAccessible(true);
    });

    test('position keeps the option order', function () {
        $filter = layerFilterWith(['filter_sort' => 'position']);
        $sorted = $this->sort->invoke($filter, $this->items);

        expect(array_column($sorted, 'value'))->toBe(['2', '1', '3']);
    });

    test('name sorts naturally', function () {
        $filter = layerFilterWith(['filter_sort' => 'name']);
        $sorted = $this->sort->invoke($filter, $this->items);

        expect(array_column($sorted, 'value'))->toBe(['1', '2', '3']);
    });

    test('count sorts descending and keeps the option order on ties', function () {
        $filter = layerFilterWith(['filter_sort' => 'count']);
        $sorted = $this->sort->invoke($filter, $this->items);

        expect(array_column($sorted, 'value'))->toBe(['2', '3', '1']);
    });
});

describe('applied aliases', function () {
    test('the filter records the aliases its resource adds', function () {
        $filter = layerFilterWith([]);

        expect($filter->getAppliedAliases())->toBe([]);
        $filter->addAppliedAlias('connectivity_idx');
        $filter->addAppliedAlias('connectivity_idx1');

        expect($filter->getAppliedAliases())->toBe(['connectivity_idx', 'connectivity_idx1']);
    });
});
