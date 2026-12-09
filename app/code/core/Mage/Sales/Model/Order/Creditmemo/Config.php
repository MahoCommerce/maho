<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Sales_Model_Order_Total_Config_Base<Mage_Sales_Model_Order_Creditmemo_Total_Abstract>
 */
class Mage_Sales_Model_Order_Creditmemo_Config extends Mage_Sales_Model_Order_Total_Config_Base
{
    /**
     * Cache key for collectors
     */
    #[\Override]
    protected ?string $_collectorsCacheKey = 'sorted_order_creditmemo_collectors';

    #[\Override]
    protected string $_totalModelClass = Mage_Sales_Model_Order_Creditmemo_Total_Abstract::class;

    public function __construct()
    {
        parent::__construct(Mage::getConfig()->getNode('global/sales/order_creditmemo'));
    }
}
