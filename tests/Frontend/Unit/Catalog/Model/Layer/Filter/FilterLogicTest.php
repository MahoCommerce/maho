<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoFrontendTestCase::class);

/**
 * Attribute double for the Filter Logic and Filter Values Order settings.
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
    };
}

function layerFilterWith(array $data): Mage_Catalog_Model_Layer_Filter_Attribute
{
    return Mage::getModel('catalog/layer_filter_attribute')
        ->setAttributeModel(layerFilterAttributeStub($data));
}

describe('filter logic', function (): void {
    test('the operation defaults to OR', function (): void {
        expect(layerFilterWith([])->getOperation())->toBe('or')
            ->and(layerFilterWith(['filter_operation' => 'xor'])->getOperation())->toBe('or');
    });

    test('the operation is AND when the attribute says AND', function (): void {
        expect(layerFilterWith(['filter_operation' => 'and'])->getOperation())->toBe('and')
            ->and(layerFilterWith(['filter_operation' => 'and'])->isExcluding())->toBeFalse();
    });

    test('the filter excludes when the attribute says NOT', function (): void {
        expect(layerFilterWith(['filter_operation' => 'not'])->getOperation())->toBe('not')
            ->and(layerFilterWith(['filter_operation' => 'not'])->isExcluding())->toBeTrue();
    });

    test('only the multiple flag makes a filter take several values', function (): void {
        expect(layerFilterWith(['filter_operation' => 'and', 'is_filterable_multiple' => 0])->isMultipleSelect())->toBeFalse()
            ->and(layerFilterWith(['filter_operation' => 'not', 'is_filterable_multiple' => 0])->isMultipleSelect())->toBeFalse()
            ->and(layerFilterWith(['is_filterable_multiple' => 1])->isMultipleSelect())->toBeTrue();
    });
});

describe('value sorting', function (): void {
    beforeEach(function (): void {
        $this->items = [
            ['label' => 'Size 10', 'value' => '2', 'count' => 5],
            ['label' => 'Size 9', 'value' => '1', 'count' => 2],
            ['label' => 'Size 100', 'value' => '3', 'count' => 5],
        ];
        $this->sort = new ReflectionMethod(Mage_Catalog_Model_Layer_Filter_Attribute::class, '_sortItems');
    });

    test('position keeps the option order', function (): void {
        $sorted = $this->sort->invoke(layerFilterWith(['filter_sort' => 'position']), $this->items);

        expect(array_column($sorted, 'value'))->toBe(['2', '1', '3']);
    });

    test('name sorts the numbers in the labels as numbers', function (): void {
        $sorted = $this->sort->invoke(layerFilterWith(['filter_sort' => 'name']), $this->items);

        expect(array_column($sorted, 'label'))->toBe(['Size 9', 'Size 10', 'Size 100']);
    });

    test('name sorts with the store collation', function (): void {
        Mage::app()->getLocale()->setLocaleCode('zh_CN');
        $items = [
            ['label' => '绿色', 'value' => '3', 'count' => 1],
            ['label' => '红色', 'value' => '1', 'count' => 1],
            ['label' => '蓝色', 'value' => '2', 'count' => 1],
        ];
        $sorted = $this->sort->invoke(layerFilterWith(['filter_sort' => 'name']), $items);

        expect(array_column($sorted, 'label'))->toBe(['红色', '蓝色', '绿色']);
    });

    test('count puts the values with the most products first', function (): void {
        $sorted = $this->sort->invoke(layerFilterWith(['filter_sort' => 'count']), $this->items);

        expect(array_column($sorted, 'count'))->toBe([5, 5, 2]);
    });
});

describe('exclude note', function (): void {
    test('the list template tells the shopper that a click excludes a value, and only then', function (bool $excluding): void {
        $item = Mage::getModel('catalog/layer_filter_item')
            ->setValue('1')
            ->setLabel('Bluetooth')
            ->setCount(0);

        $block = new class ($item, $excluding) extends Mage_Catalog_Block_Layer_Filter_Attribute {
            public function __construct(private Mage_Catalog_Model_Layer_Filter_Item $item, private bool $excluding)
            {
                parent::__construct();
            }

            public function getItems(): array
            {
                return [$this->item];
            }

            public function isExcluding(): bool
            {
                return $this->excluding;
            }

            public function shouldDisplayProductCount(): bool
            {
                return false;
            }
        };
        $block->setTemplate('catalog/layer/filter.phtml');

        expect(str_contains($block->toHtml(), 'Select values to exclude'))->toBe($excluding);
    })->with([true, false]);
});

describe('excluded value in the active filters', function (): void {
    test('the active filter marks an excluded value with an icon and a hidden text, and only then', function (bool $excluding): void {
        $filter = new class extends Mage_Catalog_Model_Layer_Filter_Attribute {
            public function getName(): ?string
            {
                return 'Connectivity';
            }
        };
        $filter->setAttributeModel(layerFilterAttributeStub(['filter_operation' => $excluding ? 'not' : 'or']));

        $item = new class extends Mage_Catalog_Model_Layer_Filter_Item {
            public function getRemoveUrl(): string
            {
                return '/';
            }
        };
        $item->setFilter($filter)->setLabel('Bluetooth')->setValue('1');

        $block = new class ($item) extends Mage_Catalog_Block_Layer_State {
            public function __construct(private Mage_Catalog_Model_Layer_Filter_Item $item)
            {
                parent::__construct();
            }

            public function getActiveFilters(): array
            {
                return [$this->item];
            }
        };
        $parent = Mage::app()->getLayout()->createBlock('core/text_list');
        $parent->setChild('state_renderers', Mage::app()->getLayout()->createBlock('core/text_list'));
        $block->setParentBlock($parent);
        $block->setTemplate('catalog/layer/state.phtml');

        $html = $block->toHtml();

        expect($html)->toContain('Bluetooth')
            ->and(str_contains($html, '<span class="visually-hidden">Excluded</span>'))->toBe($excluding)
            ->and(str_contains($html, 'data-name="ban"'))->toBe($excluding);
    })->with([true, false]);
});

describe('single value zero', function (): void {
    test('the option value 0 applies like any other value', function (): void {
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
