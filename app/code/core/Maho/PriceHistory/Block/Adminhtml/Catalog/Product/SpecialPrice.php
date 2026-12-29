<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The warning under the special price field, when the store will announce no reduction for the price that the admin types.
 */
class Maho_PriceHistory_Block_Adminhtml_Catalog_Product_SpecialPrice extends Mage_Adminhtml_Block_Template
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('pricehistory/product/special_price.phtml');
    }

    /**
     * The limit of each website that shows the prices of the history, for a reduction that starts now. A lower
     * special price gives a reduction.
     *
     * @return list<array{limit: float, message: string}>
     */
    public function getLimits(): array
    {
        $product = $this->getProduct();
        $helper = Mage::helper('pricehistory');
        $calculator = Mage::getSingleton('pricehistory/calculator');
        $utc = new DateTimeZone('UTC');
        $websiteIds = $helper->getOverrideWebsiteIds();
        if ($product->getStoreId()) {
            $websiteIds = array_intersect($websiteIds, [(int) $product->getStore()->getWebsiteId()]);
        }

        $limits = [];
        foreach ($websiteIds as $websiteId) {
            $website = Mage::app()->getWebsite($websiteId);
            $periodDays = $helper->getPeriodDays($websiteId);
            $from = new DateTimeImmutable("-{$periodDays} days", $utc);
            $series = [];
            foreach (Mage::getResourceSingleton('pricehistory/history')->getRows($websiteId, [(int) $product->getId()]) as $row) {
                $series[$row['customer_group_id']][] = $row;
            }
            // The groups can have different prices, so the lowest one is the safe limit
            $lowest = null;
            $isShort = false;
            foreach ($series as $rows) {
                $lowest = min(array_filter([$lowest, $calculator->getLowestPriceSince($rows, $from)], is_float(...)) ?: [null]);
                $isShort = $isShort || new DateTimeImmutable($rows[0]['recorded_at'], $utc) > $from;
            }
            if ($lowest === null) {
                continue;
            }
            // For all store views, the field has the default currency, and the history has the currency of the website
            $rate = $product->getStoreId() ? 1.0 : (Mage::helper('catalog')->getWebsitePriceRate($website->getDefaultStore()) ?: 1.0);
            $limits[] = $isShort && !$helper->useKnownHistory($websiteId)
                ? ['limit' => 0.0, 'message' => $this->__('%s: the store announces no reduction yet, because the price history is shorter than %d days.', $website->getName(), $periodDays)]
                : ['limit' => $lowest / $rate, 'message' => $this->__('%s: the store announces no reduction for this price, because the lowest price of the last %d days is %s. Enter a lower price.', $website->getName(), $periodDays, $website->getBaseCurrency()->formatTxt($lowest))];
        }
        return $limits;
    }
}
