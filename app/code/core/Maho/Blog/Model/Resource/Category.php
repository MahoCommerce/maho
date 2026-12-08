<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

class Maho_Blog_Model_Resource_Category extends Maho_Blog_Model_Resource_Abstract
{
    protected string $_storeTable;
    protected string $_postCategoryTable;

    public function __construct()
    {
        parent::__construct();
        $this->setType('blog_category');
        $this->_storeTable = $this->getTable('blog/category_store');
        $this->_postCategoryTable = $this->getTable('blog/post_category');

        $resource = Mage::getSingleton('core/resource');
        $this->setConnection(
            $resource->getConnection('core_read'),
            $resource->getConnection('core_write'),
        );
    }

    /**
     * @return list<string>
     */
    #[\Override]
    protected function _getDefaultAttributes(): array
    {
        return [
            'entity_type_id',
            'attribute_set_id',
            'parent_id',
            'path',
            'level',
            'position',
            'name',
            'url_key',
            'is_active',
            'meta_title',
            'meta_keywords',
            'meta_description',
            'meta_robots',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * The codes of the attributes that are columns of the entity table.
     *
     * @return list<string>
     */
    public function getStaticAttributeCodes(): array
    {
        return [
            'parent_id',
            'path',
            'level',
            'position',
            'name',
            'url_key',
            'is_active',
            'meta_title',
            'meta_keywords',
            'meta_description',
            'meta_robots',
        ];
    }

    #[\Override]
    protected function _beforeSave(\Maho\DataObject $object): static
    {
        $coreHelper = Mage::helper('core');

        $object->setData('attribute_set_id', Mage::helper('blog')->getValidAttributeSetId(
            (int) $object->getData('attribute_set_id'),
            $this->getEntityType(),
        ));
        Mage::helper('blog')->sanitizeAttributeValues($object, $this->getEntityType());

        // Strip HTML tags from string fields
        $stringFields = ['name', 'url_key', 'meta_title', 'meta_keywords', 'meta_description'];
        foreach ($stringFields as $field) {
            if ($object->hasData($field)) {
                $value = $coreHelper->filterStripTags($object->getData($field));
                $object->setData($field, trim($value));
            }
        }

        // Ensure is_active is a valid boolean
        $isActive = $coreHelper->filterInt($object->getData('is_active') ?? 0) ? 1 : 0;
        $object->setData('is_active', $isActive);

        // Auto-generate URL key from name if empty
        if (empty($object->getData('url_key'))) {
            $storeId = null;
            if (is_array($object->getData('stores'))) {
                foreach ($object->getData('stores') as $store) {
                    if (!empty($store)) {
                        $storeId = $store;
                        break;
                    }
                }
            }
            $locale = Mage::getStoreConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_LOCALE, $storeId);
            $urlKey = Mage::getModel('catalog/product_url')->formatUrlKey($object->getData('name'), $locale);
            $object->setData('url_key', $urlKey);
        }

        $this->_validateNameAndParent($object);

        // Ensure url_key is unique among siblings (same parent_id)
        $urlKey = $object->getData('url_key');
        $parentId = (int) ($object->getData('parent_id') ?: Maho_Blog_Model_Category::ROOT_PARENT_ID);
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getEntityTable(), ['entity_id'])
            ->where('url_key = ?', $urlKey)
            ->where('parent_id = ?', $parentId);
        if ($object->getId()) {
            $select->where('entity_id != ?', $object->getId());
        }
        if ($adapter->fetchOne($select)) {
            throw new Mage_Core_Exception_Conflict(
                Mage::helper('blog')->__('A category with URL key "%s" already exists under the same parent.', $urlKey),
            );
        }

        // Calculate level and path from parent
        $parentId = (int) $object->getData('parent_id');
        if (!$parentId) {
            $object->setData('parent_id', Maho_Blog_Model_Category::ROOT_PARENT_ID);
        }

        if ($parentId === Maho_Blog_Model_Category::ROOT_PARENT_ID) {
            // Top-level category
            $object->setData('level', 1);
            if ($object->getId()) {
                $object->setData('path', (string) $object->getId());
            }
        } else {
            $adapter = $this->_getReadAdapter();
            $select = $adapter->select()
                ->from($this->getEntityTable(), ['path', 'level'])
                ->where('entity_id = ?', $parentId);
            $parent = $adapter->fetchRow($select);

            if ($parent) {
                $object->setData('level', (int) $parent['level'] + 1);
                if ($object->getId()) {
                    $object->setData('path', $parent['path'] . '/' . (int) $object->getId());
                }
            }
        }

        return parent::_beforeSave($object);
    }

    /**
     * @throws Mage_Core_Exception_Input
     */
    protected function _validateNameAndParent(\Maho\DataObject $category): void
    {
        $helper = Mage::helper('blog');
        $errors = new Mage_Core_Exception_Input();
        if ((!$category->getId() || $category->hasData('name')) && (string) $category->getData('name') === '') {
            $errors->addError('name', $helper->__('Blog category name is required'));
        }

        $parentId = (int) $category->getData('parent_id');
        if ($parentId !== Maho_Blog_Model_Category::ROOT_PARENT_ID) {
            $parentPath = $this->_lookupPath($parentId);
            if ($parentPath === null) {
                $errors->addError('parent_id', $helper->__('Unknown parent blog category id %s', $parentId));
            } elseif ($category->getId() && in_array((int) $category->getId(), array_map(intval(...), explode('/', $parentPath)), true)) {
                $errors->addError('parent_id', $helper->__('A blog category cannot be moved under itself or its descendants'));
            }
        }
        $errors->throwIfErrors();
    }

    /**
     * The subtree goes with the category, so that no category has a parent that does not exist.
     */
    #[\Override]
    protected function _beforeDelete(\Maho\DataObject $object): static
    {
        $this->deleteDescendants((int) $object->getId());
        return parent::_beforeDelete($object);
    }

    #[\Override]
    protected function _afterSave(\Maho\DataObject $object): static
    {
        // Finalize path for new categories (entity_id not known during _beforeSave)
        $currentPath = $object->getData('path');
        if (!$currentPath || !str_contains($currentPath, (string) $object->getId())) {
            $parentId = (int) $object->getData('parent_id');

            if ($parentId === Maho_Blog_Model_Category::ROOT_PARENT_ID) {
                $path = (string) $object->getId();
            } else {
                $adapter = $this->_getReadAdapter();
                $select = $adapter->select()
                    ->from($this->getEntityTable(), ['path'])
                    ->where('entity_id = ?', $parentId);
                $parentPath = $adapter->fetchOne($select);
                $path = $parentPath ? $parentPath . '/' . $object->getId() : (string) $object->getId();
            }

            $this->_getWriteAdapter()->update(
                $this->getEntityTable(),
                ['path' => $path],
                ['entity_id = ?' => $object->getId()],
            );
            $object->setData('path', $path);
        }

        if ($object->hasStores()) {
            $this->_saveStoreRelations($object);
        }

        if ($object->hasData('post_ids')) {
            $this->_savePostRelations($object);
        }

        return parent::_afterSave($object);
    }

    #[\Override]
    public function save(Mage_Core_Model_Abstract $object): static
    {
        $now = Mage::app()->getLocale()->formatDateForDb('now');

        if (!$object->getId()) {
            $object->setCreatedAt($now);
        }
        $object->setUpdatedAt($now);

        $oldPath = $object->getId() ? $this->_lookupPath((int) $object->getId()) : null;

        parent::save($object);

        $this->_saveStaticAttributes($object);

        $newPath = (string) $object->getData('path');
        if ($oldPath !== null && $oldPath !== '' && $newPath !== '' && $oldPath !== $newPath) {
            $this->_repathDescendants($oldPath, $newPath);
        }

        return $this;
    }

    protected function _lookupPath(int $categoryId): ?string
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getEntityTable(), ['path'])
            ->where('entity_id = ?', $categoryId);
        $path = $adapter->fetchOne($select);

        return $path === false || $path === null ? null : (string) $path;
    }

    /**
     * Rewrite path and level for the whole subtree of a category that moved.
     * Without this the descendants keep pointing at the old branch, which breaks
     * subtree deletes and every path-based lookup.
     */
    protected function _repathDescendants(string $oldPath, string $newPath): void
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getEntityTable(), ['entity_id', 'path'])
            ->where('path LIKE ?', $oldPath . '/%');
        $descendants = $adapter->fetchAll($select);

        $writeAdapter = $this->_getWriteAdapter();
        foreach ($descendants as $descendant) {
            $path = $newPath . substr((string) $descendant['path'], strlen($oldPath));
            $writeAdapter->update(
                $this->getEntityTable(),
                ['path' => $path, 'level' => substr_count($path, '/') + 1],
                ['entity_id = ?' => (int) $descendant['entity_id']],
            );
        }
    }

    protected function _saveStaticAttributes(\Maho\DataObject $object): self
    {
        $table = $this->getEntityTable();
        $data = array_intersect_key($this->_prepareDataForTable($object, $table), array_flip($this->getStaticAttributeCodes()));

        if (!empty($data) && $object->getId()) {
            $this->_getWriteAdapter()->update($table, $data, ['entity_id = ?' => $object->getId()]);
        }

        return $this;
    }

    #[\Override]
    protected function _afterLoad(\Maho\DataObject $object): static
    {
        if ($object->getId()) {
            $stores = $this->lookupStoreIds((int) $object->getId());
            $object->setData('stores', $stores);
        }

        return parent::_afterLoad($object);
    }

    protected function _saveStoreRelations(\Maho\DataObject $category): void
    {
        $oldStores = $this->lookupStoreIds((int) $category->getId());
        $newStores = (array) $category->getStores();

        $table = $this->_storeTable;
        $adapter = $this->_getWriteAdapter();

        $delete = array_diff($oldStores, $newStores);
        if (!empty($delete)) {
            $adapter->delete($table, [
                'category_id = ?' => (int) $category->getId(),
                'store_id IN (?)' => $delete,
            ]);
        }

        $insert = array_diff($newStores, $oldStores);
        if (!empty($insert)) {
            $data = [];
            foreach ($insert as $storeId) {
                $data[] = [
                    'category_id' => (int) $category->getId(),
                    'store_id' => (int) $storeId,
                ];
            }
            $adapter->insertMultiple($table, $data);
        }
    }

    protected function _savePostRelations(\Maho\DataObject $category): void
    {
        $oldPostIds = $this->lookupPostIds((int) $category->getId());
        $newPostIds = (array) $category->getData('post_ids');

        $table = $this->_postCategoryTable;
        $adapter = $this->_getWriteAdapter();

        $delete = array_diff($oldPostIds, $newPostIds);
        if (!empty($delete)) {
            $adapter->delete($table, [
                'category_id = ?' => (int) $category->getId(),
                'post_id IN (?)' => $delete,
            ]);
        }

        $insert = array_diff($newPostIds, $oldPostIds);
        if (!empty($insert)) {
            $data = [];
            foreach ($insert as $postId) {
                $data[] = [
                    'post_id' => (int) $postId,
                    'category_id' => (int) $category->getId(),
                    'position' => 0,
                ];
            }
            $adapter->insertMultiple($table, $data);
        }
    }

    /**
     * IDs of every descendant category (children, grandchildren, etc.)
     *
     * @return int[]
     */
    public function getDescendantIds(int $categoryId): array
    {
        $path = $this->_lookupPath($categoryId);
        if ($path === null || $path === '') {
            return [];
        }

        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getEntityTable(), ['entity_id'])
            ->where('path LIKE ?', $path . '/%');

        return array_map(intval(...), $adapter->fetchCol($select));
    }

    /**
     * Delete all descendant categories (children, grandchildren, etc.)
     */
    public function deleteDescendants(int $categoryId): void
    {
        $descendantIds = $this->getDescendantIds($categoryId);

        if (!empty($descendantIds)) {
            $this->_getWriteAdapter()->delete($this->getEntityTable(), ['entity_id IN (?)' => $descendantIds]);
        }
    }

    /**
     * @return list<int|string>
     */
    public function lookupStoreIds(int $categoryId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->_storeTable, 'store_id')
            ->where('category_id = ?', (int) $categoryId);

        return $adapter->fetchCol($select);
    }

    /**
     * @return list<int|string>
     */
    public function lookupPostIds(int $categoryId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->_postCategoryTable, 'post_id')
            ->where('category_id = ?', (int) $categoryId);

        return $adapter->fetchCol($select);
    }

    public function getCategoryIdByUrlKey(string $urlKey, int $storeId): ?int
    {
        $stores = [Mage_Core_Model_App::ADMIN_STORE_ID, $storeId];
        $adapter = $this->_getReadAdapter();

        $select = $adapter->select()
            ->from(['bc' => $this->getEntityTable()], ['entity_id'])
            ->join(
                ['bcs' => $this->_storeTable],
                'bc.entity_id = bcs.category_id',
                [],
            )
            ->where('bc.url_key = ?', $urlKey)
            ->where('bcs.store_id IN (?)', $stores)
            ->where('bc.is_active = ?', 1)
            ->order('bcs.store_id DESC')
            ->limit(1);

        $result = $adapter->fetchOne($select);
        return $result ? (int) $result : null;
    }

    /**
     * Resolve a full category URL path (e.g. ['parent-key', 'child-key']) to a category ID,
     * validating each segment matches the expected parent chain.
     *
     * @param list<string> $segments
     */
    public function getCategoryIdByFullPath(array $segments, int $storeId): ?int
    {
        $parentId = Maho_Blog_Model_Category::ROOT_PARENT_ID;
        $categoryId = null;
        $stores = [Mage_Core_Model_App::ADMIN_STORE_ID, $storeId];
        $adapter = $this->_getReadAdapter();

        foreach ($segments as $urlKey) {
            $select = $adapter->select()
                ->from(['bc' => $this->getEntityTable()], ['entity_id'])
                ->join(
                    ['bcs' => $this->_storeTable],
                    'bc.entity_id = bcs.category_id',
                    [],
                )
                ->where('bc.url_key = ?', $urlKey)
                ->where('bc.parent_id = ?', $parentId)
                ->where('bcs.store_id IN (?)', $stores)
                ->where('bc.is_active = ?', 1)
                ->order('bcs.store_id DESC')
                ->limit(1);

            $result = $adapter->fetchOne($select);
            if (!$result) {
                return null;
            }
            $categoryId = (int) $result;
            $parentId = $categoryId;
        }

        return $categoryId;
    }

    /**
     * Batch load url_keys for multiple category IDs
     *
     * @param array<int> $ids
     * @return array<int, string> Map of entity_id => url_key
     */
    public function getUrlKeysByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getEntityTable(), ['entity_id', 'url_key'])
            ->where('entity_id IN (?)', $ids);

        $rows = $adapter->fetchPairs($select);
        return $rows ?: [];
    }
}
