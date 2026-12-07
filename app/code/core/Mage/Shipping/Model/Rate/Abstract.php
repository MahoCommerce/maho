<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Shipping
 */

declare(strict_types=1);

/**
 * Class Mage_Shipping_Model_Rate_Abstract
 *
 * @package    Mage_Shipping
 */
abstract class Mage_Shipping_Model_Rate_Abstract extends Mage_Core_Model_Abstract
{
    /**
     * @var array<string, Mage_Shipping_Model_Carrier_Abstract|false>
     */
    protected static array $_instances = [];

    /**
     * @return Mage_Shipping_Model_Carrier_Abstract
     */
    public function getCarrierInstance(): false|Mage_Shipping_Model_Carrier_Abstract
    {
        $code = $this->getCarrier();
        self::$_instances[$code] ??= Mage::getModel('shipping/config')->getCarrierInstance($code);
        return self::$_instances[$code];
    }

    public function getCarrier(): ?string
    {
        $value = $this->getData('carrier');
        return $value === null ? null : (string) $value;
    }

}
