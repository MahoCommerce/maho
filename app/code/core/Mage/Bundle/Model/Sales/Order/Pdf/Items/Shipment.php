<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

/**
 * @phpstan-import-type BundleOptionInfo from Mage_Bundle_Model_Sales_Order_Pdf_Items_Abstract
 */
class Mage_Bundle_Model_Sales_Order_Pdf_Items_Shipment extends Mage_Bundle_Model_Sales_Order_Pdf_Items_Abstract
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('sales/order/pdf/shipment/items/bundle.phtml');
    }

    /**
     * Get bundle children items for display in shipment
     *
     * @return list<Mage_Sales_Model_Order_Invoice_Item|Mage_Sales_Model_Order_Shipment_Item|Mage_Sales_Model_Order_Creditmemo_Item>
     */
    public function getBundleChildren(): array
    {
        $children = $this->getChilds($this->getItem());
        if (!$children) {
            return [];
        }

        $bundleChildren = [];
        foreach ($children as $child) {
            // For shipments, show items that are shipped separately
            if ($this->isShipmentSeparately($child)) {
                $bundleChildren[] = $child;
            }
        }

        return $bundleChildren;
    }

    /**
     * Get bundle options for display
     *
     * @param \Maho\DataObject $item
     * @return array<int, BundleOptionInfo> the bundle options of the order item by option ID
     */
    #[\Override]
    public function getBundleOptions($item = null): array
    {
        return parent::getBundleOptions($item ?? $this->getItem());
    }

    /**
     * Get formatted value HTML for bundle child item
     */
    #[\Override]
    public function getValueHtml(Mage_Sales_Model_Order_DocumentItemInterface $item): string
    {
        return parent::getValueHtml($item);
    }
}
