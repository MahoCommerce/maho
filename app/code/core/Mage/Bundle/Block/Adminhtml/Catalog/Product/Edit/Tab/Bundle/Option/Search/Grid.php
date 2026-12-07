<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

/**
 * Bundle selection product grid
 *
 * @package    Mage_Bundle
 */
class Mage_Bundle_Block_Adminhtml_Catalog_Product_Edit_Tab_Bundle_Option_Search_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('bundle_selection_search_grid');
        $this->setRowClickCallback('bSelection.productGridRowClick.bind(bSelection)');
        $this->setCheckboxCheckCallback('bSelection.productGridCheckboxCheck.bind(bSelection)');
        $this->setRowInitCallback('bSelection.productGridRowInit.bind(bSelection)');
        $this->setDefaultSort('id');
        $this->setUseAjax();
    }

    #[\Override]
    protected function _beforeToHtml(): ?static
    {
        $this->setId($this->getId() . '_' . $this->getIndex());
        $this->getChild('reset_filter_button')->setData('onclick', $this->getJsObjectName() . '.resetFilter()');
        $this->getChild('search_button')->setData('onclick', $this->getJsObjectName() . '.doFilter()');

        return parent::_beforeToHtml();
    }

    /**
     * @return $this
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _prepareCollection(): static
    {
        $collection = Mage::getModel('catalog/product')->getCollection()
            ->setStore($this->getStore())
            ->addAttributeToSelect('name')
            ->addAttributeToSelect('sku')
            ->addAttributeToSelect('price')
            ->addAttributeToSelect('attribute_set_id')
            ->addAttributeToFilter('type_id', ['in' => $this->getAllowedSelectionTypes()])
            ->addFilterByRequiredOptions()
            ->addStoreFilter()
            ->addAttributeToFilter('status', [
                'in' => Mage::getSingleton('catalog/product_status')->getSaleableStatusIds(),
            ]);

        if ($products = $this->_getProducts()) {
            $collection->addIdFilter($products, true);
        }

        if ($this->getFirstShow()) {
            $collection->addIdFilter('-1');
            $this->setEmptyText($this->__('Please enter search conditions to view products.'));
        }

        $this->setCollection($collection);

        return parent::_prepareCollection();
    }

    /**
     * @return $this
     * @throws Mage_Core_Exception
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('id', [
            'header'    => Mage::helper('sales')->__('ID'),
            'index'     => 'entity_id',
        ]);
        $this->addColumn('name', [
            'header'    => Mage::helper('sales')->__('Product Name'),
            'index'     => 'name',
            'column_css_class' => 'name',
        ]);

        $sets = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter(Mage::getModel('catalog/product')->getResource()->getTypeId())
            ->load()
            ->toOptionHash();

        $this->addColumn(
            'set_name',
            [
                'header' => Mage::helper('catalog')->__('Attrib. Set Name'),
                'width' => '100px',
                'index' => 'attribute_set_id',
                'type'  => 'options',
                'options' => $sets,
            ],
        );

        $this->addColumn('sku', [
            'header'    => Mage::helper('sales')->__('SKU'),
            'width'     => '80px',
            'index'     => 'sku',
            'column_css_class' => 'sku',
        ]);
        $this->addColumn('price', [
            'align'     => 'center',
            'type'      => 'currency',
            'currency_code' => $this->getStore()->getCurrentCurrencyCode(),
            'rate'      => $this->getStore()->getCurrentCurrencyRate(),
        ]);

        $this->addColumn('is_selected', [
            'header_css_class' => 'a-center',
            'type'      => 'checkbox',
            'name'      => 'in_selected',
            'align'     => 'center',
            'values'    => $this->_getSelectedProducts(),
            'index'     => 'entity_id',
        ]);

        $this->addColumn('qty', [
            'filter'    => false,
            'sortable'  => false,
            'header'    => Mage::helper('sales')->__('Qty to Add'),
            'name'      => 'qty',
            'inline_css' => 'qty',
            'align'     => 'right',
            'type'      => 'input',
            'validate_class' => 'validate-number',
            'index'     => 'qty',
            'width'     => '130px',
        ]);

        return parent::_prepareColumns();
    }

    /**
     * @throws Exception
     */
    #[\Override]
    public function getGridUrl(): string
    {
        return $this->getUrl('*/bundle_selection/grid', ['index' => $this->getIndex(), 'productss' => implode(',', $this->_getProducts())]);
    }

    /**
     * Return the IDs of the products that the request marks as selected.
     *
     * @return list<int>
     */
    protected function _getSelectedProducts(): array
    {
        $products = $this->getRequest()->getPost('selected_products');
        return is_array($products) ? array_values(array_map(intval(...), $products)) : [];
    }

    /**
     * Return the IDs of the products that the option already has. The grid does not show these products.
     *
     * @return list<int>
     */
    protected function _getProducts(): array
    {
        $products = $this->getRequest()->getPost('products');
        if (!is_array($products) || $products === []) {
            $param = $this->getRequest()->getParam('productss');
            $products = is_string($param) ? explode(',', $param) : [];
        }
        return array_values(array_filter(array_map(intval(...), $products), fn(int $id): bool => $id !== 0));
    }

    /**
     * @return Mage_Core_Model_Store
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        return Mage::app()->getStore();
    }

    /**
     * Retrieve array of allowed product types for bundle selection product
     *
     * @return list<string>
     */
    public function getAllowedSelectionTypes(): array
    {
        return Mage::helper('bundle')->getAllowedSelectionTypes();
    }

    public function getFirstShow(): ?bool
    {
        $value = $this->getData('first_show');
        return $value === null ? null : (bool) $value;
    }

    public function getIndex(): ?string
    {
        $value = $this->getData('index');
        return $value === null ? null : (string) $value;
    }

    public function setIndex(?string $value): static
    {
        return $this->setData('index', $value);
    }
}
