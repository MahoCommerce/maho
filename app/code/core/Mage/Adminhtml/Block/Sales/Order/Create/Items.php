<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SourceOption from Mage_Eav_Model_Entity_Attribute_Source_Interface
 * @phpstan-import-type ButtonData from Mage_Adminhtml_Block_Widget_Button
 */
class Mage_Adminhtml_Block_Sales_Order_Create_Items extends Mage_Adminhtml_Block_Sales_Order_Create_Abstract
{
    /**
     * Contains button descriptions to be shown at the top of accordion
     *
     * @var list<ButtonData>
     */
    protected array $_buttons = [];

    public function __construct()
    {
        parent::__construct();
        $this->setId('sales_order_create_items');
        $this->addButton([
            'label' => Mage::helper('sales')->__('Add Products'),
            'onclick' => 'order.productGridShow()',
        ]);
        $this->addButton([
            'label' => Mage::helper('sales')->__('Add Custom Item'),
            'onclick' => 'order.customItemShow()',
        ]);
    }

    /**
     * The product tax classes that a custom item can use
     *
     * @return list<SourceOption>
     */
    public function getProductTaxClassOptions(): array
    {
        return Mage::getSingleton('tax/class_source_product')->getAllOptions(true);
    }

    /**
     * Accordion header text
     *
     * @return string
     */
    public function getHeaderText()
    {
        return Mage::helper('sales')->__('Items Ordered');
    }

    /**
     * Returns all visible items
     *
     * @return list<Mage_Sales_Model_Quote_Item>
     */
    public function getItems(): array
    {
        return $this->getQuote()->getAllVisibleItems();
    }

    /**
     * Add button to the items header
     *
     * @param ButtonData $args
     */
    public function addButton(array $args): void
    {
        $this->_buttons[] = $args;
    }

    /**
     * Render buttons and return HTML code
     */
    public function getButtonsHtml(): string
    {
        $html = '';
        // Make buttons to be rendered in opposite order of addition. This makes "Add products" the last one.
        $this->_buttons = array_reverse($this->_buttons);
        foreach ($this->_buttons as $buttonData) {
            $html .= $this->getLayout()->createBlock('adminhtml/widget_button')->setData($buttonData)->toHtml();
        }

        return $html;
    }

    /**
     * Return HTML code of the block
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        if ($this->getStoreId()) {
            return parent::_toHtml();
        }
        return '';
    }
}
