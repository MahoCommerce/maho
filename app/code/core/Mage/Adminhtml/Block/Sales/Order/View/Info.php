<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_View_Info extends Mage_Adminhtml_Block_Sales_Order_Abstract
{
    /**
     * Retrieve required options from parent
     */
    #[\Override]
    protected function _beforeToHtml()
    {
        if (!$this->getParentBlock()) {
            Mage::throwException(Mage::helper('adminhtml')->__('Invalid parent block for this block.'));
        }
        $this->setOrder($this->getParentBlock()->getOrder());

        foreach ($this->getParentBlock()->getOrderInfoData() as $k => $v) {
            $this->setDataUsingMethod($k, $v);
        }

        return parent::_beforeToHtml();
    }

    public function getOrderStoreName(): ?string
    {
        if ($this->getOrder()) {
            $storeId = $this->getOrder()->getStoreId();
            if (is_null($storeId)) {
                $deleted = Mage::helper('adminhtml')->__(' [deleted]');
                return nl2br((string) $this->escapeHtml((string) $this->getOrder()->getStoreName())) . $deleted;
            }
            $store = Mage::app()->getStore($storeId);
            $name = [
                $store->getWebsite()->getName(),
                $store->getGroup()->getName(),
                $store->getName(),
            ];
            return implode('<br>', array_map($this->escapeHtml(...), $name));
        }
        return null;
    }

    public function getCustomerGroupName(): ?string
    {
        if ($this->getOrder()) {
            return Mage::getModel('customer/group')->load((int) $this->getOrder()->getCustomerGroupId())->getCode();
        }
        return null;
    }

    public function getCustomerViewUrl(): string|false
    {
        if (!Mage::getSingleton('admin/session')->isAllowed('customer/manage')) {
            return false;
        }
        if ($this->getOrder()->getCustomerIsGuest() || !$this->getOrder()->getCustomerId()) {
            return false;
        }
        return $this->getUrl('*/customer/edit', ['id' => $this->getOrder()->getCustomerId()]);
    }

    public function getViewUrl(int $orderId): string
    {
        return $this->getUrl('*/sales_order/view', ['order_id' => $orderId]);
    }

    /**
     * Find sort order for account data
     * Sort Order used as array key
     *
     * @param array<int, array{label: ?string, value: ?string}> $data the account fields that have a place, by sort order
     */
    protected function _prepareAccountDataSortOrder(array $data, int $sortOrder): int
    {
        if (isset($data[$sortOrder])) {
            return $this->_prepareAccountDataSortOrder($data, $sortOrder + 1);
        }
        return $sortOrder;
    }

    /**
     * Return array of additional account data
     * Value is option style array
     *
     * @return array<int, array{label: ?string, value: ?string}> the label and the value of each account field, by sort order
     */
    public function getCustomerAccountData(): array
    {
        $accountData = [];

        /** @var Mage_Eav_Model_Config $config */
        $config     = Mage::getSingleton('eav/config');
        $entityType = 'customer';
        $customer   = Mage::getModel('customer/customer');
        $order = $this->getOrder();
        foreach (Mage::getSingleton('sales/observer_customerAttributes')->getDisplayValues($order, false) as $row) {
            $attribute = $config->getAttribute($entityType, $row['code']);
            $sortOrder = $this->_prepareAccountDataSortOrder($accountData, (int) $attribute->getSortOrder() + 200);
            $accountData[$sortOrder] = [
                'label' => $this->escapeHtml($row['label']),
                'value' => $this->escapeHtml($row['value']),
            ];
        }
        foreach ($config->getEntityAttributeCodes($entityType) as $attributeCode) {
            /** @var Mage_Customer_Model_Attribute $attribute */
            $attribute = $config->getAttribute($entityType, $attributeCode);
            // The rows above show the user-defined attributes, with the labels that the customer saw
            if (!$attribute->getIsVisible() || $attribute->getIsSystem() || $attribute->getIsUserDefined()) {
                continue;
            }
            $orderKey   = sprintf('customer_%s', $attribute->getAttributeCode());
            $orderValue = $this->getOrder()->getData($orderKey);
            if ($orderValue != '') {
                $customer->setData($attribute->getAttributeCode(), $orderValue);
                $dataModel  = Mage_Customer_Model_Attribute_Data::factory($attribute, $customer);
                $value      = $dataModel->outputValue(Mage_Customer_Model_Attribute_Data::OUTPUT_FORMAT_HTML);
                $sortOrder  = (int) $attribute->getSortOrder();
                $sortOrder  = $this->_prepareAccountDataSortOrder($accountData, $sortOrder);
                $accountData[$sortOrder] = [
                    'label' => $this->escapeHtml($attribute->getFrontendLabel()),
                    'value' => $this->escapeHtml($value, ['br']),
                ];
            }
        }

        ksort($accountData, SORT_NUMERIC);

        return $accountData;
    }

    /**
     * Get link to edit order address page
     *
     * @param Mage_Sales_Model_Order_Address $address
     * @param string $label
     * @return string
     */
    public function getAddressEditLink($address, $label = '')
    {
        if (!$this->canEditOrder()) {
            return '';
        }

        if (empty($label)) {
            $label = $this->__('Edit');
        }
        $url = $this->getUrl('*/sales_order/address', ['address_id' => $address->getId()]);
        return '<button type="button" class="scalable" onclick="setLocation(\'' . $url . '\')">' . $this->escapeHtml($label) . '</button>';
    }

    /**
     * Return true when the admin has the Edit permission of the order actions.
     */
    public function canEditOrder(): bool
    {
        return Mage::getSingleton('admin/session')->isAllowed('sales/order/actions/edit');
    }

    /**
     * Whether Customer IP address should be displayed on sales documents
     * @return bool
     */
    public function shouldDisplayCustomerIp()
    {
        return !Mage::getStoreConfigFlag('sales/general/hide_customer_ip', $this->getOrder()->getStoreId());
    }
}
