<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

class Mage_Customer_Helper_Address extends Mage_Core_Helper_Abstract
{
    /**
     * VAT Validation parameters XML paths
     */
    public const string XML_PATH_VIV_DISABLE_AUTO_ASSIGN_DEFAULT  = 'customer/create_account/viv_disable_auto_group_assign_default';
    public const string XML_PATH_VIV_ON_EACH_TRANSACTION          = 'customer/create_account/viv_on_each_transaction';
    public const string XML_PATH_VAT_VALIDATION_ENABLED           = 'customer/create_account/auto_group_assign';
    public const string XML_PATH_VIV_TAX_CALCULATION_ADDRESS_TYPE = 'customer/create_account/tax_calculation_address_type';
    public const string XML_PATH_VAT_FRONTEND_VISIBILITY          = 'customer/create_account/vat_frontend_visibility';

    #[\Override]
    protected $_moduleName = 'Mage_Customer';

    /**
     * Array of Customer Address Attributes
     *
     * @var array<string, Mage_Eav_Model_Entity_Attribute_Abstract>|null
     */
    protected ?array $_attributes = null;

    /**
     * Customer address config node per website
     *
     * @var array<int, array<string, string>>
     */
    protected array $_config = [];

    /**
     * Customer Number of Lines in a Street Address per website
     *
     * @var array<int, int>
     */
    protected array $_streetLines = [];

    /**
     * Addresses url
     */
    public function getBookUrl(): void {}

    public function getEditUrl(): void {}

    public function getDeleteUrl(): void {}

    public function getCreateUrl(): void {}

    /**
     * @param mixed $renderer
     * @return mixed
     */
    public function getRenderer($renderer)
    {
        if (is_string($renderer) && $className = Mage::getConfig()->getBlockClassName($renderer)) {
            return new $className();
        }
        return $renderer;
    }

    /**
     * Return customer address config value by key and store
     *
     * @param string $key
     * @param Mage_Core_Model_Store|int|string $store
     * @return string|null
     */
    public function getConfig($key, $store = null)
    {
        $websiteId = Mage::app()->getStore($store)->getWebsiteId();
        if (!isset($this->_config[$websiteId])) {
            $config = Mage::getStoreConfig('customer/address', $store);
            $this->_config[$websiteId] = is_array($config) ? array_filter($config, is_string(...)) : [];
        }
        return $this->_config[$websiteId][$key] ?? null;
    }

    /**
     * Return Number of Lines in a Street Address for store
     *
     * @param Mage_Core_Model_Store|int|string $store
     * @return int
     */
    public function getStreetLines($store = null)
    {
        $websiteId = Mage::app()->getStore($store)->getWebsiteId();
        if (!isset($this->_streetLines[$websiteId])) {
            /** @var Mage_Eav_Model_Attribute $attribute */
            $attribute = Mage::getSingleton('eav/config')->getAttribute('customer_address', 'street');
            $lines = (int) $attribute->getMultilineCount();
            if ($lines <= 0) {
                $lines = 2;
            }
            $this->_streetLines[$websiteId] = min(20, $lines);
        }

        return $this->_streetLines[$websiteId];
    }

    /**
     * @param string $code
     * @return string
     */
    public function getFormat($code)
    {
        $format = Mage::getSingleton('customer/address_config')->getFormatByCode($code);
        return $format->getRenderer() ? $format->getRenderer()->getFormat() : '';
    }

    /**
     * Determine if specified address config value can be shown
     *
     * @param string $key
     * @return bool
     */
    public function canShowConfig($key)
    {
        return (bool) $this->getConfig($key);
    }

    /**
     * Return array of Customer Address Attributes
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getAttributes(): array
    {
        if (is_null($this->_attributes)) {
            $this->_attributes = [];
            foreach (Mage::getSingleton('eav/config')->getEntityAttributeCodes('customer_address') as $attributeCode) {
                $this->_attributes[$attributeCode] = $this->_loadAttribute($attributeCode);
            }
        }
        return $this->_attributes;
    }

    /**
     * Return Customer Address Attribute
     */
    public function getAttribute(string $attributeCode): Mage_Eav_Model_Entity_Attribute_Abstract
    {
        return $this->_attributes[$attributeCode] ?? $this->_loadAttribute($attributeCode);
    }

    /**
     * Load the customer address attribute $attributeCode. The EAV config can return the generic
     * attribute class for it, not the customer attribute class. For a code that no attribute has,
     * the EAV config returns an empty attribute model. It returns false only for a null code.
     */
    protected function _loadAttribute(string $attributeCode): Mage_Eav_Model_Entity_Attribute_Abstract
    {
        $attribute = Mage::getSingleton('eav/config')->getAttribute('customer_address', $attributeCode);
        if ($attribute === false) {
            throw new \RuntimeException("Customer address attribute {$attributeCode} does not exist.");
        }
        return $attribute;
    }

    /**
     * Get string with frontend validation classes for attribute
     *
     * @param string $attributeCode
     * @return string
     */
    public function getAttributeValidationClass($attributeCode)
    {
        $classes = [];

        $attribute = $this->getAttribute($attributeCode);
        array_push($classes, ...explode(' ', $attribute->getFrontend()->getClass()));

        if (in_array($attributeCode, ['firstname', 'middlename', 'lastname', 'prefix', 'suffix', 'taxvat'])) {
            if (!$attribute->getIsVisible()) {
                $classes = []; // address attribute is not visible thus its validation rules are not applied
            }

            /** @var Mage_Customer_Model_Attribute $customerAttribute */
            $customerAttribute = Mage::getSingleton('eav/config')->getAttribute('customer', $attributeCode);
            if ($customerAttribute && $customerAttribute->getIsVisible()) {
                array_push($classes, ...explode(' ', $customerAttribute->getFrontend()->getClass()));
            }
        }

        return implode(' ', array_unique(array_filter($classes, boolval(...))));
    }

    /**
     * Convert streets array to new street lines count
     * Examples of use:
     *  $origStreets = ['street1', 'street2', 'street3', 'street4']
     *  $toCount = 3
     *  Result:
     *   ['street1 street2', 'street3', 'street4']
     *  $toCount = 2
     *  Result:
     *   ['street1 street2', 'street3 street4']
     *
     * @param list<string> $origStreets
     * @return list<string>
     */
    public function convertStreetLines(array $origStreets, int $toCount): array
    {
        $lines = [];
        if (!empty($origStreets) && $toCount > 0) {
            $countArgs = (int) floor(count($origStreets) / $toCount);
            $modulo = count($origStreets) % $toCount;
            $offset = 0;
            $neededLinesCount = 0;
            for ($i = 0; $i < $toCount; $i++) {
                $offset += $neededLinesCount;
                $neededLinesCount = $countArgs;
                if ($modulo > 0) {
                    ++$neededLinesCount;
                    --$modulo;
                }
                $values = array_slice($origStreets, $offset, $neededLinesCount);
                $lines[] = implode(' ', $values);
            }
        }

        return $lines;
    }

    /**
     * Check whether VAT ID validation is enabled
     *
     * @param Mage_Core_Model_Store|string|int $store
     * @return bool
     */
    public function isVatValidationEnabled($store = null)
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_VAT_VALIDATION_ENABLED, $store);
    }

    /**
     * Retrieve disable auto group assign default value
     *
     * @return bool
     */
    public function getDisableAutoGroupAssignDefaultValue()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_VIV_DISABLE_AUTO_ASSIGN_DEFAULT);
    }

    /**
     * Retrieve 'validate on each transaction' value
     *
     * @param Mage_Core_Model_Store|string|int $store
     * @return bool
     */
    public function getValidateOnEachTransaction($store = null)
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_VIV_ON_EACH_TRANSACTION, $store);
    }

    /**
     * Retrieve customer address type on which tax calculation must be based
     *
     * @param Mage_Core_Model_Store|string|int|null $store
     * @return string
     */
    public function getTaxCalculationAddressType($store = null)
    {
        return (string) Mage::getStoreConfig(self::XML_PATH_VIV_TAX_CALCULATION_ADDRESS_TYPE, $store);
    }

    /**
     * Check if VAT ID address attribute has to be shown on frontend (on Customer Address management forms)
     *
     * @return bool
     */
    public function isVatAttributeVisible()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_VAT_FRONTEND_VISIBILITY);
    }

    /**
     * Return the error message when $postcode does not match the postcode format of the country, or null.
     */
    public function getPostcodeFormatError(?string $countryId, ?string $postcode): ?string
    {
        $addressFormat = Mage::getSingleton('directory/addressFormat');
        if ($addressFormat->isValidPostcode($countryId, $postcode)) {
            return null;
        }

        return $this->__(
            'Please enter a valid postcode for %s (example: %s).',
            Mage::getModel('directory/country')->loadByCode((string) $countryId)->getName(),
            $addressFormat->getPostcodeExample((string) $countryId),
        );
    }
}
