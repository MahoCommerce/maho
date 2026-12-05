<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

/**
 * @phpstan-import-type ProductIndex from Mage_CatalogSearch_Helper_Data
 */
class Mage_CatalogSearch_Model_Resource_Fulltext_Engine extends Mage_Core_Model_Resource_Db_Abstract
{
    /** Shadow table a staged rebuild writes to. Null means write in place. */
    protected ?string $_indexTable = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogsearch/fulltext', 'product_id');
    }

    /**
     * Direct writes at $table instead of the live index. Pass null to restore.
     */
    public function setIndexTable(?string $table): self
    {
        $this->_indexTable = $table;
        return $this;
    }

    /**
     * Where writes go. Reads always use getMainTable(), so a rebuild in progress
     * never affects what shoppers search.
     */
    public function getIndexTable(): string
    {
        return $this->_indexTable ?? $this->getMainTable();
    }

    /**
     * Whether a full rebuild may be staged and swapped in. Engines writing
     * somewhere other than a SQL table of ours override this to false.
     */
    public function allowShadowRebuild(): bool
    {
        return true;
    }

    /**
     * Add entity data to fulltext search table
     *
     * @param int $entityId
     * @param int $storeId
     * @param string $index
     * @param string $entity 'product'|'cms'
     * @return $this
     */
    public function saveEntityIndex($entityId, $storeId, $index, $entity = 'product')
    {
        $this->_getWriteAdapter()->insert($this->getIndexTable(), [
            'product_id'    => $entityId,
            'store_id'      => $storeId,
            'data_index'    => $index,
        ]);
        return $this;
    }

    /**
     * Multi add entities data to fulltext search table
     *
     * @param array<int, string> $entityIndexes the index text, by entity ID
     * @param string $entity 'product'|'cms'
     */
    public function saveEntityIndexes(int $storeId, array $entityIndexes, string $entity = 'product'): static
    {
        $data    = [];
        foreach ($entityIndexes as $entityId => $index) {
            $data[] = [
                'product_id'    => (int) $entityId,
                'store_id'      => $storeId,
                'data_index'    => $index,
            ];
        }

        if ($data) {
            $helper = Mage::getResourceHelper('catalogsearch');
            $helper->insertOnDuplicate($this->getIndexTable(), $data, ['data_index']);
        }

        return $this;
    }

    /**
     * Retrieve allowed visibility values for current engine
     *
     * @return list<int>
     */
    public function getAllowedVisibility(): array
    {
        return Mage_Catalog_Model_Product_Visibility::getVisibleInSearchIds();
    }

    /**
     * Define if current search engine supports advanced index
     *
     * @return bool
     */
    public function allowAdvancedIndex()
    {
        return false;
    }

    /**
     * Remove entity data from fulltext search table
     *
     * @param int|null $storeId
     * @param list<int>|null $entityId the entity IDs, or null for all entities
     * @param string $entity 'product'|'cms'
     * @return $this
     */
    public function cleanIndex($storeId = null, $entityId = null, $entity = 'product')
    {
        $where = [];

        if (!is_null($storeId)) {
            $where[] = $this->_getWriteAdapter()->quoteInto('store_id=?', $storeId);
        }
        if (!is_null($entityId)) {
            $where[] = $this->_getWriteAdapter()->quoteInto('product_id IN (?)', $entityId);
        }

        $this->_getWriteAdapter()->delete($this->getIndexTable(), $where);

        return $this;
    }

    /**
     * Prepare index array as a string glued by separator
     *
     * @param ProductIndex $index
     */
    public function prepareEntityIndex(array $index, string $separator = ' '): string
    {
        return Mage::helper('catalogsearch')->prepareIndexdata($index, $separator);
    }

    /**
     * Stub method for compatibility with other search engines
     */
    public function getResourceName(): ?string
    {
        return null;
    }

    /**
     * Retrieve fulltext search result data collection
     *
     * @return Mage_CatalogSearch_Model_Resource_Fulltext_Collection
     */
    public function getResultCollection()
    {
        return Mage::getResourceModel('catalogsearch/fulltext_collection');
    }

    /**
     * Retrieve advanced search result data collection
     *
     * @return Mage_CatalogSearch_Model_Resource_Advanced_Collection
     */
    public function getAdvancedResultCollection()
    {
        return Mage::getResourceModel('catalogsearch/advanced_collection');
    }

    /**
     * Define if Layered Navigation is allowed
     *
     * @return bool
     */
    public function isLeyeredNavigationAllowed()
    {
        return true;
    }

    /**
     * Define if engine is available
     *
     * @return bool
     */
    public function test()
    {
        return true;
    }
}
