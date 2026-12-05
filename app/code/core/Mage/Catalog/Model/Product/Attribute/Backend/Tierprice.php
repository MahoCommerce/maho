<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @phpstan-import-type PriceRow from Mage_Catalog_Model_Product_Attribute_Backend_Groupprice_Abstract
 */
class Mage_Catalog_Model_Product_Attribute_Backend_Tierprice extends Mage_Catalog_Model_Product_Attribute_Backend_Groupprice_Abstract
{
    /**
     * Retrieve resource instance
     *
     * @return Mage_Catalog_Model_Resource_Product_Attribute_Backend_Tierprice
     */
    protected function _getResource()
    {
        return Mage::getResourceSingleton('catalog/product_attribute_backend_tierprice');
    }

    /**
     * Add price qty to unique fields
     *
     * @param PriceRow $objectArray
     * @return array<string, float> the fields other than website and customer group that make a price unique, by name
     */
    #[\Override]
    protected function _getAdditionalUniqueFields(array $objectArray): array
    {
        $uniqueFields = parent::_getAdditionalUniqueFields($objectArray);
        $uniqueFields['qty'] = (float) $objectArray['price_qty'];
        return $uniqueFields;
    }

    #[\Override]
    protected function _validatePriceRow(array $priceRow, Mage_Core_Exception_Input $errors): void
    {
        parent::_validatePriceRow($priceRow, $errors);
        if ((float) ($priceRow['price_qty'] ?? 0) <= 0) {
            $errors->addError($this->getAttribute()->getAttributeCode(), Mage::helper('catalog')->__('Quantity must be greater than 0'));
        }
    }

    /**
     * Error message when duplicates
     *
     * @return string
     */
    #[\Override]
    protected function _getDuplicateErrorMessage()
    {
        return Mage::helper('catalog')->__('Duplicate website tier price customer group and quantity.');
    }

    /**
     * Whether tier price value fixed or percent of original price
     *
     * @param Mage_Catalog_Model_Product_Type_Price $priceObject
     * @return bool
     */
    #[\Override]
    protected function _isPriceFixed($priceObject)
    {
        return $priceObject->isTierPriceFixed();
    }
}
