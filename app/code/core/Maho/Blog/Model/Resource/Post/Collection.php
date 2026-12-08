<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

/**
 * @method Maho_Blog_Model_Resource_Post getEntity()
 * @extends Mage_Eav_Model_Entity_Collection_Abstract<Maho_Blog_Model_Post>
 *
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Maho_Blog_Model_Resource_Post_Collection extends Mage_Eav_Model_Entity_Collection_Abstract
{
    public const string ENTITY = 'blog_post';

    /**
     * Flag to prevent infinite loops when filtering static attributes
     */
    protected bool $_isFilteringStaticAttribute = false;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('blog/post');
        $this->_map['fields']['store'] = 'store_table.store_id';
    }


    #[\Override]
    public function toOptionArray(): array
    {
        return $this->_toOptionArray('entity_id', 'title');
    }

    /**
     * @param int|int[]|Mage_Core_Model_Store $store
     */
    public function addStoreFilter(array|int|Mage_Core_Model_Store|null $store, bool $withAdmin = true): self
    {
        if ($store instanceof Mage_Core_Model_Store) {
            $store = [$store->getId()];
        }

        if (!is_array($store)) {
            $store = [$store];
        }

        if ($withAdmin) {
            $store[] = Mage_Core_Model_App::ADMIN_STORE_ID;
        }

        $this->addFilter('store', ['in' => $store], 'public');

        return $this;
    }

    /**
     * Active posts with a publish date of today or earlier. The date is entered in the admin as
     * store-local, so today is computed in the timezone of the given store.
     */
    public function addPublishedFilter(Mage_Core_Model_Store|int|string|null $store = null): self
    {
        $today = Mage::app()->getLocale()->utcToStore($store)->format(Mage_Core_Model_Locale::DATE_FORMAT);

        return $this->addFieldToFilter('is_active', 1)
            ->addFieldToFilter('publish_date', [['null' => true], ['lteq' => $today]]);
    }

    /**
     * Newest first, as every post list shows them.
     */
    public function orderByPublishDate(): self
    {
        $this->setOrder('publish_date', Maho\Db\Select::SQL_DESC)
            ->addAttributeToSort('created_at', Maho\Db\Select::SQL_DESC);

        return $this;
    }

    /**
     * Posts in the category or in any of its descendants.
     */
    public function addCategoryFilter(Maho_Blog_Model_Category $category): self
    {
        $adapter = $this->getConnection();
        $categoryIdQuoted = $adapter->quote($category->getId());
        $pathPrefixQuoted = $adapter->quote($category->getPath() . '/%');
        $descendantSelect = $adapter->select()
            ->from($this->getTable('blog/category'), ['entity_id'])
            ->where("entity_id = {$categoryIdQuoted} OR path LIKE {$pathPrefixQuoted}");

        $this->getSelect()->join(
            ['bpc' => $this->getTable('blog/post_category')],
            'e.entity_id = bpc.post_id',
            [],
        )->where(
            'bpc.category_id IN (?)',
            new Maho\Db\Expr($descendantSelect->assemble()),
        )->distinct();

        return $this;
    }

    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        // Convert comma-separated stores string to array
        foreach ($this->_items as $item) {
            $storesString = $item->getData('stores');
            if (is_array($storesString)) {
                $item->setStores($storesString);
            } elseif ($storesString) {
                $stores = explode(',', (string) $storesString);
                $item->setStores($stores);
            } else {
                $item->setStores([]);
            }
        }
        if (!Mage::app()->getStore()->isAdmin()) {
            Mage::getSingleton('core/image_size')->preload(
                Maho_Blog_Model_Post_Image::ENTITY,
                array_map(fn(Maho_Blog_Model_Post $post): array|string|null => $post->getImage(), $this->_items),
            );
        }

        return $this;
    }

    /**
     * Check if attribute is static (stored in main table)
     */
    public function isStaticAttribute(string $attribute): bool
    {
        return in_array($attribute, $this->getEntity()->getStaticAttributeCodes(), true);
    }

    /**
     * Override addAttributeToFilter to handle static attributes without infinite loops
     * Only override when explicitly needed - let parent handle most cases
     *
     * @param Mage_Eav_Model_Entity_Attribute_Interface|int|string|list<SqlCondition>|null $attribute
     * @param array<int|string, array<int|string, array<int|string, bool|float|int|Maho\Db\Expr|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|float|int|string|null $condition
     */
    #[\Override]
    public function addAttributeToFilter(Mage_Eav_Model_Entity_Attribute_Interface|array|string|int|null $attribute, array|string|int|float|bool|null $condition = null, string $joinType = 'inner'): static
    {
        // For static attributes, we need to ensure they're treated as fields in the main table
        // But we need to be careful not to create infinite loops. An array is the EAV
        // OR syntax (a list of ['attribute' => ..., condition] maps), which only the
        // parent knows how to assemble.
        if (is_string($attribute) && $this->isStaticAttribute($attribute) && !$this->_isFilteringStaticAttribute) {
            $this->_isFilteringStaticAttribute = true;
            $result = $this->addFieldToFilter($attribute, $condition);
            $this->_isFilteringStaticAttribute = false;
            return $result;
        }

        // Fall back to parent EAV filtering
        return parent::addAttributeToFilter($attribute, $condition, $joinType);
    }

    /**
     * Override addAttributeToSelect to avoid unnecessary JOINs for static attributes
     *
     * @param array<string>|int|string|false|null $attribute
     */
    #[\Override]
    public function addAttributeToSelect(array|string|int|false|null $attribute, string|bool $joinType = false): static
    {
        // The main table holds the static attributes, so the select reads them without a join
        if (is_string($attribute) && $this->isStaticAttribute($attribute)) {
            return $this;
        }

        if (is_array($attribute)) {
            $eavAttrs = [];

            foreach ($attribute as $attr) {
                if (!$this->isStaticAttribute($attr)) {
                    $eavAttrs[] = $attr;
                }
            }

            // Only process EAV attributes through parent
            if (!empty($eavAttrs)) {
                parent::addAttributeToSelect($eavAttrs, $joinType);
            }

            return $this;
        }

        // Fall back to EAV selection for non-static attributes
        return parent::addAttributeToSelect($attribute, $joinType);
    }

    /**
     * Override _initSelect to ensure static attributes are always selected
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();

        // Add store view information
        $connection = $this->getConnection();
        $this->getSelect()->joinLeft(
            ['store_table' => $this->getTable('blog/post_store')],
            'e.entity_id = store_table.post_id',
            ['stores' => $connection->getGroupConcatExpr('store_table.store_id')],
        )->group('e.entity_id');

        return $this;
    }
}
