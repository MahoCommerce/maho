<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Options_Type_Select extends Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Options_Type_Abstract
{
    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('catalog/product/edit/options/type/select.phtml');
        $this->setCanEditPrice(true);
        $this->setCanReadPrice(true);
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'add_select_row_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label' => Mage::helper('catalog')->__('Add'),
                    'class' => 'add add-select-row',
                    'id'    => 'add_select_row_button_{{option_id}}',
                    'aria_labelledby' => 'product_option_{{option_id}}_title',
                ]),
        );

        $this->setChild(
            'delete_select_row_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label' => Mage::helper('catalog')->__('Delete'),
                    'class' => 'delete delete-select-row icon-btn',
                    'id'    => 'delete_select_row_button',
                ]),
        );

        return parent::_prepareLayout();
    }

    public function getAddButtonHtml(): string
    {
        return $this->getChildHtml('add_select_row_button');
    }

    public function getDeleteButtonHtml(): string
    {
        return $this->getChildHtml('delete_select_row_button');
    }

    #[\Override]
    public function getPriceTypeSelectHtml(): string
    {
        $this->getChild('option_price_type')
            ->setData('id', 'product_option_{{id}}_select_{{select_id}}_price_type')
            ->setName('product[options][{{id}}][values][{{select_id}}][price_type]');

        return parent::getPriceTypeSelectHtml();
    }
}
