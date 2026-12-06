<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Downloadable_Model_Link_Purchased_Item>
 */
class Mage_Downloadable_Model_Resource_Link_Purchased_Item_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Init resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('downloadable/link_purchased_item');
    }
}
