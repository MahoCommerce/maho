<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * Product Chooser for "Product Link" Cms Widget Plugin
 *
 * @package    Mage_Adminhtml
 *
 * @method Mage_Catalog_Model_Resource_Product_Collection getCollection()
 */
class Mage_Adminhtml_Block_Catalog_Product_Widget_Chooser extends Mage_Adminhtml_Block_Widget_Grid
{
    /**
     * @var array<array-key, string> the IDs of the selected products, as the widget parameter gives them
     */
    protected array $_selectedProducts = [];

    /**
     * Block construction, prepare grid params
     *
     * @param array<string, mixed> $arguments Object data
     */
    public function __construct(array $arguments = [])
    {
        parent::__construct($arguments);
        $this->setDefaultSort('name');
        $this->setUseAjax();
    }

    public function prepareElementHtml(\Maho\Data\Form\Element\AbstractElement $element): \Maho\Data\Form\Element\AbstractElement
    {
        $uniqId = Mage::helper('core')->uniqHash($element->getId());
        $sourceUrl = $this->getUrl('*/catalog_product_widget/chooser', [
            'uniq_id' => $uniqId,
            'use_massaction' => false,
        ]);

        $chooser = $this->getLayout()->createBlock('widget/adminhtml_widget_chooser')
            ->setElement($element)
            ->setTranslationHelper($this->getTranslationHelper())
            ->setConfig($this->getConfig())
            ->setFieldsetId($this->getFieldsetId())
            ->setSourceUrl($sourceUrl)
            ->setUniqId($uniqId);

        if ($element->getValue()) {
            $value = explode('/', $element->getValue());
            $productId = false;
            if (isset($value[0], $value[1]) && $value[0] === 'product') {
                $productId = (int) $value[1];
            }
            $categoryId = (int) ($value[2] ?? 0);
            $label = '';
            if ($categoryId) {
                $label = Mage::getResourceSingleton('catalog/category')
                    ->getAttributeRawValue($categoryId, 'name', Mage::app()->getStore()) . '/';
            }
            if ($productId) {
                $label .= Mage::getResourceSingleton('catalog/product')
                    ->getAttributeRawValue($productId, 'name', Mage::app()->getStore());
            }
            $chooser->setLabel($label);
        }

        $element->setData('after_element_html', $chooser->toHtml());
        return $element;
    }

    /**
     * Checkbox Check JS Callback
     *
     * @return string
     */
    public function getCheckboxCheckCallback()
    {
        if ($this->getUseMassaction()) {
            return "function (grid, element) {
                document.getElementById(grid.containerId).dispatchEvent(new CustomEvent('product:changed', {detail: {element: element}}));
            }";
        }
        return '';
    }

    /**
     * Grid Row JS Callback
     *
     * @return string
     */
    public function getRowClickCallback()
    {
        if (!$this->getUseMassaction()) {
            $chooserJsObject = $this->getId();
            return <<<JS
                function (grid, event) {
                    var trElement = event.target.closest("tr");
                    var productId = trElement.querySelector("td").innerHTML;
                    var productName = trElement.querySelector("td").nextElementSibling.nextElementSibling.innerHTML;
                    var optionLabel = productName;
                    var optionValue = "product/" + productId.trim();
                    if (grid.categoryId) {
                        optionValue += "/" + grid.categoryId;
                    }
                    if (grid.categoryName) {
                        optionLabel = grid.categoryName + " / " + optionLabel;
                    }
                    {$chooserJsObject}.setElementValue(optionValue);
                    {$chooserJsObject}.setElementLabel(optionLabel);
                    {$chooserJsObject}.close();
                }
            JS;
        }
        return '';
    }

    /**
     * Category Tree node onClick listener js function
     *
     * @return string
     */
    public function getCategoryClickListenerJs()
    {
        $jsObject = $this->getJsObjectName();
        return <<<JS
            function ([node]) {
                {$jsObject}.addVarToUrl("category_id", node.id);
                {$jsObject}.reload({$jsObject}.url);
                {$jsObject}.categoryId = node.id !== "none" ? node.id : false;
                {$jsObject}.categoryName = node.id !== "none" ? node.text : false;
            }
        JS;
    }

    /**
     * Filter checked/unchecked rows in grid
     */
    #[\Override]
    protected function _addColumnFilterToCollection(Mage_Adminhtml_Block_Widget_Grid_Column $column): static
    {
        if ($column->getId() === 'in_products') {
            $selected = $this->getSelectedProducts();
            if ($column->getFilter()->getValue()) {
                $this->getCollection()->addFieldToFilter('entity_id', ['in' => $selected]);
            } else {
                $this->getCollection()->addFieldToFilter('entity_id', ['nin' => $selected]);
            }
        } else {
            parent::_addColumnFilterToCollection($column);
        }
        return $this;
    }

    /**
     * Prepare products collection, defined collection filters (category, product type)
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareCollection()
    {
        /** @var Mage_Catalog_Model_Resource_Product_Collection $collection */
        $collection = Mage::getResourceModel('catalog/product_collection')
            ->setStoreId(0)
            ->addAttributeToSelect('name');

        if ($categoryId = $this->getCategoryId()) {
            $category = Mage::getModel('catalog/category')->load($categoryId);
            if ($category->getId()) {
                // $collection->addCategoryFilter($category);
                $productIds = $category->getProductsPosition();
                $productIds = array_keys($productIds);
                if (empty($productIds)) {
                    $productIds = 0;
                }
                $collection->addFieldToFilter('entity_id', ['in' => $productIds]);
            }
        }

        if ($productTypeId = $this->getProductTypeId()) {
            $collection->addAttributeToFilter('type_id', $productTypeId);
        }

        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    /**
     * Prepare columns for products grid
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareColumns()
    {
        if ($this->getUseMassaction()) {
            $this->addColumn('in_products', [
                'header_css_class' => 'a-center',
                'type'      => 'checkbox',
                'name'      => 'in_products',
                'inline_css' => 'checkbox entities',
                'field_name' => 'in_products',
                'values'    => $this->getSelectedProducts(),
                'align'     => 'center',
                'index'     => 'entity_id',
                'use_index' => true,
            ]);
        }

        $this->addColumn('entity_id', [
            'header'    => Mage::helper('catalog')->__('ID'),
            'index'     => 'entity_id',
        ]);
        $this->addColumn('chooser_sku', [
            'header'    => Mage::helper('catalog')->__('SKU'),
            'name'      => 'chooser_sku',
            'width'     => '80px',
            'index'     => 'sku',
        ]);
        $this->addColumn('chooser_name', [
            'header'    => Mage::helper('catalog')->__('Product Name'),
            'name'      => 'chooser_name',
            'index'     => 'name',
        ]);

        return parent::_prepareColumns();
    }

    /**
     * Adds additional parameter to URL for loading only products grid
     *
     * @return string
     */
    #[\Override]
    public function getGridUrl()
    {
        return $this->getUrl('*/catalog_product_widget/chooser', [
            'products_grid' => true,
            '_current' => true,
            'uniq_id' => $this->getId(),
            'use_massaction' => $this->getUseMassaction(),
            'product_type_id' => $this->getProductTypeId(),
        ]);
    }

    /**
     * @param array<array-key, string> $selectedProducts the IDs of the selected products, as the widget parameter gives them
     */
    public function setSelectedProducts(array $selectedProducts): static
    {
        $this->_selectedProducts = $selectedProducts;
        return $this;
    }

    /**
     * @return array<array-key, string> the IDs of the selected products, as the widget parameter gives them
     */
    public function getSelectedProducts(): array
    {
        $selectedProducts = $this->getRequest()->getParam('selected_products');
        if (is_array($selectedProducts) && $selectedProducts) {
            $this->setSelectedProducts(array_filter($selectedProducts, is_string(...)));
        }
        return $this->_selectedProducts;
    }
}
