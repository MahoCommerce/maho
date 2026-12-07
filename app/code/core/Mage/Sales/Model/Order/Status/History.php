<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * Order status history comments
 *
 * @method Mage_Sales_Model_Resource_Order_Status_History _getResource()
 * @method Mage_Sales_Model_Resource_Order_Status_History getResource()
 */
class Mage_Sales_Model_Order_Status_History extends Mage_Sales_Model_Abstract
{
    public const int CUSTOMER_NOTIFICATION_NOT_APPLICABLE = 2;

    /**
     * Order instance
     */
    protected ?Mage_Sales_Model_Order $_order = null;

    #[\Override]
    protected string $_eventPrefix = 'sales_order_status_history';
    #[\Override]
    protected string $_eventObject = 'status_history';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/order_status_history');
    }

    /**
     * Set order object
     *
     * @return  $this
     */
    public function setOrder(Mage_Sales_Model_Order $order): static
    {
        $this->_order = $order;
        return $this;
    }

    /**
     * Get store id
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getStoreId(): int
    {
        return $this->getStore()->getStoreId();
    }

    /**
     * Notification flag
     *
     * @param bool|int|null $flag OPTIONAL (notification is not applicable by default)
     * @return $this
     */
    public function setIsCustomerNotified(bool|int|null $flag = null): static
    {
        $flag ??= self::CUSTOMER_NOTIFICATION_NOT_APPLICABLE;

        return $this->setData('is_customer_notified', $flag);
    }

    /**
     * Customer Notification Applicable check method
     */
    public function isCustomerNotificationNotApplicable(): bool
    {
        return $this->getIsCustomerNotified() == self::CUSTOMER_NOTIFICATION_NOT_APPLICABLE;
    }

    /**
     * Retrieve order instance
     *
     * @return Mage_Sales_Model_Order
     */
    public function getOrder(): ?Mage_Sales_Model_Order
    {
        return $this->_order;
    }

    /**
     * Retrieve status label
     */
    public function getStatusLabel(): string
    {
        if ($this->getOrder()) {
            return $this->getOrder()->getConfig()->getStatusLabel($this->getStatus());
        }
        return '';
    }

    /**
     * Get store object
     *
     * @return Mage_Core_Model_Store
     * @throws Mage_Core_Model_Store_Exception
     */
    #[\Override]
    public function getStore(): ?Mage_Core_Model_Store
    {
        if ($this->getOrder()) {
            return $this->getOrder()->getStore();
        }
        return Mage::app()->getStore();
    }

    /**
     * Set order again if required
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();

        if (!$this->getParentId() && $this->getOrder()) {
            $this->setParentId($this->getOrder()->getId());
        }

        return $this;
    }

    public function getComment(): ?string
    {
        $value = $this->getData('comment');
        return $value === null ? null : (string) $value;
    }

    public function setComment(?string $value): static
    {
        return $this->setData('comment', $value);
    }

    public function setEntityName(?string $value): static
    {
        return $this->setData('entity_name', $value);
    }

    public function getIsCustomerNotified(): ?int
    {
        $value = $this->getData('is_customer_notified');
        return $value === null ? null : (int) $value;
    }

    public function getIsVisibleOnFront(): ?bool
    {
        $value = $this->getData('is_visible_on_front');
        return $value === null ? null : (bool) $value;
    }

    public function setIsVisibleOnFront(?bool $value = true): static
    {
        return $this->setData('is_visible_on_front', $value);
    }

    public function getParentId(): ?int
    {
        $value = $this->getData('parent_id');
        return $value === null ? null : (int) $value;
    }

    public function setParentId(?int $value): static
    {
        return $this->setData('parent_id', $value);
    }

    public function getStatus(): ?string
    {
        $value = $this->getData('status');
        return $value === null ? null : (string) $value;
    }

    public function setStatus(?string $value): static
    {
        return $this->setData('status', $value);
    }

}
