<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Record the current prices, then compute every reference price again from the price history. The recorder keeps
 * the rows up to date, so this indexer is for a change of the settings, such as the period or the customer groups.
 */
class Maho_PriceHistory_Model_Indexer_Reference extends Mage_Index_Model_Indexer_Abstract
{
    #[\Override]
    public function getName(): string
    {
        return Mage::helper('pricehistory')->__('Reference Prices');
    }

    #[\Override]
    public function getDescription(): string
    {
        return Mage::helper('pricehistory')->__('Compute the lowest price of the period before each reduction');
    }

    #[\Override]
    public function reindexAll(): void
    {
        $recorder = Mage::getSingleton('pricehistory/recorder');
        $recorder->record();
        $recorder->rebuild();
    }

    #[\Override]
    protected function _registerEvent(Mage_Index_Model_Event $event): void {}

    #[\Override]
    protected function _processEvent(Mage_Index_Model_Event $event): void {}
}
