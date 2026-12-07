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
 * @method Mage_Sales_Model_Resource_Order_Shipment_Track _getResource()
 * @method Mage_Sales_Model_Resource_Order_Shipment_Track getResource()
 * @method Mage_Sales_Model_Resource_Order_Shipment_Track_Collection getCollection()
 * @phpstan-import-type TrackingDetail from Mage_Shipping_Model_Info
 */
class Mage_Sales_Model_Order_Shipment_Track extends Mage_Sales_Model_Abstract
{
    public const string CUSTOM_CARRIER_CODE   = 'custom';
    protected ?Mage_Sales_Model_Order_Shipment $_shipment = null;

    #[\Override]
    protected string $_eventPrefix = 'sales_order_shipment_track';
    #[\Override]
    protected string $_eventObject = 'track';

    /**
     * Initialize resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/order_shipment_track');
    }

    /**
     * Init mapping array of short fields to
     * its full names
     */
    #[\Override]
    protected function _initOldFieldsMap(): void
    {
        $this->_oldFieldsMap = [
            'number' => 'track_number',
        ];
    }

    /**
     * Back compatibility with old versions.
     *
     * @return string
     */
    public function getNumber(): ?string
    {
        return $this->getData('track_number');
    }

    /**
     * Declare Shipment instance
     *
     * @return $this
     */
    public function setShipment(Mage_Sales_Model_Order_Shipment $shipment): static
    {
        $this->_shipment = $shipment;
        return $this;
    }

    /**
     * Retrieve Shipment instance
     *
     * @return Mage_Sales_Model_Order_Shipment
     */
    public function getShipment(): ?\Mage_Sales_Model_Order_Shipment
    {
        if (!($this->_shipment instanceof Mage_Sales_Model_Order_Shipment)) {
            $this->_shipment = Mage::getModel('sales/order_shipment')->load($this->getParentId());
        }

        return $this->_shipment;
    }

    public function isCustom(): bool
    {
        return $this->getCarrierCode() == self::CUSTOM_CARRIER_CODE;
    }

    /**
     * Retrieve hash code of current order
     */
    public function getProtectCode(): string
    {
        return (string) $this->getShipment()->getProtectCode();
    }

    /**
     * Return the tracking details that the carrier gives for this track. Return the title and the number when the
     * carrier does not exist, and a message when the carrier gives no details.
     *
     * @return TrackingDetail
     */
    public function getNumberDetail(): Mage_Shipping_Model_Tracking_Result_Abstract|array|string
    {
        $carrierInstance = Mage::getSingleton('shipping/config')->getCarrierInstance($this->getCarrierCode());
        if (!$carrierInstance) {
            $custom = [];
            $custom['title'] = $this->getTitle();
            $custom['number'] = $this->getTrackNumber();
            return $custom;
        }
        $carrierInstance->setStore($this->getStore());

        if (!$trackingInfo = $carrierInstance->getTrackingInfo($this->getNumber())) {
            return Mage::helper('sales')->__('No detail for number "%s"', $this->getNumber());
        }

        if ($trackingInfo instanceof \Maho\DataObject
            && !$trackingInfo->getUrl()
            && $url = $this->getTrackingUrl()
        ) {
            $trackingInfo->setUrl($url);
        }

        return $trackingInfo;
    }

    /**
     * Return the public tracking page of the carrier. Return null when the carrier has none.
     *
     * This method does not call the carrier API. Use it to render a message or a page.
     */
    public function getTrackingUrl(): ?string
    {
        $number = (string) $this->getNumber();
        if ($number === '') {
            return null;
        }

        $carrierInstance = Mage::getSingleton('shipping/config')->getCarrierInstance($this->getCarrierCode());
        if (!$carrierInstance) {
            return null;
        }

        $carrierInstance->setStore($this->getStore());

        return $carrierInstance->getTrackingUrl($number) ?: null;
    }

    /**
     * Get store object
     *
     * @return Mage_Core_Model_Store
     */
    #[\Override]
    public function getStore(): ?Mage_Core_Model_Store
    {
        if ($this->getShipment()) {
            return $this->getShipment()->getStore();
        }
        return Mage::app()->getStore();
    }

    /**
     * Get store id
     *
     * @return int
     */
    public function getStoreId(): ?int
    {
        return $this->getStore()->getId();
    }

    /**
     * @return $this
     * @throws Mage_Core_Exception_Input when the number or the carrier is empty
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        parent::_beforeSave();

        $this->setData('track_number', trim((string) $this->getTrackNumber()));
        $errors = new Mage_Core_Exception_Input();
        if ($this->getTrackNumber() === '') {
            $errors->addError('track_number', Mage::helper('sales')->__('Track number is required'));
        }
        if (trim((string) $this->getCarrierCode()) === '') {
            $errors->addError('carrier_code', Mage::helper('sales')->__('The carrier needs to be specified.'));
        }
        $errors->throwIfErrors();

        if (!$this->getParentId() && $this->getShipment()) {
            $this->setParentId($this->getShipment()->getId());
        }

        return $this;
    }

    public function getCarrierCode(): ?string
    {
        $value = $this->getData('carrier_code');
        return $value === null ? null : (string) $value;
    }

    public function setCarrierCode(?string $value): static
    {
        return $this->setData('carrier_code', $value);
    }

    public function getDescription(): ?string
    {
        $value = $this->getData('description');
        return $value === null ? null : (string) $value;
    }

    public function setDescription(?string $value): static
    {
        return $this->setData('description', $value);
    }

    public function setNumber(?string $value): static
    {
        return $this->setData('number', $value);
    }

    public function getOrderId(): ?int
    {
        $value = $this->getData('order_id');
        return $value === null ? null : (int) $value;
    }

    public function setOrderId(?int $value): static
    {
        return $this->setData('order_id', $value);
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

    public function getQty(): ?float
    {
        $value = $this->getData('qty');
        return $value === null ? null : (float) $value;
    }

    public function setQty(?float $value): static
    {
        return $this->setData('qty', $value);
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getTitle(): ?string
    {
        $value = $this->getData('title');
        return $value === null ? null : (string) $value;
    }

    public function setTitle(?string $value): static
    {
        return $this->setData('title', $value);
    }

    public function getTrackNumber(): ?string
    {
        $value = $this->getData('track_number');
        return $value === null ? null : (string) $value;
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

    public function getWeight(): ?float
    {
        $value = $this->getData('weight');
        return $value === null ? null : (float) $value;
    }

    public function setWeight(?float $value): static
    {
        return $this->setData('weight', $value);
    }

}
