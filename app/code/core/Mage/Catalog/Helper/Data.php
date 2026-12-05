<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const int PRICE_SCOPE_GLOBAL               = 0;
    public const int PRICE_SCOPE_WEBSITE              = 1;
    public const string XML_PATH_PRICE_SCOPE             = 'catalog/price/scope';
    public const array WEBSITE_PRICE_ATTRIBUTES         = ['price', 'special_price', 'cost', 'msrp'];
    public const string XML_PATH_SEO_SAVE_HISTORY        = 'catalog/seo/save_rewrites_history';
    public const string CONFIG_USE_STATIC_URLS           = 'cms/wysiwyg/use_static_urls_in_catalog';
    public const string CONFIG_PARSE_URL_DIRECTIVES      = 'catalog/frontend/parse_url_directives';
    public const string XML_PATH_CONTENT_TEMPLATE_FILTER = 'global/catalog/content/tempate_filter';
    public const string XML_PATH_DISPLAY_PRODUCT_COUNT   = 'catalog/layered_navigation/display_product_count';

    /**
     * Minimum advertise price constants
     */
    public const string XML_PATH_MSRP_ENABLED = 'sales/msrp/enabled';
    public const string XML_PATH_MSRP_DISPLAY_ACTUAL_PRICE_TYPE = 'sales/msrp/display_price_type';
    public const string XML_PATH_MSRP_APPLY_TO_ALL = 'sales/msrp/apply_for_all';
    public const string XML_PATH_MSRP_EXPLANATION_MESSAGE = 'sales/msrp/explanation_message';
    public const string XML_PATH_MSRP_EXPLANATION_MESSAGE_WHATS_THIS = 'sales/msrp/explanation_message_whats_this';

    #[\Override]
    protected $_moduleName = 'Mage_Catalog';

    /**
     * Breadcrumb Path cache
     *
     * @var array<string, array{label: ?string, link?: string}>|null
     */
    protected $_categoryPath;

    /**
     * Array of product types that MAP enabled
     *
     * @var list<string>|null
     */
    protected ?array $_mapApplyToProductType = null;

    /**
     * Currently selected store ID if applicable
     *
     * @var int
     */
    protected $_storeId = null;

    /**
     * Set a specified store ID value
     *
     * @param int $store
     * @return $this
     */
    public function setStoreId($store)
    {
        $this->_storeId = $store;
        return $this;
    }

    /**
     * @return array<string, array{label: ?string, link?: string}>
     */
    public function getBreadcrumbPath(): array
    {
        if (!$this->_categoryPath) {
            $path = [];
            if ($category = $this->getCategory()) {
                $pathInStore = $category->getPathInStore();
                $pathIds = array_map(intval(...), array_reverse(explode(',', $pathInStore)));

                $categories = $category->getParentCategories();

                // add category path breadcrumb
                foreach ($pathIds as $categoryId) {
                    if (isset($categories[$categoryId]) && $categories[$categoryId]->getName()) {
                        $path['category' . $categoryId] = [
                            'label' => $categories[$categoryId]->getName(),
                            'link' => $this->_isCategoryLink($categoryId) ? $categories[$categoryId]->getUrl() : '',
                        ];
                    }
                }
            }

            if ($this->getProduct()) {
                $path['product'] = ['label' => $this->getProduct()->getName()];
            }

            $this->_categoryPath = $path;
        }
        return $this->_categoryPath;
    }

    /**
     * Check is category link
     *
     * @param int $categoryId
     * @return bool
     */
    protected function _isCategoryLink($categoryId)
    {
        if ($this->getProduct()) {
            return true;
        }
        if ($categoryId != $this->getCategory()->getId()) {
            return true;
        }
        return false;
    }

    /**
     * Return current category object
     *
     * @return Mage_Catalog_Model_Category|null
     */
    public function getCategory()
    {
        return Mage::registry('current_category');
    }

    /**
     * Retrieve current Product object
     *
     * @return Mage_Catalog_Model_Product|null
     */
    public function getProduct()
    {
        return Mage::registry('current_product');
    }

    /**
     * Retrieve Visitor/Customer Last Viewed URL
     *
     * @return string
     */
    public function getLastViewedUrl()
    {
        if ($productId = Mage::getSingleton('catalog/session')->getLastViewedProductId()) {
            $product = Mage::getModel('catalog/product')->load($productId);
            /** @var Mage_Catalog_Model_Product $product */
            if (Mage::helper('catalog/product')->canShow($product, 'catalog')) {
                return $product->getProductUrl();
            }
        }
        if ($categoryId = Mage::getSingleton('catalog/session')->getLastViewedCategoryId()) {
            $category = Mage::getModel('catalog/category')->load($categoryId);
            /** @var Mage_Catalog_Model_Category $category */
            if (!Mage::helper('catalog/category')->canShow($category)) {
                return '';
            }
            return $category->getCategoryUrl();
        }
        return '';
    }

    /**
     * Split SKU of an item by dashes and spaces
     * Words will not be broken, unless thir length is greater than $length
     *
     * @return list<string>
     */
    public function splitSku(?string $sku, int $length = 30): array
    {
        return Mage::helper('core/string')->str_split($sku, $length, true, false, '[\-\s]');
    }

    /**
     * Retrieve attribute hidden fields
     *
     * @return array<string, list<string>> the hidden fields of the attribute form, by input type
     */
    public function getAttributeHiddenFields(): array
    {
        if (Mage::registry('attribute_type_hidden_fields')) {
            return Mage::registry('attribute_type_hidden_fields');
        }
        return [];
    }

    /**
     * Retrieve attribute disabled types
     *
     * @return array<string, list<string>> the input types that the attribute form disables, by input type
     */
    public function getAttributeDisabledTypes(): array
    {
        if (Mage::registry('attribute_type_disabled_types')) {
            return Mage::registry('attribute_type_disabled_types');
        }
        return [];
    }

    /**
     * Retrieve Catalog Price Scope
     *
     * @return int
     */
    public function getPriceScope()
    {
        return Mage::getStoreConfig(self::XML_PATH_PRICE_SCOPE);
    }

    /**
     * Is Global Price
     *
     * @return bool
     */
    public function isPriceGlobal()
    {
        return $this->getPriceScope() == self::PRICE_SCOPE_GLOBAL;
    }

    /**
     * The price rows that count as set by the merchant, whoever wrote them: one entry per table,
     * keyed by row kind, each holding a select with the row table aliased `s` and no columns yet,
     * next to the name of that table. Percentage option prices are left out, they never followed
     * a rate.
     *
     * @return array<string, array{select: Maho\Db\Select, table: string}>
     */
    public static function websiteScopePriceRowSelects(): array
    {
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $selects = [];

        $attributeIds = [];
        $attributeTable = null;
        foreach (self::WEBSITE_PRICE_ATTRIBUTES as $code) {
            $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $code);
            if ($attribute && $attribute->getId()) {
                $attributeIds[] = (int) $attribute->getId();
                $attributeTable ??= $attribute->getBackend()->getTable();
            }
        }
        if ($attributeIds) {
            $selects['attribute'] = [
                'select' => $adapter->select()
                    ->from(['s' => $attributeTable], [])
                    ->where('s.store_id != ?', Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
                    ->where('s.attribute_id IN (?)', $attributeIds),
                'table' => $attributeTable,
            ];
        }

        $optionTables = [
            'option' => 'catalog/product_option_price',
            'option_value' => 'catalog/product_option_type_price',
        ];
        foreach ($optionTables as $kind => $alias) {
            $table = $resource->getTableName($alias);
            $selects[$kind] = [
                'select' => $adapter->select()
                    ->from(['s' => $table], [])
                    ->where('s.store_id != ?', Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
                    ->where('s.price_type = ?', 'fixed'),
                'table' => $table,
            ];
        }

        if (Mage::helper('core')->isModuleEnabled('Mage_Downloadable')) {
            $linkPriceTable = $resource->getTableName('downloadable/link_price');
            if ($adapter->isTableExists($linkPriceTable)) {
                $selects['link'] = [
                    'select' => $adapter->select()
                        ->from(['s' => $linkPriceTable], [])
                        ->where('s.website_id != ?', 0),
                    'table' => $linkPriceTable,
                ];
            }
        }

        return $selects;
    }

    public static function countWebsiteScopePriceRows(): int
    {
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
        $count = 0;
        foreach (self::websiteScopePriceRowSelects() as $entry) {
            $count += (int) $adapter->fetchOne($entry['select']->columns(new Maho\Db\Expr('COUNT(*)')));
        }

        return $count;
    }

    /**
     * Tell the merchant, through the admin inbox, that the price rows scoped to a store or website
     * now count as prices they set: such a row cannot be told apart from one the merchant typed.
     * Returns the number of rows found; nothing is said when there are none.
     */
    public function noticeWebsitePriceRows(): int
    {
        $rows = self::countWebsiteScopePriceRows();
        if ($rows > 0) {
            Mage::getModel('adminnotification/inbox')->addMajor(
                $this->__('Website prices are no longer converted from the currency rate'),
                $this->__(
                    'This installation has %d price row(s) scoped to a store or website, counting product prices, custom option prices and downloadable link prices. They now count as prices you set yourself and no longer follow the currency rate, including any that an earlier version wrote for you when the product was created. Run "%s" to list them, and delete the ones you did not set.',
                    $rows,
                    'catalog:price:website-overrides',
                ),
                '',
                false,
            );
        }

        return $rows;
    }

    /**
     * Whether the rate pairs just stored move the derived prices of some website, that is,
     * whether a website prices in one of the changed currencies.
     *
     * @param array<string, array<string, mixed>> $rates currency from => currency to => rate
     */
    public function ratesChangeWebsitePrices(array $rates): bool
    {
        if ($this->isPriceGlobal()) {
            return false;
        }

        $changed = [];
        foreach ($rates as $currencies) {
            foreach (array_keys((array) $currencies) as $code) {
                $changed[] = Mage::helper('directory')->normalizeCurrencyCode((string) $code);
            }
        }
        $websiteCurrencies = array_map(
            fn(Mage_Core_Model_Website $website) => $website->getBaseCurrencyCode(),
            Mage::app()->getWebsites(),
        );

        return (bool) array_intersect($changed, $websiteCurrencies);
    }

    public function getWebsitePriceRate(string|bool|int|Mage_Core_Model_Store|null $store = null): ?float
    {
        $store = Mage::app()->getStore($store);
        if ((int) $store->getId() === Mage_Core_Model_App::ADMIN_STORE_ID
            || (int) $store->getConfig(Mage_Core_Model_Store::XML_PATH_PRICE_SCOPE)
                === Mage_Core_Model_Store::PRICE_SCOPE_GLOBAL
        ) {
            return 1.0;
        }

        $baseCurrency = Mage::app()->getBaseCurrencyCode();
        $storeCurrency = $store->getBaseCurrencyCode();
        if ($storeCurrency === $baseCurrency) {
            return 1.0;
        }

        return Mage::helper('directory')->getRateOrWarn(
            $baseCurrency,
            $storeCurrency,
            sprintf('prices in store %s', $store->getCode()),
        );
    }

    public function deriveOptionPrice(
        \Maho\DataObject $object,
        string|bool|int|Mage_Core_Model_Store|null $store = null,
        string $ownValueKey = 'store_price',
    ): ?float {
        $price = $object->getData('price');
        if ($price === null) {
            return null;
        }

        if ($object->getData('price_type') === 'percent'
            || !$object->hasData($ownValueKey)
            || $object->getData($ownValueKey) !== null
        ) {
            return (float) $price;
        }

        $rate = $this->getWebsitePriceRate($store);

        return $rate === null ? null : round((float) $price * $rate, 4);
    }

    /**
     * Indicate whether to save URL Rewrite History or not (create redirects to old URLs)
     *
     * @param null|string|bool|int|Mage_Core_Model_Store $storeId Store View
     * @return bool
     */
    public function shouldSaveUrlRewritesHistory($storeId = null)
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_SEO_SAVE_HISTORY, $storeId);
    }

    /**
     * Check if the store is configured to use static URLs for media
     *
     * @return bool
     */
    public function isUsingStaticUrlsAllowed()
    {
        return Mage::getStoreConfigFlag(self::CONFIG_USE_STATIC_URLS, $this->_storeId);
    }

    /**
     * Check if the parsing of URL directives is allowed for the catalog
     *
     * @return bool
     */
    public function isUrlDirectivesParsingAllowed()
    {
        return Mage::getStoreConfigFlag(self::CONFIG_PARSE_URL_DIRECTIVES, $this->_storeId);
    }

    /**
     * Retrieve template processor for catalog content
     *
     * @return \Maho\Filter\Template
     */
    public function getPageTemplateProcessor()
    {
        $model = (string) Mage::getConfig()->getNode(self::XML_PATH_CONTENT_TEMPLATE_FILTER);
        $model = Mage::getModel($model);
        assert($model instanceof \Maho\Filter\Template);
        return $model;
    }

    /**
     * Initialize mapping for old and new field names
     *
     * @return array<string, string> the new field names, by old field name
     */
    public function getOldFieldMap(): array
    {
        $node = Mage::getConfig()->getNode('global/catalog_product/old_fields_map');
        if ($node === false) {
            return [];
        }
        $map = [];
        foreach ($node->children() as $oldField => $newField) {
            $map[$oldField] = (string) $newField;
        }
        return $map;
    }
    /**
     * Check if Minimum Advertised Price is enabled
     *
     * @return bool
     */
    public function isMsrpEnabled()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_MSRP_ENABLED, $this->_storeId);
    }

    /**
     * Return MAP display actual type
     *
     * @return null|string
     */
    public function getMsrpDisplayActualPriceType()
    {
        return Mage::getStoreConfig(self::XML_PATH_MSRP_DISPLAY_ACTUAL_PRICE_TYPE, $this->_storeId);
    }

    /**
     * Check if MAP apply to all products
     *
     * @return bool
     */
    public function isMsrpApplyToAll()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_MSRP_APPLY_TO_ALL, $this->_storeId);
    }

    /**
     * Return MAP explanation message
     *
     * @return string
     */
    public function getMsrpExplanationMessage()
    {
        return $this->escapeHtml(
            Mage::getStoreConfig(self::XML_PATH_MSRP_EXPLANATION_MESSAGE, $this->_storeId),
            ['b','br','strong','i','u', 'p', 'span'],
        );
    }

    /**
     * Return MAP explanation message for "What's This" window
     *
     * @return string
     */
    public function getMsrpExplanationMessageWhatsThis()
    {
        return $this->escapeHtml(
            Mage::getStoreConfig(self::XML_PATH_MSRP_EXPLANATION_MESSAGE_WHATS_THIS, $this->_storeId),
            ['b','br','strong','i','u', 'p', 'span'],
        );
    }

    /**
     * Check if can apply Minimum Advertise price to product
     * in specific visibility
     *
     * @param int|Mage_Catalog_Model_Product $product
     * @param int|string|null $visibility Check displaying price in concrete place (by default generally)
     * @param bool $checkAssociatedItems
     * @return bool
     */
    public function canApplyMsrp($product, $visibility = null, $checkAssociatedItems = true)
    {
        if (!$this->isMsrpEnabled()) {
            return false;
        }

        if (is_numeric($product)) {
            $product = Mage::getModel('catalog/product')
                ->setStoreId(Mage::app()->getStore()->getId())
                ->load($product);
        }

        if (!$this->canApplyMsrpToProductType($product)) {
            return false;
        }

        $result = $product->getMsrpEnabled();
        if ($result == Mage_Catalog_Model_Product_Attribute_Source_Msrp_Type_Enabled::MSRP_ENABLE_USE_CONFIG) {
            $result = $this->isMsrpApplyToAll();
        }

        if (!$product->hasMsrpEnabled() && $this->isMsrpApplyToAll()) {
            $result = true;
        }

        if ($result && $visibility !== null) {
            $productVisibility = $product->getMsrpDisplayActualPriceType();
            if ($productVisibility == Mage_Catalog_Model_Product_Attribute_Source_Msrp_Type_Price::TYPE_USE_CONFIG) {
                $productVisibility = $this->getMsrpDisplayActualPriceType();
            }
            $result = ($productVisibility == $visibility);
        }

        if ($product->getTypeInstance(true)->isComposite($product)
            && $checkAssociatedItems
            && (!$result || $visibility !== null)
        ) {
            $resultInOptions = $product->getTypeInstance(true)->isMapEnabledInOptions($product, $visibility);
            if ($resultInOptions !== null) {
                $result = $resultInOptions;
            }
        }

        return $result;
    }

    /**
     * Check whether MAP applied to product Product Type
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    public function canApplyMsrpToProductType($product)
    {
        if ($this->_mapApplyToProductType === null) {
            /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
            $attribute = Mage::getSingleton('eav/config')
                ->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'msrp_enabled');
            $this->_mapApplyToProductType = $attribute->getApplyTo();
        }
        return empty($this->_mapApplyToProductType) || in_array($product->getTypeId(), $this->_mapApplyToProductType);
    }

    /**
     * Get MAP message for price
     *
     * @param Mage_Catalog_Model_Product $product
     * @return string
     */
    public function getMsrpPriceMessage($product)
    {
        $message = '';
        if ($this->canApplyMsrp($product, Mage_Catalog_Model_Product_Attribute_Source_Msrp_Type::TYPE_IN_CART)) {
            $message = $this->__('To see product price, add this item to your cart. You can always remove it later.');
        } elseif ($this->canApplyMsrp($product, Mage_Catalog_Model_Product_Attribute_Source_Msrp_Type::TYPE_BEFORE_ORDER_CONFIRM)) {
            $message = $this->__('See price before order confirmation.');
        }
        return $message;
    }

    /**
     * Check is product need gesture to show price
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    public function isShowPriceOnGesture($product)
    {
        return $this->canApplyMsrp(
            $product,
            Mage_Catalog_Model_Product_Attribute_Source_Msrp_Type::TYPE_ON_GESTURE,
        );
    }

    /**
     * Whether to display items count for each filter option
     * @param int $storeId Store view ID
     * @return bool
     */
    public function shouldDisplayProductCountOnLayer($storeId = null)
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_DISPLAY_PRODUCT_COUNT, $storeId);
    }

    /**
     * Validate file extensions against forbidden list
     *
     * @param string $extensions Comma-separated list of extensions
     * @return array{allowed: list<string>, forbidden: list<string>, original: string}
     */
    public function validateFileExtensionsAgainstForbiddenList(string $extensions): array
    {
        $result = [
            'allowed' => [],
            'forbidden' => [],
            'original' => $extensions,
        ];

        if (!$extensions) {
            return $result;
        }

        // Parse input extensions
        preg_match_all('/[a-z0-9]+/si', strtolower($extensions), $matches);
        $inputExtensions = $matches[0];

        if (empty($inputExtensions)) {
            return $result;
        }

        // Get forbidden extensions from config
        $forbiddenExtensionsConfig = Mage::getStoreConfig('catalog/custom_options/forbidden_extensions');
        if (!$forbiddenExtensionsConfig) {
            $result['allowed'] = $inputExtensions;
            return $result;
        }

        $forbiddenExtensions = array_map(trim(...), array_map(strtolower(...), explode(',', $forbiddenExtensionsConfig)));

        // Split extensions into allowed and forbidden
        foreach ($inputExtensions as $extension) {
            if (in_array($extension, $forbiddenExtensions)) {
                $result['forbidden'][] = $extension;
            } else {
                $result['allowed'][] = $extension;
            }
        }

        return $result;
    }

    /**
     * Return the attributes $codes of the entity type $entityType whose store view value can go back to the
     * default value. The errors have the field use_default.
     *
     * @param list<string> $codes
     * @return list<Mage_Catalog_Model_Resource_Eav_Attribute>
     * @throws Mage_Core_Exception_Input for the default scope, an unknown attribute and a global attribute
     */
    public function getStoreScopeAttributes(string $entityType, array $codes, int $storeId): array
    {
        $errors = new Mage_Core_Exception_Input();
        if ($codes !== [] && $storeId === Mage_Core_Model_App::ADMIN_STORE_ID) {
            $errors->addError('use_default', $this->__('Only a store view can use the default value: the default scope holds the default value.'));
            $errors->throwIfErrors();
        }
        $attributes = [];
        foreach ($codes as $code) {
            $attribute = Mage::getSingleton('eav/config')->getAttribute($entityType, $code);
            if (!$attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute || !$attribute->getId() || $attribute->getBackend()->isStatic()) {
                $errors->addError('use_default', $this->__('Unknown attribute for the default value: %s', $code));
            } elseif ($attribute->isScopeGlobal()) {
                $errors->addError('use_default', $this->__("The attribute '%s' has the global scope, so a store view has no value of its own.", $code));
            } else {
                $attributes[] = $attribute;
            }
        }
        $errors->throwIfErrors();
        return $attributes;
    }

    /**
     * Delete $model as the admin does: a model delete outside the admin needs the secure area.
     */
    public function deleteInSecureArea(Mage_Core_Model_Abstract $model): void
    {
        $wasSecure = (bool) Mage::registry('isSecureArea');
        if (!$wasSecure) {
            Mage::register('isSecureArea', true);
        }
        try {
            $model->delete();
        } finally {
            if (!$wasSecure) {
                Mage::unregister('isSecureArea');
            }
        }
    }
}
