<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ItemOption from Mage_Catalog_Helper_Product_Configuration
 */
class Mage_Adminhtml_Block_Sales_Items_Column_Default extends Mage_Adminhtml_Block_Template
{
    public function getItem(): Mage_Sales_Model_Order_Item
    {
        if ($this->_getData('item') instanceof Mage_Sales_Model_Order_Item) {
            return $this->_getData('item');
        }
        return $this->_getData('item')->getOrderItem();
    }

    /**
     * @return list<ItemOption>
     */
    public function getOrderOptions(): array
    {
        $result = [];
        if ($options = $this->getItem()->getProductOptions()) {
            if (isset($options['options'])) {
                $result = array_merge($result, $options['options']);
            }
            $result = array_merge($result, $this->getItem()->getProductAdditionalOptions());
            if (!empty($options['attributes_info'])) {
                $result = array_merge($options['attributes_info'], $result);
            }
        }
        return $result;
    }

    /**
     * Return custom option html
     *
     * @param ItemOption $optionInfo
     * @return string|array<mixed>
     */
    public function getCustomizedOptionValue(array $optionInfo): array|string
    {
        // render customized option view
        $default = $optionInfo['value'];
        if (isset($optionInfo['option_type'])) {
            try {
                $group = Mage::getModel('catalog/product_option')->groupFactory($optionInfo['option_type']);
                return $group->getCustomizedView($optionInfo);
            } catch (Exception) {
                return $default;
            }
        }
        return $default;
    }

    public function getSku(): ?string
    {
        /*if ($this->getItem()->getProductType() == Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE) {
            return $this->getItem()->getProductOptionByCode('simple_sku');
        }*/
        return $this->getItem()->getSku();
    }
}
