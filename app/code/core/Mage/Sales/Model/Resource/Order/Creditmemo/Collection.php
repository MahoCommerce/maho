<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

/**
 * @extends Mage_Sales_Model_Resource_Order_Collection_Abstract<Mage_Sales_Model_Order_Creditmemo>
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Sales_Model_Resource_Order_Creditmemo_Collection extends Mage_Sales_Model_Resource_Order_Collection_Abstract
{
    /**
     * @var string
     */
    #[\Override]
    protected $_eventPrefix    = 'sales_order_creditmemo_collection';

    /**
     * @var string
     */
    #[\Override]
    protected $_eventObject    = 'order_creditmemo_collection';

    /**
     * Order field for setOrderFilter
     *
     * @var string
     */
    #[\Override]
    protected $_orderField     = 'order_id';

    #[\Override]
    protected function _construct()
    {
        $this->_init('sales/order_creditmemo');
    }

    /**
     * Used to emulate after load functionality for each item without loading them
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        $this->walk('afterLoad');
        return $this;
    }

    /**
     * Add filtration conditions
     *
     * @param array<string, int|string|SqlCondition|null>|null $filter
     */
    public function getFiltered(?array $filter = null): static
    {
        foreach ($filter ?? [] as $field => $value) {
            $this->addFieldToFilter($field, $value);
        }
        return $this;
    }
}
