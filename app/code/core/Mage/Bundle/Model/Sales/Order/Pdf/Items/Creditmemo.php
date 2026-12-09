<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

/**
 * @phpstan-import-type BundleOptionInfo from Mage_Bundle_Model_Sales_Order_Pdf_Items_Abstract
 */
class Mage_Bundle_Model_Sales_Order_Pdf_Items_Creditmemo extends Mage_Bundle_Model_Sales_Order_Pdf_Items_Abstract
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('sales/order/pdf/creditmemo/items/bundle.phtml');
    }

    /**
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
            if (!$this->isShipmentSeparately($child) || !$this->isChildCalculated($child)) {
                $bundleChildren[] = $child;
            }
        }

        return $bundleChildren;
    }

    #[\Override]
    public function canShowPriceInfo(Mage_Sales_Model_Order_DocumentItemInterface $item): bool
    {
        return parent::canShowPriceInfo($item);
    }

    #[\Override]
    public function getValueHtml(Mage_Sales_Model_Order_DocumentItemInterface $item): string
    {
        return parent::getValueHtml($item);
    }
}
