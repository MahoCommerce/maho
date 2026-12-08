<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Sales_Model_Resource_Order_Collection_Abstract<Mage_Sales_Model_Order_Status_History>
 */
class Mage_Sales_Model_Resource_Order_Status_History_Collection extends Mage_Sales_Model_Resource_Order_Collection_Abstract
{
    #[\Override]
    protected string $_eventPrefix    = 'sales_order_status_history_collection';

    #[\Override]
    protected string $_eventObject    = 'order_status_history_collection';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/order_status_history');
    }

    /**
     * Get history object collection for specified instance (order, shipment, invoice or credit memo)
     * Parameter instance may be one of the following types: Mage_Sales_Model_Order,
     * Mage_Sales_Model_Order_Creditmemo, Mage_Sales_Model_Order_Invoice, Mage_Sales_Model_Order_Shipment
     */
    public function getUnnotifiedForInstance(\Mage_Sales_Model_Order_Creditmemo|\Mage_Sales_Model_Order_Invoice|\Mage_Sales_Model_Order|\Mage_Sales_Model_Order_Shipment $instance, string $historyEntityName = Mage_Sales_Model_Order::HISTORY_ENTITY_NAME): ?\Mage_Sales_Model_Order_Status_History
    {
        if (!$instance instanceof Mage_Sales_Model_Order) {
            $instance = $instance->getOrder();
        }
        $this->setOrderFilter($instance)->setOrder('created_at', 'desc')
            ->addFieldToFilter('entity_name', $historyEntityName)
            ->addFieldToFilter('is_customer_notified', 0)->setPageSize(1);
        foreach ($this as $historyItem) {
            return $historyItem;
        }
        return null;
    }
}
