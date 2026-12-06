<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Sales_Model_Resource_Collection_Abstract<Mage_Sales_Model_Order_Invoice_Item>
 */
class Mage_Sales_Model_Resource_Order_Invoice_Item_Collection extends Mage_Sales_Model_Resource_Collection_Abstract
{
    /**
     * @var string
     */
    #[\Override]
    protected $_eventPrefix    = 'sales_order_invoice_item_collection';

    /**
     * @var string
     */
    #[\Override]
    protected $_eventObject    = 'order_invoice_item_collection';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/order_invoice_item');
    }

    /**
     * Set invoice filter
     *
     * @return $this
     */
    public function setInvoiceFilter(int $invoiceId): static
    {
        $this->addFieldToFilter('parent_id', $invoiceId);
        return $this;
    }
}
