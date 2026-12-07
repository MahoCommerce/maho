<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

/**
 * Downloadable Sales Order Email items renderer
 *
 * @package    Mage_Downloadable
 */
class Mage_Downloadable_Block_Sales_Order_Email_Items_Order_Downloadable extends Mage_Sales_Block_Order_Email_Items_Order_Default
{
    protected ?Mage_Downloadable_Model_Link_Purchased $_purchased = null;

    public function getLinks(): Mage_Downloadable_Model_Link_Purchased
    {
        $this->_purchased = Mage::getModel('downloadable/link_purchased')
            ->load($this->getItem()->getOrder()->getId(), 'order_id');
        $purchasedLinks = Mage::getModel('downloadable/link_purchased_item')->getCollection()
            ->addFieldToFilter('order_item_id', $this->getItem()->getId());
        $this->_purchased->setPurchasedItems($purchasedLinks);

        return $this->_purchased;
    }

    public function getLinksTitle(): string
    {
        if ($this->_purchased->getLinkSectionTitle()) {
            return (string) $this->_purchased->getLinkSectionTitle();
        }
        return (string) Mage::getStoreConfig(Mage_Downloadable_Model_Link::XML_PATH_LINKS_TITLE);
    }

    /**
     * @param Mage_Downloadable_Model_Link_Purchased_Item $item
     */
    public function getPurchasedLinkUrl(?Mage_Downloadable_Model_Link_Purchased_Item $item): string
    {
        return $this->getUrl('downloadable/download/link', [
            'id'        => $item->getLinkHash(),
            '_store'    => $this->getOrder()->getStore(),
            '_secure'   => true,
        ]);
    }
}
