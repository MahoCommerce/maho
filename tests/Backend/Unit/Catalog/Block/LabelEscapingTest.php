<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

const CATALOG_LABEL = 'Storage "A" <b>& more</b>';
const CATALOG_LABEL_ESCAPED = 'Storage &quot;A&quot; &lt;b&gt;&amp; more&lt;/b&gt;';

/**
 * The storefront printed attribute labels, option labels and category names as HTML.
 */
beforeEach(function (): void {
    Mage::getDesign()->setArea('frontend')->setPackageName('base')->setTheme('default');
});

function catalogLabelFilterItem(string $label): Mage_Catalog_Model_Layer_Filter_Item
{
    $filter = test()->createPartialMock(Mage_Catalog_Model_Layer_Filter_Attribute::class, ['getName', 'isExcluding']);
    $filter->method('getName')->willReturn(CATALOG_LABEL);
    $filter->method('isExcluding')->willReturn(false);
    $item = test()->createPartialMock(Mage_Catalog_Model_Layer_Filter_Item::class, ['getUrl', 'getRemoveUrl']);
    $item->method('getUrl')->willReturn('http://example.com/');
    $item->method('getRemoveUrl')->willReturn('http://example.com/');
    return $item->setFilter($filter)->setLabel($label)->setCount(1);
}

it('escapes the option labels of a layered navigation filter', function (int $count): void {
    $block = $this->createPartialMock(Mage_Catalog_Block_Layer_Filter_Attribute::class, ['getItems']);
    $block->method('getItems')->willReturn([catalogLabelFilterItem(CATALOG_LABEL)->setCount($count)]);
    $block->setArea('frontend')->setTemplate('catalog/layer/filter.phtml');

    expect($block->toHtml())->toContain(CATALOG_LABEL_ESCAPED)->not->toContain('<b>');
})->with(['with products' => 1, 'without products' => 0]);

it('keeps the price markup in the labels of the price filter', function (): void {
    $label = '<span class="price">$0.00</span> - <span class="price">$99.99</span>';
    $block = $this->createPartialMock(Mage_Catalog_Block_Layer_Filter_Price::class, ['getItems']);
    $block->method('getItems')->willReturn([catalogLabelFilterItem($label)]);
    $block->setArea('frontend')->setTemplate('catalog/layer/filter.phtml');

    expect($block->toHtml())->toContain($label);
});

it('escapes the filter names of the layered navigation', function (): void {
    $filter = $this->createPartialMock(Mage_Catalog_Block_Layer_Filter_Attribute::class, ['getName', 'getItemsCount', 'getHtml']);
    $filter->method('getName')->willReturn(CATALOG_LABEL);
    $filter->method('getItemsCount')->willReturn(1);
    $filter->method('getHtml')->willReturn('');
    $layer = $this->createPartialMock(Mage_Catalog_Model_Layer::class, ['getState']);
    $layer->method('getState')->willReturn(new Mage_Catalog_Model_Layer_State()->setData('filters', []));
    $block = $this->createPartialMock(Mage_Catalog_Block_Layer_View::class, ['canShowBlock', 'canShowOptions', 'getLayer', 'getFilters']);
    $block->method('canShowBlock')->willReturn(true);
    $block->method('canShowOptions')->willReturn(true);
    $block->method('getLayer')->willReturn($layer);
    $block->method('getFilters')->willReturn([$filter]);
    $block->setArea('frontend')->setTemplate('catalog/layer/view.phtml');

    expect($block->toHtml())->toContain('<dt>' . CATALOG_LABEL_ESCAPED . '</dt>');
});

it('escapes the name and the value of an active swatch filter', function (): void {
    $block = new Mage_ConfigurableSwatches_Block_Catalog_Layer_State_Swatch();
    $block->setData('filter', catalogLabelFilterItem(CATALOG_LABEL));
    $block->setArea('frontend')->setTemplate('configurableswatches/catalog/layer/state/swatch.phtml');

    expect($block->toHtml())
        ->toContain('<span class="filter-tag-label">' . CATALOG_LABEL_ESCAPED . '</span>')
        ->toContain('alt="' . CATALOG_LABEL_ESCAPED . '"');
});

it('shows the value of an active filter as text', function (string $filterClass, string $label, string $expected): void {
    $item = catalogLabelFilterItem($label);
    $filter = $this->createPartialMock($filterClass, ['getName', 'isExcluding']);
    $filter->method('getName')->willReturn(CATALOG_LABEL);
    $filter->method('isExcluding')->willReturn(false);
    $item->setFilter($filter);
    $renderers = $this->createPartialMock(Mage_Core_Block_Text_List::class, ['getSortedChildren']);
    $renderers->method('getSortedChildren')->willReturn([]);
    $parent = $this->createPartialMock(Mage_Catalog_Block_Layer_View::class, ['getChild']);
    $parent->method('getChild')->willReturn($renderers);
    $block = $this->createPartialMock(Mage_Catalog_Block_Layer_State::class, ['getActiveFilters', 'getParentBlock']);
    $block->method('getActiveFilters')->willReturn([$item]);
    $block->method('getParentBlock')->willReturn($parent);
    $block->setArea('frontend')->setTemplate('catalog/layer/state.phtml');

    expect($block->toHtml())
        ->toContain('<span class="filter-tag-label">' . CATALOG_LABEL_ESCAPED . '</span>')
        ->toContain('<span class="filter-tag-value">' . $expected . '</span>')
        ->toContain('title="Remove filter: ' . $expected . '"');
})->with([
    'option label' => [Mage_Catalog_Model_Layer_Filter_Attribute::class, CATALOG_LABEL, CATALOG_LABEL_ESCAPED],
    'price range' => [Mage_Catalog_Model_Layer_Filter_Price::class, '<span class="price">$0.00</span> - <span class="price">$99.99</span>', '$0.00 - $99.99'],
]);

it('escapes the attribute label of a configurable product', function (): void {
    $attribute = $this->createPartialMock(Mage_Catalog_Model_Product_Type_Configurable_Attribute::class, ['getLabel', 'getAttributeId']);
    $attribute->method('getLabel')->willReturn(CATALOG_LABEL);
    $attribute->method('getAttributeId')->willReturn(1);
    $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['isSaleable']);
    $product->method('isSaleable')->willReturn(true);
    $block = $this->createPartialMock(Mage_Catalog_Block_Product_View_Type_Configurable::class, [
        'getProduct', 'getAllowAttributes', 'getJsonConfig', 'renderAttributeBlock',
    ]);
    $block->method('getProduct')->willReturn($product);
    $block->method('getAllowAttributes')->willReturn([$attribute]);
    $block->method('getJsonConfig')->willReturn('{}');
    $block->method('renderAttributeBlock')->willReturn(null);
    $block->setArea('frontend')->setTemplate('catalog/product/view/type/options/configurable.phtml');

    expect($block->toHtml())->toContain('>' . CATALOG_LABEL_ESCAPED . '</label>');
});

it('escapes the label of a feed in the title of its head link', function (): void {
    $head = new Mage_Page_Block_Html_Head();
    $layout = $this->createPartialMock(Mage_Core_Model_Layout::class, ['getBlock']);
    $layout->method('getBlock')->willReturn($head);
    $block = $this->createPartialMock(Mage_Rss_Block_List::class, ['getRssMiscFeeds']);
    $block->method('getRssMiscFeeds')->willReturn([new \Maho\DataObject(['url' => 'http://example.com/', 'label' => CATALOG_LABEL])]);
    $block->setLayout($layout);

    expect(array_column($head->getData('items'), 'params'))->toContain('title="' . CATALOG_LABEL_ESCAPED . '"');
});

it('escapes the name of a fixed product tax beside the price', function (int $display): void {
    $weee = $this->createPartialMock(Mage_Weee_Helper_Data::class, [
        'getAmountForDisplay', 'getProductWeeeAttributesForRenderer', 'isTaxable', 'typeOfDisplay',
    ]);
    $weee->method('getAmountForDisplay')->willReturn(5.0);
    $weee->method('getProductWeeeAttributesForRenderer')
        ->willReturn([new \Maho\DataObject(['name' => CATALOG_LABEL, 'amount' => 5.0, 'tax_amount' => 0.0])]);
    $weee->method('isTaxable')->willReturn(false);
    $weee->method('typeOfDisplay')
        ->willReturnCallback(fn($product, $compareTo = null): bool => in_array($display, (array) $compareTo, true));
    $product = $this->getMockBuilder(Mage_Catalog_Model_Product::class)
        ->onlyMethods(['getFinalPrice', 'getCrossedOutPrice', 'getMinimalPrice'])
        ->getMock();
    $product->method('getFinalPrice')->willReturn(10.0);
    $product->method('getCrossedOutPrice')->willReturn(null);
    $product->method('getMinimalPrice')->willReturn(10.0);
    $product->setId(1)->setTypeId('simple')->setStoreId(1);
    $block = $this->createPartialMock(Mage_Catalog_Block_Product_Price::class, ['helper', 'getProduct']);
    $block->method('helper')->willReturnCallback(fn(string $name) => $name === 'weee' ? $weee : Mage::helper($name));
    $block->method('getProduct')->willReturn($product);
    $block->setArea('frontend')->setTemplate('catalog/product/price.phtml');

    expect($block->toHtml())->toContain(CATALOG_LABEL_ESCAPED)->not->toContain('<b>');
})->with(['including the tax, with a description' => 1, 'excluding the tax, with a description' => 2, 'with the tax after the price' => 4]);
