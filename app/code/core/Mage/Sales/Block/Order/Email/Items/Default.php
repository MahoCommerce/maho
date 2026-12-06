<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

/**
 * @phpstan-import-type ItemOption from Mage_Catalog_Helper_Product_Configuration
 */
class Mage_Sales_Block_Order_Email_Items_Default extends Mage_Core_Block_Template
{
    /**
     * Retrieve current order model instance
     *
     * @return Mage_Sales_Model_Order
     */
    public function getOrder()
    {
        return $this->getItem()->getOrder();
    }

    /**
     * @return list<ItemOption>
     */
    public function getItemOptions(): array
    {
        $result = [];
        if ($options = $this->getItem()->getOrderItem()->getProductOptions()) {
            if (isset($options['options'])) {
                $result = array_merge($result, $options['options']);
            }
            $result = array_merge($result, Mage::helper('catalog/product_configuration')->escapeOptionValues($this->getItem()->getOrderItem()->getProductAdditionalOptions()));
            if (isset($options['attributes_info'])) {
                $result = array_merge($result, Mage::helper('catalog/product_configuration')->escapeAttributesInfo($options['attributes_info']));
            }
        }

        return $result;
    }

    public function getValueHtml(string $value): string
    {
        return $this->escapeHtml($value);
    }

    public function getSku(Mage_Sales_Model_Order_Invoice_Item|Mage_Sales_Model_Order_Creditmemo_Item|Mage_Sales_Model_Order_Shipment_Item $item): ?string
    {
        if ($item->getOrderItem()->getProductOptionByCode('simple_sku')) {
            return $item->getOrderItem()->getProductOptionByCode('simple_sku');
        }
        return $item->getSku();
    }

    /**
     * Return product additional information block
     *
     * @return Mage_Core_Block_Abstract|Mage_Core_Block_Text_List
     */
    public function getProductAdditionalInformationBlock()
    {
        return $this->getLayout()->getBlock('additional.product.info');
    }
}
