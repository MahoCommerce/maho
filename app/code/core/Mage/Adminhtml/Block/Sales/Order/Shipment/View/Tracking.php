<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_Shipment_View_Tracking extends Mage_Adminhtml_Block_Template
{
    /**
     * Prepares layout of block
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $onclick = "submitAndReloadArea(document.getElementById('shipment_tracking_info').parentNode, '" . $this->getSubmitUrl() . "')";
        $this->setChild(
            'save_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'   => Mage::helper('sales')->__('Add'),
                    'class'   => 'save',
                    'onclick' => $onclick,
                ]),
        );
        return $this;
    }

    /**
     * Retrieve shipment model instance
     *
     * @return Mage_Sales_Model_Order_Shipment
     */
    public function getShipment(): ?Mage_Sales_Model_Order_Shipment
    {
        return Mage::registry('current_shipment');
    }

    /**
     * Retrieve save url
     */
    public function getSubmitUrl(): string
    {
        return $this->getUrl('*/*/addTrack/', ['shipment_id' => $this->getShipment()->getId()]);
    }

    /**
     * Retrieve save button html
     */
    public function getSaveButtonHtml(): string
    {
        return $this->getChildHtml('save_button');
    }

    public function getRemoveUrl(Mage_Sales_Model_Order_Shipment_Track $track): string
    {
        return $this->getUrl('*/*/removeTrack/', [
            'shipment_id' => $this->getShipment()->getId(),
            'track_id' => $track->getId(),
        ]);
    }

    public function getTrackInfoUrl(Mage_Sales_Model_Order_Shipment_Track $track): string
    {
        return $this->getUrl('*/*/viewTrack/', [
            'shipment_id' => $this->getShipment()->getId(),
            'track_id' => $track->getId(),
        ]);
    }

    /**
     * Return the title of each carrier that has tracking, by carrier code
     *
     * @return array<string, string>
     */
    public function getCarriers(): array
    {
        $carriers = [];
        $carrierInstances = Mage::getSingleton('shipping/config')->getAllCarriers(
            $this->getShipment()->getStoreId(),
        );
        $carriers['custom'] = Mage::helper('sales')->__('Custom Value');
        foreach ($carrierInstances as $code => $carrier) {
            if ($carrier->isTrackingAvailable()) {
                $carriers[$code] = (string) $carrier->getConfigData('title');
            }
        }
        return $carriers;
    }

    /**
     * @return false|string
     */
    public function getCarrierTitle(?string $code): false|string
    {
        if ($carrier = Mage::getSingleton('shipping/config')->getCarrierInstance($code)) {
            return $carrier->getConfigData('title');
        }
        return Mage::helper('sales')->__('Custom Value');
    }
}
