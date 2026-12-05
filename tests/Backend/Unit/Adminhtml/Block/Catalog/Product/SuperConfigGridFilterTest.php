<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

class SuperConfigGridFilterTestGrid extends Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Super_Config_Grid
{
    public function applyColumnFilter(Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $this->_addColumnFilterToCollection($column);
    }
}

beforeEach(function (): void {
    Mage::register('current_product', Mage::getModel('catalog/product'), true);
});

afterEach(function (): void {
    Mage::unregister('current_product');
    Mage::app()->getRequest()->setPost('products', null)->setPost('new_products', null);
});

it('keeps the selected products and adds the created products to the "Yes" filter', function (): void {
    Mage::app()->getRequest()->setPost('products', ['11'])->setPost('new_products', ['22']);
    $grid = new SuperConfigGridFilterTestGrid();
    $grid->setCollection(Mage::getResourceModel('catalog/product_collection'));
    $column = Mage::app()->getLayout()->createBlock('adminhtml/widget_grid_column')
        ->setId('in_products')
        ->setGrid($grid);
    $column->setFilter('adminhtml/widget_grid_column_filter_checkbox');
    $column->getFilter()->setValue(1);

    $grid->applyColumnFilter($column);

    expect((string) $grid->getCollection()->getSelect())->toMatch("/IN\s*\(\s*'?11'?\s*,\s*'?22'?\s*\)/");
});
