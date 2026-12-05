<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog category
 *
 * @package    Mage_Catalog
 *
 * @method Mage_Catalog_Model_Resource_Category _getResource()
 * @method Mage_Catalog_Model_Resource_Category getResource()
 * @method Mage_Catalog_Model_Resource_Category_Collection getCollection()
 *
 * @method bool hasLevel()
 * @method bool hasProductCount()
 */
class Mage_Catalog_Model_Category extends Mage_Catalog_Model_Abstract
{
    /**
     * Entity code.
     * Can be used as part of method name for entity processing
     */
    public const string ENTITY                = 'catalog_category';
    /**
     * Category display modes
     */
    public const string DM_PRODUCT            = 'PRODUCTS';
    public const string DM_PAGE               = 'PAGE';
    public const string DM_MIXED              = 'PRODUCTS_AND_PAGE';
    public const int TREE_ROOT_ID          = 1;

    public const string CACHE_TAG             = 'catalog_category';

    /**
     * Where a product that enters the category goes in the manual order
     */
    public const string PLACEMENT_TOP         = 'top';
    public const string PLACEMENT_BOTTOM      = 'bottom';

    /**
     * Store config flag enabling the product-derived category image fallback
     */
    public const string XML_PATH_IMAGE_FALLBACK = 'catalog/frontend/category_image_fallback';

    /**
     * Product attribute the fallback category image is taken from
     */
    public const string IMAGE_FALLBACK_ATTRIBUTE = 'image';

    /**
     * Prefix of model events names
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix     = 'catalog_category';

    /**
     * Parameter name in event
     *
     * @var string
     */
    #[\Override]
    protected $_eventObject     = 'category';

    /**
     * Model cache tag for clear cache in after save and after delete
     */
    #[\Override]
    protected $_cacheTag        = self::CACHE_TAG;

    /**
     * URL Model instance
     *
     * @var Mage_Core_Model_Url
     */
    protected static $_url;

    /**
     * URL rewrite model
     *
     * @var Mage_Core_Model_Url_Rewrite
     */
    protected static $_urlRewrite;

    /**
     * Category design attributes
     *
     * @var list<string>
     */
    private array $_designAttributes  = [
        'custom_design',
        'custom_design_from',
        'custom_design_to',
        'page_layout',
        'custom_layout_update',
        'custom_apply_to_products',
    ];

    /**
     * Category tree model
     *
     * @var Mage_Catalog_Model_Resource_Category_Tree|null
     */
    protected $_treeModel = null;

    /**
     * Category Url instance
     *
     * @var Mage_Catalog_Model_Category_Url
     */
    protected $_urlModel;

    /**
     * Initialize resource mode
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('catalog/category');
    }

    /**
     * Retrieve URL instance
     *
     * @return Mage_Core_Model_Url
     */
    public function getUrlInstance()
    {
        if (!self::$_url) {
            self::$_url = Mage::getModel('core/url');
        }
        return self::$_url;
    }

    /**
     * Get url rewrite model
     *
     * @return Mage_Core_Model_Url_Rewrite
     */
    public function getUrlRewrite()
    {
        if (!self::$_urlRewrite) {
            self::$_urlRewrite = Mage::getSingleton('core/factory')->getUrlRewriteInstance();
        }
        return self::$_urlRewrite;
    }

    /**
     * Retrieve category tree model
     *
     * @return Mage_Catalog_Model_Resource_Category_Tree
     */
    public function getTreeModel()
    {
        return Mage::getResourceModel('catalog/category_tree');
    }

    /**
     * @return Mage_Catalog_Model_Resource_Category_Tree
     */
    public function getTreeModelInstance()
    {
        $this->_treeModel ??= Mage::getResourceSingleton('catalog/category_tree');
        return $this->_treeModel;
    }

    /**
     * Move category
     *
     * @param   int $parentId new parent category id
     * @param   int|null $afterCategoryId category id after which we have put current category
     * @return  Mage_Catalog_Model_Category
     */
    public function move($parentId, $afterCategoryId)
    {
        /**
         * Validate new parent category id. (category model is used for backward
         * compatibility in event params)
         */
        $parent = Mage::getModel('catalog/category')
            ->setStoreId($this->getStoreId())
            ->load($parentId);

        if (!$parent->getId()) {
            Mage::throwException(
                Mage::helper('catalog')->__('Parent category was not found.'),
            );
        }

        if (!$this->getId()) {
            Mage::throwException(
                Mage::helper('catalog')->__('Category was not found.'),
            );
        } elseif ($parent->getId() == $this->getId()) {
            Mage::throwException(
                Mage::helper('catalog')->__('Parent category is equal to child category.'),
            );
        } elseif (in_array((int) $this->getId(), $parent->getPathIds(), true)) {
            Mage::throwException(
                Mage::helper('catalog')->__('A category cannot be moved under one of its own subcategories.'),
            );
        }
        if ((int) $this->getLevel() <= 1 || in_array((int) $this->getId(), $this->getResource()->getRootIds(), true)) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('catalog')->__('A root category cannot be moved.'));
        }

        /**
         * Setting affected category ids for third party engine index refresh
         */
        $this->setMovedCategoryId($this->getId());

        $eventParams = [
            $this->_eventObject => $this,
            'parent'        => $parent,
            'category_id'   => $this->getId(),
            'prev_parent_id' => $this->getParentId(),
            'parent_id'     => $parentId,
        ];

        $this->_getResource()->beginTransaction();
        try {
            /**
             * catalog_category_tree_move_before and catalog_category_tree_move_after
             * events declared for backward compatibility
             */
            Mage::dispatchEvent('catalog_category_tree_move_before', $eventParams);
            Mage::dispatchEvent($this->_eventPrefix . '_move_before', $eventParams);

            $this->getResource()->changeParent($this, $parent, $afterCategoryId);

            Mage::dispatchEvent($this->_eventPrefix . '_move_after', $eventParams);
            Mage::dispatchEvent('catalog_category_tree_move_after', $eventParams);

            // Set data for indexer
            $this->setAffectedCategoryIds([(int) $this->getId(), $this->getParentId(), (int) $parentId]);

            $this->_getResource()->commit();
        } catch (Exception $e) {
            $this->_getResource()->rollBack();
            throw $e;
        }

        Mage::dispatchEvent('category_move', $eventParams);
        Mage::getSingleton('index/indexer')->processEntityAction(
            $this,
            self::ENTITY,
            Mage_Index_Model_Event::TYPE_SAVE,
        );
        Mage::app()->cleanCache([self::CACHE_TAG]);

        return $this;
    }

    /**
     * Retrieve default attribute set id
     *
     * @return int
     */
    public function getDefaultAttributeSetId()
    {
        return $this->getResource()->getEntityType()->getDefaultAttributeSetId();
    }

    /**
     * Get category products collection
     *
     * @return Mage_Catalog_Model_Resource_Product_Collection
     */
    public function getProductCollection()
    {
        return Mage::getResourceModel('catalog/product_collection')
            ->setStoreId($this->getStoreId())
            ->addCategoryFilter($this);
    }

    /**
     * Retrieve the attributes of the attribute set of the category
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract> the attributes, by attribute code
     */
    public function getAttributes(bool $noDesignAttributes = false): array
    {
        $result = $this->getResource()
            ->loadAllAttributes($this)
            ->getSortedAttributes($this->getAttributeSetId() ?: null);

        if ($noDesignAttributes) {
            foreach (array_keys($result) as $k) {
                if (in_array($k, $this->_designAttributes)) {
                    unset($result[$k]);
                }
            }
        }

        return $result;
    }

    /**
     * Retrieve array of product id's for category
     *
     * @return array<int, int|string> the position of each product, by product ID, as the database gives it
     */
    public function getProductsPosition(): array
    {
        if (!$this->getId()) {
            return [];
        }

        $array = $this->getData('products_position');
        if (is_null($array)) {
            $array = $this->getResource()->getProductsPosition($this);
            $this->setData('products_position', $array);
        }
        return $array;
    }

    /**
     * Retrieve array of store ids for category
     *
     * @return array<int, int|null>
     */
    public function getStoreIds(): array
    {
        if ($this->getInitialSetupFlag()) {
            return [];
        }

        if ($storeIds = $this->getData('store_ids')) {
            return $storeIds;
        }

        if (!$this->getId()) {
            return [];
        }

        $storeIds = [];
        $storeCollection = Mage::getModel('core/store')->getCollection()
            ->loadByCategoryIds($this->getPathIds());
        /** @var Mage_Core_Model_Store $store */
        foreach ($storeCollection as $store) {
            $storeId = $store->getId();
            $storeIds[$storeId] = $storeId;
        }

        $entityStoreId = $this->getStoreId();
        if (!in_array($entityStoreId, $storeIds)) {
            array_unshift($storeIds, $entityStoreId);
        }
        if (!in_array(0, $storeIds)) {
            array_unshift($storeIds, 0);
        }

        $this->setData('store_ids', $storeIds);
        return $storeIds;
    }

    /**
     * Retrieve Layout Update Handle name
     *
     * @return string
     */
    public function getLayoutUpdateHandle()
    {
        $layout = 'catalog_category_';
        if ($this->getIsAnchor()) {
            $layout .= 'layered';
        } else {
            $layout .= 'default';
        }
        return $layout;
    }

    /**
     * Return store id.
     *
     * If store id is undefined for category return current active store id
     *
     * @return int
     */
    #[\Override]
    public function getStoreId(): ?int
    {
        if ($this->hasData('store_id')) {
            return (int) $this->getData('store_id');
        }
        return Mage::app()->getStore()->getId();
    }

    /**
     * Set store id
     *
     * @param string|int|Mage_Core_Model_Store $storeId
     * @return $this
     */
    public function setStoreId($storeId)
    {
        if (!is_numeric($storeId)) {
            $storeId = Mage::app()->getStore($storeId)->getId();
        }
        $this->setData('store_id', $storeId);
        $this->getResource()->setStoreId($storeId);
        return $this;
    }

    /**
     * Get category url
     *
     * @return string
     */
    public function getUrl()
    {
        return $this->getUrlModel()->getCategoryUrl($this);
    }

    /**
     * Get product url model
     *
     * @return Mage_Catalog_Model_Category_Url
     */
    public function getUrlModel()
    {
        if ($this->_urlModel === null) {
            $this->_urlModel = Mage::getSingleton('catalog/factory')->getCategoryUrlInstance();
        }
        return $this->_urlModel;
    }

    /**
     * Retrieve category id URL
     *
     * @return string
     */
    public function getCategoryIdUrl()
    {
        \Maho\Profiler::start('REGULAR: ' . __METHOD__);
        $locale = Mage::getStoreConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_LOCALE, $this->getStoreId());
        $urlKey = $this->getUrlKey() ?: $this->formatUrlKey($this->getName(), $locale);
        $url = $this->getUrlInstance()->getUrl('catalog/category/view', [
            's'  => $urlKey,
            'id' => $this->getId(),
        ]);
        \Maho\Profiler::stop('REGULAR: ' . __METHOD__);
        return $url;
    }

    /**
     * Format Key for URL
     *
     * @param string $str
     * @param null|string $locale
     * @return string
     */
    public function formatUrlKey($str, $locale = null)
    {
        $urlKey = preg_replace('#[^0-9a-z]+#i', '-', Mage::helper('catalog/product_url')->format($str, $locale));
        return trim($urlKey, '-');
    }

    /**
     * Retrieve image URL
     *
     * Falls back to a product image when the category has none of its own.
     *
     * @return string
     */
    public function getImageUrl()
    {
        $path = $this->getImageStoragePath();
        return $path === null ? '' : Mage::getStorage('media')->publicUrl($path);
    }

    /**
     * The resized files of the image of the category, its own or the product image that it falls
     * back to. Null when there is none.
     */
    public function getImageSet(): ?Mage_Core_Model_Image_Set
    {
        $helper = Mage::helper('core/image');
        if ($image = $this->getImage()) {
            return $helper->init(Mage_Catalog_Model_Category_Image::ENTITY, (string) $image);
        }
        if ($image = $this->getFallbackImage()) {
            return $helper->init(Mage_Catalog_Model_Product_Image_Provider::ENTITY, (string) $image);
        }
        return null;
    }

    /**
     * Mount path of the image on the media mount, the category's own or the product image it
     * falls back to. Null when there is none or when the stored name leaves its directory.
     */
    public function getImageStoragePath(): ?string
    {
        $mount = Mage::getStorage('media');
        if ($image = $this->getImage()) {
            return \Maho\Io::getPathWithinMount($mount, Mage_Catalog_Model_Category_Attribute_Backend_Image::STORAGE_PATH, (string) $image);
        }
        if ($image = $this->getFallbackImage()) {
            return \Maho\Io::getPathWithinMount(
                $mount,
                Mage::getSingleton('catalog/product_media_config')->getBaseMediaStoragePath(),
                $image,
            );
        }
        return null;
    }

    /**
     * Width and height of the image, from core_image_size. Null when the file cannot be read, or
     * when it is on a bucket and the queue did not read its size yet.
     *
     * @return array{0: int, 1: int}|null
     */
    public function getImageSize(): ?array
    {
        $path = $this->getImageStoragePath();
        return $path === null ? null : Mage::getSingleton('core/image_size')->get(Mage::getStorage('media'), $path);
    }

    /**
     * @return string
     */
    #[\Deprecated(message: 'the file can be on a remote mount, use getImageStoragePath() or getImageSize()', since: '26.11')]
    public function getImagePath()
    {
        if ($image = $this->getImage()) {
            return Mage::getBaseDir('media') . '/catalog/category/' . $image;
        }
        if ($image = $this->getFallbackImage()) {
            return (string) Mage::getSingleton('catalog/product_media_config')->getMediaPath($image);
        }
        return '';
    }

    /**
     * Retrieve the product image file standing in for a category that has no image of its own.
     *
     * The first product of the category by position wins, lowest entity id breaking ties.
     * Resolved at runtime and never persisted, so it follows the catalog as it changes.
     */
    public function getFallbackImage(): ?string
    {
        if ($this->hasData('fallback_image')) {
            return $this->getData('fallback_image');
        }

        $image = null;
        if ($this->getId() && Mage::getStoreConfigFlag(self::XML_PATH_IMAGE_FALLBACK, $this->getStoreId())) {
            $image = $this->_cachedFallbackImage();
        }
        $this->setData('fallback_image', $image);

        return $image;
    }

    /**
     * Cache the lookup so a page rendering many image-less categories only pays for the query once
     * per category, on the first render rather than on every one.
     *
     * Tagged with both catalog entities: saving any product or category drops the entries, which is
     * what keeps the derived image current without ever persisting it onto the category.
     */
    protected function _cachedFallbackImage(): ?string
    {
        $cacheId = 'catalog_category_fallback_image_' . $this->getId() . '_' . (int) $this->getStoreId();

        if (!Mage::app()->useCache('collections')) {
            return $this->_loadFallbackImage();
        }

        $cached = Mage::app()->loadCache($cacheId);
        if ($cached !== false) {
            return $cached === '' ? null : $cached;
        }

        $image = $this->_loadFallbackImage();
        Mage::app()->saveCache((string) $image, $cacheId, [
            self::CACHE_TAG,
            Mage_Catalog_Model_Product::CACHE_TAG,
        ]);

        return $image;
    }

    /**
     * Look up the image of the first visible, enabled product of this category.
     */
    protected function _loadFallbackImage(): ?string
    {
        // The lookup runs in whatever scope the category was loaded in. Anchor traversal lives only
        // in catalog_category_product_index, which is per store view, so a category loaded in the
        // default scope joins catalog_category_product and sees just its direct assignments.
        //
        // addCategoryFilter() reads is_anchor off the category and treats it as absent-means-false,
        // so a collection that does not select the attribute would confine an anchor category to
        // its directly assigned products. Callers that load categories leanly select it explicitly.
        //
        // Plain attribute filters rather than setVisibility(), which would force the indexed
        // category join and so come up empty for a category loaded in the default store scope
        $collection = Mage::getResourceModel('catalog/product_collection')
            ->setStoreId((int) $this->getStoreId())
            ->addCategoryFilter($this)
            ->addAttributeToSelect(self::IMAGE_FALLBACK_ATTRIBUTE)
            ->addAttributeToFilter(self::IMAGE_FALLBACK_ATTRIBUTE, ['nin' => ['', 'no_selection']])
            ->addAttributeToFilter('status', ['in' => Mage::getSingleton('catalog/product_status')->getVisibleStatusIds()])
            ->addAttributeToFilter('visibility', ['in' => Mage_Catalog_Model_Product_Visibility::getVisibleInCatalogIds()]);

        // cat_index_position is exposed by both the indexed and the zero-store category joins
        $collection->getSelect()->order(['cat_index_position ASC', 'e.entity_id ASC']);
        $collection->setPageSize(1)->setCurPage(1);

        $image = $collection->getFirstItem()->getData(self::IMAGE_FALLBACK_ATTRIBUTE);

        return $image ?: null;
    }

    /**
     * Retrieve URL path
     *
     * @return string
     */
    public function getUrlPath()
    {
        $path = $this->getData('url_path');
        if ($path) {
            return $path;
        }

        if ($this->getLevel() <= 1) {
            $this->setUrlPath('');
            return '';
        }

        $path = (string) $this->getUrlKey();

        if ($this->getParentId()) {
            $parentPath = Mage::getModel('catalog/category')->load($this->getParentId())->getUrlPath();
            if ($parentPath !== '') {
                $path = $parentPath . '/' . $path;
            }
        }

        $this->setUrlPath($path);

        return $path;
    }

    /**
     * Get parent category object
     *
     * @return $this
     */
    public function getParentCategory()
    {
        if (!$this->hasData('parent_category')) {
            $this->setData('parent_category', Mage::getModel('catalog/category')->load($this->getParentId()));
        }
        return $this->_getData('parent_category');
    }

    /**
     * Get parent category identifier
     *
     * @return int
     */
    public function getParentId()
    {
        $parentIds = $this->getParentIds();
        return (int) array_pop($parentIds);
    }

    /**
     * Get all parent categories ids
     *
     * @return array<int, int> the IDs of the parent categories, from the root category down
     */
    public function getParentIds(): array
    {
        return array_diff($this->getPathIds(), [$this->getId()]);
    }

    /**
     * Retrieve dates for custom design (from & to)
     *
     * @return array{from: ?string, to: ?string}
     */
    public function getCustomDesignDate(): array
    {
        $result = [];
        $result['from'] = $this->getData('custom_design_from');
        $result['to'] = $this->getData('custom_design_to');

        return $result;
    }

    /**
     * Retrieve design attributes array
     *
     * @return list<Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getDesignAttributes(): array
    {
        $result = [];
        foreach ($this->_designAttributes as $attrName) {
            $result[] = $this->_getAttribute($attrName);
        }
        return $result;
    }

    /**
     * Retrieve attribute by code
     *
     * @param string $attributeCode
     * @return Mage_Eav_Model_Entity_Attribute_Abstract
     */
    private function _getAttribute($attributeCode)
    {
        return $this->getResource()->getAttribute($attributeCode);
    }

    /**
     * Get all children categories IDs
     *
     * @param bool $asArray return result as array instead of comma-separated list of IDs
     * @return ($asArray is true ? list<int> : string)
     */
    public function getAllChildren(bool $asArray = false): array|string
    {
        $children = $this->getResource()->getAllChildren($this);
        if ($asArray) {
            return $children;
        }
        return implode(',', $children);
    }

    /**
     * Retrieve children ids comma separated
     *
     * @return string
     */
    public function getChildren()
    {
        return implode(',', $this->getResource()->getChildren($this, false));
    }

    /**
     * Retrieve Stores where isset category Path
     * Return comma separated string
     *
     * @return string
     */
    public function getPathInStore()
    {
        $result = [];
        //$path = $this->getTreeModelInstance()->getPath($this->getId());
        $path = array_reverse($this->getPathIds());
        foreach ($path as $itemId) {
            if ($itemId == Mage::app()->getStore()->getRootCategoryId()) {
                break;
            }
            $result[] = $itemId;
        }
        return implode(',', $result);
    }

    /**
     * Check category id existing
     *
     * @param   int $id
     * @return  bool
     */
    public function checkId($id)
    {
        return (bool) $this->_getResource()->checkId($id);
    }

    /**
     * Get array categories ids which are part of category path
     * Result array contain id of current category because it is part of the path
     *
     * @return array<int, int> the category IDs of the path, from the root category down to this category
     */
    public function getPathIds(): array
    {
        $ids = $this->getData('path_ids');
        if (is_null($ids)) {
            $ids = array_map(intval(...), array_filter(explode('/', (string) $this->getPath()), fn($id) => $id !== ''));
            $this->setData('path_ids', $ids);
        }
        return $ids;
    }

    public function getLevel(): int
    {
        if (!$this->hasLevel()) {
            return count(explode('/', (string) $this->getPath())) - 1;
        }
        return (int) $this->getData('level');
    }

    /**
     * Verify category ids
     *
     * @param array<int> $ids
     * @return list<int> the IDs of $ids that exist
     */
    public function verifyIds(array $ids): array
    {
        return $this->getResource()->verifyIds($ids);
    }

    /**
     * Retrieve Is Category has children flag
     *
     * @return bool
     */
    public function hasChildren()
    {
        return $this->_getResource()->getChildrenAmount($this) > 0;
    }

    /**
     * Retrieve Request Path
     *
     * @return string
     */
    public function getRequestPath()
    {
        if (!$this->_getData('request_path')) {
            $this->getUrl();
        }
        return $this->_getData('request_path');
    }

    /**
     * Retrieve Name data wrapper
     *
     * @return string
     */
    public function getName()
    {
        return $this->_getData('name');
    }

    #[\Override]
    protected function _beforeDelete()
    {
        $this->_protectFromNonAdmin();
        if ((int) $this->getId() === self::TREE_ROOT_ID || $this->getResource()->isForbiddenToDelete($this->getId())) {
            throw new Mage_Core_Exception_Conflict(Mage::helper('catalog')->__("Can't delete root category."));
        }
        return parent::_beforeDelete();
    }

    /**
     * Retrieve anchors above
     *
     * @return list<int>
     */
    public function getAnchorsAbove(): array
    {
        $anchors = [];
        $path = $this->getPathIds();

        if (in_array($this->getId(), $path)) {
            unset($path[array_search($this->getId(), $path)]);
        }

        if (!Mage::registry('_category_is_anchor_attribute')) {
            $model = $this->_getAttribute('is_anchor');
            Mage::register('_category_is_anchor_attribute', $model);
        }

        if ($isAnchorAttribute = Mage::registry('_category_is_anchor_attribute')) {
            $anchors = $this->getResource()->findWhereAttributeIs($path, $isAnchorAttribute, 1);
        }
        return $anchors;
    }

    /**
     * Retrieve count products of category
     *
     * @return int
     */
    public function getProductCount()
    {
        if (!$this->hasProductCount()) {
            $count = $this->_getResource()->getProductCount($this); // load product count
            $this->setData('product_count', $count);
        }
        return $this->getData('product_count');
    }

    /**
     * Retrieve categories by parent
     *
     * @param int $parent
     * @param int $recursionLevel
     * @param bool $sorted
     * @param bool $asCollection
     * @param bool $toLoad
     * @return ($asCollection is true ? Mage_Catalog_Model_Resource_Category_Collection : \Maho\Data\Tree\Node\Collection)
     */
    public function getCategories($parent, $recursionLevel = 0, $sorted = false, $asCollection = false, $toLoad = true)
    {
        return $this->getResource()
            ->getCategories($parent, $recursionLevel, $sorted, $asCollection, $toLoad);
    }

    /**
     * Return parent categories of current category
     *
     * @return Mage_Catalog_Model_Category[]
     */
    public function getParentCategories()
    {
        return $this->getResource()->getParentCategories($this);
    }

    /**
     * Return children categories of current category
     *
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    public function getChildrenCategories()
    {
        return $this->getResource()->getChildrenCategories($this);
    }

    /**
     * Return children categories of current category
     *
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    public function getChildrenCategoriesWithInactive()
    {
        return $this->getResource()->getChildrenCategoriesWithInactive($this);
    }

    /**
     * Return parent category of current category with own custom design settings
     *
     * @return Mage_Catalog_Model_Category
     */
    public function getParentDesignCategory()
    {
        return $this->getResource()->getParentDesignCategory($this);
    }

    /**
     * Check category is in Root Category list
     *
     * @return bool
     */
    public function isInRootCategoryList()
    {
        return $this->getResource()->isInRootCategoryList($this);
    }

    /**
     * Retrieve Available int Product Listing sort by
     *
     * @return array<int, string> the attribute codes
     */
    public function getAvailableSortBy(): array
    {
        $available = $this->getData('available_sort_by');
        if (empty($available)) {
            return [];
        }
        if (!is_array($available)) {
            $available = explode(',', $available);
        }
        return $available;
    }

    /**
     * Retrieve Available Product Listing  Sort By
     * code as key, value - name
     *
     * @return array<string, string>
     */
    public function getAvailableSortByOptions(): array
    {
        $availableSortBy = [];
        $defaultSortBy   = Mage::getSingleton('catalog/config')
            ->getAttributeUsedForSortByArray();
        if ($this->getAvailableSortBy()) {
            foreach ($this->getAvailableSortBy() as $sortBy) {
                if (isset($defaultSortBy[$sortBy])) {
                    $availableSortBy[$sortBy] = $defaultSortBy[$sortBy];
                }
            }
        }

        if (!$availableSortBy) {
            $availableSortBy = $defaultSortBy;
        }

        return $availableSortBy;
    }

    /**
     * Retrieve Product Listing Default Sort By
     *
     * @return string
     */
    public function getDefaultSortBy()
    {
        $sortBy = $this->getData('default_sort_by');
        $available = $this->getAvailableSortByOptions();

        // When not set or not available use default from system config
        if (!$sortBy || !isset($available[$sortBy])) {
            $sortBy = Mage::getSingleton('catalog/config')
                ->getProductListDefaultSortBy($this->getStoreId());
        }

        // If even the sort from system config not set or unavailable, use the first of available
        if (!$sortBy || !isset($available[$sortBy])) {
            $sortBy = array_keys($available);
            $sortBy = $sortBy[0];
        }

        return $sortBy;
    }

    /**
     * Validate the values of the attributes of the attribute set of the category
     *
     * @throws Mage_Eav_Model_Entity_Attribute_Exception
     * @return true|array<string, true|string> true when all values are valid, or the error of each attribute that
     *     failed, by attribute code: an error message, or true when the backend gave no message
     */
    public function validate(): array|true
    {
        $result = $this->_getResource()->validate($this);
        return $result === true ? true : (array_intersect_key($result, $this->getAttributes()) ?: true);
    }

    /**
     * Callback function which called after transaction commit in resource model
     *
     * @return $this
     */
    #[\Override]
    public function afterCommitCallback()
    {
        parent::afterCommitCallback();

        /** @var \Mage_Index_Model_Indexer $indexer */
        $indexer = Mage::getSingleton('index/indexer');
        $indexer->processEntityAction($this, self::ENTITY, Mage_Index_Model_Event::TYPE_SAVE);

        return $this;
    }

    /**
     * @return list<int>|null
     */
    public function getAffectedCategoryIds(): ?array
    {
        return $this->getData('affected_category_ids');
    }

    /**
     * @param list<int>|null $value
     */
    public function setAffectedCategoryIds(?array $value): static
    {
        return $this->setData('affected_category_ids', $value);
    }

    /**
     * @return list<int>|null
     */
    public function getAffectedProductIds(): ?array
    {
        return $this->getData('affected_product_ids');
    }

    /**
     * @param list<int>|null $value
     */
    public function setAffectedProductIds(?array $value): static
    {
        return $this->setData('affected_product_ids', $value);
    }

    public function getAttributeSetId(): ?int
    {
        $value = $this->getData('attribute_set_id');
        return $value === null ? null : (int) $value;
    }

    public function setAttributeSetId(?int $value): static
    {
        return $this->setData('attribute_set_id', $value);
    }

    /**
     * Set the attribute set $setId. Without $setId, a category with no set takes the set of its parent.
     *
     * @throws Mage_Core_Exception when $setId is a set of another entity type
     */
    public function assignAttributeSet(?int $setId): static
    {
        if ($setId) {
            Mage::helper('eav')->assertSetOfType($setId, $this->getResource()->getEntityType());
            return $this->setAttributeSetId($setId);
        }
        if ($this->getAttributeSetId()) {
            return $this;
        }
        $parent = Mage::getModel('catalog/category')->load($this->getParentId());
        return $this->setAttributeSetId($parent->getAttributeSetId() ?: (int) $this->getDefaultAttributeSetId());
    }

    public function getCategoryPath(): ?string
    {
        $value = $this->getData('category_path');
        return $value === null ? null : (string) $value;
    }

    public function getCategoryUrl(): ?string
    {
        $value = $this->getData('category_url');
        return $value === null ? null : (string) $value;
    }

    public function setChildrenCount(?int $value): static
    {
        return $this->setData('children_count', $value);
    }

    public function getChildrenCount(): ?int
    {
        $value = $this->getData('children_count');
        return $value === null ? null : (int) $value;
    }

    public function getCustomUseParentSettings(): ?int
    {
        $value = $this->getData('custom_use_parent_settings');
        return $value === null ? null : (int) $value;
    }

    /**
     * @param list<int>|null $value
     */
    public function setDeletedChildrenIds(?array $value): static
    {
        return $this->setData('deleted_children_ids', $value);
    }

    public function getDisplayMode(): ?string
    {
        $value = $this->getData('display_mode');
        return $value === null ? null : (string) $value;
    }

    public function setDisplayMode(string|false|null $value): static
    {
        return $this->setData('display_mode', $value);
    }

    public function getImage(): ?string
    {
        $value = $this->getData('image');
        return $value === null ? null : (string) $value;
    }

    /**
     * An int, not a bool: in catalog a false value is the "use default scope value"
     * sentinel, so a required attribute set to false is read as missing.
     */
    public function setIncludeInMenu(?int $value): static
    {
        return $this->setData('include_in_menu', $value);
    }

    public function getInitialSetupFlag(): ?bool
    {
        $value = $this->getData('initial_setup_flag');
        return $value === null ? null : (bool) $value;
    }

    public function setInitialSetupFlag(?bool $value = true): static
    {
        return $this->setData('initial_setup_flag', $value);
    }

    public function getIsActive(): ?int
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (int) $value;
    }

    /**
     * An int, not a bool: in catalog a false value is the "use default scope value"
     * sentinel, so a required attribute set to false is read as missing.
     */
    public function setIsActive(?int $value): static
    {
        return $this->setData('is_active', $value);
    }

    public function getIsAnchor(): ?int
    {
        $value = $this->getData('is_anchor');
        return $value === null ? null : (int) $value;
    }

    /**
     * An int, not a bool: in catalog a false value is the "use default scope value"
     * sentinel, so a required attribute set to false is read as missing.
     */
    public function setIsAnchor(?int $value): static
    {
        return $this->setData('is_anchor', $value);
    }

    public function setIsChangedProductList(?bool $value = true): static
    {
        return $this->setData('is_changed_product_list', $value);
    }

    public function getLandingPage(): ?int
    {
        $value = $this->getData('landing_page');
        return $value === null ? null : (int) $value;
    }

    public function setLevel(?int $value): static
    {
        return $this->setData('level', $value);
    }

    public function getMetaDescription(): ?string
    {
        $value = $this->getData('meta_description');
        return $value === null ? null : (string) $value;
    }

    public function getMetaKeywords(): ?string
    {
        $value = $this->getData('meta_keywords');
        return $value === null ? null : (string) $value;
    }

    public function getMetaTitle(): ?string
    {
        $value = $this->getData('meta_title');
        return $value === null ? null : (string) $value;
    }

    public function getMovedCategoryId(): ?int
    {
        $value = $this->getData('moved_category_id');
        return $value === null ? null : (int) $value;
    }

    public function setMovedCategoryId(?int $value): static
    {
        return $this->setData('moved_category_id', $value);
    }

    public function setName(string|false|null $value): static
    {
        return $this->setData('name', $value);
    }

    public function setParentId(?int $value): static
    {
        return $this->setData('parent_id', $value);
    }

    public function getPath(): ?string
    {
        $value = $this->getData('path');
        return $value === null ? null : (string) $value;
    }

    public function setPath(string|int|null $value): static
    {
        return $this->setData('path', $value);
    }

    public function getProductsReadonly(): ?bool
    {
        $value = $this->getData('products_readonly');
        return $value === null ? null : (bool) $value;
    }

    public function getPosition(): ?int
    {
        $value = $this->getData('position');
        return $value === null ? null : (int) $value;
    }

    public function setPosition(?int $value): static
    {
        return $this->setData('position', $value);
    }

    /**
     * @return array<int, int|string|null>|null the posted position of each product, by product ID. The admin form
     *     posts a position as a text. Null means that the post holds no product list.
     */
    public function getPostedProducts(): ?array
    {
        return $this->getData('posted_products');
    }

    /**
     * @param array<int, int|string|null>|null $value the posted position of each product, by product ID
     */
    public function setPostedProducts(?array $value): static
    {
        return $this->setData('posted_products', $value);
    }

    /**
     * Retrieve the IDs of the products that keep their slot in the manual order, as posted by the admin.
     * Null means that the post holds no pins, so the saved pins stay.
     *
     * @return list<int>|null
     */
    public function getPostedPinnedProducts(): ?array
    {
        return $this->getData('posted_pinned_products');
    }

    /**
     * @param list<int>|null $value
     */
    public function setPostedPinnedProducts(?array $value): static
    {
        return $this->setData('posted_pinned_products', $value);
    }

    /**
     * Retrieve the IDs of the products that keep their slot in the manual order.
     *
     * @return list<int>
     */
    public function getPinnedProducts(): array
    {
        if (!$this->getId()) {
            return [];
        }
        $ids = $this->getData('pinned_products');
        if ($ids === null) {
            $ids = $this->getResource()->getPinnedProducts($this);
            $this->setData('pinned_products', $ids);
        }
        return $ids;
    }

    public function getNewProductPlacement(): string
    {
        return $this->getData('new_product_placement') === self::PLACEMENT_BOTTOM
            ? self::PLACEMENT_BOTTOM
            : self::PLACEMENT_TOP;
    }

    public function setNewProductPlacement(?string $value): static
    {
        return $this->setData('new_product_placement', $value);
    }

    public function getOutOfStockLast(): bool
    {
        return (bool) $this->getData('out_of_stock_last');
    }

    public function setOutOfStockLast(?bool $value = true): static
    {
        return $this->setData('out_of_stock_last', $value);
    }

    public function getUrlKey(): ?string
    {
        $value = $this->getData('url_key');
        return $value === null ? null : (string) $value;
    }

    public function setUrlKey(string|false|null $value): static
    {
        return $this->setData('url_key', $value);
    }

    public function setUrlPath(string|false|null $value): static
    {
        return $this->setData('url_path', $value);
    }
}
