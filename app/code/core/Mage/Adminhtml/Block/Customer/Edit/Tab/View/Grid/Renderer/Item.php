<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * @phpstan-import-type ItemOption from Mage_Catalog_Helper_Product_Configuration
 */
class Mage_Adminhtml_Block_Customer_Edit_Tab_View_Grid_Renderer_Item extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    /**
     * Constructor to set default template
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('customer/edit/tab/view/grid/item.phtml');
    }

    /**
     * Returns helper for product type
     *
     * @param Mage_Catalog_Model_Product $product
     */
    protected function _getProductHelper(?Mage_Catalog_Model_Product $product): Mage_Catalog_Helper_Product_Configuration_Interface
    {
        // Retrieve whole array of renderers
        $productHelpers = $this->getProductHelpers();
        if (!is_array($productHelpers)) {
            $column = $this->getColumn();
            if ($column) {
                $grid = $column->getGrid();
                if ($grid) {
                    $productHelpers = $grid->getProductConfigurationHelpers();
                    $this->setProductHelpers($productHelpers ?: []);
                }
            }
        }

        // Check whether we have helper for our product
        $productType = $product->getTypeId();
        $helperName = $productHelpers[$productType] ?? $productHelpers['default'] ?? 'catalog/product_configuration';

        $helper = Mage::helper($helperName);
        if (!($helper instanceof Mage_Catalog_Helper_Product_Configuration_Interface)) {
            Mage::throwException($this->__("Helper for options rendering doesn't implement required interface."));
        }

        return $helper;
    }

    /**
     * Returns product associated with this block
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return $this->getItem()->getProduct();
    }

    /**
     * Returns list of options and their values for product configuration
     *
     * @return list<ItemOption>
     */
    protected function getOptionList(): array
    {
        $item = $this->getItem();
        $product = $item->getProduct();
        $helper = $this->_getProductHelper($product);
        return $helper->getOptions($item);
    }

    /**
     * Returns formatted option value for an item
     *
     * @param ItemOption $option
     * @return array{value: string|list<string>, full_view?: string}
     */
    protected function getFormattedOptionValue(?array $option): array
    {
        $params = [
            'max_length' => 55,
        ];
        return Mage::helper('catalog/product_configuration')->getFormattedOptionValue($option, $params);
    }

    /**
     * Renders item product name and its configuration
     */
    #[\Override]
    public function render(\Maho\DataObject $item): string
    {
        $this->setItem($item);
        return $this->toHtml();
    }
}
