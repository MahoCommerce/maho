<?php

/**
 * SPDX-FileCopyrightText: 2026-2027 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\State\Pagination\TraversablePaginator;
use Maho\ApiPlatform\Service\CustomAttributes;
use Maho\ApiPlatform\Service\StoreContext;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Maho\ApiPlatform\Trait\DateRangeFilterTrait;

/**
 * Product State Provider - Fetches product data for API Platform.
 *
 * @phpstan-import-type BundleOptionRow from Product
 */
final class ProductProvider extends \Maho\ApiPlatform\Provider
{
    use DateRangeFilterTrait;

    /** Whitelist of fields the client may sort by; everything else is rejected to keep ORDER BY injection-safe. */
    private const array SORTABLE_FIELDS = ['name', 'price', 'special_price', 'created_at', 'updated_at', 'position', 'sku', 'entity_id'];

    private ?\Mage_Catalog_Model_Product_Media_Config $mediaConfig = null;

    private function getMediaConfig(): \Mage_Catalog_Model_Product_Media_Config
    {
        return $this->mediaConfig ??= \Mage::getModel('catalog/product_media_config');
    }

    /**
     * hasBackendAccess('products') gates the backend-only product data (cost,
     * the raw user-defined attribute map, the inventory policy columns, the
     * custom design/layout overrides) and loading disabled or other-website
     * products by id/sku/barcode. Admin tokens are governed by the admin ACL;
     * an API-user token must actually hold a products grant (write counts so
     * an integration can read back what it writes), not merely be a service
     * account.
     *
     * A backend read bypasses the current-store website check, but a
     * store-restricted token must stay inside the websites its allowed stores
     * map to, exactly like every product write path.
     * Public: the admin GraphQL ProductQueryHandler applies the same allowlist.
     *
     * @throws \Mage_Core_Exception_Forbidden
     */
    public function assertBackendProductAccess(?Product $dto): ?Product
    {
        if ($dto !== null) {
            self::service()->assertWebsitesInStores($dto->websiteIds ?? [], $this->requireUser()->getAllowedStoreIds());
        }
        return $dto;
    }

    private static function searchService(): \Mage_CatalogSearch_Service_Query
    {
        /** @var \Mage_CatalogSearch_Service_Query */
        return \Mage::getService('catalogsearch/query');
    }

    private static function categoryService(): \Mage_Catalog_Service_Category
    {
        /** @var \Mage_Catalog_Service_Category */
        return \Mage::getService('catalog/category');
    }

    private static function service(): \Mage_Catalog_Service_Product
    {
        /** @var \Mage_Catalog_Service_Product */
        return \Mage::getService('catalog/product');
    }

    /**
     * Display currency the cached prices are converted to.
     */
    private function resolveCurrencyCode(): string
    {
        return StoreContext::getStore()->getCurrentCurrencyCode();
    }

    private ?bool $backendProductsAccess = null;

    /** Memoized per request; hasBackendAccess() runs security voters on every call. */
    private function backendProductsAccess(): bool
    {
        return $this->backendProductsAccess ??= $this->hasBackendAccess('products');
    }

    /**
     * Exact quantity for backend readers. Other callers get only the quantity
     * that the product page shows, so a scraper cannot read the stock of the catalog.
     */
    private function stockQtyFor(\Mage_CatalogInventory_Model_Stock_Item $stockItem): ?float
    {
        if ($this->backendProductsAccess()) {
            return (float) $stockItem->getQty();
        }
        return \Mage::helper('cataloginventory')->getVisibleQty($stockItem);
    }

    private bool $displayRateResolved = false;
    private ?float $displayRate = null;

    /**
     * Forward base-to-display rate, or null when prices stay in base currency:
     * backend tokens (lossless read-modify-write), display equals base, or no
     * imported rate for the display code.
     */
    private function displayCurrencyRate(): ?float
    {
        if (!$this->displayRateResolved) {
            $this->displayRateResolved = true;
            if (!$this->backendProductsAccess()) {
                $store = StoreContext::getStore();
                $currencyCode = $store->getCurrentCurrencyCode();
                if ($currencyCode !== $store->getBaseCurrencyCode()) {
                    $rate = (float) \Mage::helper('directory')->getRate($store->getBaseCurrencyCode(), $currencyCode);
                    if ($rate > 0) {
                        $this->displayRate = $rate;
                    }
                }
            }
        }
        return $this->displayRate;
    }

    /**
     * Make every money field agree with the DTO's single `currency` label.
     *
     * Public reads convert from website base currency to the store display
     * currency (the storefront does the same before rendering); backend reads
     * keep base values and relabel `currency` to the base code. Two deliberate
     * exceptions stay in base currency: `cost` (backend-only, never converted)
     * and the gift card amount fields, which are buy-request values validated
     * against the stored base amounts on add-to-cart, so converting them would
     * break the round trip. Linked-product summaries are converted by their own
     * enrichment pass and are not touched here.
     */
    private function applyDisplayCurrency(Product $dto): void
    {
        $store = StoreContext::getStore();

        $rate = $this->displayCurrencyRate();
        if ($rate === null) {
            $dto->currency = $store->getBaseCurrencyCode();
            foreach ($dto->variants as &$variant) {
                $variant['price'] = $store->roundPrice($variant['price']);
                $variant['finalPrice'] = $store->roundPrice($variant['finalPrice']);
                $variant['referencePrice'] = $variant['referencePrice'] === null ? null : $store->roundPrice($variant['referencePrice']);
            }
            unset($variant);
            return;
        }

        $convertAmount = fn(float $value): float => $store->roundPrice($value * $rate);
        $convert = fn(?float $value): ?float => $value === null ? null : $convertAmount($value);

        $dto->price = $convert($dto->price);
        $dto->finalPrice = $convert($dto->finalPrice);
        $dto->minimalPrice = $convert($dto->minimalPrice);
        $dto->referencePrice = $convert($dto->referencePrice);
        $dto->lowestPrice = $convert($dto->lowestPrice);
        $dto->msrp = $convert($dto->msrp);

        // Bundle special_price and tier price rows are percent discounts
        // (Mage_Bundle_Model_Product_Price applies them as finalPrice * pct/100),
        // not amounts, so multiplying them by the rate would corrupt them.
        if ($dto->type !== \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE) {
            $dto->specialPrice = $convert($dto->specialPrice);
            foreach ($dto->tierPrices as &$tier) {
                $tier['price'] = $convertAmount($tier['price']);
            }
            unset($tier);
        }

        foreach ($dto->variants as &$variant) {
            $variant['price'] = $convertAmount($variant['price']);
            $variant['finalPrice'] = $convertAmount($variant['finalPrice']);
            $variant['referencePrice'] = $convert($variant['referencePrice']);
        }
        unset($variant);

        foreach ($dto->groupedProducts as &$child) {
            $child['price'] = $convertAmount($child['price']);
            $child['finalPrice'] = $convertAmount($child['finalPrice']);
            $child['referencePrice'] = $convert($child['referencePrice']);
        }
        unset($child);

        foreach ($dto->customOptions as &$option) {
            foreach ($option['values'] as &$value) {
                if (($value['priceType'] ?? 'fixed') !== 'percent') {
                    $value['price'] = $convertAmount($value['price']);
                }
            }
            unset($value);
        }
        unset($option);

        // Dynamic bundles price selections off the child product, so the value
        // is an amount regardless of the stored selection price type.
        $bundleIsDynamic = ($dto->priceType ?? 1) === 0;
        foreach ($dto->bundleOptions as &$bundleOption) {
            foreach ($bundleOption['selections'] as &$selection) {
                if ($bundleIsDynamic || ($selection['priceType'] ?? 'fixed') !== 'percent') {
                    $selection['price'] = $convertAmount($selection['price']);
                }
                foreach ($selection['tierPrices'] ?? [] as $i => $tier) {
                    $selection['tierPrices'][$i]['price'] = $convertAmount($tier['price']);
                }
            }
            unset($selection);
        }
        unset($bundleOption);

        foreach ($dto->downloadableLinks as &$link) {
            $link['price'] = $convertAmount($link['price']);
        }
        unset($link);
    }

    /**
     * Provide product data based on operation type
     *
     * @return TraversablePaginator<Product>|Product|null
     */
    #[\Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): TraversablePaginator|Product|null
    {
        // Ensure valid store context
        StoreContext::ensureStore();

        // Handle custom GraphQL queries
        $operationName = $operation->getName();

        if ($operationName === 'category') {
            $categoryId = $context['args']['categoryId'] ?? null;
            if ($categoryId === null) {
                return new TraversablePaginator(new \ArrayIterator([]), 1, 20, 0);
            }
            // Inject categoryId into filters and delegate to getCollection
            $context['args'] = array_merge($context['args'] ?? [], ['categoryId' => (int) $categoryId]);
            return $this->getCollection($context);
        }

        if ($operation instanceof CollectionOperationInterface) {
            $backend = $this->backendProductsAccess();
            $args = $context['args'] ?? [];
            // A backend REST list applies both filters in applyBackendFilters()
            $filters = $backend ? $args : array_merge($context['filters'] ?? [], $args);
            $sku = $this->stringFilter($filters, 'sku');
            $barcode = $this->stringFilter($filters, 'barcode');
            if ($sku !== null) {
                $dto = $this->getProductBySku($sku, !$backend);
                if ($backend) {
                    $dto = $this->assertBackendProductAccess($dto);
                }
                return $this->singleItemPaginator($dto);
            }
            if ($barcode !== null) {
                $dto = $this->getProductByBarcode($barcode, !$backend);
                if ($backend) {
                    $dto = $this->assertBackendProductAccess($dto);
                }
                return $this->singleItemPaginator($dto);
            }
            return $this->getCollection($context);
        }

        return $this->getItem((int) $uriVariables['id']);
    }

    /**
     * Get a single product by ID, as GET /products/{id} returns it to the current caller.
     */
    private function getItem(int $id): ?Product
    {
        // Backend readers may load disabled and other-website products (and
        // raw global values via ?store=admin), so they bypass the shared DTO
        // cache, whose key has no auth dimension.
        if ($this->backendProductsAccess()) {
            return $this->assertBackendProductAccess($this->loadProductDto($id, visibleOnly: false));
        }

        $storeId = StoreContext::getStoreId();
        $groupId = $this->getCustomerGroupId();
        $currency = $this->resolveCurrencyCode();
        $cacheKey = "api_product_{$id}_{$storeId}_{$groupId}_{$currency}";

        $cached = \Mage::app()->getCache()->load($cacheKey);
        if ($cached !== false) {
            $data = \Mage::helper('core')->jsonDecode($cached, true);
            if ($data !== null) {
                return Product::fromArray($data);
            }
        }

        $dto = $this->loadProductDto($id);
        if ($dto === null) {
            return null;
        }

        \Mage::app()->getCache()->save(
            (string) \Mage::helper('core')->jsonEncode($dto->toArray()),
            $cacheKey,
            ['API_PRODUCTS', "API_PRODUCT_{$id}"],
            $this->getCacheTtl(),
        );

        return $dto;
    }

    public function getProductBySku(string $sku, bool $visibleOnly = true): ?Product
    {
        $id = self::service()->getIdBySku($sku);
        return $id === null ? null : $this->loadProductDto($id, $visibleOnly);
    }

    /** Maho creates no "barcode" attribute (its own is "gtin"), and a filter on a missing attribute throws. */
    private function hasBarcodeAttribute(): bool
    {
        $attribute = \Mage::getSingleton('eav/config')->getAttribute(\Mage_Catalog_Model_Product::ENTITY, 'barcode');
        return $attribute && $attribute->getId();
    }

    public function getProductByBarcode(string $barcode, bool $visibleOnly = true): ?Product
    {
        if (!$this->hasBarcodeAttribute()) {
            return null;
        }

        $collection = \Mage::getResourceModel('catalog/product_collection')
            ->addAttributeToFilter('barcode', $barcode);
        if ($visibleOnly) {
            self::service()->addVisibleFilter($collection, StoreContext::getStoreId());
        }
        $row = $collection->getFirstItem();
        if (!$row->getId()) {
            return null;
        }
        // Same as getProductBySku: collection->getFirstItem() doesn't load
        // custom options or media gallery. Do a full load by id.
        return $this->loadProductDto((int) $row->getId(), $visibleOnly);
    }

    /**
     * Full-load a product scoped to the current store and return its detail DTO.
     *
     * Single-item public reads (by id, sku, barcode) pass $visibleOnly = true, so
     * they reach only a product that the storefront of the store shows. The admin
     * GraphQL endpoint passes false, as admins must be able to load disabled products too.
     */
    public function loadProductDto(int $id, bool $visibleOnly = true): ?Product
    {
        $storeId = StoreContext::getStoreId();
        try {
            $product = $visibleOnly ? self::service()->getVisibleById($id, $storeId) : self::service()->getById($id, $storeId);
        } catch (\Mage_Core_Exception_NoSuchEntity) {
            return null;
        }
        // Set the group on the product too, so tier, catalog-rule and final prices match the cache key's group
        $product->setCustomerGroupId($this->getCustomerGroupId());
        $dto = $this->toDto($product);
        // Backend only: public reads go into the shared response cache, and the
        // field is for editors of a store view.
        if ($this->backendProductsAccess()) {
            $dto->storeOverrides = StoreOverrides::forModel($product);
        }
        return $dto;
    }

    /**
     * Get configurable cache TTL (from admin config, default 300s)
     */
    private function getCacheTtl(): int
    {
        return \Maho_ApiPlatform_Model_Observer::getCacheTtl();
    }

    /**
     * Generate cache key for product collection
     *
     * @param array<string, mixed> $filters
     */
    private function getCollectionCacheKey(array $filters): string
    {
        $keyData = array_filter($filters, fn(mixed $v): bool => $v !== '' && $v !== null);
        ksort($keyData);
        $scope = StoreContext::getStoreId() . '_' . $this->getCustomerGroupId() . '_' . $this->resolveCurrencyCode();
        return 'api_products_' . md5(\Mage::helper('core')->jsonEncode($keyData) . '_' . $scope);
    }

    /**
     * Get products by urlKey, direct DB lookup
     *
     * @param array<string, mixed> $filters
     * @return TraversablePaginator<Product>
     */
    private function getByUrlKey(string $urlKey, int $page, int $pageSize, array $filters, bool $backend): TraversablePaginator
    {
        $collection = \Mage::getResourceModel('catalog/product_collection')
            ->addAttributeToSelect('*')
            ->addAttributeToFilter('url_key', $urlKey)
            ->setPageSize($pageSize)
            ->setCurPage($page);
        if ($backend) {
            $collection->addAttributeToFilter('status', \Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
            $this->applyBackendFilters($collection, $filters, $this->stringFilter($filters, 'search') ?? '', false);
        } else {
            self::service()->addVisibleFilter($collection, StoreContext::getStoreId());
        }

        // Sort composite products first so they take priority over simples with shared url_keys.
        // ANSI CASE instead of MySQL's FIELD() so the ordering works on PostgreSQL and SQLite too.
        $collection->getSelect()->order(
            new \Maho\Db\Expr(
                'CASE e.type_id'
                . " WHEN '" . \Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE . "' THEN 1"
                . " WHEN '" . \Mage_Catalog_Model_Product_Type::TYPE_GROUPED . "' THEN 2"
                . " WHEN '" . \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE . "' THEN 3"
                . ' ELSE 0 END DESC',
            ),
        );

        $storeId = StoreContext::getStoreId();
        if ($storeId) {
            $collection->setStoreId($storeId);
        }

        $products = [];
        foreach ($collection as $product) {
            $products[] = $this->toDto($product, forListing: true);
        }

        return new TraversablePaginator(new \ArrayIterator($products), $page, $pageSize, (int) $collection->getSize());
    }

    /**
     * Get product collection with pagination and search.
     * Public: the admin GraphQL ProductQueryHandler gives the same list as REST gives to a backend caller, but with
     * $withSubcategories: the categoryId of an anchor category also gives the products of its subcategories.
     *
     * @param array<string, mixed> $context
     * @return TraversablePaginator<Product>
     */
    public function getCollection(array $context, bool $withSubcategories = false): TraversablePaginator
    {
        // Merge REST filters and GraphQL args (GraphQL args take precedence)
        $requestFilters = array_merge($context['filters'] ?? [], $context['args'] ?? []);
        ['page' => $page, 'pageSize' => $pageSize] = $this->extractPagination($context);
        $search = $this->stringFilter($requestFilters, 'search') ?? '';
        $backend = $this->backendProductsAccess();

        // Try cache first for non-search queries (search results change frequently).
        // Backend lists skip the cache: the key has no dimension for the token's website allowlist.
        $cacheKey = null;
        if (empty($search) && !$backend) {
            $cacheKey = $this->getCollectionCacheKey($requestFilters);
            $cached = \Mage::app()->getCache()->load($cacheKey);
            if ($cached !== false) {
                $cachedData = \Mage::helper('core')->jsonDecode($cached, true);
                if ($cachedData !== null) {
                    // Reconstruct Product DTOs from cached data
                    $products = array_map(Product::fromArray(...), $cachedData['products']);
                    return new TraversablePaginator(new \ArrayIterator($products), $cachedData['page'], $cachedData['pageSize'], $cachedData['total']);
                }
            }
        }

        // Handle urlKey filter, direct DB lookup, bypass search
        $urlKey = $this->stringFilter($requestFilters, 'urlKey');
        if ($urlKey !== null) {
            return $this->getByUrlKey($urlKey, $page, $pageSize, $requestFilters, $backend);
        }

        // Pick the collection source by intent. Use a fresh layer instance
        // instead of the singleton: under FPM workers (and the test runner)
        // singletons retain state across requests, so a previous request's
        // category/query would leak into this one.
        //
        // - Text search  → catalogsearch layer (fulltext relevance).
        // - Category browse → catalog layer scoped to that category (layered nav).
        // - Plain "browse all" (no search, no category) → a plain visible product
        //   collection. The catalog layer defaults to the store ROOT category,
        //   whose product collection resolves to essentially nothing here (the
        //   root category isn't a normal browsable node), so it must NOT back the
        //   full-catalog listing.
        $layer = null;
        $searchQuery = null;
        if ($backend) {
            // Like the admin product grid: every status and visibility
            $collection = \Mage::getResourceModel('catalog/product_collection');
            $collection->addAttributeToSelect('*');
            $this->applyBackendFilters($collection, $requestFilters, $search, $withSubcategories);
        } elseif (!empty($search)) {
            $searchQuery = self::searchService()->prepare(StoreContext::getStoreId(), $search);
            $layer = \Mage::getModel('catalogsearch/layer');
        } elseif (!empty($requestFilters['categoryId'])) {
            $layer = \Mage::getModel('catalog/layer');
        }

        if ($layer !== null) {
            if (!empty($requestFilters['categoryId'])) {
                try {
                    $category = self::categoryService()->getVisibleById((int) $requestFilters['categoryId'], StoreContext::getStoreId());
                } catch (\Mage_Core_Exception_NoSuchEntity) {
                    return new TraversablePaginator(new \ArrayIterator([]), $page, $pageSize, 0);
                }
                $layer->setCurrentCategory($category);
            }
            $collection = $layer->getProductCollection();
        } elseif (!$backend) {
            $collection = \Mage::getResourceModel('catalog/product_collection');
            $collection->addAttributeToSelect('*');
            $collection->setVisibility(\Mage::getSingleton('catalog/product_visibility')->getVisibleInCatalogIds());
        }

        if (!$backend) {
            $collection->addAttributeToFilter('status', \Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
        }

        // Re-target the price index to this customer group so price filters,
        // price sorting and listing prices match the cache key's group.
        // addPriceData() is idempotent and just overrides the group on the existing join.
        $collection->addPriceData($this->getCustomerGroupId());
        if ($backend) {
            // The price index holds only enabled products of this website, so an inner join would hide the rest
            $fromPart = $collection->getSelect()->getPart(\Maho\Db\Select::FROM);
            $fromPart['price_index']['joinType'] = \Maho\Db\Select::LEFT_JOIN;
            $collection->getSelect()->setPart(\Maho\Db\Select::FROM, $fromPart);
        }

        // Filter on the price index (price_index.min_price), NOT the EAV `price`
        // attribute. addPriceData() joined the index above, and the listing DTO
        // reports index min_price as `price` for products whose own EAV price is
        // 0 (configurable/bundle/grouped). Filtering the EAV attribute would drop
        // every such product and mismatch the value the client sees.
        //
        // The bounds arrive in the same display currency the DTO prices are
        // reported in; the index stores base amounts, so translate the bounds
        // back to base before filtering or filters and output would disagree.
        // Display prices round to 2dp after conversion, so widen each bound by
        // half a cent whenever conversion runs (a parity rate of exactly 1.0
        // still rounds); zero is a meaningful bound (priceMax=0 means free).
        $displayRate = $this->displayCurrencyRate();
        $boundEpsilon = $displayRate === null ? 0.0 : 0.005;
        $priceRate = $displayRate ?? 1.0;
        $priceMin = $requestFilters['priceMin'] ?? null;
        $priceMax = $requestFilters['priceMax'] ?? null;
        if ($priceMin !== null && $priceMin !== '') {
            $collection->getSelect()->where('price_index.min_price >= ?', ((float) $priceMin - $boundEpsilon) / $priceRate);
        }
        if ($priceMax !== null && $priceMax !== '') {
            $collection->getSelect()->where('price_index.min_price <= ?', ((float) $priceMax + $boundEpsilon) / $priceRate);
        }

        // Extract attribute filters: REST GET uses attr_ keys, GraphQL a JSON string,
        // a QUERY body a JSON object
        $attributeFilters = [];
        $rawAttributeFilters = $requestFilters['attributeFilters'] ?? null;
        if (is_array($rawAttributeFilters)) {
            $attributeFilters = $rawAttributeFilters;
        } elseif (is_string($rawAttributeFilters) && $rawAttributeFilters !== '') {
            try {
                $decoded = \Mage::helper('core')->jsonDecode($rawAttributeFilters);
            } catch (\JsonException $e) {
                throw new BadRequestHttpException('attributeFilters must be a valid JSON object', previous: $e);
            }
            if (is_array($decoded)) {
                $attributeFilters = $decoded;
            }
        }
        foreach ($requestFilters as $key => $value) {
            if (str_starts_with($key, 'attr_') && $value !== '') {
                $attributeFilters[substr($key, 5)] = $value;
            }
        }
        foreach ($attributeFilters as $code => $value) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $code)) {
                continue;
            }
            // Multiselect attributes persist their selected option ids as a comma-joined set,
            // so an equality match never hits. Outside the index, filter each id with
            // FIND_IN_SET (finset) instead, OR-ing multiple comma-separated ids.
            $attribute = \Mage::getSingleton('eav/config')->getAttribute(\Mage_Catalog_Model_Product::ENTITY, $code);
            if (!$attribute->getId()) {
                $collection->addAttributeToFilter($code, $value);
                continue;
            }

            $input = $attribute->getFrontendInput();
            // Filter on the layered navigation index, as the storefront does, so that a configurable
            // matches the values of its children with OR, AND and excluding alike. The index holds
            // only enabled products and filterable attributes, so a backend list and an attribute
            // outside the index keep the plain filter. The indexer reads multiselect values from the
            // text table only, so a varchar multiselect has no rows in the index.
            $layered = !$backend
                && $attribute instanceof \Mage_Catalog_Model_Resource_Eav_Attribute
                && $attribute->isIndexable()
                && $attribute->getBackendType() !== 'varchar';

            if ($input === 'multiselect' || ($input === 'select' && $layered)) {
                $optionIds = $this->parseAttributeFilterOptionIds($value);
                foreach ($optionIds as $optionId) {
                    $this->assertOptionId($attribute, $optionId);
                }
                if ($optionIds === []) {
                    continue;
                }

                if ($layered) {
                    \Mage::getResourceSingleton('catalog/layer_filter_attribute')->applyValuesToCollection($collection, $attribute, $optionIds);
                } else {
                    $conditions = array_map(fn(string $optionId): array => ['finset' => $optionId], $optionIds);
                    $collection->addAttributeToFilter($code, $conditions);
                }
                continue;
            }

            if ($input === 'select') {
                foreach (is_array($value) ? $value : [$value] as $optionId) {
                    if (is_scalar($optionId)) {
                        $this->assertOptionId($attribute, trim((string) $optionId));
                    }
                }
            }
            $collection->addAttributeToFilter($code, $value);
        }

        // EAV entity table columns, so addAttributeToFilter resolves them without a join.
        $this->applyDateRangeFilters($collection, $requestFilters);

        if (!empty($requestFilters['sortBy'])) {
            $sortBy = (string) $requestFilters['sortBy'];
            if (!in_array($sortBy, self::SORTABLE_FIELDS, true)) {
                throw new BadRequestHttpException('Invalid sortBy field. Allowed: ' . implode(', ', self::SORTABLE_FIELDS));
            }
            $sortDir = ($requestFilters['sortDir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
            // addPriceData() leaves a default ORDER BY price_index.min_price on
            // the layer collection; clear it so the requested sort is the sole,
            // authoritative ordering. addAttributeToSort() (not setOrder) joins
            // the EAV attribute, so name/other attribute sorts actually apply.
            $collection->getSelect()->reset(\Maho\Db\Select::ORDER);
            if ($sortBy === 'price') {
                // Sort by the index min_price (what the DTO reports as `price`),
                // not the EAV price attribute which is 0 for configurables/bundles
                // and would collapse the ordering.
                $collection->getSelect()->order('price_index.min_price ' . $sortDir);
            } else {
                $collection->addAttributeToSort($sortBy, $sortDir);
            }
        } else {
            $collection->getSelect()->reset(\Maho\Db\Select::ORDER);
            $collection->addAttributeToSort('name', 'ASC');
        }

        $total = $collection->getSize();
        if ($searchQuery !== null) {
            self::searchService()->log($searchQuery, (int) $total);
        }
        $collection->setPageSize($pageSize);
        $collection->setCurPage($page);
        // One query for all tier prices, as the finalPrice of each product reads them
        $collection->addTierPriceData();

        $result = [
            'products' => iterator_to_array($collection),
            'total' => $total,
        ];

        // Collect product IDs for batch operations
        $productIds = [];
        foreach ($result['products'] as $product) {
            if ($product instanceof \Mage_Catalog_Model_Product) {
                $productIds[] = (int) $product->getId();
            }
        }

        // Batch load review summaries to avoid N+1 queries
        $reviewSummaries = $this->batchLoadReviewSummaries($productIds);

        // Batch load category IDs to avoid N+1 queries
        $categoryIdsByProduct = $this->batchLoadCategoryIds($productIds);

        // Batch load stock items to avoid N+1 queries
        $stockItemsByProduct = $this->batchLoadStockItems($productIds);

        $forListing = empty($requestFilters['fullDetail']);
        $groupId = $this->getCustomerGroupId();

        $products = [];
        foreach ($result['products'] as $product) {
            if ($product instanceof \Mage_Catalog_Model_Product) {
                $productId = (int) $product->getId();
                $product->setCustomerGroupId($groupId);
                $dto = Product::fromModel($product);
                $this->enrichProduct(
                    $dto,
                    $product,
                    forListing: $forListing,
                    reviewSummary: $reviewSummaries[$productId] ?? null,
                    categoryIds: $categoryIdsByProduct[$productId] ?? [],
                    stockItem: $stockItemsByProduct[$productId] ?? null,
                );
                $products[] = $dto;
            } elseif (is_array($product)) {
                $products[] = Product::fromArray($product);
            }
        }

        // Cache the results for non-search queries
        if ($cacheKey !== null && $products !== []) {
            $cacheData = [
                'products' => array_map(fn(Product $dto): array => $dto->toArray(), $products),
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int) $result['total'],
            ];
            \Mage::app()->getCache()->save(
                \Mage::helper('core')->jsonEncode($cacheData),
                $cacheKey,
                ['API_PRODUCTS'],
                $this->getCacheTtl(),
            );
        }

        // Return paginator with total count for proper pagination
        return new TraversablePaginator(new \ArrayIterator($products), $page, $pageSize, (int) $result['total']);
    }

    /**
     * Refuse a value that cannot be an option ID of $attribute, such as the label of the option.
     * Only an attribute whose options are in the option table has option IDs.
     *
     * @throws BadRequestHttpException
     */
    private function assertOptionId(\Mage_Eav_Model_Entity_Attribute_Abstract $attribute, string $value): void
    {
        if (ctype_digit($value) || !$attribute->getSource() instanceof \Mage_Eav_Model_Entity_Attribute_Source_Table) {
            return;
        }

        throw new BadRequestHttpException(sprintf(
            'attributeFilters: %1$s takes option IDs, not "%2$s". List the product attributes with search=%1$s to get the ID of each option.',
            $attribute->getAttributeCode(),
            $value,
        ));
    }

    /**
     * Parse the option IDs of an attribute filter value.
     *
     * @return list<string>
     */
    private function parseAttributeFilterOptionIds(mixed $value): array
    {
        if (!is_array($value) && !is_scalar($value) && $value !== null) {
            return [];
        }

        $optionIds = [];
        foreach (is_array($value) ? $value : explode(',', (string) $value) as $optionId) {
            if (!is_scalar($optionId)) {
                continue;
            }
            $optionId = trim((string) $optionId);
            if ($optionId !== '') {
                $optionIds[] = $optionId;
            }
        }

        return $optionIds;
    }

    /**
     * Apply the admin filters of a backend product list: search, sku, barcode, status, type,
     * category, and the website allowlist of the token.
     *
     * @param array<string, mixed> $filters
     */
    private function applyBackendFilters(\Mage_Catalog_Model_Resource_Product_Collection $collection, array $filters, string $search, bool $withSubcategories): void
    {
        $allowedWebsiteIds = $this->allowedWebsiteIds($this->requireUser());
        if ($allowedWebsiteIds !== null) {
            $collection->addWebsiteFilter($allowedWebsiteIds === [] ? [-1] : $allowedWebsiteIds);
        }

        // The fulltext index holds only visible products, so match each word in the name or the SKU
        foreach ($this->searchWords($search) as $word) {
            $like = \Mage::getResourceHelper('core')->addLikeEscape($word, ['position' => 'any']);
            $collection->addAttributeToFilter([
                ['attribute' => 'name', 'like' => $like],
                ['attribute' => 'sku', 'like' => $like],
            ]);
        }

        $sku = trim((string) $this->stringFilter($filters, 'sku'));
        if ($sku !== '') {
            $collection->addAttributeToFilter('sku', ['like' => \Mage::getResourceHelper('core')->addLikeEscape($sku, ['position' => 'any'])]);
        }

        $barcode = $this->stringFilter($filters, 'barcode');
        if ($barcode !== null && $this->hasBarcodeAttribute()) {
            $collection->addAttributeToFilter('barcode', $barcode);
        } elseif ($barcode !== null) {
            $collection->getSelect()->where('1 = 0');
        }

        $status = $this->stringFilter($filters, 'status');
        if ($status !== null) {
            $collection->addAttributeToFilter('status', match ($status) {
                'enabled' => \Mage_Catalog_Model_Product_Status::STATUS_ENABLED,
                'disabled' => \Mage_Catalog_Model_Product_Status::STATUS_DISABLED,
                default => throw new BadRequestHttpException('status must be enabled or disabled'),
            });
        }

        $type = $this->stringFilter($filters, 'type');
        if ($type !== null) {
            $collection->addAttributeToFilter('type_id', $type);
        }

        // The products assigned to the category, as the admin category page lists them.
        // The category index holds only enabled and visible products.
        $categoryId = $this->intFilter($filters, 'categoryId');
        $category = $categoryId && $withSubcategories ? \Mage::getModel('catalog/category')->load($categoryId) : null;
        if ($category?->getIsAnchor()) {
            $adapter = $collection->getConnection();
            $collection->getSelect()->where('e.entity_id IN ?', $adapter->select()
                ->from(['cp' => $collection->getTable('catalog/category_product')], ['product_id'])
                ->join(['c' => $collection->getTable('catalog/category')], 'c.entity_id = cp.category_id', [])
                ->where('c.entity_id = ?', $categoryId)
                ->orWhere('c.path LIKE ?', $category->getPath() . '/%'));
        } elseif ($categoryId) {
            $collection->joinField(
                'position',
                'catalog/category_product',
                'position',
                'product_id=entity_id',
                'category_id=' . $categoryId,
            );
        }
    }

    /**
     * Build a complete Product DTO from a Mage product model.
     */
    #[\Override]
    public function toDto(object $product, bool $forListing = false): Product
    {
        $dto = Product::fromModel($product);
        $this->enrichProduct($dto, $product, forListing: $forListing);
        return $dto;
    }

    /**
     * Enrich a Product DTO with external data (stock, reviews, categories)
     * and optionally detail-only sub-resources.
     *
     * Called after Product::fromModel() which handles basic field mapping and
     * computed fields (status/visibility enums, prices, image URLs, barcode).
     *
     * Builds the unfiltered DTO, backend fields included: this is what the
     * response cache stores. Serialization drops them per request, so the cached
     * payload can stay the same for every caller. The stock quantities are the
     * exception: stockQtyFor() masks them here, since only public reads use the cache.
     *
     * @param array{reviews_count: int, rating_summary: float|null}|null $reviewSummary
     * @param list<int>|null $categoryIds
     */
    private function enrichProduct(
        Product $dto,
        \Mage_Catalog_Model_Product $product,
        bool $forListing = false,
        ?array $reviewSummary = null,
        ?array $categoryIds = null,
        ?\Mage_CatalogInventory_Model_Stock_Item $stockItem = null,
    ): void {
        $stockData = $stockItem ?? $product->getStockItem();
        if ($stockData) {
            $dto->stockQty = $this->stockQtyFor($stockData);
        }
        $dto->stockStatus = \Mage::helper('cataloginventory')->isInStock($product, $stockData) ? 'in_stock' : 'out_of_stock';

        $dto->categoryIds = $categoryIds ?? ($product->getCategoryIds() ?: []);

        if ($reviewSummary !== null) {
            if ($reviewSummary['reviews_count'] > 0) {
                $dto->reviewCount = $reviewSummary['reviews_count'];
                $dto->averageRating = $reviewSummary['rating_summary']
                    ? round((float) $reviewSummary['rating_summary'] / 20, 1)
                    : null;
            }
        } else {
            $reviewModel = \Mage::getModel('review/review_summary')
                ->setStoreId(StoreContext::getStoreId())
                ->load($product->getId());
            if ($reviewModel->getReviewsCount()) {
                $dto->reviewCount = (int) $reviewModel->getReviewsCount();
                $dto->averageRating = $reviewModel->getRatingSummary()
                    ? round((float) $reviewModel->getRatingSummary() / 20, 1)
                    : null;
            }
        }

        if ($forListing) {
            // Event before conversion, so listeners see base-currency DTO values.
            \Mage::dispatchEvent('api_product_dto_build', ['product' => $product, 'for_listing' => true, 'dto' => $dto, 'customer_group_id' => $this->getCustomerGroupId()]);
            $this->applyDisplayCurrency($dto);
            return;
        }

        // Detail-only: an extra query per product, too costly for listings.
        $dto->websiteIds = array_map(intval(...), $product->getWebsiteIds());

        if ($stockData) {
            // Full column set on purpose: this feeds the cache, and ProductStockItemNormalizer
            // drops the policy columns per request. qty takes the masked stockQty, not the column.
            $dto->stockItem = ['qty' => $dto->stockQty];
            foreach (array_diff_key(\Mage_CatalogInventory_Service_Stock::COLUMNS, ['qty' => true]) as $column => $type) {
                $value = $stockData->getData($column);
                $dto->stockItem[$column] = match ($type) {
                    'float' => (float) $value,
                    'int' => (int) $value,
                    default => (bool) $value,
                };
            }
        }

        // Generic EAV read: user-defined attribute values not covered by a
        // dedicated DTO property, the same keys that a write takes.
        // Backend only, like cost: it ignores is_visible_on_front and would
        // otherwise expose internal data. Frontend callers get the curated
        // additionalAttributes list below instead.
        $dto->customAttributes = CustomAttributes::read($product, Product::customAttributeDefinitions($product));

        $typeId = $product->getTypeId();
        $typeInstance = $product->getTypeInstance(true);
        $mediaConfig = $this->getMediaConfig();

        // Configurable: options + variants
        if ($typeId === \Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE) {
            /** @var \Mage_Catalog_Model_Product_Type_Configurable $typeInstance */
            $childProducts = $typeInstance->getUsedProducts(null, $product);
            $configAttributes = $typeInstance->getConfigurableAttributes($product);

            // Build used-value map once
            $usedValues = [];
            foreach ($childProducts as $child) {
                foreach ($configAttributes as $attr) {
                    $code = $attr->getProductAttribute()->getAttributeCode();
                    $val = $child->getData($code);
                    if ($val) {
                        $usedValues[$code][$val] = true;
                    }
                }
            }

            $dto->configurableOptions = [];
            foreach ($configAttributes as $attr) {
                $prodAttr = $attr->getProductAttribute();
                $code = $prodAttr->getAttributeCode();
                $values = [];
                foreach ($prodAttr->getSource()->getAllOptions() as $opt) {
                    if (($opt['value'] ?? '') !== '' && isset($usedValues[$code][$opt['value']])) {
                        $values[] = ['id' => (int) $opt['value'], 'label' => $opt['label'] ?: (string) $opt['value']];
                    }
                }
                $dto->configurableOptions[] = [
                    'id' => (int) $attr->getAttributeId(),
                    'code' => $code,
                    'label' => $prodAttr->getStoreLabel() ?: $prodAttr->getFrontendLabel(),
                    'values' => $values,
                ];
            }

            $childIds = array_map(fn(\Mage_Catalog_Model_Product $c): int => (int) $c->getId(), $childProducts);
            $stockByChild = $this->batchLoadStockItems($childIds);
            // Load the group prices once, as each variant is priced on a clone of the parent
            $product->getPriceModel()->getGroupPrice($product);

            /** @var \Mage_Catalog_Model_Product_Type_Configurable_Price $priceModel */
            $priceModel = $product->getPriceModel();
            $crossedOutPrices = $priceModel->getVariantCrossedOutPrices($product, $childProducts);

            $dto->variants = [];
            foreach ($childProducts as $child) {
                $attrs = [];
                foreach ($configAttributes as $attr) {
                    $attrs[$attr->getProductAttribute()->getAttributeCode()] = (int) $child->getData($attr->getProductAttribute()->getAttributeCode());
                }
                $si = $stockByChild[$child->getId()] ?? null;
                $prices = $this->getVariantPrices($product, $configAttributes, $child);
                $crossedOutPrice = array_key_exists((int) $child->getId(), $crossedOutPrices)
                    ? $crossedOutPrices[(int) $child->getId()]
                    : $prices['price'];
                $variant = [
                    'id' => (int) $child->getId(),
                    'sku' => $child->getSku(),
                    'price' => $prices['price'],
                    'finalPrice' => $prices['finalPrice'],
                    'referencePrice' => $crossedOutPrice > $prices['finalPrice'] ? $crossedOutPrice : null,
                    'stockQty' => $si ? $this->stockQtyFor($si) : 0.0,
                    'inStock' => $si ? (bool) $si->getIsInStock() : false,
                    'attributes' => $attrs,
                ];
                if ($child->getData('barcode')) {
                    $variant['barcode'] = (string) $child->getData('barcode');
                }
                if ($child->getImage() && $child->getImage() !== 'no_selection') {
                    $variant['imageUrl'] = $mediaConfig->getMediaUrl($child->getImage());
                }
                $dto->variants[] = $variant;
            }
        }

        // Custom options. array_values to drop the option-id keys -
        // $product->getOptions() returns an associative array keyed by id,
        // which PHP serializes to a JSON object rather than an array. Clients
        // expect a list they can iterate.
        $dto->customOptions = array_values(array_map(fn(\Mage_Catalog_Model_Product_Option $opt): array => [
            'id' => (int) $opt->getId(),
            'title' => $opt->getTitle(),
            'type' => $opt->getType(),
            'required' => (bool) $opt->getIsRequire(),
            'sortOrder' => (int) $opt->getSortOrder(),
            'values' => $opt->getValues() ? array_values(array_map(fn(\Mage_Catalog_Model_Product_Option_Value $v): array => [
                'id' => (int) $v->getId(),
                'title' => $v->getTitle(),
                'price' => (float) $v->getPrice(),
                'priceType' => $v->getPriceType(),
                'sortOrder' => (int) $v->getSortOrder(),
            ], $opt->getValues())) : [],
        ], $product->getOptions()));

        // Media gallery - same array_values rationale; iterator_to_array
        // preserves the gallery image IDs as keys, producing a JSON object
        // rather than a list. Reset to a plain ordered list.
        $images = $product->getMediaGalleryImages();
        $dto->mediaGallery = $images ? array_values(array_map(fn(\Maho\DataObject $img): array => [
            'url' => $mediaConfig->getMediaUrl($img->getFile()),
            'label' => $img->getLabel() ?: null,
            'position' => (int) $img->getPosition(),
        ], iterator_to_array($images))) : [];

        // Linked products. getLinkedProducts() returns Product[] DTOs; the
        // exposed properties are typed as array<int, array<string, mixed>>|null
        // so GraphQL renders them as Iterable scalar rather than the broken
        // CursorConnection wrapping (see the typed-array null-edges commit
        // history). Flatten each Product to a summary-shape array on assignment.
        $dto->relatedProducts   = array_map($this->productToSummary(...), $this->getLinkedProducts($product, \Mage_Catalog_Service_Product_Link::TYPE_RELATED));
        $dto->crosssellProducts = array_map($this->productToSummary(...), $this->getLinkedProducts($product, \Mage_Catalog_Service_Product_Link::TYPE_CROSS_SELL));
        $dto->upsellProducts    = array_map($this->productToSummary(...), $this->getLinkedProducts($product, \Mage_Catalog_Service_Product_Link::TYPE_UP_SELL));

        // Grouped children
        if ($typeId === \Mage_Catalog_Model_Product_Type::TYPE_GROUPED) {
            /** @var \Mage_Catalog_Model_Product_Type_Grouped $typeInstance */
            $associated = $typeInstance->getAssociatedProducts($product);
            if (!empty($associated)) {
                $childIds = array_map(fn(\Mage_Catalog_Model_Product $c): int => (int) $c->getId(), $associated);
                $stockByChild = $this->batchLoadStockItems($childIds);
                $dto->groupedProducts = [];
                foreach ($associated as $child) {
                    $si = $stockByChild[(int) $child->getId()] ?? null;
                    $img = $child->getImage();
                    $imgUrl = $img && $img !== 'no_selection' ? $mediaConfig->getMediaUrl($img) : null;
                    $crossedOutPrice = $child->getCrossedOutPrice();
                    $dto->groupedProducts[] = [
                        'id' => (int) $child->getId(),
                        'sku' => $child->getSku(),
                        'name' => $child->getName(),
                        'price' => (float) $child->getPrice(),
                        'finalPrice' => (float) $child->getFinalPrice(),
                        'referencePrice' => $crossedOutPrice > (float) $child->getFinalPrice() ? $crossedOutPrice : null,
                        'imageUrl' => $imgUrl,
                        'inStock' => $si ? (bool) $si->getIsInStock() : false,
                        'stockQty' => $si ? $this->stockQtyFor($si) : 0.0,
                        'defaultQty' => (float) ($child->getQty() ?: 0),
                        'position' => (int) ($child->getPosition() ?: 0),
                    ];
                }
                usort($dto->groupedProducts, fn(array $a, array $b): int => $a['position'] <=> $b['position']);
            }
        }

        // Bundle options
        if ($typeId === \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE) {
            $dto->bundleOptions = $this->getBundleOptions($product);
        }

        // Gift card
        if ($typeId === 'giftcard') {
            // Layered-collection listings don't load type-specific EAV attributes;
            // lazy-load them from the model here.
            $gcAttrs = ['giftcard_type', 'giftcard_amounts', 'giftcard_min_amount', 'giftcard_max_amount', 'allow_message', 'use_config_is_redeemable'];
            $needsLoad = false;
            foreach ($gcAttrs as $a) {
                if (!$product->hasData($a)) {
                    $needsLoad = true;
                    break;
                }
            }
            if ($needsLoad && $product->getId()) {
                $reload = \Mage::getModel('catalog/product')->setStoreId($product->getStoreId())->load((int) $product->getId());
                foreach ($gcAttrs as $a) {
                    if ($reload->hasData($a)) {
                        $product->setData($a, $reload->getData($a));
                    }
                }
            }
            $rawType = $product->getData('giftcard_type');
            $type = null;
            if (is_string($rawType) && in_array($rawType, ['fixed', 'range', 'combined'], true)) {
                $type = $rawType;
            } elseif ($rawType !== null && $rawType !== '') {
                // EAV option id — look up label and normalise
                $optRow = \Mage::getSingleton('core/resource')->getConnection('core_read')
                    ->fetchOne('SELECT value FROM eav_attribute_option_value WHERE option_id = ? AND store_id = 0', [(int) $rawType]);
                $label = strtolower((string) $optRow);
                if (str_contains($label, 'combin')) {
                    $type = 'combined';
                } elseif (str_contains($label, 'range') || str_contains($label, 'custom') || str_contains($label, 'open')) {
                    $type = 'range';
                } else {
                    $type = 'fixed';
                }
            }
            $dto->giftcardType = $type ?: 'fixed';

            $rawAmounts = $product->getData('giftcard_amounts');
            $amounts = [];
            if (is_string($rawAmounts) && $rawAmounts !== '') {
                $decoded = @unserialize($rawAmounts, ['allowed_classes' => false]);
                if ($decoded === false && !str_starts_with($rawAmounts, 'b:')) {
                    // CSV fallback
                    foreach (array_map(trim(...), explode(',', $rawAmounts)) as $piece) {
                        if (is_numeric($piece)) {
                            $amounts[] = (float) $piece;
                        }
                    }
                } elseif (is_array($decoded)) {
                    foreach ($decoded as $row) {
                        if (is_array($row) && isset($row['value'])) {
                            $amounts[] = (float) $row['value'];
                        } elseif (is_numeric($row)) {
                            $amounts[] = (float) $row;
                        }
                    }
                }
            } elseif (is_array($rawAmounts)) {
                foreach ($rawAmounts as $row) {
                    if (is_array($row) && isset($row['value'])) {
                        $amounts[] = (float) $row['value'];
                    } elseif (is_numeric($row)) {
                        $amounts[] = (float) $row;
                    }
                }
            }
            sort($amounts);
            $dto->giftcardAmounts = $amounts;
            $dto->giftcardAmountCurrency = StoreContext::getStore()->getBaseCurrencyCode();

            $dto->giftcardMinAmount = $product->getData('giftcard_min_amount') !== null
                ? (float) $product->getData('giftcard_min_amount') : null;
            $dto->giftcardMaxAmount = $product->getData('giftcard_max_amount') !== null
                ? (float) $product->getData('giftcard_max_amount') : null;
            $dto->giftcardIsMessageAllowed = (bool) $product->getData('use_config_is_redeemable')
                ? (bool) \Mage::getStoreConfig('giftcard/general/allow_message')
                : (bool) $product->getData('allow_message');
        }

        // Downloadable links
        if ($typeId === \Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE) {
            /** @var \Mage_Downloadable_Model_Product_Type $typeInstance */
            $links = $typeInstance->getLinks($product);
            // Base currency like every other price here; applyDisplayCurrency()
            // converts the whole DTO in one place.
            $dto->downloadableLinks = $links ? array_values(array_map(function (\Mage_Downloadable_Model_Link $link): array {
                $sampleUrl = $link->getSampleFile()
                    ? \Mage::getUrl('downloadable/download/linkSample', ['link_id' => $link->getId()])
                    : ($link->getSampleUrl() ?: null);
                return [
                    'id' => (int) $link->getId(),
                    'title' => $link->getStoreTitle() ?: $link->getTitle(),
                    'price' => (float) $link->getPrice(),
                    'sortOrder' => (int) $link->getSortOrder(),
                    'numberOfDownloads' => (int) $link->getNumberOfDownloads(),
                    'sampleUrl' => $sampleUrl,
                ];
            }, $links)) : [];
            $dto->linksTitle = $product->getData('links_title')
                ?: \Mage::getStoreConfig('catalog/downloadable/links_title')
                ?: 'Links';
            $dto->linksPurchasedSeparately = (bool) $product->getData('links_purchased_separately');
        }

        // Tier prices
        $rawTiers = $product->getTierPrice();
        if (is_array($rawTiers) && $rawTiers !== []) {
            $basePrice = (float) $product->getPrice();
            $dto->tierPrices = [];
            foreach ($rawTiers as $tp) {
                $price = (float) ($tp['price'] ?? 0);
                if ($price > 0) {
                    $dto->tierPrices[] = [
                        'qty' => (float) ($tp['price_qty'] ?? 1),
                        'price' => $price,
                        'savePercent' => $basePrice > 0 ? (int) round((1 - $price / $basePrice) * 100) : 0,
                    ];
                }
            }
            usort($dto->tierPrices, fn(array $a, array $b): int => $a['qty'] <=> $b['qty']);
        }

        // Additional visible attributes (specifications tab)
        $excludeCodes = [
            'sku', 'name', 'description', 'short_description', 'price', 'special_price',
            'weight', 'status', 'visibility', 'url_key', 'meta_title', 'meta_description',
            'meta_keyword', 'image', 'page_layout',
            'tax_class_id', 'country_of_manufacture',
        ];
        $dto->additionalAttributes = [];
        foreach ($product->getAttributes() as $attribute) {
            if (!$attribute->getIsVisibleOnFront()) {
                continue;
            }
            $code = $attribute->getAttributeCode();
            if (in_array($code, $excludeCodes, true)) {
                continue;
            }
            $value = $attribute->getFrontend()->getValue($product);
            if ($value === null || $value === '' || $value === false || $value === 'N/A' || $value === 'No') {
                continue;
            }
            $dto->additionalAttributes[] = [
                'label' => $attribute->getStoreLabel() ?: $attribute->getFrontendLabel() ?: $code,
                'value' => (string) (is_array($value) ? implode(', ', $value) : $value),
                'code' => $code,
            ];
        }

        // Event before conversion, so listeners see base-currency DTO values.
        \Mage::dispatchEvent('api_product_dto_build', ['product' => $product, 'for_listing' => false, 'dto' => $dto, 'customer_group_id' => $this->getCustomerGroupId()]);
        $this->applyDisplayCurrency($dto);
    }

    /**
     * @param int[] $productIds
     * @return array<int, \Mage_CatalogInventory_Model_Stock_Item>
     */
    private function batchLoadStockItems(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $collection = \Mage::getResourceModel('cataloginventory/stock_item_collection');
        $collection->addFieldToFilter('product_id', ['in' => $productIds]);

        $result = [];
        foreach ($collection as $stockItem) {
            $result[$stockItem->getProductId()] = $stockItem;
        }
        return $result;
    }

    /**
     * @param int[] $productIds
     * @return array<int, array{reviews_count: int, rating_summary: float|null}>
     */
    private function batchLoadReviewSummaries(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $adapter = \Mage::getSingleton('core/resource')->getConnection('core_read');
        $select = $adapter->select()
            ->from(\Mage::getSingleton('core/resource')->getTableName('review/review_aggregate'), ['entity_pk_value', 'reviews_count', 'rating_summary'])
            ->where('entity_pk_value IN (?)', $productIds)
            ->where('store_id = ?', StoreContext::getStoreId());

        $result = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $result[(int) $row['entity_pk_value']] = [
                'reviews_count' => (int) $row['reviews_count'],
                'rating_summary' => $row['rating_summary'] ? (float) $row['rating_summary'] : null,
            ];
        }
        return $result;
    }

    /**
     * @param list<int> $productIds
     * @return array<int, list<int>> the category IDs of each product, by product ID
     */
    private function batchLoadCategoryIds(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $adapter = \Mage::getSingleton('core/resource')->getConnection('core_read');
        $select = $adapter->select()
            ->from(\Mage::getSingleton('core/resource')->getTableName('catalog/category_product'), ['product_id', 'category_id'])
            ->where('product_id IN (?)', $productIds);

        $result = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $result[(int) $row['product_id']][] = (int) $row['category_id'];
        }
        return $result;
    }

    /**
     * @return Product[]
     */
    private function getLinkedProducts(\Mage_Catalog_Model_Product $product, string $type): array
    {
        /** @var \Mage_Catalog_Service_Product_Link $service */
        $service = \Mage::getService('catalog/product_link');
        $collection = $service->getVisibleLinkCollection($product, $type, StoreContext::getStoreId());
        $collection->addAttributeToSelect(['name', 'price', 'special_price', 'image', 'url_key', 'status', 'visibility'])
            ->setPageSize(20);

        $products = [];
        foreach ($collection as $product) {
            $products[] = $this->toDto($product, forListing: true);
        }
        return $products;
    }

    /**
     * Flatten a Product DTO to the summary-shape array the
     * relatedProducts / crosssellProducts / upsellProducts properties
     * expect. Keeps fields that a card-style tile needs (id, sku, name,
     * pricing, image URLs, url_key); drops the heavy detail fields
     * (descriptions, options, variants, etc.) since linked-product
     * surfaces are listing-style.
     *
     * @return array<string, mixed>
     */
    private function productToSummary(Product $p): array
    {
        return [
            'id'           => $p->id,
            'sku'          => $p->sku,
            'name'         => $p->name,
            'urlKey'       => $p->urlKey,
            'price'        => $p->price,
            'specialPrice' => $p->specialPrice,
            'finalPrice'   => $p->finalPrice,
            'referencePrice' => $p->referencePrice,
            'stockStatus'  => $p->stockStatus,
            'imageUrl'     => $p->imageUrl,
            'smallImageUrl' => $p->smallImageUrl,
            'thumbnailUrl' => $p->thumbnailUrl,
        ];
    }

    /**
     * Price a variant as the cart does: the parent price plus the price of each
     * selected option. The cart ignores the price of the child, so this method ignores it too.
     *
     * @param iterable<\Mage_Catalog_Model_Product_Type_Configurable_Attribute> $configAttributes
     * @return array{price: float, finalPrice: float}
     */
    private function getVariantPrices(
        \Mage_Catalog_Model_Product $product,
        iterable $configAttributes,
        \Mage_Catalog_Model_Product $child,
    ): array {
        /** @var \Mage_Catalog_Model_Product_Type_Configurable_Price $priceModel */
        $priceModel = \Mage_Catalog_Model_Product_Type::priceFactory(\Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
        $basePrice = (float) $product->getPrice();
        $price = $basePrice;
        $selected = [];
        foreach ($configAttributes as $attr) {
            $productAttribute = $attr->getProductAttribute();
            $valueIndex = $child->getData($productAttribute->getAttributeCode());
            $selected[$productAttribute->getId()] = $valueIndex;
            foreach ($attr->getPrices() ?: [] as $value) {
                if ($value['value_index'] == $valueIndex) {
                    $price += $priceModel->calcSelectionPrice($value, $basePrice);
                }
            }
        }

        $priced = clone $product;
        $priced->addCustomOption('attributes', \Mage::helper('core')->jsonEncode($selected));
        $priced->setFinalPrice(null);

        return [
            'price' => max(0.0, $price),
            'finalPrice' => (float) $priced->getFinalPrice(1),
        ];
    }

    /**
     * Bundle options with selections, kept as helper due to complexity
     * (dynamic vs fixed pricing, batch stock + price loading).
     *
     * @return list<BundleOptionRow>
     */
    private function getBundleOptions(\Mage_Catalog_Model_Product $product): array
    {
        /** @var \Mage_Bundle_Model_Product_Type $typeInstance */
        $typeInstance = $product->getTypeInstance(true);
        $isDynamic = (int) $product->getPriceType() === 0;

        $optionsCollection = $typeInstance->getOptionsCollection($product);
        if (!$optionsCollection || $optionsCollection->getSize() === 0) {
            return [];
        }

        $optionIds = [];
        foreach ($optionsCollection as $option) {
            $optionIds[] = (int) $option->getId();
        }

        $selectionsCollection = $typeInstance->getSelectionsCollection($optionIds, $product);
        $selectionsByOption = [];
        $selectionProductIds = [];
        foreach ($selectionsCollection as $selection) {
            $selectionsByOption[(int) $selection->getOptionId()][] = $selection;
            $selectionProductIds[] = (int) $selection->getProductId();
        }

        $uniqueProductIds = array_unique($selectionProductIds);
        $stockByProduct = $this->batchLoadStockItems($uniqueProductIds);

        $childProducts = [];
        if ($isDynamic && $uniqueProductIds !== []) {
            $collection = \Mage::getResourceModel('catalog/product_collection')
                ->addIdFilter($uniqueProductIds)
                ->addAttributeToSelect(['price', 'special_price', 'special_from_date', 'special_to_date'])
                ->addPriceData()
                ->addTierPriceData();
            foreach ($collection as $child) {
                $childProducts[(int) $child->getId()] = $child;
            }
        }

        $result = [];
        foreach ($optionsCollection as $option) {
            $optionId = (int) $option->getId();
            $selections = [];

            foreach ($selectionsByOption[$optionId] ?? [] as $selection) {
                $selProductId = (int) $selection->getProductId();
                $si = $stockByProduct[$selProductId] ?? null;

                if ($isDynamic && isset($childProducts[$selProductId])) {
                    $selPrice = (float) $childProducts[$selProductId]->getFinalPrice();
                } else {
                    $selPrice = (float) $selection->getSelectionPriceValue() ?: (float) $selection->getPrice();
                }

                $selData = [
                    'id' => (int) $selection->getSelectionId(),
                    'productId' => $selProductId,
                    'sku' => $selection->getSku(),
                    'name' => $selection->getName(),
                    'price' => $selPrice,
                    'priceType' => (int) $selection->getSelectionPriceType() === 1 ? 'percent' : 'fixed',
                    'inStock' => $si ? (bool) $si->getIsInStock() : false,
                    'isDefault' => (bool) $selection->getIsDefault(),
                    'canChangeQty' => (bool) $selection->getSelectionCanChangeQty(),
                    'defaultQty' => (float) ($selection->getSelectionQty() ?: 1),
                    'position' => (int) ($selection->getPosition() ?: 0),
                ];

                if ($isDynamic && isset($childProducts[$selProductId])) {
                    $basePrice = (float) $childProducts[$selProductId]->getPrice();
                    $rawTiers = $childProducts[$selProductId]->getTierPrice();
                    if (is_array($rawTiers)) {
                        $selData['tierPrices'] = [];
                        foreach ($rawTiers as $tp) {
                            $p = (float) ($tp['price'] ?? 0);
                            if ($p > 0) {
                                $selData['tierPrices'][] = [
                                    'qty' => (float) ($tp['price_qty'] ?? 1),
                                    'price' => $p,
                                    'savePercent' => $basePrice > 0 ? (int) round((1 - $p / $basePrice) * 100) : 0,
                                ];
                            }
                        }
                    }
                }

                $selections[] = $selData;
            }

            usort($selections, fn(array $a, array $b): int => $a['position'] <=> $b['position']);
            $result[] = [
                'id' => $optionId,
                'title' => $option->getDefaultTitle() ?: $option->getTitle(),
                'type' => $option->getType(),
                'required' => (bool) $option->getRequired(),
                'position' => (int) ($option->getPosition() ?: 0),
                'selections' => $selections,
            ];
        }

        usort($result, fn(array $a, array $b): int => $a['position'] <=> $b['position']);
        return $result;
    }
}
