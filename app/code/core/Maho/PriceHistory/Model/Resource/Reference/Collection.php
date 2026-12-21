<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Maho_PriceHistory_Model_Reference>
 */
class Maho_PriceHistory_Model_Resource_Reference_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    use Maho_PriceHistory_Model_Resource_ProductDataTrait;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/reference');
    }
}
