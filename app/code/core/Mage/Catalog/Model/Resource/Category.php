<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @extends Mage_Catalog_Model_Resource_Abstract<Mage_Catalog_Model_Category>
 * @phpstan-import-type BindValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Catalog_Model_Resource_Category extends Mage_Catalog_Model_Resource_Abstract
{
    /**
     * Category tree object
     *
     * @var Mage_Catalog_Model_Resource_Category_Tree
     */
    protected $_tree;

    /**
     * Catalog products table name
     *
     * @var string
     */
    protected $_categoryProductTable;

    /**
     * Id of 'is_active' category attribute
     *
     * @var int
     */
    protected $_isActiveAttributeId      = null;

    /**
     * Store id
     *
     * @var int|null
     */
    protected $_storeId                  = null;

    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $resource = Mage::getSingleton('core/resource');
        $this->setType(Mage_Catalog_Model_Category::ENTITY)
            ->setConnection(
                $resource->getConnection('catalog_read'),
                $resource->getConnection('catalog_write'),
            );
        $this->_categoryProductTable = $this->getTable('catalog/category_product');
    }

    /** A database migrated from Magento 1 can lack the attribute rows of these table columns, and a save then skips them. */
    #[\Override]
    protected function _getDefaultAttributes(): array
    {
        return [...parent::_getDefaultAttributes(), 'path', 'position', 'level', 'children_count'];
    }

    /**
     * Set store Id
     *
     * @param int $storeId
     * @return $this
     */
    public function setStoreId($storeId): static
    {
        $this->_storeId = $storeId;
        return $this;
    }

    /**
     * Return store id
     *
     * @return int
     */
    public function getStoreId()
    {
        return $this->_storeId ?? Mage::app()->getStore()->getId();
    }

    /**
     * Retrieve category tree object
     *
     * @return Mage_Catalog_Model_Resource_Category_Tree
     */
    protected function _getTree()
    {
        if (!$this->_tree) {
            $this->_tree = Mage::getResourceModel('catalog/category_tree')
                ->load();
        }
        return $this->_tree;
    }

    /**
     * Process category data before delete
     * update children count for parent category
     * delete child categories
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeDelete(\Maho\DataObject $object): static
    {
        parent::_beforeDelete($object);

        /**
         * Update children count for all parent categories
         */
        $parentIds = $object->getParentIds();
        if ($parentIds) {
            $childDecrease = $object->getChildrenCount() + 1; // +1 is itself
            $data = ['children_count' => new Maho\Db\Expr('children_count - ' . $childDecrease)];
            $where = ['entity_id IN(?)' => $parentIds];
            $this->_getWriteAdapter()->update($this->getEntityTable(), $data, $where);
        }
        $this->deleteChildren($object);
        return $this;
    }

    /**
     * Delete children categories of specific category
     *
     * @return $this
     */
    public function deleteChildren(\Maho\DataObject $object): static
    {
        $adapter = $this->_getWriteAdapter();
        $pathField = $adapter->quoteIdentifier('path');

        $select = $adapter->select()
            ->from($this->getEntityTable(), ['entity_id'])
            ->where($pathField . ' LIKE :c_path');

        $childrenIds = array_map(intval(...), $adapter->fetchCol($select, ['c_path' => $object->getPath() . '/%']));

        if (!empty($childrenIds)) {
            $adapter->delete(
                $this->getEntityTable(),
                ['entity_id IN (?)' => $childrenIds],
            );
        }

        /**
         * Add deleted children ids to object
         * This data can be used in after delete event
         */
        $object->setDeletedChildrenIds($childrenIds);
        return $this;
    }

    /**
     * Process category data before saving
     * prepare path and increment children count for parent categories
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(\Maho\DataObject $object): static
    {
        parent::_beforeSave($object);

        if (!$object->getChildrenCount()) {
            $object->setChildrenCount(0);
        }
        if ($object->getLevel() === null) {
            $object->setLevel(1);
        }

        if (!$object->getId()) {
            $object->setPosition($this->_getMaxPosition($object->getPath()) + 1);
            $path  = explode('/', $object->getPath());
            $level = count($path);
            $object->setLevel($level);
            if ($level) {
                $object->setParentId((int) $path[$level - 1]);
            }
            $object->setPath($object->getPath() . '/');

            $toUpdateChild = array_filter(explode('/', $object->getPath()), fn($v) => $v !== '');

            if (!empty($toUpdateChild)) {
                $this->_getWriteAdapter()->update(
                    $this->getEntityTable(),
                    ['children_count'  => new Maho\Db\Expr('children_count+1')],
                    ['entity_id IN(?)' => $toUpdateChild],
                );
            }
        }
        return $this;
    }

    /**
     * Process category data after save category object
     * save related products ids and update path value
     *
     * @param Mage_Catalog_Model_Category $object
     */
    #[\Override]
    protected function _afterSave(\Maho\DataObject $object)
    {
        /**
         * Add identifier for new category
         */
        if (str_ends_with($object->getPath(), '/')) {
            $object->setPath($object->getPath() . $object->getId());
            $this->_savePath($object);
        }

        $this->_saveCategoryProducts($object);

        // Save dynamic rule data if present
        if ($object->getDynamicRuleData()) {
            $this->_saveDynamicRule($object);
        }

        return parent::_afterSave($object);
    }

    /**
     * Update path field
     *
     * @param Mage_Catalog_Model_Category $object
     * @return $this
     */
    protected function _savePath($object): static
    {
        if ($object->getId()) {
            $this->_getWriteAdapter()->update(
                $this->getEntityTable(),
                ['path' => $object->getPath()],
                ['entity_id = ?' => $object->getId()],
            );
        }
        return $this;
    }

    /**
     * Get maximum position of child categories by specific tree path
     *
     * @param string $path
     * @return int
     */
    protected function _getMaxPosition($path)
    {
        $adapter = $this->getReadConnection();
        $positionField = $adapter->quoteIdentifier('position');
        $level   = count(explode('/', $path));
        $bind = [
            'c_level' => $level,
            'c_path'  => $path . '/%',
        ];
        $select  = $adapter->select()
            ->from($this->getTable('catalog/category'), 'MAX(' . $positionField . ')')
            ->where($adapter->quoteIdentifier('path') . ' LIKE :c_path')
            ->where($adapter->quoteIdentifier('level') . ' = :c_level');

        $position = $adapter->fetchOne($select, $bind);
        if (!$position) {
            $position = 0;
        }
        return $position;
    }

    /**
     * Save category products relation
     *
     * @param Mage_Catalog_Model_Category $category
     * @return $this
     */
    protected function _saveCategoryProducts($category): static
    {
        $category->setIsChangedProductList(false);
        $id = $category->getId();
        /**
         * new category-product relationships
         */
        $products = $category->getPostedProducts();

        /**
         * Example re-save category
         */
        if ($products === null) {
            return $this;
        }

        /**
         * old category-product relationships
         */
        $oldProducts = $category->getProductsPosition();

        $oldPinned = array_flip($this->getPinnedProducts($category));
        $newPinned = array_intersect(
            array_map(intval(...), $category->getPostedPinnedProducts() ?? array_keys($oldPinned)),
            array_keys($products),
        );
        $products = $this->_arrangeProducts($products, $oldProducts, $newPinned, $category->getNewProductPlacement());
        $newPinned = array_flip($newPinned);

        $insert = array_diff_key($products, $oldProducts);
        $delete = array_diff_key($oldProducts, $products);

        /**
         * Find product ids which are presented in both arrays
         * and saved before (check $oldProducts array)
         */
        $update = array_intersect_key($products, $oldProducts);
        $update = array_diff_assoc($update, $oldProducts);

        $adapter = $this->_getWriteAdapter();

        /**
         * Delete products from category
         */
        if (!empty($delete)) {
            $cond = [
                'product_id IN(?)' => array_keys($delete),
                'category_id=?' => $id,
            ];
            $adapter->delete($this->_categoryProductTable, $cond);
        }

        /**
         * Add products to category
         */
        if (!empty($insert)) {
            $data = [];
            foreach ($insert as $productId => $position) {
                $data[] = [
                    'category_id' => (int) $id,
                    'product_id'  => (int) $productId,
                    'position'    => (int) $position,
                    'is_pinned'   => (int) isset($newPinned[$productId]),
                ];
            }
            foreach (array_chunk($data, 1000) as $chunk) {
                $adapter->insertMultiple($this->_categoryProductTable, $chunk);
            }
        }

        /**
         * Update product positions in category
         */
        $pinChanged = [];
        foreach (array_keys(array_intersect_key($products, $oldProducts)) as $productId) {
            if (isset($oldPinned[$productId]) !== isset($newPinned[$productId])) {
                $pinChanged[] = $productId;
            }
        }
        $changed = [];
        foreach (array_unique(array_merge(array_keys($update), $pinChanged)) as $productId) {
            $changed[] = [
                'category_id' => (int) $id,
                'product_id' => (int) $productId,
                'position' => (int) $products[$productId],
                'is_pinned' => (int) isset($newPinned[$productId]),
            ];
        }
        foreach (array_chunk($changed, 1000) as $chunk) {
            $adapter->insertOnDuplicate($this->_categoryProductTable, $chunk, ['position', 'is_pinned']);
        }

        if (!empty($insert) || !empty($delete)) {
            $productIds = array_unique(array_merge(array_keys($insert), array_keys($delete)));
            Mage::dispatchEvent('catalog_category_change_products', [
                'category'      => $category,
                'product_ids'   => $productIds,
            ]);
        }

        if (!empty($insert) || !empty($update) || !empty($delete)) {
            $category->setIsChangedProductList();

            /**
             * Setting affected products to category for third party engine index refresh
             */
            $productIds = array_keys($insert + $delete + $update);
            $category->setAffectedProductIds($productIds);
        }
        return $this;
    }

    /**
     * Get the IDs of the products that keep their slot in the manual order
     *
     * @return list<int>
     */
    public function getPinnedProducts(Mage_Catalog_Model_Category $category): array
    {
        $select = $this->_getWriteAdapter()->select()
            ->from($this->_categoryProductTable, ['product_id'])
            ->where('category_id = :category_id')
            ->where('is_pinned = 1');

        return array_map(
            intval(...),
            $this->_getWriteAdapter()->fetchCol($select, ['category_id' => (int) $category->getId()]),
        );
    }

    /**
     * Give the products that enter the category a position, and keep each pinned product in its slot.
     *
     * A product with position 0 that is not in $oldProducts gets no position from the admin: it goes to the top or
     * to the bottom of the list, as $placement says. Without pins, only these products get a new position. With
     * pins, the position of a pinned product is its slot, and the other products fill the free slots in their
     * order, so every product gets a position from 1 to the number of products.
     *
     * @param array<int|string, int|string> $products position of each product, by product ID
     * @param array<int|string, int|string> $oldProducts the saved positions
     * @param list<int> $pinned
     * @return array<int, int>
     */
    protected function _arrangeProducts(array $products, array $oldProducts, array $pinned, string $placement): array
    {
        $products = array_map(intval(...), $products);
        $entering = array_keys(array_filter(
            array_diff_key($products, $oldProducts),
            fn(int $position): bool => $position === 0,
        ));
        if ($pinned === [] && $entering === []) {
            return $products;
        }

        $top = $placement === Mage_Catalog_Model_Category::PLACEMENT_TOP;
        sort($entering);

        if ($pinned === []) {
            $others = array_diff_key($products, array_flip($entering));
            $first = match (true) {
                $others === [] => 1,
                $top => min(min($others), 1) - count($entering),
                default => max($others) + 1,
            };
            foreach ($entering as $index => $productId) {
                $products[$productId] = $first + $index;
            }
            return $products;
        }

        $count = count($products);
        ksort($products);
        $slots = [];
        $pinnedPositions = array_intersect_key($products, array_flip($pinned));
        asort($pinnedPositions);
        foreach ($pinnedPositions as $productId => $position) {
            $slot = min(max($position, 1), $count);
            while (isset($slots[$slot])) {
                $slot++;
            }
            if ($slot > $count) {
                $slot = 1;
                while (isset($slots[$slot])) {
                    $slot++;
                }
            }
            $slots[$slot] = $productId;
        }

        $others = array_diff_key($products, $pinnedPositions);
        foreach ($entering as $productId) {
            if (isset($others[$productId])) {
                $others[$productId] = $top ? PHP_INT_MIN : PHP_INT_MAX;
            }
        }
        asort($others);
        $others = array_keys($others);

        $arranged = [];
        $next = 0;
        for ($slot = 1; $slot <= $count; $slot++) {
            $arranged[$slots[$slot] ?? $others[$next++]] = $slot;
        }
        return $arranged;
    }

    /**
     * Get positions of associated to category products
     *
     * @return array<int, int|string> the position of each product, by product ID, as the database gives it
     */
    public function getProductsPosition(Mage_Catalog_Model_Category $category): array
    {
        $select = $this->_getWriteAdapter()->select()
            ->from($this->_categoryProductTable, ['product_id', 'position'])
            ->where('category_id = :category_id');
        $bind = ['category_id' => (int) $category->getId()];

        return $this->_getWriteAdapter()->fetchPairs($select, $bind);
    }

    /**
     * Get children categories count
     *
     * @param int $categoryId
     * @return string
     */
    public function getChildrenCount($categoryId)
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getEntityTable(), 'children_count')
            ->where('entity_id = :entity_id');
        $bind = ['entity_id' => $categoryId];

        return $this->_getReadAdapter()->fetchOne($select, $bind);
    }

    /**
     * Check if category id exist
     *
     * @param int $entityId
     * @return string
     */
    public function checkId($entityId)
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getEntityTable(), 'entity_id')
            ->where('entity_id = :entity_id');
        $bind =  ['entity_id' => $entityId];

        return $this->_getReadAdapter()->fetchOne($select, $bind);
    }

    /**
     * Check array of category identifiers
     *
     * @param array<int> $ids
     * @return list<int> the IDs of $ids that exist
     */
    public function verifyIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $select = $this->_getReadAdapter()->select()
            ->from($this->getEntityTable(), 'entity_id')
            ->where('entity_id IN(?)', $ids);

        return array_map(intval(...), $this->_getReadAdapter()->fetchCol($select));
    }

    /**
     * Get count of active/not active children categories
     *
     * @param Mage_Catalog_Model_Category $category
     * @param bool $isActiveFlag
     * @return string
     */
    public function getChildrenAmount($category, $isActiveFlag = true)
    {
        $storeId = Mage::app()->getStore()->getId();
        $attributeId = $this->_getIsActiveAttributeId();
        $table   = $this->getTable([$this->getEntityTablePrefix(), 'int']);
        $adapter = $this->_getReadAdapter();
        $checkSql = $adapter->getCheckSql('c.value_id > 0', 'c.value', 'd.value');

        $bind = [
            'attribute_id' => $attributeId,
            'store_id'     => $storeId,
            'c_path'       => $category->getPath() . '/%',
        ];
        $select = $adapter->select()
            ->from(['m' => $this->getEntityTable()], ['COUNT(m.entity_id)'])
            ->joinLeft(
                ['d' => $table],
                'd.attribute_id = :attribute_id AND d.store_id = 0 AND d.entity_id = m.entity_id',
                [],
            )
            ->joinLeft(
                ['c' => $table],
                'c.attribute_id = :attribute_id AND c.store_id = :store_id AND c.entity_id = m.entity_id',
                [],
            )
            ->where('m.path LIKE :c_path')
            ->where($checkSql . ' = ?', (int) $isActiveFlag);

        return $this->_getReadAdapter()->fetchOne($select, $bind);
    }

    /**
     * Get "is_active" attribute identifier
     *
     * @return int
     */
    protected function _getIsActiveAttributeId()
    {
        if ($this->_isActiveAttributeId === null) {
            $attributeId = Mage::getSingleton('eav/config')
                ->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_active')
                ->getId();
            if (!is_int($attributeId)) {
                Mage::throwException('Failed to find category attribute is_active');
            }
            $this->_isActiveAttributeId = $attributeId;
        }

        return $this->_isActiveAttributeId;
    }

    /**
     * Return entities where attribute value is
     *
     * @param array<int> $entityIdsFilter the category IDs to check
     * @param Mage_Eav_Model_Entity_Attribute $attribute
     * @param BindValue $expectedValue
     * @return list<int> the IDs of $entityIdsFilter whose attribute has the value $expectedValue
     */
    public function findWhereAttributeIs(array $entityIdsFilter, $attribute, $expectedValue): array
    {
        $bind = [
            'attribute_id' => $attribute->getId(),
            'value'        => $expectedValue,
        ];
        $select = $this->_getReadAdapter()->select()
            ->from($attribute->getBackend()->getTable(), ['entity_id'])
            ->where('attribute_id = :attribute_id')
            ->where('value = :value')
            ->where('entity_id IN(?)', $entityIdsFilter);

        return array_map(intval(...), $this->_getReadAdapter()->fetchCol($select, $bind));
    }

    /**
     * Get products count in category
     *
     * @param Mage_Catalog_Model_Category $category
     */
    public function getProductCount($category): int
    {
        $productTable = Mage::getSingleton('core/resource')->getTableName('catalog/category_product');

        $select = $this->getReadConnection()->select()
            ->from(
                ['main_table' => $productTable],
                [new Maho\Db\Expr('COUNT(main_table.product_id)')],
            )
            ->where('main_table.category_id = ?', (int) $category->getId());

        return (int) $this->getReadConnection()->fetchOne($select);
    }

    /**
     * Retrieve categories
     *
     * @param int $parent
     * @param int $recursionLevel
     * @param bool|string $sorted
     * @param bool $asCollection
     * @param bool $toLoad
     * @return ($asCollection is true ? Mage_Catalog_Model_Resource_Category_Collection : \Maho\Data\Tree\Node\Collection)
     */
    public function getCategories($parent, $recursionLevel = 0, $sorted = false, $asCollection = false, $toLoad = true)
    {
        $tree = Mage::getResourceModel('catalog/category_tree');
        /** @var Mage_Catalog_Model_Resource_Category_Tree $tree */
        $nodes = $tree->loadNode($parent)
            ->loadChildren($recursionLevel)
            ->getChildren();

        $tree->addCollectionData(null, $sorted, [$parent], $toLoad, true);

        if ($asCollection) {
            return $tree->getCollection();
        }
        return $nodes;
    }

    /**
     * Return parent categories of category
     *
     * @param Mage_Catalog_Model_Category $category
     * @return Mage_Catalog_Model_Category[]
     */
    public function getParentCategories($category)
    {
        $pathIds = array_reverse(explode(',', $category->getPathInStore()));
        return Mage::getResourceModel('catalog/category_collection')
            ->setStore(Mage::app()->getStore())
            ->addAttributeToSelect('name')
            ->addAttributeToSelect('url_key')
            ->addFieldToFilter('entity_id', ['in' => $pathIds])
            ->addFieldToFilter('is_active', 1)
            ->load()
            ->getItems();
    }

    /**
     * Return parent category of current category with own custom design settings
     *
     * @param Mage_Catalog_Model_Category $category
     * @return Mage_Catalog_Model_Category
     */
    public function getParentDesignCategory($category): \Maho\DataObject
    {
        $pathIds = array_reverse($category->getPathIds());
        $collection = $category->getCollection()
            ->setStore(Mage::app()->getStore())
            ->addAttributeToSelect('custom_design')
            ->addAttributeToSelect('custom_design_from')
            ->addAttributeToSelect('custom_design_to')
            ->addAttributeToSelect('page_layout')
            ->addAttributeToSelect('custom_layout_update')
            ->addAttributeToSelect('custom_apply_to_products')
            ->addFieldToFilter('entity_id', ['in' => $pathIds])
            ->addAttributeToFilter('custom_use_parent_settings', [['eq' => 0], ['null' => 0]], 'left')
            ->addFieldToFilter('level', ['neq' => 0])
            ->setOrder('level', 'DESC')
            ->load();
        return $collection->getFirstItem();
    }

    /**
     * Prepare base collection setup for get categories list
     *
     * @param Mage_Catalog_Model_Category $category
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    protected function _getChildrenCategoriesBase($category)
    {
        $collection = $category->getCollection();
        $collection->addAttributeToSelect('url_key')
            ->addAttributeToSelect('name')
            ->addAttributeToSelect('all_children')
            ->addAttributeToSelect('is_anchor')
            ->setOrder('position', Maho\Db\Select::SQL_ASC)
            ->joinUrlRewrite();

        return $collection;
    }

    /**
     * Return child categories
     *
     * @param Mage_Catalog_Model_Category $category
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    public function getChildrenCategories($category)
    {
        $collection = $this->_getChildrenCategoriesBase($category);
        $collection->addAttributeToFilter('is_active', 1)
            ->addIdFilter($category->getChildren())
            ->load();

        return $collection;
    }

    /**
     * Return children categories lists with inactive
     *
     * @param Mage_Catalog_Model_Category $category
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    public function getChildrenCategoriesWithInactive($category)
    {
        $collection = $this->_getChildrenCategoriesBase($category);
        $collection->addFieldToFilter('parent_id', $category->getId());

        return $collection;
    }

    /**
     * Returns select for category's children.
     *
     * @param Mage_Catalog_Model_Category $category
     * @param bool $recursive
     * @return Maho\Db\Select
     */
    protected function _getChildrenIdSelect($category, $recursive = true)
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from(['m' => $this->getEntityTable()], 'entity_id')
            ->where($adapter->quoteIdentifier('path') . ' LIKE ?', $category->getPath() . '/%');

        if (!$recursive) {
            $select->where($adapter->quoteIdentifier('level') . ' <= ?', $category->getLevel() + 1);
        }
        return $select;
    }

    /**
     * Return children ids of category
     *
     * @param Mage_Catalog_Model_Category $category
     * @param bool $recursive
     * @return list<int>
     */
    public function getChildren($category, $recursive = true): array
    {
        $attributeId  = (int) $this->_getIsActiveAttributeId();
        $backendTable = $this->getTable([$this->getEntityTablePrefix(), 'int']);
        $adapter      = $this->_getReadAdapter();
        $checkSql     = $adapter->getCheckSql('c.value_id > 0', 'c.value', 'd.value');
        $bind = [
            'attribute_id' => $attributeId,
            'store_id'     => $category->getStoreId(),
        ];
        $select = $this->_getChildrenIdSelect($category, $recursive);
        // Inlined, not bound: SQLite binds a value as text and a CASE has no affinity to convert it.
        $select
            ->joinLeft(
                ['d' => $backendTable],
                'd.attribute_id = :attribute_id AND d.store_id = 0 AND d.entity_id = m.entity_id',
                [],
            )
            ->joinLeft(
                ['c' => $backendTable],
                'c.attribute_id = :attribute_id AND c.store_id = :store_id AND c.entity_id = m.entity_id',
                [],
            )
            ->where($checkSql . ' = ?', 1)
            ->order('m.position ASC')
            ->order('m.entity_id ASC');

        return array_map(intval(...), $adapter->fetchCol($select, $bind));
    }

    /**
     * Return active immediate children for each category, using its path, level and store scope.
     *
     * @param Mage_Catalog_Model_Category[] $categories
     * @return array<int, list<int>>
     */
    public function getChildrenForCategories(array $categories): array
    {
        $children = [];
        if ($categories === []) {
            return $children;
        }

        $adapter = $this->_getReadAdapter();
        $attributeId = (int) $this->_getIsActiveAttributeId();
        $backendTable = $this->getTable([$this->getEntityTablePrefix(), 'int']);
        $checkSql = $adapter->getCheckSql('c.value_id > 0', 'c.value', 'd.value');

        $uniqueCategories = [];
        foreach ($categories as $category) {
            $id = (int) $category->getId();
            $key = serialize([$id, $category->getPath(), $category->getLevel(), $category->getStoreId()]);
            $uniqueCategories[$key] = $category;
        }

        // SQLite allows 500 SELECT terms in one UNION ALL. Use at most 100 categories in each query.
        foreach (array_chunk($uniqueCategories, 100) as $batch) {
            $selects = [];
            foreach ($batch as $category) {
                $children[(int) $category->getId()] = [];
                $storeId = (int) $category->getStoreId();
                $select = $this->_getChildrenIdSelect($category, false)
                    ->columns([
                        'category_id' => new Maho\Db\Expr((string) (int) $category->getId()),
                        'position' => 'm.position',
                    ])
                    ->joinLeft(
                        ['d' => $backendTable],
                        "d.attribute_id = {$attributeId} AND d.store_id = 0 AND d.entity_id = m.entity_id",
                        [],
                    )
                    ->joinLeft(
                        ['c' => $backendTable],
                        "c.attribute_id = {$attributeId} AND c.store_id = {$storeId} AND c.entity_id = m.entity_id",
                        [],
                    )
                    ->where($checkSql . ' = ?', 1);
                // SQLite uses the path index for GLOB but not for LIKE. For a numeric path, both match the same rows.
                if ($adapter instanceof Maho\Db\Adapter\Pdo\Sqlite
                    && preg_match('~^[0-9]+(?:/[0-9]+)*$~D', (string) $category->getPath())
                ) {
                    $select->where('m.path GLOB ?', $category->getPath() . '/*');
                }
                $selects[] = (string) $select;
            }
            $select = $adapter->select()
                ->from(['m' => new Maho\Db\Expr('(' . implode(' UNION ALL ', $selects) . ')')], ['category_id', 'entity_id'])
                ->order('m.position ASC')
                ->order('m.entity_id ASC');

            foreach ($adapter->fetchAll($select) as $row) {
                $children[(int) $row['category_id']][] = (int) $row['entity_id'];
            }
        }

        return $children;
    }

    /**
     * Return IDs of category's children along with inactive categories.
     *
     * @return list<int>
     */
    public function getChildrenIds(Mage_Catalog_Model_Category $category, bool $recursive = true): array
    {
        $select = $this->_getChildrenIdSelect($category, $recursive);
        return array_map(intval(...), $this->_getReadAdapter()->fetchCol($select));
    }

    /**
     * Return all children ids of category (with category id)
     *
     * @return list<int>
     */
    public function getAllChildren(Mage_Catalog_Model_Category $category): array
    {
        $children = $this->getChildren($category);
        $myId = [(int) $category->getId()];
        $children = array_merge($myId, $children);

        return $children;
    }

    /**
     * Check if category is a child of current store root category
     *
     * @param Mage_Catalog_Model_Category $category
     */
    public function isInRootCategoryList($category): bool
    {
        return $this->isInStoreRootCategory($category);
    }

    /**
     * Check if category is a child of specific store root category
     *
     * @param Mage_Catalog_Model_Category $category
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function isInStoreRootCategory($category, $store = null): bool
    {
        $rootCategoryId = Mage::app()->getStore($store)->getRootCategoryId();
        return in_array($rootCategoryId, $category->getParentIds());
    }

    /**
     * Check if category is a child of specific store root category, or the root category itself
     *
     * @param Mage_Catalog_Model_Category $category
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function isInStore($category, $store = null): bool
    {
        $rootCategoryId = Mage::app()->getStore($store)->getRootCategoryId();
        return in_array($rootCategoryId, $category->getPathIds());
    }

    /**
     * Return ids of root categories as array
     *
     * @return list<int>
     */
    public function getRootIds(): array
    {
        return array_map(
            fn($store) => (int) $store->getRootCategoryId(),
            Mage::app()->getGroups(),
        );
    }

    /**
     * Check category is forbidden to delete.
     * If category is root and assigned to store group return false
     *
     * @param int $categoryId
     */
    public function isForbiddenToDelete($categoryId): bool
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('core/store_group'), ['group_id'])
            ->where('root_category_id = :root_category_id');
        $result = $this->_getReadAdapter()->fetchOne($select, ['root_category_id' => $categoryId]);

        if ($result) {
            return true;
        }
        return false;
    }

    /**
     * Get category path value by its id
     *
     * @param int $categoryId
     * @return string
     */
    public function getCategoryPathById($categoryId)
    {
        $select = $this->getReadConnection()->select()
            ->from($this->getEntityTable(), ['path'])
            ->where('entity_id = :entity_id');
        $bind = ['entity_id' => (int) $categoryId];

        return $this->getReadConnection()->fetchOne($select, $bind);
    }

    /**
     * Move category to another parent node
     *
     * @param null|int $afterCategoryId
     * @return $this
     */
    public function changeParent(
        Mage_Catalog_Model_Category $category,
        Mage_Catalog_Model_Category $newParent,
        $afterCategoryId = null,
    ): static {
        $childrenCount  = (int) $this->getChildrenCount($category->getId()) + 1;
        $table          = $this->getEntityTable();
        $adapter        = $this->_getWriteAdapter();
        $levelFiled     = $adapter->quoteIdentifier('level');
        $pathField      = $adapter->quoteIdentifier('path');

        /**
         * Decrease children count for all old category parent categories
         */
        $adapter->update(
            $table,
            ['children_count' => new Maho\Db\Expr('children_count - ' . $childrenCount)],
            ['entity_id IN(?)' => $category->getParentIds()],
        );

        /**
         * Increase children count for new category parents
         */
        $adapter->update(
            $table,
            ['children_count' => new Maho\Db\Expr('children_count + ' . $childrenCount)],
            ['entity_id IN(?)' => $newParent->getPathIds()],
        );

        $position = $this->_processPositions($category, $newParent, $afterCategoryId);

        $newPath          = sprintf('%s/%s', $newParent->getPath(), $category->getId());
        $newLevel         = $newParent->getLevel() + 1;
        $levelDisposition = $newLevel - $category->getLevel();

        /**
         * Update children nodes path
         */
        $adapter->update(
            $table,
            [
                'path' => new Maho\Db\Expr('REPLACE(' . $pathField . ','
                    . $adapter->quote($category->getPath() . '/') . ', ' . $adapter->quote($newPath . '/') . ')'),
                'level' => new Maho\Db\Expr($levelFiled . ' + ' . $levelDisposition),
            ],
            [$pathField . ' LIKE ?' => $category->getPath() . '/%'],
        );
        /**
         * Update moved category data
         */
        $data = [
            'path'      => $newPath,
            'level'     => $newLevel,
            'position'  => $position,
            'parent_id' => $newParent->getId(),
        ];
        $adapter->update($table, $data, ['entity_id = ?' => $category->getId()]);

        // Update category object to new data
        $category->addData($data);

        return $this;
    }

    /**
     * Process positions of old parent category children and new parent category children.
     * Get position for moved category
     *
     * @param Mage_Catalog_Model_Category $category
     * @param Mage_Catalog_Model_Category $newParent
     * @param null|int $afterCategoryId
     * @return int
     */
    protected function _processPositions($category, $newParent, $afterCategoryId): int|float
    {
        $table          = $this->getEntityTable();
        $adapter        = $this->_getWriteAdapter();
        $positionField  = $adapter->quoteIdentifier('position');

        $bind = [
            'position' => new Maho\Db\Expr($positionField . ' - 1'),
        ];
        $where = [
            'parent_id = ?'         => $category->getParentId(),
            $positionField . ' > ?' => $category->getPosition(),
        ];
        $adapter->update($table, $bind, $where);

        /**
         * Prepare position value
         */
        if ($afterCategoryId) {
            $select = $adapter->select()
                ->from($table, 'position')
                ->where('entity_id = :entity_id');
            $position = $adapter->fetchOne($select, ['entity_id' => $afterCategoryId]);

            $bind = [
                'position' => new Maho\Db\Expr($positionField . ' + 1'),
            ];
            $where = [
                'parent_id = ?' => $newParent->getId(),
                $positionField . ' > ?' => $position,
            ];
            $adapter->update($table, $bind, $where);
        } elseif ($afterCategoryId !== null) {
            $position = 0;
            $bind = [
                'position' => new Maho\Db\Expr($positionField . ' + 1'),
            ];
            $where = [
                'parent_id = ?' => $newParent->getId(),
                $positionField . ' > ?' => $position,
            ];
            $adapter->update($table, $bind, $where);
        } else {
            $select = $adapter->select()
                ->from($table, ['position' => new Maho\Db\Expr('MIN(' . $positionField . ')')])
                ->where('parent_id = :parent_id');
            $position = $adapter->fetchOne($select, ['parent_id' => $newParent->getId()]);
        }
        ++$position;

        return $position;
    }

    protected function _saveDynamicRule(Mage_Catalog_Model_Category $category): self
    {
        if (!$category->getId()) {
            return $this;
        }

        $ruleData = $category->getDynamicRuleData();

        // Get existing rules for this category
        $collection = Mage::getResourceModel('catalog/category_dynamic_rule_collection')
            ->addCategoryFilter($category->getId());

        // Clear existing rules
        foreach ($collection as $rule) {
            $rule->delete();
        }

        // Always save rule if we have rule data, regardless of is_dynamic setting
        $rule = Mage::getModel('catalog/category_dynamic_rule');
        $rule->setCategoryId($category->getId());
        $rule->setIsActive((bool) $category->getIsDynamic());

        // Unknown values are normalised away by the rule's _beforeSave(), which also has to catch the
        // raw value loadPost() writes back onto the model below
        $rule->setParentResolution((string) ($ruleData['parent_resolution'] ?? ''));

        // Process the conditions if present
        if (isset($ruleData['conditions']) && !empty($ruleData['conditions'])) {
            $rule->loadPost($ruleData);
        } else {
            // Set empty conditions
            $rule->getConditions()->setConditions([]);
        }

        $rule->save();

        return $this;
    }
}
