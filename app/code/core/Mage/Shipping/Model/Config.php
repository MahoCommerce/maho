<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Shipping
 */

class Mage_Shipping_Model_Config extends \Maho\DataObject
{
    /**
     * Shipping origin settings
     */
    public const string XML_PATH_ORIGIN_COUNTRY_ID = 'shipping/origin/country_id';
    public const string XML_PATH_ORIGIN_REGION_ID  = 'shipping/origin/region_id';
    public const string XML_PATH_ORIGIN_CITY       = 'shipping/origin/city';
    public const string XML_PATH_ORIGIN_POSTCODE   = 'shipping/origin/postcode';

    /**
     * @var array<string, Mage_Shipping_Model_Carrier_Abstract>
     */
    protected static array $_carriers = [];

    /**
     * Return the carriers that are active in $store, keyed by the carrier code
     *
     * @return array<string, Mage_Shipping_Model_Carrier_Abstract>
     */
    public function getActiveCarriers(Mage_Core_Model_Store|int|string|null $store = null): array
    {
        $carriers = [];
        $config = Mage::getStoreConfig('carriers', $store);
        foreach ($config as $code => $carrierConfig) {
            if (Mage::getStoreConfigFlag('carriers/' . $code . '/active', $store)) {
                $carrierModel = $this->_getCarrier($code, $carrierConfig, $store);
                if ($carrierModel) {
                    $carriers[$code] = $carrierModel;
                }
            }
        }
        return $carriers;
    }

    /**
     * Retrieve all system carriers
     *
     * @return  Mage_Shipping_Model_Carrier_Abstract[]
     */
    public function getAllCarriers(Mage_Core_Model_Store|int|string|null $store = null): array
    {
        $carriers = [];
        $config = Mage::getStoreConfig('carriers', $store);
        foreach ($config as $code => $carrierConfig) {
            $model = $this->_getCarrier($code, $carrierConfig, $store);
            if ($model) {
                $carriers[$code] = $model;
            }
        }
        return $carriers;
    }

    /**
     * Retrieve carrier model instance by carrier code
     *
     * @param   string $carrierCode
     * @return  Mage_Usa_Model_Shipping_Carrier_Abstract|false
     */
    public function getCarrierInstance(?string $carrierCode, Mage_Core_Model_Store|int|string|null $store = null): \Mage_Shipping_Model_Carrier_Abstract|false
    {
        $carrierConfig =  Mage::getStoreConfig('carriers/' . $carrierCode, $store);
        if (!empty($carrierConfig)) {
            return $this->_getCarrier($carrierCode, $carrierConfig, $store);
        }
        return false;
    }

    /**
     * Get carrier model object
     *
     * @param array{model?: string, ...<string, string|array<string, string>>} $config The configuration of the carrier under carriers/$code
     */
    protected function _getCarrier(string $code, array $config, Mage_Core_Model_Store|int|string|null $store = null): Mage_Shipping_Model_Carrier_Abstract|false
    {
        if (!isset($config['model'])) {
            return false;
        }
        $modelName = $config['model'];
        $carrier = Mage::getModel($modelName);
        if (!$carrier instanceof Mage_Shipping_Model_Carrier_Abstract) {
            return false;
        }
        $carrier->setId($code)->setStore($store);
        self::$_carriers[$code] = $carrier;
        return self::$_carriers[$code];
    }
}
