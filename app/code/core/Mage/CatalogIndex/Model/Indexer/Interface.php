<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * Catalog indexer interface
 *
 * A row of a catalog index table, with these keys. The price indexers add customer_group_id, and the tier
 * price indexer adds qty.
 * - store_id: the store
 * - entity_id: the product ID
 * - attribute_id: the attribute ID
 * - value: the indexed value
 * @phpstan-type IndexRow array<string, int|float|string|null>
 */

interface Mage_CatalogIndex_Model_Indexer_Interface
{
    /**
     * Return the index rows of $object, or of its $attribute. The list is empty when the product has no data for
     * the index.
     *
     * @return list<IndexRow>
     */
    public function createIndexData(Mage_Catalog_Model_Product $object, ?Mage_Eav_Model_Entity_Attribute_Abstract $attribute = null): array;
}
