<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

/**
 * Payment configuration model
 *
 * Used for retrieving configuration data by payment models
 *
 * @phpstan-import-type MethodConfig from Mage_Payment_Helper_Data
 */
class Mage_Payment_Model_Config
{
    /** @var array<string, Mage_Payment_Model_Method_Abstract> */
    protected static array $_methods = [];

    /**
     * Retrieve active system payments
     *
     * @return array<string, Mage_Payment_Model_Method_Abstract>
     */
    public function getActiveMethods(Mage_Core_Model_Store|int|null $store = null): array
    {
        $methods = [];
        $config = Mage::getStoreConfig('payment', $store);
        foreach ($config as $code => $methodConfig) {
            if (Mage::getStoreConfigFlag('payment/' . $code . '/active', $store)) {
                $method = $this->_getMethod($code, $methodConfig);
                if ($method !== false && $method->getConfigData('active', $store)) {
                    $methods[$code] = $method;
                }
            }
        }
        return $methods;
    }

    /**
     * Retrieve all system payments
     *
     * @return array<string, Mage_Payment_Model_Method_Abstract>
     */
    public function getAllMethods(Mage_Core_Model_Store|int|null $store = null): array
    {
        $methods = [];
        $config = Mage::getStoreConfig('payment', $store);
        foreach ($config as $code => $methodConfig) {
            $data = $this->_getMethod($code, $methodConfig);
            if ($data !== false) {
                $methods[$code] = $data;
            }
        }
        return $methods;
    }

    /**
     * @param MethodConfig $config
     */
    protected function _getMethod(string $code, array $config, Mage_Core_Model_Store|int|null $store = null): Mage_Payment_Model_Method_Abstract|false
    {
        if (isset(self::$_methods[$code])) {
            return self::$_methods[$code];
        }
        if (empty($config['model'])) {
            return false;
        }
        $modelName = $config['model'];
        $method = Mage::getModel($modelName);
        if (!$method instanceof Mage_Payment_Model_Method_Abstract) {
            return false;
        }
        $method->setId($code)->setStore($store);
        self::$_methods[$code] = $method;
        return self::$_methods[$code];
    }

    /**
     * Retrieve array of credit card types
     *
     * @return array<string, string>
     */
    public function getCcTypes(): array
    {
        $_types = Mage::getConfig()->getNode('global/payment/cc/types')->asArray();

        uasort($_types, ['Mage_Payment_Model_Config', 'compareCcTypes']);

        $types = [];
        foreach ($_types as $data) {
            if (isset($data['code']) && isset($data['name'])) {
                $types[$data['code']] = $data['name'];
            }
        }
        return $types;
    }

    /**
     * Retrieve list of months translation
     *
     * @return array<int, string>
     */
    public function getMonths(): array
    {
        $data = Mage::app()->getLocale()->getTranslationList('month');
        $months = $data['format']['wide'] ?? $data;
        $result = [];
        foreach ($months as $key => $value) {
            $monthNum = ($key < 10) ? '0' . $key : $key;
            $result[$key] = $monthNum . ' - ' . $value;
        }
        return $result;
    }

    /**
     * Retrieve array of available years
     *
     * @return array<int, int>
     */
    public function getYears(): array
    {
        $years = [];
        $first = (int) date('Y');

        for ($index = 0; $index <= 10; $index++) {
            $year = $first + $index;
            $years[$year] = $year;
        }
        return $years;
    }

    /**
     * Statis Method for compare sort order of CC Types
     *
     * @param array<string, string> $a
     * @param array<string, string> $b
     */
    public static function compareCcTypes(array $a, array $b): int
    {
        $a['order'] ??= 0;

        $b['order'] ??= 0;
        if ($a['order'] == $b['order']) {
            return 0;
        }

        if ($a['order'] > $b['order']) {
            return 1;
        }
        return -1;
    }
}
