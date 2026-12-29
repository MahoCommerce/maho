<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Checkout_Model_Api_Resource extends Mage_Api_Model_Resource_Abstract
{
    /**
     * Attributes map array per entity type
     */
    protected array $_attributesMap = [
        'global' => [],
    ];

    /**
     * Default ignored attribute codes per entity type
     */
    protected array $_ignoredAttributeCodes = [
        'global'    =>  ['entity_id', 'attribute_set_id', 'entity_type_id'],
    ];

    /**
     * Field name in session for saving store id
     */
    protected string $_storeIdSessionField   = 'store_id';

    /**
     * Check if quote already exist with provided quoteId for creating
     */
    protected function _isQuoteExist(int $quoteId): bool
    {
        if (empty($quoteId)) {
            return false;
        }

        try {
            $quote = $this->_getQuote($quoteId);
        } catch (Mage_Api_Exception) {
            return false;
        }

        if (!is_null($quote->getId())) {
            $this->_fault('quote_already_exist');
        }

        return false;
    }

    /**
     * Retrieves store id from store code, if no store id specified,
     * it uses set session or admin store
     */
    protected function _getStoreId(string|int|null $store = null): int
    {
        $store ??= $this->_getSession()->hasData($this->_storeIdSessionField)
                    ? $this->_getSession()->getData($this->_storeIdSessionField) : 0;

        try {
            $storeId = Mage::app()->getStore($store)->getId();
        } catch (Mage_Core_Model_Store_Exception) {
            $this->_fault('store_not_exists');
        }

        return $storeId;
    }

    /**
     * Retrieves quote by quote identifier and store code or by quote identifier
     *
     * @param int $quoteId
     * @param string|int $store
     */
    protected function _getQuote(mixed $quoteId, mixed $store = null): Mage_Sales_Model_Quote
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = Mage::getModel('sales/quote');

        if (!(is_string($store) || is_int($store))) {
            $quote->loadByIdWithoutStore($quoteId);
        } else {
            $storeId = $this->_getStoreId($store);

            $quote->setStoreId($storeId)
                ->load($quoteId);
        }
        if (is_null($quote->getId())) {
            $this->_fault('quote_not_exists');
        }

        // A cart of this API is not active, so a merchant who disables a product does not mark it for a new calculation.
        // Do not save here: the ID can be the cart of an open admin order, which keeps the product
        if ($quote->removeDisabledItems()) {
            Mage::getService('checkout/cart')->inQuoteStoreScope($quote, fn(): Mage_Sales_Model_Quote => $quote->collectTotals());
        }

        // The load can collect the totals after a price change, and the call can then change the cart
        return $quote->resetCollectedTotals();
    }

    /**
     * Get store identifier by quote identifier
     */
    protected function _getStoreIdFromQuote(int $quoteId): int
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = Mage::getModel('sales/quote')
                ->loadByIdWithoutStore($quoteId);

        return $quote->getStoreId();
    }

    /**
     * Update attributes for entity
     */
    protected function _updateAttributes(array $data, Mage_Core_Model_Abstract $object, string $type, ?array $attributes = null): static
    {
        foreach ($data as $attribute => $value) {
            if ($this->_isAllowedAttribute($attribute, $type, $attributes)) {
                $object->setData($attribute, $value);
            }
        }

        return $this;
    }

    /**
     * Retrieve entity attributes values
     *
     * @param Mage_Core_Model_Abstract $object
     */
    protected function _getAttributes(mixed $object, string $type, ?array $attributes = null): array
    {
        $result = [];

        if (!is_object($object)) {
            return $result;
        }

        foreach ($object->getData() as $attribute => $value) {
            if (is_object($value)) {
                continue;
            }

            if ($this->_isAllowedAttribute($attribute, $type, $attributes)) {
                $result[$attribute] = $value;
            }
        }

        foreach ($this->_attributesMap['global'] as $alias => $attributeCode) {
            $result[$alias] = $object->getData($attributeCode);
        }

        if (isset($this->_attributesMap[$type])) {
            foreach ($this->_attributesMap[$type] as $alias => $attributeCode) {
                $result[$alias] = $object->getData($attributeCode);
            }
        }

        return $this->_removeSecrets($result);
    }

    /**
     * Check is attribute allowed to usage
     */
    protected function _isAllowedAttribute(string $attributeCode, string $type, ?array $attributes = null): bool
    {
        if (!empty($attributes)
            && !(in_array($attributeCode, $attributes))
        ) {
            return false;
        }

        if (in_array($attributeCode, $this->_ignoredAttributeCodes['global'])) {
            return false;
        }

        if (isset($this->_ignoredAttributeCodes[$type])
            && in_array($attributeCode, $this->_ignoredAttributeCodes[$type])
        ) {
            return false;
        }

        return true;
    }
}
