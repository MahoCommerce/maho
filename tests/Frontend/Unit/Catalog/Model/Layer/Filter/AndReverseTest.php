<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoFrontendTestCase::class);

/**
 * Attribute double for the filter mode, sort and display settings.
 */
function layerFilterAttributeStub(array $data = []): Mage_Catalog_Model_Resource_Eav_Attribute
{
    return new class ($data) extends Mage_Catalog_Model_Resource_Eav_Attribute {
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

    test('name sorts with the store collation', function () {
        if (!class_exists(\Collator::class)) {
            $this->markTestSkipped('The intl extension is not available.');
        }

        Mage::app()->getLocale()->setLocaleCode('zh_CN');
        $filter = layerFilterWith(['filter_sort' => 'name']);
        $items = [
            ['label' => '绿色', 'value' => '3', 'count' => 1, 'position' => 0],
            ['label' => '红色', 'value' => '1', 'count' => 1, 'position' => 1],
            ['label' => '蓝色', 'value' => '2', 'count' => 1, 'position' => 2],
        ];
        $sorted = $this->sort->invoke($filter, $items);

        expect(array_column($sorted, 'label'))->toBe(['红色', '蓝色', '绿色']);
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

describe('reverse hint', function () {
    test('the list template tells the shopper that a value is excluded', function () {
        $item = Mage::getModel('catalog/layer_filter_item')
            ->setValue('1')
            ->setLabel('Bluetooth')
            ->setCount(0)
            ->setIsSelected(false);

        $block = new class ($item) extends Mage_Catalog_Block_Layer_Filter_Attribute {
            public function __construct(private Mage_Catalog_Model_Layer_Filter_Item $item)
            {
                parent::__construct();
            }

            public function getItems(): array
            {
                return [$this->item];
            }

            public function isReverse(): bool
            {
                return true;
            }

            public function shouldDisplayProductCount(): bool
            {
                return false;
            }
        };
        $block->setTemplate('catalog/layer/filter.phtml');

        $html = $block->toHtml();

        expect($html)->toContain('Select values to exclude');
    });
});

describe('checkbox budget', function () {
    test('zero-count values stay disabled and do not spend the remaining budget', function () {
        $items = [];
        foreach ([['1', 'One', true, 1], ['5', 'Zero', false, 0], ['2', 'Two', false, 1], ['3', 'Three', false, 1], ['4', 'Four', false, 1]] as [$value, $label, $selected, $count]) {
            $items[] = Mage::getModel('catalog/layer_filter_item')
                ->setValue($value)
                ->setLabel($label)
                ->setCount($count)
                ->setIsSelected($selected);
        }

        $state = Mage::getModel('catalog/layer_state');
        $state->addFilter($items[0]);

        $layer = new class extends Mage_Catalog_Model_Layer {
            public function getMaxSelectedFilters(): int
            {
                return 2;
            }
        };
        $layer->setState($state);

        $block = new class ($layer, $items) extends Mage_Catalog_Block_Layer_Filter_Attribute {
            public function __construct(private Mage_Catalog_Model_Layer $layer, private array $items)
            {
                parent::__construct();
            }

            public function getLayer(): Mage_Catalog_Model_Layer
            {
                return $this->layer;
            }

            public function getAppliedValues(): array
            {
                return ['1'];
            }

            public function getItems(): array
            {
                return $this->items;
            }

            public function getItemsCount(): int
            {
                return count($this->items);
            }

            public function getName(): ?string
            {
                return 'Connectivity';
            }

            public function getFormAction(): string
            {
                return '/';
            }

            public function getPreservedParams(): array
            {
                return [];
            }

            public function getRequestVar(): string
            {
                return 'connectivity';
            }

            public function isReverse(): bool
            {
                return false;
            }

            public function shouldDisplayProductCount(): bool
            {
                return false;
            }
        };
        $block->setTemplate('catalog/layer/filter/checkbox.phtml');

        $html = $block->toHtml();

        expect(substr_count($html, 'type="checkbox"'))->toBe(3)
            ->and(substr_count($html, ' checked'))->toBe(1)
            ->and($html)->toContain('value="2"')
            ->and($html)->not->toContain('value="3"')
            ->and($html)->not->toContain('value="4"')
            ->and($html)->toMatch('/value="5"[^>]*disabled/')
            ->and($html)->toContain('You can select 1 more value.')
            ->and($html)->toContain('Remove a value to see more options.');
    });
});

describe('single value zero', function () {
    test('the option value 0 applies like any other value', function () {
        $layer = new class extends Mage_Catalog_Model_Layer {};
        $layer->setState(Mage::getModel('catalog/layer_state'));

        $filter = new class extends Mage_Catalog_Model_Layer_Filter_Attribute {
            protected function _getResource(): Mage_Catalog_Model_Resource_Layer_Filter_Attribute
            {
                $this->_resource ??= new class extends Mage_Catalog_Model_Resource_Layer_Filter_Attribute {
                    public function applyFilterToCollection(
                        Mage_Catalog_Model_Layer_Filter_Attribute $filter,
                        int|string|array $value,
                    ): static {
                        return $this;
                    }
                };

                return $this->_resource;
            }

            protected function _getOptionText(int|string|null $optionId): bool|string
            {
                return $optionId === '0' ? 'No' : false;
            }
        };

        $filter->setLayer($layer);
        $filter->setAttributeModel(layerFilterAttributeStub([]));
        $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/?connectivity=0'));

        $filter->apply($request, null);

        expect($layer->getState()->getFilters())->toHaveCount(1)
            ->and($filter->getAppliedValues())->toBe(['0']);
    });
});
