<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

interface Mage_Catalog_Model_Resource_Product_Indexer_Price_Interface
{
    /**
     * Reindex temporary (price result data) for all products
     */
    public function reindexAll(): static;

    /**
     * Reindex temporary (price result data) for defined product(s)
     *
     * @param array<int> $entityIds the product IDs
     */
    public function reindexEntity(array $entityIds): static;

    /**
     * Register data required by product type process in event object
     */
    public function registerEvent(Mage_Index_Model_Event $event): void;

    /**
     * Set Product Type code
     *
     * @param string $typeCode
     * @return $this
     */
    public function setTypeId($typeCode): static;

    /**
     * Retrieve Product Type Code
     *
     * @return string
     */
    public function getTypeId();

    /**
     * Set Product Type Composite flag
     *
     * @param bool $flag
     * @return $this
     */
    public function setIsComposite($flag): static;

    /**
     * Check product type is composite
     *
     * @return bool
     */
    public function getIsComposite();
}
