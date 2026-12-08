<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @template TItem of Mage_Catalog_Model_Product = Mage_Catalog_Model_Product
 * @extends Mage_Catalog_Model_Resource_Collection_Abstract<TItem>
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 *
 * The filters that _applyProductLimitations() adds to the select, with these keys.
 * - store_id: the store view of the category index and of the website join
 * - category_id: the category whose products the collection keeps
 * - category_is_anchor: 1 when the category is not an anchor, so that only the products of the category itself match
 * - visibility: the visibility values that the products must have
 * - website_ids: the websites that the products must be assigned to
 * - store_table: the alias of a joined table whose store_id column gives the store view of each row
 * - use_price_index: true when the collection joins the price index
 * - customer_group_id: the customer group of the price index rows
 * - website_id: the website of the price index rows
 * @phpstan-type LimitationFilters array{store_id?: int, category_id?: int, category_is_anchor?: int, visibility?: list<int>, website_ids?: list<int>, store_table?: string, use_price_index?: bool, customer_group_id?: int, website_id?: int}
 */
class Mage_Catalog_Model_Resource_Product_Collection extends Mage_Catalog_Model_Resource_Collection_Abstract
{
    public const string INDEX_TABLE_ALIAS = 'price_index';

    public const string MAIN_TABLE_ALIAS = 'e';

    /**
     * Product websites table name
     */
    protected ?string $_productWebsiteTable = null;

    /**
     * Product categories table name
     */
    protected ?string $_productCategoryTable = null;

    /**
     * Is add URL rewrites to collection flag
     */
    protected bool $_addUrlRewrite                = false;

    /**
     * Add URL rewrite for category
     *
     * @var int|string
     */
    protected int|string|null $_urlRewriteCategory           = '';

    /**
     * Is add minimal price to product collection flag
     */
    protected bool $_addMinimalPrice              = false;

    /**
     * Is add final price to product collection flag
     */
    protected bool $_addFinalPrice                = false;

    /**
     * Cache for all ids
     *
     * @var list<int>|null
     */
    protected ?array $_allIdsCache                  = null;

    /**
     * Is add tax percents to product collection flag
     */
    protected bool $_addTaxPercents               = false;

    /**
     * Product limitation filters
     *
     * @var LimitationFilters
     */
    protected array $_productLimitationFilters     = [];

    /**
     * Category product count select
     */
    protected ?Maho\Db\Select $_productCountSelect           = null;

    protected bool $_isWebsiteFilter              = false;

    /**
     * Additional field filters, applied in _productLimitationJoinPrice().
     * Each filter is a sprintf() format, then the mapped names of the fields that the format compares.
     *
     * @var list<list<string>>
     */
    protected array $_priceDataFieldFilters = [];

    /**
     * Map of price fields
     *
     * @var array<string, array<string, string|\Maho\Db\Expr>>|null
     */
    #[\Override]
    protected ?array $_map = ['fields' => [
        'price'         => 'price_index.price',
        'final_price'   => 'price_index.final_price',
        'min_price'     => 'price_index.min_price',
        'max_price'     => 'price_index.max_price',
        'tier_price'    => 'price_index.tier_price',
        'special_price' => 'price_index.special_price',
    ]];

    /**
     * Price expression sql
     */
    protected ?string $_priceExpression = null;

    /**
     * Additional price expression sql part
     */
    protected ?string $_additionalPriceExpression = null;

    /**
     * Max prise (statistics data)
     */
    protected ?float $_maxPrice = null;

    /**
     * Min prise (statistics data)
     */
    protected ?float $_minPrice = null;

    /**
     * Prise standard deviation (statistics data)
     */
    protected ?float $_priceStandardDeviation = null;

    /**
     * Prises count (statistics data)
     */
    protected ?int $_pricesCount = null;

    /**
     * Cloned Select after dispatching 'catalog_prepare_price_select' event
     */
    protected ?Maho\Db\Select $_catalogPreparePriceSelect = null;

    /**
     * Catalog factory instance
     */
    protected ?Mage_Catalog_Model_Factory $_factory = null;

    public function __construct()
    {
        parent::__construct();
        $this->_factory = Mage::getSingleton('catalog/factory');
    }

    /**
     * Get cloned Select after dispatching 'catalog_prepare_price_select' event
     */
    public function getCatalogPreparedSelect(): ?Maho\Db\Select
    {
        return $this->_catalogPreparePriceSelect;
    }

    /**
     * Prepare additional price expression sql part
     *
     * @return $this
     */
    protected function _preparePriceExpressionParameters(Maho\Db\Select $select): static
    {
        // prepare response object for event
        $response = new \Maho\DataObject();
        $response->setAdditionalCalculations([]);
        $tableAliases = array_keys($select->getPart(Maho\Db\Select::FROM));
        if (in_array(self::INDEX_TABLE_ALIAS, $tableAliases)) {
            $table = self::INDEX_TABLE_ALIAS;
        } else {
            $table = reset($tableAliases);
        }

        // prepare event arguments
        $eventArgs = [
            'select'          => $select,
            'table'           => $table,
            'store_id'        => $this->getStoreId(),
            'response_object' => $response,
        ];

        Mage::dispatchEvent('catalog_prepare_price_select', $eventArgs);

        $additional = implode('', $response->getAdditionalCalculations());
        $this->_priceExpression = $table . '.min_price';
        $this->_additionalPriceExpression = $additional;
        $this->_catalogPreparePriceSelect = clone $select;

        return $this;
    }

    /**
     * Get price expression sql part
     *
     * @return string
     */
    public function getPriceExpression(Maho\Db\Select $select): ?string
    {
        if (is_null($this->_priceExpression)) {
            $this->_preparePriceExpressionParameters($select);
        }
        return $this->_priceExpression;
    }

    /**
     * Get additional price expression sql part
     *
     * @return string
     */
    public function getAdditionalPriceExpression(Maho\Db\Select $select): ?string
    {
        if (is_null($this->_additionalPriceExpression)) {
            $this->_preparePriceExpressionParameters($select);
        }
        return $this->_additionalPriceExpression;
    }

    /**
     * Get currency rate
     */
    public function getCurrencyRate(): float
    {
        return Mage::app()->getStore($this->getStoreId())->getCurrentCurrencyRate();
    }

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product');
        $this->_initTables();
    }

    /**
     * Define product website and category product tables
     */
    protected function _initTables(): void
    {
        $this->_productWebsiteTable = $this->getResource()->getTable('catalog/product_website');
        $this->_productCategoryTable = $this->getResource()->getTable('catalog/category_product');
    }

    /**
     * Initialize collection select
     * Redeclared for remove entity_type_id condition
     * in catalog_product_entity we store just products
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        $this->getSelect()->from([self::MAIN_TABLE_ALIAS => $this->getEntity()->getEntityTable()]);
        return $this;
    }

    /**
     * Add tax class id attribute to select and join price rules data if needed
     */
    #[\Override]
    protected function _beforeLoad(): static
    {
        Mage::dispatchEvent('catalog_product_collection_load_before', ['collection' => $this]);

        return parent::_beforeLoad();
    }

    /**
     * Processing collection items after loading
     * Adding url rewrites, minimal prices, final prices, tax percents
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        $this->_setPriceScopeOnItems();

        if ($this->_addUrlRewrite) {
            $this->_addUrlRewrite();
        }

        if (count($this) > 0) {
            Mage::dispatchEvent('catalog_product_collection_load_after', ['collection' => $this]);
        }

        return $this;
    }

    /**
     * A product carries no store of its own, so a price read outside a storefront would resolve the
     * rate against whatever store is current.
     */
    protected function _setPriceScopeOnItems(): void
    {
        foreach ($this as $product) {
            $product->setData('price_store_id', $this->getStoreId());
        }
    }

    /**
     * Add collection filters by identifiers
     *
     * @param array<mixed>|float|int|string|null $productId
     * @return $this
     */
    public function addIdFilter(array|float|int|string|null $productId, bool $exclude = false): static
    {
        if (empty($productId)) {
            $this->_setIsLoaded(true);
            return $this;
        }
        if (is_array($productId)) {
            if ($exclude) {
                $condition = ['nin' => $productId];
            } else {
                $condition = ['in' => $productId];
            }
        } else {
            if ($exclude) {
                $condition = ['neq' => $productId];
            } else {
                $condition = $productId;
            }
        }
        $this->addFieldToFilter('entity_id', $condition);

        return $this;
    }

    /**
     * Adding product website names to result collection
     * Add for each product websites information
     *
     * @return $this
     */
    public function addWebsiteNamesToResult(): static
    {
        $productWebsites = [];
        foreach ($this as $product) {
            $productWebsites[$product->getId()] = [];
        }

        if (!empty($productWebsites)) {
            $select = $this->getConnection()->select()
                ->from(['product_website' => $this->_productWebsiteTable])
                ->join(
                    ['website' => $this->getResource()->getTable('core/website')],
                    'website.website_id = product_website.website_id',
                    ['name'],
                )
                ->where('product_website.product_id IN (?)', array_keys($productWebsites))
                ->where('website.website_id > ?', 0);

            $data = $this->getConnection()->fetchAll($select);
            foreach ($data as $row) {
                $productWebsites[$row['product_id']][] = $row['website_id'];
            }
        }

        foreach ($this as $product) {
            if (isset($productWebsites[$product->getId()])) {
                $product->setData('websites', $productWebsites[$product->getId()]);
            }
        }
        return $this;
    }

    /**
     * Add store availability filter. Include availability product
     * for store website
     *
     * @return $this
     */
    public function addStoreFilter(bool|int|Mage_Core_Model_Store|string|null $store = null): static
    {
        $store ??= $this->getStoreId();
        $store = Mage::app()->getStore($store);

        if (!$store->isAdmin()) {
            $this->_productLimitationFilters['store_id'] = $store->getId();
            $this->_applyProductLimitations();
        }

        return $this;
    }

    /**
     * Add website filter to collection
     *
     * @param list<int>|int|null $websites the website IDs, or one website ID, or null for the current website
     * @return $this
     */
    public function addWebsiteFilter(array|int|null $websites = null): static
    {
        if (!is_array($websites)) {
            $websites = [(int) Mage::app()->getWebsite($websites)->getId()];
        }

        $this->_productLimitationFilters['website_ids'] = $websites;
        $this->_applyProductLimitations();

        return $this;
    }

    /**
     * Get filters applied to collection
     *
     * @return LimitationFilters
     */
    public function getLimitationFilters(): array
    {
        return $this->_productLimitationFilters;
    }

    /**
     * Specify category filter for product collection
     *
     * @return $this
     */
    public function addCategoryFilter(Mage_Catalog_Model_Category $category): static
    {
        $this->_productLimitationFilters['category_id'] = (int) $category->getId();
        if ($category->getIsAnchor()) {
            unset($this->_productLimitationFilters['category_is_anchor']);
        } else {
            $this->_productLimitationFilters['category_is_anchor'] = 1;
        }

        if ($this->getStoreId() == Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID) {
            $this->_applyZeroStoreProductLimitations();
        } else {
            $this->_applyProductLimitations();
        }

        return $this;
    }

    /**
     * Join minimal price attribute to result
     *
     * @return $this
     */
    public function joinMinimalPrice(): static
    {
        $this->addAttributeToSelect('price')
             ->addAttributeToSelect('minimal_price');
        return $this;
    }

    /**
     * Retrieve max value by attribute
     */
    public function getMaxAttributeValue(string $attribute): string|int|float|null
    {
        $select        = clone $this->getSelect();
        $attribute     = $this->getEntity()->getAttribute($attribute);
        $attributeCode = $attribute->getAttributeCode();
        $tableAlias    = $attributeCode . '_max_value';
        $fieldAlias    = 'max_' . $attributeCode;
        $condition  = 'e.entity_id = ' . $tableAlias . '.entity_id
            AND ' . $this->_getConditionSql($tableAlias . '.attribute_id', $attribute->getId());

        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::GROUP);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);
        $select->join(
            [$tableAlias => $attribute->getBackend()->getTable()],
            $condition,
            [$fieldAlias => new Maho\Db\Expr('MAX(' . $tableAlias . '.value)')],
        );

        $data = $this->getConnection()->fetchRow($select);
        return $data[$fieldAlias] ?? null;
    }

    /**
     * Retrieve ranging product count for attribute range
     *
     * @return array<int, int> the product count, by range number
     */
    public function getAttributeValueCountByRange(string $attribute, int $range): array
    {
        $select        = clone $this->getSelect();
        $attribute     = $this->getEntity()->getAttribute($attribute);
        $attributeCode = $attribute->getAttributeCode();
        $tableAlias    = $attributeCode . '_range_count_value';

        $condition  = 'e.entity_id = ' . $tableAlias . '.entity_id
            AND ' . $this->_getConditionSql($tableAlias . '.attribute_id', $attribute->getId());

        $rangeExpr = new Maho\Db\Expr('CEIL((' . $tableAlias . '.value+0.01)/' . $range . ')');

        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::GROUP);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);
        $select->join(
            [$tableAlias => $attribute->getBackend()->getTable()],
            $condition,
            [
                'count_' . $attributeCode => new Maho\Db\Expr('COUNT(DISTINCT e.entity_id)'),
                'range_' . $attributeCode => $rangeExpr,
            ],
        )
            ->group($rangeExpr);

        $data   = $this->getConnection()->fetchAll($select);
        $res    = [];

        foreach ($data as $row) {
            $res[(int) $row['range_' . $attributeCode]] = (int) $row['count_' . $attributeCode];
        }
        return $res;
    }

    /**
     * Retrieve product count by some value of attribute
     *
     * @return array<int|string, int> the product count, by attribute value
     */
    public function getAttributeValueCount(string $attribute): array
    {
        $select        = clone $this->getSelect();
        $attribute     = $this->getEntity()->getAttribute($attribute);
        $attributeCode = $attribute->getAttributeCode();
        $tableAlias    = $attributeCode . '_value_count';

        $condition  = 'e.entity_id=' . $tableAlias . '.entity_id
            AND ' . $this->_getConditionSql($tableAlias . '.attribute_id', $attribute->getId());

        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::GROUP);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);
        $select->join(
            [$tableAlias => $attribute->getBackend()->getTable()],
            $condition,
            [
                'count_' . $attributeCode => new Maho\Db\Expr('COUNT(DISTINCT e.entity_id)'),
                'value_' . $attributeCode => new Maho\Db\Expr($tableAlias . '.value'),
            ],
        )
            ->group($tableAlias . '.value');

        $data   = $this->getConnection()->fetchAll($select);
        $res    = [];

        foreach ($data as $row) {
            $res[$row['value_' . $attributeCode]] = (int) $row['count_' . $attributeCode];
        }
        return $res;
    }

    /**
     * Return all attribute values as array in form:
     * [
     *   [entity_id_1] => [
     *          [store_id_1] => store_value_1,
     *          [store_id_2] => store_value_2,
     *          ...
     *          [store_id_n] => store_value_n
     *   ],
     *   ...
     * ]
     *
     * @param string $attribute attribute code
     * @return array<int, array<int, DbValue>>
     */
    public function getAllAttributeValues(string|false|null $attribute): array
    {
        $select    = clone $this->getSelect();
        $attribute = $this->getEntity()->getAttribute($attribute);

        $select->reset()
            ->from($attribute->getBackend()->getTable(), ['entity_id', 'store_id', 'value'])
            ->where('attribute_id = ?', (int) $attribute->getId());

        $data = $this->getConnection()->fetchAll($select);
        $res  = [];

        foreach ($data as $row) {
            $res[(int) $row['entity_id']][(int) $row['store_id']] = $row['value'];
        }

        return $res;
    }

    /**
     * Get SQL for get record count without left JOINs
     */
    #[\Override]
    public function getSelectCountSql(): Maho\Db\Select
    {
        return $this->_getSelectCountSql();
    }

    /**
     * Get SQL for get record count
     */
    protected function _getSelectCountSql(?Maho\Db\Select $select = null, bool $resetLeftJoins = true): Maho\Db\Select
    {
        $this->_renderFilters();
        $countSelect = (is_null($select))
            ? $this->_getClearSelect()
            : $this->_buildClearSelect($select);
        // Clear GROUP condition for count method
        $countSelect->reset(Maho\Db\Select::GROUP);
        $countSelect->columns('COUNT(DISTINCT e.entity_id)');
        if ($resetLeftJoins) {
            $countSelect->resetJoinLeft();
        }
        return $countSelect;
    }

    /**
     * Prepare statistics data
     *
     * @return $this
     */
    protected function _prepareStatisticsData(): static
    {
        $select = clone $this->getSelect();
        $priceExpression = $this->getPriceExpression($select) . ' ' . $this->getAdditionalPriceExpression($select);
        $currencyRate = $this->getCurrencyRate();
        $adapter = $this->getConnection();
        $roundedMaxExpr = $adapter->getRoundSql("MAX({$priceExpression}) * {$currencyRate}", 2);
        $roundedMinExpr = $adapter->getRoundSql("MIN({$priceExpression}) * {$currencyRate}", 2);
        $roundedStdExpr = $adapter->getRoundSql("({$priceExpression}) * {$currencyRate}", 2);
        $select = $this->_getSelectCountSql($select, false);
        $select->columns([
            'max' => $roundedMaxExpr,
            'min' => $roundedMinExpr,
            'std' => $adapter->getStandardDeviationSql($roundedStdExpr),
        ]);
        $select->where($this->getPriceExpression($select) . ' IS NOT NULL');
        $result = $this->getConnection()->query($select, $this->_bindParams);
        // Fetch as numeric array (fetch mode 3 = numeric)
        $row = $result->fetch(3);
        $this->_pricesCount = (int) $row[0];
        $this->_maxPrice = (float) $row[1];
        $this->_minPrice = (float) $row[2];
        $this->_priceStandardDeviation = (float) $row[3];

        return $this;
    }

    /**
     * Retrieve clear select
     */
    protected function _getClearSelect(): Maho\Db\Select
    {
        return $this->_buildClearSelect();
    }

    /**
     * Build clear select
     *
     * @param Maho\Db\Select $select
     */
    protected function _buildClearSelect(?Maho\Db\Select $select = null): Maho\Db\Select
    {
        $select ??= clone $this->getSelect();
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);
        $select->reset(Maho\Db\Select::COLUMNS);

        return $select;
    }

    #[\Override]
    public function getAllIds(?int $limit = null, ?int $offset = null): array
    {
        $idsSelect = $this->_getClearSelect();
        $idsSelect->columns('e.' . $this->getEntity()->getIdFieldName());
        $idsSelect->limit($limit, $offset);
        $idsSelect->resetJoinLeft();

        return $this->getConnection()->fetchIds($idsSelect, $this->_bindParams);
    }

    /**
     * Retrieve product count select for categories
     */
    public function getProductCountSelect(): Maho\Db\Select
    {
        if ($this->_productCountSelect === null) {
            $this->_productCountSelect = clone $this->getSelect();
            $this->_productCountSelect->reset(Maho\Db\Select::COLUMNS)
                ->reset(Maho\Db\Select::GROUP)
                ->reset(Maho\Db\Select::ORDER)
                ->distinct(false)
                ->join(
                    ['count_table' => $this->getTable('catalog/category_product_index')],
                    'count_table.product_id = e.entity_id',
                    [
                        'count_table.category_id',
                        'product_count' => new Maho\Db\Expr('COUNT(DISTINCT count_table.product_id)'),
                    ],
                )
                ->where('count_table.store_id = ?', $this->getStoreId())
                ->group('count_table.category_id');
        }

        return $this->_productCountSelect;
    }

    /**
     * Destruct product count select
     *
     * @return $this
     */
    public function unsProductCountSelect(): static
    {
        $this->_productCountSelect = null;
        return $this;
    }

    /**
     * Adding product count to categories collection
     *
     * @return $this
     */
    public function addCountToCategories(Mage_Eav_Model_Entity_Collection_Abstract $categoryCollection): static
    {
        $isAnchor    = [];
        $isNotAnchor = [];
        foreach ($categoryCollection as $category) {
            if ($category->getIsAnchor()) {
                $isAnchor[]    = $category->getId();
            } else {
                $isNotAnchor[] = $category->getId();
            }
        }
        $productCounts = [];
        if ($isAnchor || $isNotAnchor) {
            $select = $this->getProductCountSelect();

            Mage::dispatchEvent(
                'catalog_product_collection_before_add_count_to_categories',
                ['collection' => $this],
            );

            if ($isAnchor) {
                $anchorStmt = clone $select;
                $anchorStmt->limit(); //reset limits
                $anchorStmt->where('count_table.category_id IN (?)', $isAnchor);
                $productCounts += $this->getConnection()->fetchPairs($anchorStmt);
            }
            if ($isNotAnchor) {
                $notAnchorStmt = clone $select;
                $notAnchorStmt->limit(); //reset limits
                $notAnchorStmt->where('count_table.category_id IN (?)', $isNotAnchor);
                $notAnchorStmt->where('count_table.is_parent = 1');
                $productCounts += $this->getConnection()->fetchPairs($notAnchorStmt);
            }
            $this->unsProductCountSelect();
        }

        foreach ($categoryCollection as $category) {
            $_count = $productCounts[$category->getId()] ?? 0;
            $category->setProductCount($_count);
        }

        return $this;
    }

    /**
     * Retrieve unique attribute set ids in collection
     *
     * @return list<int>
     */
    public function getSetIds(): array
    {
        $select = clone $this->getSelect();
        $select->reset(Maho\Db\Select::COLUMNS);
        $select->distinct(true);
        $select->columns('attribute_set_id');
        return array_map(intval(...), $this->getConnection()->fetchCol($select));
    }

    /**
     * Return array of unique product type ids in collection
     *
     * @return list<string>
     */
    public function getProductTypeIds(): array
    {
        $select = clone $this->getSelect();
        $select->reset(Maho\Db\Select::COLUMNS);
        $select->distinct(true);
        $select->columns('type_id');
        return array_map(strval(...), $this->getConnection()->fetchCol($select));
    }

    /**
     * Add URL rewrites data to product
     * If collection loadded - run processing else set flag
     *
     * @param int|string $categoryId
     * @return $this
     */
    public function addUrlRewrite(int|string|null $categoryId = ''): static
    {
        $this->_addUrlRewrite = true;
        if (Mage::getStoreConfig(Mage_Catalog_Helper_Product::XML_PATH_PRODUCT_URL_USE_CATEGORY, $this->getStoreId())) {
            $this->_urlRewriteCategory = $categoryId;
        } else {
            $this->_urlRewriteCategory = 0;
        }

        if ($this->isLoaded()) {
            $this->_addUrlRewrite();
        }

        return $this;
    }

    /**
     * Add URL rewrites to collection
     */
    protected function _addUrlRewrite(): void
    {
        $urlRewrites = null;
        if ($this->_cacheConf) {
            if (!($urlRewrites = Mage::app()->loadCache($this->_cacheConf['prefix'] . 'urlrewrite'))) {
                $urlRewrites = null;
            }
        }

        if (!$urlRewrites) {
            $productIds = [];
            foreach ($this->getItems() as $item) {
                $productIds[] = (int) $item->getEntityId();
            }
            if (!count($productIds)) {
                return;
            }

            $select = $this->_factory->getProductUrlRewriteHelper()
                ->getTableSelect($productIds, $this->_urlRewriteCategory, Mage::app()->getStore($this->getStoreId())->getId());

            $urlRewrites = [];
            foreach ($this->getConnection()->fetchAll($select) as $row) {
                $urlRewrites[$row['product_id']] ??= $row['request_path'];
            }

            if ($this->_cacheConf) {
                Mage::app()->saveCache(
                    $urlRewrites,
                    $this->_cacheConf['prefix'] . 'urlrewrite',
                    array_merge($this->_cacheConf['tags'], [Mage_Catalog_Model_Product_Url::CACHE_TAG]),
                    $this->_cacheLifetime,
                );
            }
        }

        foreach ($this->getItems() as $item) {
            if (empty($this->_urlRewriteCategory)) {
                $item->setDoNotUseCategoryId(true);
            }
            if (isset($urlRewrites[$item->getEntityId()])) {
                $item->setData('request_path', $urlRewrites[$item->getEntityId()]);
            } else {
                $item->setData('request_path', false);
            }
        }
    }

    /**
     * Join prices from price rules to products collection
     *
     * @return $this
     */
    protected function _joinPriceRules(): static
    {
        if (!$this->isModuleEnabled('Mage_CatalogRule', 'catalog')) {
            return $this;
        }
        $wId = Mage::app()->getWebsite()->getId();
        $gId = Mage::helper('customer')->getCurrentGroupId();

        $storeDate = Mage::app()->getLocale()->utcToStore($this->getStoreId());
        $conditions  = 'price_rule.product_id = e.entity_id AND ';
        $conditions .= "price_rule.rule_date = '" . Mage::app()->getLocale()->formatDateForDb($storeDate, withTime: false) . "' AND ";
        $conditions .= $this->getConnection()->quoteInto('price_rule.website_id = ? AND', $wId);
        $conditions .= $this->getConnection()->quoteInto('price_rule.customer_group_id = ?', $gId);

        $this->getSelect()->joinLeft(
            ['price_rule' => $this->getTable('catalogrule/rule_product_price')],
            $conditions,
            ['rule_price' => 'rule_price'],
        );
        return $this;
    }

    /**
     * Add final price to the product
     *
     * @return $this
     */
    protected function _addFinalPrice(): static
    {
        foreach ($this->_items as $product) {
            $basePrice = $product->getPrice();
            $specialPrice = $product->getSpecialPrice();
            $specialPriceFrom = $product->getSpecialFromDate();
            $specialPriceTo = $product->getSpecialToDate();
            $rulePrice = $product->getData('_rule_price');

            $finalPrice = $product->getPriceModel()->calculatePrice(
                $basePrice,
                $specialPrice,
                $specialPriceFrom,
                $specialPriceTo,
                $rulePrice,
                null,
                null,
                $product->getId(),
            );

            $product->setCalculatedFinalPrice($finalPrice);
        }

        return $this;
    }

    /**
     * Retrieve all ids
     *
     * @return list<int>
     */
    public function getAllIdsCache(bool $resetCache = false): array
    {
        $ids = null;
        if (!$resetCache) {
            $ids = $this->_allIdsCache;
        }

        if (is_null($ids)) {
            $ids = array_map(intval(...), $this->getAllIds());
            $this->setAllIdsCache($ids);
        }

        return $ids;
    }

    /**
     * Set all ids
     *
     * @param list<int> $value
     * @return $this
     */
    public function setAllIdsCache(array $value): static
    {
        $this->_allIdsCache = $value;
        return $this;
    }

    /**
     * Add Price Data to result
     *
     * @param int $customerGroupId
     * @param int $websiteId
     * @return $this
     */
    public function addPriceData(?int $customerGroupId = null, ?int $websiteId = null): static
    {
        $this->_productLimitationFilters['use_price_index'] = true;

        if (!isset($this->_productLimitationFilters['customer_group_id']) && is_null($customerGroupId)) {
            $customerGroupId = Mage::helper('customer')->getCurrentGroupId();
        }
        if (!isset($this->_productLimitationFilters['website_id']) && is_null($websiteId)) {
            $websiteId       = Mage::app()->getStore($this->getStoreId())->getWebsiteId();
        }

        if (!is_null($customerGroupId)) {
            $this->_productLimitationFilters['customer_group_id'] = $customerGroupId;
        }
        if (!is_null($websiteId)) {
            $this->_productLimitationFilters['website_id'] = $websiteId;
        }

        $this->_applyProductLimitations();

        return $this;
    }

    /**
     * @param array<string>|int|string|false|null $attribute
     */
    #[\Override]
    public function addAttributeToSelect(array|string|int|false|null $attribute, string|bool $joinType = false): static
    {
        $attribute = is_array($attribute)
            ? array_map(Mage_Catalog_Helper_Image::mapDeprecatedAttribute(...), $attribute)
            : Mage_Catalog_Helper_Image::mapDeprecatedAttribute($attribute);
        return parent::addAttributeToSelect($attribute, $joinType);
    }

    /**
     * @param array<int|string, array<int|string, array<int|string, bool|float|int|Maho\Db\Expr|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|float|int|string|null $condition
     */
    #[\Override]
    public function addAttributeToFilter(Mage_Eav_Model_Entity_Attribute_Interface|array|string|int|null $attribute, array|string|int|float|bool|null $condition = null, string $joinType = 'inner'): static
    {
        $this->_allIdsCache = null;
        $attribute = Mage_Catalog_Helper_Image::mapDeprecatedAttribute($attribute);

        if (is_string($attribute) && $attribute == 'is_saleable') {
            $columns = $this->getSelect()->getPart(Maho\Db\Select::COLUMNS);
            foreach ($columns as $columnEntry) {
                [$correlationName, $column, $alias] = $columnEntry;
                if ($alias == 'is_saleable') {
                    if ($column instanceof Maho\Db\Expr) {
                        $field = $column;
                    } else {
                        $adapter = $this->getSelect()->getAdapter();
                        if (empty($correlationName)) {
                            $field = $adapter->quoteColumnAs($column, $alias, true);
                        } else {
                            $field = $adapter->quoteColumnAs([$correlationName, $column], $alias, true);
                        }
                    }
                    $this->getSelect()->where("{$field} = ?", $condition);
                    break;
                }
            }

            return $this;
        }
        return parent::addAttributeToFilter($attribute, $condition, $joinType);
    }

    /**
     * Add requere tax percent flag for product collection
     *
     * @return $this
     */
    public function addTaxPercents(): static
    {
        $this->_addTaxPercents = true;
        return $this;
    }

    /**
     * Get require tax percent flag value
     */
    public function requireTaxPercent(): bool
    {
        return $this->_addTaxPercents;
    }

    /**
     * Adding product custom options to result collection
     *
     * @return $this
     */
    public function addOptionsToResult(): static
    {
        $productIds = [];
        foreach ($this as $product) {
            $productIds[] = $product->getId();
        }
        if (!empty($productIds)) {
            $storeId = $this->getStoreId();
            $options = Mage::getModel('catalog/product_option')
                ->getCollection()
                ->addTitleToResult($storeId)
                ->addPriceToResult($storeId)
                ->addProductToFilter($productIds)
                ->addValuesToResult($storeId);

            foreach ($options as $option) {
                if ($this->getItemById($option->getProductId())) {
                    $this->getItemById($option->getProductId())->addOption($option);
                }
            }
        }

        return $this;
    }

    /**
     * Filter products with required options
     *
     * @return $this
     */
    public function addFilterByRequiredOptions(): static
    {
        $this->addAttributeToFilter('required_options', [['neq' => '1'], ['null' => true]], 'left');
        return $this;
    }

    /**
     * Set product visibility filter for enabled products
     *
     * @param list<int> $visibility
     * @return $this
     */
    public function setVisibility(array $visibility): static
    {
        $this->_productLimitationFilters['visibility'] = $visibility;
        $this->_applyProductLimitations();

        return $this;
    }

    #[\Override]
    public function addAttributeToSort(?string $attribute, string $dir = self::SORT_ORDER_ASC): static
    {
        $attribute = Mage_Catalog_Helper_Image::mapDeprecatedAttribute($attribute);
        if ($attribute == 'position') {
            if (isset($this->_joinFields[$attribute])) {
                $this->getSelect()->order($this->_getAttributeFieldName($attribute) . ' ' . $dir);
                return $this;
            }
            // optimize if using cat index
            $filters = $this->_productLimitationFilters;
            if (isset($filters['category_id']) || isset($filters['visibility'])) {
                $this->getSelect()->order(['cat_index.position ' . $dir, 'e.entity_id ' . $dir]);
            } else {
                $this->getSelect()->order('e.entity_id ' . $dir);
            }
            return $this;
        }
        if ($attribute == 'is_saleable') {
            $this->getSelect()->order('is_saleable ' . $dir);
            return $this;
        }
        if ($attribute === Mage_Catalog_Model_Config::SORT_NEWEST) {
            $dir = strtoupper((string) $dir) === self::SORT_ORDER_DESC ? 'DESC' : 'ASC';
            $this->getSelect()->order(['e.created_at ' . $dir, 'e.entity_id ' . $dir]);
            return $this;
        }
        if ($attribute === Mage_Catalog_Model_Config::SORT_BESTSELLERS) {
            return $this->_addRollingSort('sales/bestsellers_aggregated_rolling', 'qty_ordered', $dir);
        }
        if ($attribute === Mage_Catalog_Model_Config::SORT_MOST_VIEWED) {
            return $this->_addRollingSort('reports/viewed_aggregated_rolling', 'views_num', $dir);
        }

        $storeId = $this->getStoreId();
        if ($attribute == 'price' && $storeId != 0) {
            $this->addPriceData();
            $this->getSelect()->order("price_index.min_price {$dir}");

            return $this;
        }

        $attrInstance = $this->getEntity()->getAttribute($attribute);
        if ($attrInstance && $attrInstance->usesSource()) {
            $attrInstance->getSource()
                ->addValueSortToCollection($this, $dir);
            return $this;
        }

        return parent::addAttributeToSort($attribute, $dir);
    }

    /**
     * Sort by a column of a rolling statistics table for the store of the collection.
     * A product with no row goes last, in both directions.
     *
     * @return $this
     */
    protected function _addRollingSort(string $table, string $column, string $dir): static
    {
        $alias = 'rolling_' . $column;
        $select = $this->getSelect();
        if (!array_key_exists($alias, $select->getPart(Maho\Db\Select::FROM))) {
            $select->joinLeft(
                [$alias => $this->getTable($table)],
                "{$alias}.product_id = e.entity_id AND {$alias}.store_id = " . (int) $this->getStoreId(),
                [],
            );
        }
        $dir = strtoupper($dir) === self::SORT_ORDER_DESC ? 'DESC' : 'ASC';
        $select->order([
            new Maho\Db\Expr("CASE WHEN {$alias}.{$column} IS NULL THEN 1 ELSE 0 END ASC"),
            new Maho\Db\Expr("{$alias}.{$column} {$dir}"),
            new Maho\Db\Expr('e.entity_id ASC'),
        ]);
        return $this;
    }

    /**
     * Sort the products that are in stock before the products that are out of stock.
     * Call it before the other sorts of the collection, which then order the products inside each group.
     */
    public function addOutOfStockLastSort(): static
    {
        $websiteId = Mage::getResourceSingleton('cataloginventory/stock_status')->getWebsiteIdOfStore((int) $this->getStoreId());
        $this->getSelect()
            ->joinLeft(
                ['stock_status_sort' => $this->getTable('cataloginventory/stock_status')],
                'stock_status_sort.product_id = e.entity_id'
                    . " AND stock_status_sort.website_id = {$websiteId}"
                    . ' AND stock_status_sort.stock_id = ' . Mage_CatalogInventory_Model_Stock::DEFAULT_STOCK_ID,
                [],
            )
            ->order(new Maho\Db\Expr('COALESCE(stock_status_sort.stock_status, 0) DESC'));
        return $this;
    }

    /**
     * Prepare limitation filters
     *
     * @return $this
     */
    protected function _prepareProductLimitationFilters(): static
    {
        if (isset($this->_productLimitationFilters['visibility'])
            && !isset($this->_productLimitationFilters['store_id'])
        ) {
            $this->_productLimitationFilters['store_id'] = $this->getStoreId();
        }
        if (isset($this->_productLimitationFilters['category_id'])
            && !isset($this->_productLimitationFilters['store_id'])
        ) {
            $this->_productLimitationFilters['store_id'] = $this->getStoreId();
        }
        if (isset($this->_productLimitationFilters['store_id'])
            && isset($this->_productLimitationFilters['visibility'])
            && !isset($this->_productLimitationFilters['category_id'])
        ) {
            $this->_productLimitationFilters['category_id'] = Mage::app()
                ->getStore($this->_productLimitationFilters['store_id'])
                ->getRootCategoryId();
        }

        return $this;
    }

    /**
     * Join website product limitation
     *
     * @return $this
     */
    protected function _productLimitationJoinWebsite(): static
    {
        $joinWebsite = false;
        $filters     = $this->_productLimitationFilters;
        $conditions  = ['product_website.product_id = e.entity_id'];
        $table       = $this->getTable('catalog/product_website');

        if (isset($filters['website_ids'])) {
            $joinWebsite = true;
            if (count($filters['website_ids']) > 1) {
                // One row for each product: a DISTINCT on the collection breaks a sort by an expression
                $table = $this->getConnection()->select()
                    ->distinct(true)
                    ->from($table, ['product_id'])
                    ->where('website_id IN(?)', $filters['website_ids']);
            } else {
                $conditions[] = $this->getConnection()
                    ->quoteInto('product_website.website_id IN(?)', $filters['website_ids']);
            }
        } elseif (isset($filters['store_id'])
            && (!isset($filters['visibility']) && !isset($filters['category_id']))
        ) {
            $joinWebsite = true;
            $websiteId = Mage::app()->getStore($filters['store_id'])->getWebsiteId();
            $conditions[] = $this->getConnection()
                ->quoteInto('product_website.website_id = ?', $websiteId);
        }

        $fromPart = $this->getSelect()->getPart(Maho\Db\Select::FROM);
        if (isset($fromPart['product_website'])) {
            if (!$joinWebsite) {
                unset($fromPart['product_website']);
            } else {
                $fromPart['product_website']['tableName'] = $table;
                $fromPart['product_website']['joinCondition'] = implode(' AND ', $conditions);
            }
            $this->getSelect()->setPart(Maho\Db\Select::FROM, $fromPart);
        } elseif ($joinWebsite) {
            $this->getSelect()->join(
                ['product_website' => $table],
                implode(' AND ', $conditions),
                [],
            );
        }

        return $this;
    }

    /**
     * Join additional (alternative) store visibility filter
     *
     * @return $this
     */
    protected function _productLimitationJoinStore(): static
    {
        $filters = $this->_productLimitationFilters;
        if (!isset($filters['store_table'])) {
            return $this;
        }

        $hasColumn = false;
        foreach ($this->getSelect()->getPart(Maho\Db\Select::COLUMNS) as $columnEntry) {
            [, , $alias] = $columnEntry;
            if ($alias == 'visibility') {
                $hasColumn = true;
            }
        }
        if (!$hasColumn) {
            $this->getSelect()->columns('visibility', 'cat_index');
        }

        $fromPart = $this->getSelect()->getPart(Maho\Db\Select::FROM);
        if (!isset($fromPart['store_index'])) {
            $this->getSelect()->joinLeft(
                ['store_index' => $this->getTable('core/store')],
                'store_index.store_id = ' . $filters['store_table'] . '.store_id',
                [],
            );
        }
        if (!isset($fromPart['store_group_index'])) {
            $this->getSelect()->joinLeft(
                ['store_group_index' => $this->getTable('core/store_group')],
                'store_index.group_id = store_group_index.group_id',
                [],
            );
        }
        if (!isset($fromPart['store_cat_index'])) {
            $this->getSelect()->joinLeft(
                ['store_cat_index' => $this->getTable('catalog/category_product_index')],
                implode(' AND ', [
                    'store_cat_index.product_id = e.entity_id',
                    'store_cat_index.store_id = ' . $filters['store_table'] . '.store_id',
                    'store_cat_index.category_id=store_group_index.root_category_id',
                ]),
                ['store_visibility' => 'visibility'],
            );
        }
        // Avoid column duplication problems
        $helper = Mage::getResourceHelper('core');
        $helper->prepareColumnsList($this->getSelect());

        $whereCond = implode(' OR ', [
            $this->getConnection()->quoteInto('cat_index.visibility IN(?)', $filters['visibility']),
            $this->getConnection()->quoteInto('store_cat_index.visibility IN(?)', $filters['visibility']),
        ]);

        $wherePart = $this->getSelect()->getPart(Maho\Db\Select::WHERE);
        $hasCond   = false;
        foreach ($wherePart as $cond) {
            if ($cond == '(' . $whereCond . ')') {
                $hasCond = true;
            }
        }

        if (!$hasCond) {
            $this->getSelect()->where($whereCond);
        }

        return $this;
    }

    /**
     * Join Product Price Table
     *
     * @return $this
     */
    protected function _productLimitationJoinPrice(): static
    {
        return $this->_productLimitationPrice();
    }

    /**
     * Join Product Price Table with left-join possibility
     *
     * @return $this
     * @throws Doctrine\DBAL\Exception
     * @see Mage_Catalog_Model_Resource_Product_Collection::_productLimitationJoinPrice()
     */
    protected function _productLimitationPrice(bool $joinLeft = false): static
    {
        $filters = $this->_productLimitationFilters;
        if (empty($filters['use_price_index'])) {
            return $this;
        }

        $helper     = Mage::getResourceHelper('core');
        $connection = $this->getConnection();
        $select     = $this->getSelect();
        $joinCond = implode(' AND ', [
            'price_index.entity_id = e.entity_id',
            $connection->quoteInto('price_index.website_id = ?', $filters['website_id']),
            $connection->quoteInto('price_index.customer_group_id = ?', $filters['customer_group_id']),
        ]);

        $fromPart = $select->getPart(Maho\Db\Select::FROM);
        if (!isset($fromPart['price_index'])) {
            $least       = $connection->getLeastSql(['price_index.min_price', 'price_index.tier_price']);
            $minimalExpr = $connection->getCheckSql(
                'price_index.tier_price IS NOT NULL',
                $least,
                'price_index.min_price',
            );
            $colls       = ['price', 'tax_class_id', 'final_price',
                'minimal_price' => $minimalExpr , 'min_price', 'max_price', 'tier_price'];
            $tableName = ['price_index' => $this->getTable('catalog/product_index_price')];
            if ($joinLeft) {
                $select->joinLeft($tableName, $joinCond, $colls);
            } else {
                $select->join($tableName, $joinCond, $colls);
            }
            // Set additional field filters
            foreach ($this->_priceDataFieldFilters as $filterData) {
                $select->where(call_user_func_array(sprintf(...), $filterData));
            }
        } else {
            $fromPart['price_index']['joinCondition'] = $joinCond;
            $select->setPart(Maho\Db\Select::FROM, $fromPart);
        }
        //Clean duplicated fields
        $helper->prepareColumnsList($select);

        return $this;
    }

    /**
     * Apply front-end price limitation filters to the collection
     *
     * @return $this
     */
    public function applyFrontendPriceLimitations(): static
    {
        $this->_productLimitationFilters['use_price_index'] = true;
        if (!isset($this->_productLimitationFilters['customer_group_id'])) {
            $customerGroupId = Mage::helper('customer')->getCurrentGroupId();
            $this->_productLimitationFilters['customer_group_id'] = $customerGroupId;
        }
        if (!isset($this->_productLimitationFilters['website_id'])) {
            $websiteId = Mage::app()->getStore($this->getStoreId())->getWebsiteId();
            $this->_productLimitationFilters['website_id'] = $websiteId;
        }
        $this->_applyProductLimitations();
        return $this;
    }

    /**
     * Apply limitation filters to collection
     * Method allows using one time category product index table (or product website table)
     * for different combinations of store_id/category_id/visibility filter states
     * Method supports multiple changes in one collection object for this parameters
     *
     * @return $this
     */
    protected function _applyProductLimitations(): static
    {
        Mage::dispatchEvent('catalog_product_collection_apply_limitations_before', [
            'collection'  => $this,
            'category_id' => $this->_productLimitationFilters['category_id'] ?? null,
        ]);
        $this->_prepareProductLimitationFilters();
        $this->_productLimitationJoinWebsite();
        $this->_productLimitationJoinPrice();
        $filters = $this->_productLimitationFilters;

        if (!isset($filters['category_id']) && !isset($filters['visibility'])) {
            return $this;
        }

        $conditions = [
            'cat_index.product_id=e.entity_id',
            $this->getConnection()->quoteInto('cat_index.store_id=?', $filters['store_id']),
        ];
        if (isset($filters['visibility']) && !isset($filters['store_table'])) {
            $conditions[] = $this->getConnection()
                ->quoteInto('cat_index.visibility IN(?)', $filters['visibility']);
        }

        if (!$this->getFlag('disable_root_category_filter')) {
            $conditions[] = $this->getConnection()->quoteInto('cat_index.category_id = ?', $filters['category_id']);
        }

        if (isset($filters['category_is_anchor'])) {
            $conditions[] = $this->getConnection()
                ->quoteInto('cat_index.is_parent=?', $filters['category_is_anchor']);
        }

        $joinCond = implode(' AND ', $conditions);
        $fromPart = $this->getSelect()->getPart(Maho\Db\Select::FROM);
        if (isset($fromPart['cat_index'])) {
            $fromPart['cat_index']['joinCondition'] = $joinCond;
            $this->getSelect()->setPart(Maho\Db\Select::FROM, $fromPart);
        } else {
            $this->getSelect()->join(
                ['cat_index' => $this->getTable('catalog/category_product_index')],
                $joinCond,
                ['cat_index_position' => 'position'],
            );
        }

        $this->_productLimitationJoinStore();

        Mage::dispatchEvent('catalog_product_collection_apply_limitations_after', [
            'collection' => $this,
        ]);

        return $this;
    }

    /**
     * Apply limitation filters to collection base on API
     * Method allows using one time category product table
     * for combinations of category_id filter states
     *
     * @return $this
     */
    protected function _applyZeroStoreProductLimitations(): static
    {
        $filters = $this->_productLimitationFilters;

        $conditions = [
            'cat_pro.product_id=e.entity_id',
            $this->getConnection()->quoteInto('cat_pro.category_id=?', $filters['category_id']),
        ];
        $joinCond = implode(' AND ', $conditions);

        $fromPart = $this->getSelect()->getPart(Maho\Db\Select::FROM);
        if (isset($fromPart['cat_pro'])) {
            $fromPart['cat_pro']['joinCondition'] = $joinCond;
            $this->getSelect()->setPart(Maho\Db\Select::FROM, $fromPart);
        } else {
            $this->getSelect()->join(
                ['cat_pro' => $this->getTable('catalog/category_product')],
                $joinCond,
                ['cat_index_position' => 'position'],
            );
        }
        $this->_joinFields['position'] = [
            'table' => 'cat_pro',
            'field' => 'position',
        ];

        return $this;
    }

    /**
     * Add category ids to loaded items
     *
     * @return $this
     */
    public function addCategoryIds(): static
    {
        if ($this->getFlag('category_ids_added')) {
            return $this;
        }
        $ids = array_keys($this->_items);
        if (empty($ids)) {
            return $this;
        }

        $select = $this->getConnection()->select();

        $select->from($this->_productCategoryTable, ['product_id', 'category_id']);
        $select->where('product_id IN (?)', $ids);

        $data = $this->getConnection()->fetchAll($select);

        $categoryIds = [];
        foreach ($data as $info) {
            if (isset($categoryIds[$info['product_id']])) {
                $categoryIds[$info['product_id']][] = $info['category_id'];
            } else {
                $categoryIds[$info['product_id']] = [$info['category_id']];
            }
        }

        foreach ($this->getItems() as $item) {
            $productId = $item->getId();
            if (isset($categoryIds[$productId])) {
                $item->setCategoryIds($categoryIds[$productId]);
            } else {
                $item->setCategoryIds([]);
            }
        }

        $this->setFlag('category_ids_added', true);
        return $this;
    }

    /**
     * Add tier price data to loaded items
     *
     * @return $this
     */
    public function addTierPriceData(): static
    {
        if ($this->getFlag('tier_price_added')) {
            return $this;
        }

        $tierPrices = [];
        $productIds = [];
        foreach ($this->getItems() as $item) {
            $productIds[] = $item->getId();
            $tierPrices[$item->getId()] = [];
        }
        if (!$productIds) {
            return $this;
        }

        /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
        $attribute = $this->getAttribute('tier_price');
        $websiteId = 0;
        if (!$attribute->isScopeGlobal() && $this->getStoreId()) {
            $websiteId = Mage::app()->getStore($this->getStoreId())->getWebsiteId();
        }

        $adapter   = $this->getConnection();
        $columns   = [
            'price_id'      => 'value_id',
            'website_id'    => 'website_id',
            'all_groups'    => 'all_groups',
            'cust_group'    => 'customer_group_id',
            'price_qty'     => 'qty',
            'price'         => 'value',
            'product_id'    => 'entity_id',
        ];
        $select  = $adapter->select()
            ->from($this->getTable('catalog/product_attribute_tier_price'), $columns)
            ->where('entity_id IN(?)', $productIds)
            ->order(['entity_id','qty']);

        if ($websiteId == '0') {
            $select->where('website_id = ?', $websiteId);
        } else {
            $select->where('website_id IN(?)', ['0', $websiteId]);
        }

        foreach ($adapter->fetchAll($select) as $row) {
            $tierPrices[$row['product_id']][] = [
                'website_id'    => $row['website_id'],
                'cust_group'    => $row['all_groups'] ? Mage_Customer_Model_Group::CUST_GROUP_ALL : $row['cust_group'],
                'price_qty'     => $row['price_qty'],
                'price'         => $row['price'],
                'website_price' => $row['price'],

            ];
        }

        /** @var Mage_Catalog_Model_Product_Attribute_Backend_Tierprice $backend */
        $backend = $attribute->getBackend();

        foreach ($this->getItems() as $item) {
            $data = $tierPrices[$item->getId()];
            if (!empty($data) && $websiteId) {
                $data = $backend->preparePriceData($data, $item->getTypeId(), $websiteId);
            }
            $item->setData('tier_price', $data);
        }

        $this->setFlag('tier_price_added', true);
        return $this;
    }

    /**
     * Add field comparison expression
     *
     * @param string $comparisonFormat - expression for sprintf()
     * @param list<string> $fields - list of fields
     * @return $this
     * @throws Exception
     */
    public function addPriceDataFieldFilter(string $comparisonFormat, array $fields): static
    {
        if (!preg_match('/^%s( (<|>|=|<=|>=|<>) %s)*$/', $comparisonFormat)) {
            throw new Exception('Invalid comparison format.');
        }

        foreach ($fields as $key => $field) {
            $fields[$key] = $this->_getMappedField($field);
        }

        $this->_priceDataFieldFilters[] = array_merge([$comparisonFormat], $fields);
        return $this;
    }

    #[\Override]
    public function clear(): static
    {
        foreach ($this->_items as $i => $item) {
            if ($item->hasStockItem()) {
                $item->unsStockItem();
            }
            $this->_items[$i] = null;
        }

        foreach (array_keys($this->_itemsById) as $i) {
            $this->_itemsById[$i] = null;
        }

        $this->_items = [];
        $this->resetData();
        return parent::clear();
    }

    /**
     * Set Order field
     */
    #[\Override]
    public function setOrder(array|string|null $attribute, string $dir = 'desc'): static
    {
        if ($attribute == 'price') {
            $this->addAttributeToSort($attribute, $dir);
        } else {
            parent::setOrder($attribute, $dir);
        }
        return $this;
    }

    /**
     * Get products max price
     *
     * @return float
     */
    public function getMaxPrice(): ?float
    {
        if (is_null($this->_maxPrice)) {
            $this->_prepareStatisticsData();
        }

        return $this->_maxPrice;
    }

    /**
     * Get products min price
     *
     * @return float
     */
    public function getMinPrice(): ?float
    {
        if (is_null($this->_minPrice)) {
            $this->_prepareStatisticsData();
        }

        return $this->_minPrice;
    }

    /**
     * Get standard deviation of products price
     *
     * @return float
     */
    public function getPriceStandardDeviation(): ?float
    {
        if (is_null($this->_priceStandardDeviation)) {
            $this->_prepareStatisticsData();
        }

        return $this->_priceStandardDeviation;
    }

    /**
     * Get count of product prices
     *
     * @return int
     */
    public function getPricesCount(): ?int
    {
        if (is_null($this->_pricesCount)) {
            $this->_prepareStatisticsData();
        }

        return $this->_pricesCount;
    }
}
