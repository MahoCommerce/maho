<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

interface Mage_Catalog_Model_Product_Condition_Interface
{
    /**
     * @return $this
     */
    public function applyToCollection(Mage_Catalog_Model_Resource_Product_Collection $collection): static;

    /**
     * @param Maho\Db\Adapter\AdapterInterface $dbAdapter
     */
    public function getIdsSelect(\Maho\Db\Adapter\AdapterInterface|false $dbAdapter): string|Maho\Db\Select;
}
