<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Resource_Product_Indexer_Eav extends Mage_Catalog_Model_Resource_Product_Indexer_Abstract
{
    /**
     * EAV Indexers by type
     *
     * @var array<string, Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract>|null
     */
    protected ?array $_types = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_index_eav', 'entity_id');
    }

    /**
     * Retrieve array of EAV type indexers
     *
     * @return array<string, Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract>
     */
    public function getIndexers(): array
    {
        $this->_types ??= [
            'source'    => Mage::getResourceModel('catalog/product_indexer_eav_source'),
            'decimal'   => Mage::getResourceModel('catalog/product_indexer_eav_decimal'),
        ];

        return $this->_types;
    }

    /**
     * Retrieve indexer instance by type
     *
     * @param string|array<int<0, max>|string, bool|int|list<int|string>|string|null>|bool|int|null $type
     */
    public function getIndexer(string|array|bool|int|null $type): Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract
    {
        $indexers = $this->getIndexers();
        if (!isset($indexers[$type])) {
            Mage::throwException(Mage::helper('catalog')->__('Unknown EAV indexer type "%s".', $type));
        }
        return $indexers[$type];
    }

    /**
     * Process product save.
     * Method is responsible for index support
     * when product was saved and assigned categories was changed.
     *
     * @return $this
     */
    public function catalogProductSave(Mage_Index_Model_Event $event): static
    {
        $productId = (int) $event->getEntityPk();
        $data = $event->getNewData();

        /**
         * Check if filterable attribute values were updated
         */
        if (!isset($data['reindex_eav'])) {
            return $this;
        }

        foreach ($this->getIndexers() as $indexer) {
            /** @var Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract $indexer */
            $indexer->reindexEntities([$productId]);
        }

        return $this;
    }

    /**
     * Process Product Delete
     *
     * @return $this
     */
    public function catalogProductDelete(Mage_Index_Model_Event $event): static
    {
        $data = $event->getNewData();
        if (empty($data['reindex_eav_parent_ids'])) {
            return $this;
        }

        foreach ($this->getIndexers() as $indexer) {
            /** @var Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract $indexer */
            $indexer->reindexEntities(array_map(intval(...), $data['reindex_eav_parent_ids']));
        }

        return $this;
    }

    /**
     * Process Product Mass Update
     *
     * @return $this
     */
    public function catalogProductMassAction(Mage_Index_Model_Event $event): static
    {
        $data = $event->getNewData();
        if (empty($data['reindex_eav_product_ids'])) {
            return $this;
        }

        $this->reindexEntities(array_map(intval(...), $data['reindex_eav_product_ids']));
        return $this;
    }

    /**
     * Rebuild the EAV index rows of $productIds and of their parents
     *
     * @param array<int> $productIds
     */
    public function reindexEntities(array $productIds): static
    {
        foreach ($this->getIndexers() as $indexer) {
            /** @var Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract $indexer */
            $indexer->reindexEntities($productIds);
        }

        return $this;
    }

    /**
     * Process Catalog Eav Attribute Save
     *
     * @return $this
     */
    public function catalogEavAttributeSave(Mage_Index_Model_Event $event): static
    {
        $data = $event->getNewData();
        if (empty($data['reindex_attribute'])) {
            return $this;
        }

        $indexer = $this->getIndexer($data['attribute_index_type']);

        $indexer->reindexAttribute($event->getEntityPk(), !empty($data['is_indexable']));

        return $this;
    }

    /**
     * Rebuild all index data
     *
     * @return $this
     */
    #[\Override]
    public function reindexAll(): static
    {
        $this->useIdxTable(true);
        foreach ($this->getIndexers() as $indexer) {
            /** @var Mage_Catalog_Model_Resource_Product_Indexer_Eav_Abstract $indexer */
            $indexer->reindexAll();
        }

        return $this;
    }

    /**
     * Retrieve temporary source index table name
     *
     * @return string
     */
    #[\Override]
    public function getIdxTable(?string $table = null)
    {
        if ($this->useIdxTable()) {
            return $this->getTable('catalog/product_eav_indexer_idx');
        }
        return $this->getTable('catalog/product_eav_indexer_tmp');
    }
}
