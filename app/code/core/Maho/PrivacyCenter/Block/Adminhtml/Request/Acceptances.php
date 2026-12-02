<?php

/**
 * The last acceptances of terms and conditions, below the grid of the privacy requests.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

class Maho_PrivacyCenter_Block_Adminhtml_Request_Acceptances extends Mage_Adminhtml_Block_Template
{
    public const int LIMIT = 10;

    #[\Override]
    protected $_template = 'privacycenter/request/acceptances.phtml';

    public function getAcceptances(): Mage_Checkout_Model_Resource_Agreement_Acceptance_Collection
    {
        $collection = Mage::getService('checkout/agreement')->getAcceptanceCollection()->setPageSize(self::LIMIT);
        $collection->getSelect()->joinLeft(
            ['o' => $collection->getTable('sales/order')],
            'o.entity_id = main_table.order_id',
            ['order_increment_id' => 'increment_id'],
        );
        return $collection;
    }

    public function getCustomerUrl(Mage_Checkout_Model_Agreement_Acceptance $acceptance): ?string
    {
        if (!$acceptance->getCustomerId() || !Mage::getSingleton('admin/session')->isAllowed('customer/manage')) {
            return null;
        }
        return $this->getUrl('*/customer/edit', ['id' => $acceptance->getCustomerId()]);
    }

    public function getOrderUrl(Mage_Checkout_Model_Agreement_Acceptance $acceptance): ?string
    {
        if (!$acceptance->getOrderId() || !Mage::getSingleton('admin/session')->isAllowed('sales/order/actions/view')) {
            return null;
        }
        return $this->getUrl('*/sales_order/view', ['order_id' => $acceptance->getOrderId()]);
    }

    public function formatDateTime(?string $utc): string
    {
        return $utc ? Mage::helper('core')->formatDate($utc, Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM, true) : '';
    }
}
