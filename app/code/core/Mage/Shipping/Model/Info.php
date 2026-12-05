<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Shipping
 */

declare(strict_types=1);

/**
 * Class Mage_Shipping_Model_Info
 *
 * @package    Mage_Shipping
 * @phpstan-type TrackingDetail Mage_Shipping_Model_Tracking_Result_Abstract|array{title: ?string, number: ?string}|string
 */
class Mage_Shipping_Model_Info extends \Maho\DataObject
{
    /**
     * The details of each tracking number, keyed by the increment ID of the shipment
     *
     * @var array<int|string, list<TrackingDetail>>
     */
    protected array $_trackingInfo = [];

    /**
     * Generating tracking info
     */
    public function loadByHash(string $hash): static
    {
        /** @var Mage_Shipping_Helper_Data $helper */
        $helper = Mage::helper('shipping');
        $data = $helper->decodeTrackingHash($hash);
        if ($data !== null && $data['hash'] !== '') {
            $this->setData($data['key'], $data['id']);
            $this->setProtectCode($data['hash']);

            if ($this->getOrderId() > 0) {
                $this->getTrackingInfoByOrder();
            } elseif ($this->getShipId() > 0) {
                $this->getTrackingInfoByShip();
            } else {
                $this->getTrackingInfoByTrackId();
            }
        }
        return $this;
    }

    /**
     * Retrieve tracking info
     *
     * @return array<int|string, list<TrackingDetail>>
     */
    public function getTrackingInfo(): array
    {
        return $this->_trackingInfo;
    }

    /**
     * Instantiate order model
     *
     * @return Mage_Sales_Model_Order|bool
     */
    protected function _initOrder()
    {
        $order = Mage::getModel('sales/order')->load($this->getOrderId());

        if (!$order->getId() || !$this->isProtectCodeValid($order->getProtectCode())) {
            return false;
        }

        return $order;
    }

    /**
     * Instantiate ship model
     *
     * @return Mage_Sales_Model_Order_Shipment|bool
     */
    protected function _initShipment()
    {
        /** @var Mage_Sales_Model_Order_Shipment $model */
        $model = Mage::getModel('sales/order_shipment');
        $ship = $model->load($this->getShipId());
        if (!$ship->getEntityId() || !$this->isProtectCodeValid($ship->getProtectCode())) {
            return false;
        }

        return $ship;
    }

    /**
     * Compare the protect code of the request with $expected in constant time.
     */
    protected function isProtectCodeValid(?string $expected): bool
    {
        return hash_equals((string) $expected, (string) $this->getProtectCode());
    }

    /**
     * Retrieve all tracking by order id
     *
     * @return array<int|string, list<TrackingDetail>>
     */
    public function getTrackingInfoByOrder(): array
    {
        $shipTrack = [];
        $order = $this->_initOrder();
        if ($order) {
            $shipments = $order->getShipmentsCollection();
            /** @var Mage_Sales_Model_Order_Shipment $shipment */
            foreach ($shipments as $shipment) {
                $incrementId = $shipment->getIncrementId();
                $tracks = $shipment->getTracksCollection();

                $trackingInfos = [];
                foreach ($tracks as $track) {
                    $trackingInfos[] = $track->getNumberDetail();
                }
                $shipTrack[$incrementId] = $trackingInfos;
            }
        }
        $this->_trackingInfo = $shipTrack;
        return $this->_trackingInfo;
    }

    /**
     * Retrieve all tracking by ship id
     *
     * @return array<int|string, list<TrackingDetail>>
     */
    public function getTrackingInfoByShip(): array
    {
        $shipTrack = [];
        $shipment = $this->_initShipment();
        if ($shipment) {
            $incrementId = $shipment->getIncrementId();
            $tracks = $shipment->getTracksCollection();

            $trackingInfos = [];
            foreach ($tracks as $track) {
                $trackingInfos[] = $track->getNumberDetail();
            }
            $shipTrack[$incrementId] = $trackingInfos;
        }
        $this->_trackingInfo = $shipTrack;
        return $this->_trackingInfo;
    }

    /**
     * Retrieve tracking by tracking entity id
     *
     * @return array<int|string, list<TrackingDetail>>
     */
    public function getTrackingInfoByTrackId(): array
    {
        $track = Mage::getModel('sales/order_shipment_track')->load($this->getTrackId());
        if ($track->getId() && $this->isProtectCodeValid($track->getProtectCode())) {
            $this->_trackingInfo = [[$track->getNumberDetail()]];
        }
        return $this->_trackingInfo;
    }

    public function getOrderId(): ?int
    {
        $value = $this->getData('order_id');
        return $value === null ? null : (int) $value;
    }

    public function getProtectCode(): ?string
    {
        $value = $this->getData('protect_code');
        return $value === null ? null : (string) $value;
    }

    public function setProtectCode(?string $value): static
    {
        return $this->setData('protect_code', $value);
    }

    public function getShipId(): ?int
    {
        $value = $this->getData('ship_id');
        return $value === null ? null : (int) $value;
    }

    public function getTrackId(): ?int
    {
        $value = $this->getData('track_id');
        return $value === null ? null : (int) $value;
    }

}
