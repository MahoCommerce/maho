<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * One item of a layered navigation filter, with these keys.
 * - label: the label of the item
 * - value: the value that the item filters on
 * - count: the number of products that have the value
 * - is_selected: whether the item is one of the applied values
 * - position: the position of the option in the attribute
 * @phpstan-type FilterItemData array{label: ?string, value: DbValue, count: DbValue, is_selected?: bool, position?: int}
 * The data that the layered navigation keeps in the aggregation table: the attribute set IDs of the products,
 * or the items of a filter.
 * @phpstan-type AggregatedData list<DbValue>|list<FilterItemData>
 */
class Mage_CatalogIndex_Model_Resource_Aggregation extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Table name of catalogindex/aggregation_tag table
     */
    protected ?string $_tagTable = null;

    /**
     * Table name of catalogindex/aggregation_to_tag table
     */
    protected ?string $_toTagTable = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogindex/aggregation', 'aggregation_id');
        $this->_tagTable    = $this->getTable('catalogindex/aggregation_tag');
        $this->_toTagTable  = $this->getTable('catalogindex/aggregation_to_tag');
    }

    /**
     * Get aggregated cache data by data key and store
     *
     * @return AggregatedData
     */
    public function getCacheData(string $key, ?int $storeId): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from(['a' => $this->getMainTable()], 'data')
            ->where('a.store_id=?', $storeId)
            ->where('a.key=?', $key);
        $data = $this->_getReadAdapter()->fetchOne($select);
        if ($data) {
            $data = unserialize((string) $data, ['allowed_classes' => false]);
        }
        return is_array($data) ? $data : [];
    }

    /**
     * Save data to aggreagation table with tags relations
     *
     * @param AggregatedData $data
     * @param list<string>|string $tags
     */
    public function saveCacheData(array $data, string $key, array|string $tags, ?int $storeId): static
    {
        $data = serialize($data);
        $tags = $this->_getTagIds($tags);

        /*
        $select = $this->_getWriteAdapter()->select()
            ->from(array('a'=>$this->getMainTable()), $this->getIdFieldName())
            ->where('a.store_id=?', $storeId)
            ->where('a.key=?', $key);

        $id = $this->_getWriteAdapter()->fetchOne($select);
        if ($id) {
            $this->_getWriteAdapter()->update(
                $this->getMainTable(),
                array('data'=>$data),
                $this->_getWriteAdapter()->quoteInto($this->getIdFieldName().'=?', $id)
            );
        } else {
            $this->_getWriteAdapter()->insert($this->getMainTable(), array(
                'store_id'  => $storeId,
                'created_at'=> $this->formatDate(time()),
                'key'       => $key,
                'data'      => $data
            ));
            $id = $this->_getWriteAdapter()->lastInsertId();
        }
        */

        $this->_getWriteAdapter()->insertOnDuplicate($this->getMainTable(), [
            'store_id'  => $storeId,
            'created_at' => Mage::app()->getLocale()->formatDateForDb('now'),
            'key'       => $key,
            'data'      => $data,
        ], ['created_at', 'data']);

        $id = (int) $this->_getWriteAdapter()->lastInsertId($this->getMainTable());

        $this->_saveTagRelations($id, $tags);
        return $this;
    }

    /**
     * @param list<string> $tags
     */
    public function clearCacheData(array $tags, ?int $storeId): static
    {
        $conditions = [];
        if (!$write = $this->_getWriteAdapter()) {
            return $this;
        }
        if (!empty($tags)) {
            $tagIds = $this->_getTagIds($tags);
            $select = $write->select()
                ->from($this->_toTagTable, 'aggregation_id')
                ->where('tag_id IN (?)', $tagIds);
            $conditions[] = $write->quoteInto('aggregation_id IN ?', $select);
        }

        if ($storeId !== null) {
            $conditions[] = $write->quoteInto('store_id=?', $storeId);
        }

        $write->delete($this->getMainTable(), implode(' AND ', $conditions));
        return $this;
    }

    /**
     * Save related tags for aggreagation data
     *
     * @param array<int|string, DbValue> $tags the tag IDs
     */
    protected function _saveTagRelations(int $aggregationId, array $tags): static
    {
        $query = "REPLACE INTO `{$this->_toTagTable}` (aggregation_id, tag_id) VALUES ";
        $data = [];
        foreach ($tags as $tagId) {
            $data[] = $aggregationId . ',' . $tagId;
        }
        $query .= '(' . implode('),(', $data) . ')';
        $this->_getWriteAdapter()->query($query);
        return $this;
    }

    /**
     * Get identifiers of tags
     * if some tags not exist they will be added
     *
     * @param list<string>|string $tags
     * @return array<int|string, DbValue> the tag IDs by tag code
     */
    protected function _getTagIds(array|string $tags): array
    {
        if (!is_array($tags)) {
            $tags = [$tags];
        }

        $select = $this->_getReadAdapter()->select()
            ->from(['tags' => $this->_tagTable], ['tag_code', 'tag_id'])
            ->where('tags.tag_code IN (?)', $tags);

        $tagIds = $this->_getReadAdapter()->fetchPairs($select);

        /**
         * Detect new tags
         */
        $newTags = array_diff($tags, array_keys($tagIds));
        if (!empty($newTags)) {
            $this->_addTags($newTags);
            $select->reset(Maho\Db\Select::WHERE)
                ->where('tags.tag_code IN (?)', $newTags);
            $newTags = $this->_getReadAdapter()->fetchPairs($select);
            $tagIds = array_merge($tagIds, $newTags);
        }
        return $tagIds;
    }

    /**
     * Insert tags to tag table
     *
     * @param array<int, string>|string $tags
     */
    protected function _addTags(array|string $tags): static
    {
        if (is_array($tags)) {
            $tags = array_unique($tags);
            foreach ($tags as $index => $tag) {
                $tags[$index] = $this->_getWriteAdapter()->quote($tag);
            }
            $query = "INSERT INTO `{$this->_tagTable}` (tag_code) VALUES (" . implode('),(', $tags) . ')';
            $this->_getWriteAdapter()->query($query);
        } else {
            $this->_getWriteAdapter()->insert($this->_tagTable, [
                'tag_code' => $tags,
            ]);
        }
        return $this;
    }

    /**
     * ProductCategoryPaths getter
     *
     * @param list<int> $productIds
     * @return list<string> the paths of the categories of the products
     */
    public function getProductCategoryPaths(array $productIds): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from(['cat' => $this->getTable('catalog/category')], 'path')
            ->joinInner(
                ['cat_prod' => $this->getTable('catalog/category_product')],
                $this->_getReadAdapter()->quoteInto(
                    'cat.entity_id=cat_prod.category_id AND cat_prod.product_id IN (?)',
                    $productIds,
                ),
                [],
            );
        return array_map(strval(...), $this->_getReadAdapter()->fetchCol($select));
    }
}
