<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The key of a row is (product_id, website_id, customer_group_id). The recorder writes the rows in bulk, so a
 * model reads a row and never saves it.
 */
class Maho_PriceHistory_Model_Resource_Reference extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/reference', 'product_id');
    }
}
