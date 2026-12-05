<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2015-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog product model
 *
 * @package    Mage_Catalog
 *
 * @method Mage_Catalog_Model_Resource_Product _getResource()
 * @method Mage_Catalog_Model_Resource_Product getResource()
 * @method Mage_Catalog_Model_Resource_Product_Collection getCollection()
 *
 * @phpstan-import-type ImagesFallback from Mage_ConfigurableSwatches_Helper_Mediafallback
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type CalculationStep from Mage_Tax_Model_Resource_Calculation
 * The data types below hold what the admin product form, an API service or an importer sets on the product before the
 * save. The admin form posts each value as a string, and the services and the importers set ints, so an ID field takes
 * both types. A delete or is_delete field that is not empty deletes the row.
 *
 * An image of the media gallery, with these keys.
 * - value_id: the ID of the gallery row, null for a new image
 * - file: the path of the file below the product media folder
 * - removed: not empty when the admin user removes the image
 * - label_use_default, position_use_default: not empty when the store view uses the value of the default scope
 * - new_file: the path that a duplicate of the product gives the file
 * @phpstan-type MediaGalleryImage array{value_id?: int|string|null, file?: string, label?: string|null, position?: int|string|null, disabled?: bool|int|string|null, removed?: bool|int|string, label_use_default?: bool|int|string|null, position_use_default?: bool|int|string|null, new_file?: string, product_id?: int|string, ...<string, scalar|null>}
 * The media gallery of a product, with these keys.
 * - images: the images, or their JSON as the admin form posts it
 * - values: the file of each image attribute (image, small_image, thumbnail) by attribute code, or its JSON
 * - configurable_images: the images that a configurable product takes from its children
 * - duplicate: the new file of each image of a duplicated product, by the ID of the gallery row of the original
 * @phpstan-type MediaGallery array{images?: list<MediaGalleryImage>|string, values?: array<string, string|null>|string, configurable_images?: list<MediaGalleryImage>, duplicate?: array<int, string>}
 * The links of one type (related, up-sell, cross-sell, grouped) by the ID of the linked product. Each link holds its
 * attributes, such as position and qty, by attribute code.
 * @phpstan-type LinkData array<int, array<string, float|int|string|null>>
 * An option of a bundle product, with these keys.
 * - option_id: the ID of the option, empty for a new option
 * - title: the title in the store of the save, default_title: the title of the default scope
 * - type: the input type (select, radio, checkbox, multi)
 * @phpstan-type BundleOptionData array{option_id?: int|string, title?: string|null, default_title?: string|null, type?: string|null, required?: bool|int|string|null, position?: int|string|null, delete?: int|string}
 * A selection of a bundle option, with these keys.
 * - selection_id: the ID of the selection, empty for a new selection
 * - option_id: the ID of the option of the selection
 * - product_id: the ID of the product of the selection
 * - selection_price_value, selection_price_type: the price of the selection, fixed (0) or percent (1)
 * - default_price_scope: not empty when the website uses the price of the default scope
 * - selection_qty, selection_can_change_qty: the default quantity, and whether the customer can change it
 * @phpstan-type BundleSelectionData array{selection_id?: int|string, option_id?: int|string, product_id?: int|string, delete?: int|string, selection_price_value?: float|int|string|null, selection_price_type?: int|string|null, default_price_scope?: int|string, selection_qty?: float|int|string|null, selection_can_change_qty?: int|string|null, position?: int|string|null, is_default?: int|string|null}
 * An option value of a super attribute in the admin form, with these keys.
 * - value_index: the ID of the attribute option
 * - is_percent, pricing_value: the price change of the value
 * - use_default_value: not empty when the website uses the price of the default scope
 * @phpstan-type ConfigurableAttributeValue array{value_index?: int|string, label?: string|null, is_percent?: bool|int|string|null, pricing_value?: float|int|string|null, use_default_value?: bool|int|string|null, ...<string, scalar|null>}
 * A super attribute of a configurable product in the admin form, with these keys.
 * - id: the ID of the super attribute, empty for a new one
 * - attribute_id: the ID of the product attribute
 * - label: the label in the store of the save, use_default: not empty when the store uses the default label
 * - values: the option values of the attribute
 * @phpstan-type ConfigurableAttributeData array{id?: int|string|null, attribute_id?: int|string|null, attribute_code?: string|null, label?: string|null, frontend_label?: string|null, store_label?: string|null, use_default?: bool|int|string|null, position?: int|string|null, values?: list<ConfigurableAttributeValue>}
 * A link of a downloadable product, with these keys.
 * - link_id: the ID of the link, empty for a new link
 * - type: file or url, the source of the link. file is the uploaded file, link_url the URL.
 * - sample: the sample of the link, with its own type, URL and file
 * - number_of_downloads, is_unlimited: the download limit for each purchase
 * - is_shareable: shareable, not shareable, or the value of the configuration
 * - use_default_title, use_default_price: not empty when the store uses the value of the default scope
 * @phpstan-type DownloadableLinkData array{link_id?: int|string, is_delete?: int|string, type?: string, file?: string|null, sample?: array{type?: string, url?: string|null, file?: string|null}, title?: string|null, price?: float|int|string|null, number_of_downloads?: int|string|null, is_unlimited?: bool|int|string|null, is_shareable?: int|string|null, link_url?: string|null, sort_order?: int|string|null, use_default_title?: int|string|null, use_default_price?: int|string|null, sample_type?: string|null, sample_url?: string|null}
 * A sample of a downloadable product, with these keys.
 * - sample_id: the ID of the sample, empty for a new sample
 * - type: file or url, the source of the sample
 * - use_default_title: not empty when the store uses the title of the default scope
 * @phpstan-type DownloadableSampleData array{sample_id?: int|string, is_delete?: int|string, type?: string, file?: string|null, title?: string|null, sample_url?: string|null, sort_order?: int|string|null, use_default_title?: int|string|null}
 * A value of a custom option of the select type, with these keys.
 * - option_type_id: the ID of the value. An ID that is not a value of the option makes a new value.
 * - price_type: fixed or percent
 * - scope: the fields that use the value of the default scope, by field name
 * @phpstan-type ProductOptionValueData array{option_type_id?: int|string, is_delete?: int|string, title?: string|null, price?: float|int|string|null, price_type?: string|null, sku?: string|null, sort_order?: int|string|null, scope?: array<string, string>}
 * A custom option of a product, with these keys.
 * - id, option_id: the ID of the option, empty for a new option
 * - previous_type, previous_group: the type and the group of the option before the change, so the save can remove the
 *   fields of the old type
 * - is_require: not empty when the customer must fill the option
 * - scope: the fields that use the value of the default scope, by field name
 * - values: the values of an option of the select type, by index
 * @phpstan-type ProductOptionData array{id?: int|string, option_id?: int|string, is_delete?: int|string, previous_type?: string, previous_group?: string, title?: string|null, type?: string|null, is_require?: bool|int|string|null, sort_order?: int|string|null, price?: float|int|string|null, price_type?: string|null, sku?: string|null, max_characters?: int|string|null, file_extension?: string|null, image_size_x?: int|string|null, image_size_y?: int|string|null, scope?: array<string, string>, values?: array<int, ProductOptionValueData>}
 * A tier price of a product, as the backend of the tier_price attribute loads it, with these keys.
 * - price_id: the ID of the tier price row
 * - website_id: the website of the tier, 0 for all websites
 * - all_groups: 1 when the tier applies to all customer groups
 * - cust_group: the customer group of the tier
 * - price_qty: the quantity from which the tier applies
 * - website_price: the price converted to the base currency of the website
 * - is_percent: true when price is a discount in percent
 * @phpstan-type TierPrice array{price_id?: DbValue, website_id?: DbValue, all_groups?: DbValue, cust_group: DbValue, price: DbValue, price_qty: DbValue, website_price: DbValue, is_percent?: bool|int}
 * A tier price with formated_price, the price formatted in the currency of the store.
 * @phpstan-type TierPriceFormatted array{price_id?: DbValue, website_id?: DbValue, all_groups?: DbValue, cust_group: DbValue, price: DbValue, price_qty: DbValue, website_price: DbValue, is_percent?: bool|int, formated_price: string}
 * The children of a configurable product by option label, with these keys. The product IDs keep the type of getId(),
 * because product-media.js compares them with the IDs of the configurable JSON config.
 * - product_ids: the IDs of the children that have an option with this label
 * - label: the label, default_label: the label of the admin store
 * - labels: the labels of the option in each store, by store ID
 * @phpstan-type LabelMapping array<string, array{product_ids: list<int|string>, label: string, default_label: string, labels: array<int, string>}>
 * A custom option that a product carries in the cart, such as info_buyRequest or a selected option.
 * @phpstan-type CustomOption \Maho\DataObject&Mage_Catalog_Model_Product_Configuration_Item_Option_Interface
 *
 * @method bool hasCategoryIds()
 * @method bool hasChildrenProducts()
 * @method bool hasConfigurableImagesFallbackArray()
 * @method bool hasCustomerGroupId()
 * @method bool hasCrossSellProducts()
 * @method bool hasCrossSellProductIds()
 * @method bool hasMediaAttributes()
 * @method $this hasMsrpEnabled()
 * @method bool hasOptionsValidationFail()
 * @method bool hasPreconfiguredValues()
 * @method bool hasRelatedProducts()
 * @method bool hasRelatedProductIds()
 * @method $this unsSkipCheckRequiredOption()
 * @method bool hasStoreIds()
 * @method bool hasUpSellProducts()
 * @method bool hasUpSellProductIds()
 * @method bool hasUrlDataObject()
 * @method bool hasWebsiteIds()
 * @method bool hasWishlistStoreId()
 */
class Mage_Catalog_Model_Product extends Mage_Catalog_Model_Abstract
{
    /** The attributes that start a date range, with the attribute that ends it. */
    public const array DATE_RANGES = [
        'special_from_date' => 'special_to_date',
        'news_from_date' => 'news_to_date',
        'custom_design_from' => 'custom_design_to',
    ];

    /**
     * Entity code.
     * Can be used as part of method name for entity processing
     */
    public const string ENTITY          = 'catalog_product';
    public const string CACHE_TAG       = 'catalog_product';
    #[\Override]
    protected $_cacheTag         = 'catalog_product';
    #[\Override]
    protected $_eventPrefix      = 'catalog_product';
    #[\Override]
    protected $_eventObject      = 'product';
    protected bool $_canAffectOptions = false;

    /**
     * Product type instance
     *
     * @var Mage_Catalog_Model_Product_Type_Abstract|null|false
     */
    protected $_typeInstance            = null;

    /**
     * Product type instance as singleton
     */
    protected ?Mage_Catalog_Model_Product_Type_Abstract $_typeInstanceSingleton = null;

    /**
     * Product link instance
     *
     * @var Mage_Catalog_Model_Product_Link|null
     */
    protected $_linkInstance;

    /**
     * Product object customization (not stored in DB)
     *
     * @var array<string, CustomOption>
     */
    protected array $_customOptions = [];

    /**
     * Product Url Instance
     *
     * @var Mage_Catalog_Model_Product_Url|null
     */
    protected $_urlModel = null;

    protected static ?Mage_Core_Model_Url $_url = null;
    protected static ?Mage_Core_Model_Url_Rewrite $_urlRewrite = null;

    protected ?Mage_Catalog_Model_Product_Option $_optionInstance = null;

    /**
     * @var array<int, Mage_Catalog_Model_Product_Option> the options by option ID
     */
    protected array $_options = [];

    /**
     * Flag for available duplicate function
     *
     * @var bool
     */
    protected $_isDuplicable = true;

    /**
     * Flag for get Price function
     *
     * @var bool
     */
    protected $_calculatePrice = true;

    /**
     * @var Mage_CatalogInventory_Model_Stock_Item|null
     */
    protected $_stockItem;

    /**
     * @var Mage_Review_Model_Review_Summary[]
     */
    protected $_reviewSummary = [];

    /**
     * Initialize resources
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('catalog/product');
    }

    /**
     * Retrieve Store Id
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
     * @return Mage_Catalog_Model_Resource_Product_Collection<static>
     */
    #[\Override]
    public function getResourceCollection(): Mage_Catalog_Model_Resource_Product_Collection
    {
        if (empty($this->_resourceCollectionName)) {
            Mage::throwException(Mage::helper('catalog')->__('The model collection resource name is not defined.'));
        }
        $collection = Mage::getResourceModel($this->_resourceCollectionName);
        if (!$collection instanceof Mage_Catalog_Model_Resource_Product_Collection) {
            Mage::throwException(Mage::helper('catalog')->__('Invalid product collection resource.'));
        }
        $collection->setStoreId($this->getStoreId());
        return $collection;
    }

    /**
     * Get product url model
     *
     * @return Mage_Catalog_Model_Product_Url
     */
    public function getUrlModel()
    {
        $this->_urlModel ??= Mage::getSingleton('catalog/factory')->getProductUrlInstance();
        return $this->_urlModel;
    }

    /**
     * Add an error to $errors for each problem of the name, the type and the attribute set, and return $errors.
     * A save calls this method. The name is required in the default scope: a store view can have no name of its
     * own. A saved product reports only a value that changed since the load. $errors keeps the first error of a field.
     * The SKU is not here: a duplicate has no SKU until the admin gives it one, so Mage_Catalog_Service_Product
     * requires it.
     */
    public function validateRecord(Mage_Core_Exception_Input $errors = new Mage_Core_Exception_Input()): Mage_Core_Exception_Input
    {
        $helper = Mage::helper('catalog');
        $fields = array_column($errors->getErrors(), 'field');
        $isNew = !$this->getId();
        if ((int) $this->getStoreId() === Mage_Core_Model_App::ADMIN_STORE_ID && !in_array('name', $fields, true)
            && ($isNew || $this->dataHasChangedFor('name'))
            && trim((string) $this->getData('name')) === ''
        ) {
            $errors->addError('name', $helper->__('Name is required'));
        }
        if (($isNew || $this->dataHasChangedFor('type_id')) && !in_array('type_id', $fields, true)
            && !array_key_exists((string) $this->getTypeId(), Mage_Catalog_Model_Product_Type::getTypes())
        ) {
            $errors->addError('type_id', $helper->__('Unknown product type: %s', (string) $this->getTypeId()));
        }
        if (($isNew || $this->dataHasChangedFor('attribute_set_id')) && !in_array('attribute_set_id', $fields, true)
            && !$this->isProductAttributeSet((int) $this->getAttributeSetId())
        ) {
            $errors->addError('attribute_set_id', $helper->__('Attribute set %s not found', (int) $this->getAttributeSetId()));
        }
        return $errors;
    }

    /**
     * Tell whether $setId is the ID of an attribute set of products.
     */
    public function isProductAttributeSet(int $setId): bool
    {
        $set = Mage::getModel('eav/entity_attribute_set')->load($setId);
        return $set->getId() && (int) $set->getEntityTypeId() === (int) $this->getResource()->getTypeId();
    }

    /**
     * Tell whether the product is in one or more of the websites $websiteIds.
     *
     * @param list<int|string> $websiteIds
     */
    public function isInWebsites(array $websiteIds): bool
    {
        return array_intersect($this->getWebsiteIds(), array_map(intval(...), $websiteIds)) !== [];
    }

    /**
     * Validate Product Data
     *
     * @return $this
     * @throws Mage_Eav_Model_Entity_Attribute_Exception when the backend of an attribute refuses its value
     * @throws Mage_Core_Exception_Input when a date range starts after it ends
     */
    public function validate()
    {
        Mage::dispatchEvent($this->_eventPrefix . '_validate_before', [$this->_eventObject => $this]);
        $this->_getResource()->validate($this);
        self::assertDateRanges($this->getData());
        Mage::dispatchEvent($this->_eventPrefix . '_validate_after', [$this->_eventObject => $this]);
        return $this;
    }

    /**
     * Check that each date range of DATE_RANGES in $values does not start after it ends.
     *
     * @param array<string, mixed> $values the value of each attribute, by attribute code
     * @throws Mage_Core_Exception_Input with one error for each range
     */
    public static function assertDateRanges(array $values): void
    {
        $errors = new Mage_Core_Exception_Input();
        foreach (self::DATE_RANGES as $from => $to) {
            $start = $values[$from] ?? null;
            $end = $values[$to] ?? null;
            if (is_string($start) && $start !== '' && is_string($end) && $end !== '' && strtotime($start) > strtotime($end)) {
                $errors->addError($from, Mage::helper('catalog')->__('The From Date value should be less than or equal to the To Date value.'));
            }
        }
        $errors->throwIfErrors();
    }

    /**
     * Return the one website of a store in single store mode, or null when the store has more than one store view.
     *
     * @return list<int>|null
     */
    public static function getSingleStoreWebsiteIds(): ?array
    {
        return Mage::app()->isSingleStoreMode() ? [(int) Mage::app()->getStore(true)->getWebsiteId()] : null;
    }

    /**
     * Get product name
     *
     * @return string|null
     */
    public function getName()
    {
        return $this->_getData('name');
    }

    /**
     * Get product price through type instance
     *
     * @return float|null
     */
    public function getPrice()
    {
        if ($this->_calculatePrice || !$this->getData('price')) {
            return $this->getPriceModel()->getPrice($this);
        }
        return $this->getPriceAttributeValue('price');
    }

    public function getPriceAttributeValue(string $code): ?float
    {
        $value = $this->_getData($code);
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $value = (float) $value;

        if ($this->getExistsStoreValueFlag($code)) {
            return $value;
        }

        $rate = $this->getWebsitePriceRate($code);

        return $rate === null ? null : round($value * $rate, 4);
    }

    public function getWebsitePriceRate(string $code = 'price'): ?float
    {
        $attribute = $this->getResource()->getAttribute($code);
        if (!$attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute || $attribute->isScopeGlobal()) {
            return 1.0;
        }

        return Mage::helper('catalog')->getWebsitePriceRate($this->getPriceStoreId());
    }

    /**
     * The store the prices on this product were loaded for, which a collection has to say
     * explicitly because its items carry no store of their own.
     */
    public function getPriceStoreId(): int
    {
        return (int) ($this->_getData('price_store_id') ?? $this->getStoreId());
    }

    /**
     * Set Price calculation flag
     *
     * @param bool $calculate
     * @return $this
     */
    public function setPriceCalculation($calculate = true)
    {
        $this->_calculatePrice = $calculate;
        return $this;
    }

    /**
     * Get product type identifier
     *
     * @return string|null
     */
    public function getTypeId()
    {
        return $this->_getData('type_id');
    }

    /**
     * Get product status
     *
     * @return int
     */
    public function getStatus()
    {
        if (is_null($this->_getData('status'))) {
            $this->setData('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
        }
        return $this->_getData('status');
    }

    /**
     * Retrieve type instance
     *
     * Type instance implement type depended logic
     *
     * @param  bool $singleton
     * @return Mage_Catalog_Model_Product_Type_Abstract
     */
    public function getTypeInstance($singleton = false)
    {
        if ($singleton === true) {
            $this->_typeInstanceSingleton ??= Mage::getSingleton('catalog/product_type')
                ->factory($this, true);
            return $this->_typeInstanceSingleton;
        }

        $this->_typeInstance ??= Mage::getSingleton('catalog/product_type')
            ->factory($this);
        return $this->_typeInstance;
    }

    /**
     * Set type instance for external
     *
     * @param Mage_Catalog_Model_Product_Type_Abstract $instance  Product type instance
     * @param bool                                     $singleton Whether instance is singleton
     * @return $this
     */
    public function setTypeInstance($instance, $singleton = false)
    {
        if ($singleton === true) {
            $this->_typeInstanceSingleton = $instance;
        } else {
            $this->_typeInstance = $instance;
        }
        return $this;
    }

    /**
     * Retrieve link instance
     *
     * @return  Mage_Catalog_Model_Product_Link
     */
    public function getLinkInstance()
    {
        if (!$this->_linkInstance) {
            $this->_linkInstance = Mage::getSingleton('catalog/product_link');
        }
        return $this->_linkInstance;
    }

    /**
     * Retrieve product id by sku
     *
     * @param   string $sku
     * @return  string
     */
    public function getIdBySku($sku)
    {
        return $this->_getResource()->getIdBySku($sku);
    }

    /**
     * Retrieve product category id
     *
     * @return int|false
     */
    public function getCategoryId()
    {
        if ($category = Mage::registry('current_category')) {
            return $category->getId();
        }
        return false;
    }

    /**
     * Retrieve product category
     *
     * @return Mage_Catalog_Model_Category
     */
    public function getCategory()
    {
        $category = $this->getData('category');
        if (is_null($category) && $this->getCategoryId()) {
            $category = Mage::getModel('catalog/category')->load($this->getCategoryId());
            $this->setCategory($category);
        }
        return $category;
    }

    /**
     * Set assigned category IDs array to product
     *
     * @param array<int|string>|string $ids the IDs as an array or a comma-separated string
     */
    public function setCategoryIds(array|string $ids): static
    {
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }
        return $this->setData('category_ids', array_values(array_filter(array_map(\intval(...), $ids), boolval(...))));
    }

    /**
     * Retrieve assigned category Ids
     *
     * @return list<int>
     */
    public function getCategoryIds(): array
    {
        if (!$this->hasData('category_ids')) {
            $wasLocked = false;
            if ($this->isLockedAttribute('category_ids')) {
                $wasLocked = true;
                $this->unlockAttribute('category_ids');
            }
            $ids = $this->_getResource()->getCategoryIds($this);
            $this->setData('category_ids', $ids);
            if ($wasLocked) {
                $this->lockAttribute('category_ids');
            }
        }

        return array_values(array_map(\intval(...), (array) $this->_getData('category_ids')));
    }

    /**
     * Retrieve product categories
     *
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    public function getCategoryCollection()
    {
        return $this->_getResource()->getCategoryCollection($this);
    }

    /**
     * Retrieve product websites identifiers
     *
     * @return list<int>
     */
    public function getWebsiteIds(): array
    {
        if (!$this->hasWebsiteIds()) {
            $this->setWebsiteIds($this->_getResource()->getWebsiteIds($this));
        }
        return array_values(array_map(\intval(...), (array) $this->getData('website_ids')));
    }

    /**
     * Get all sore ids where product is presented
     *
     * @return list<int>
     */
    public function getStoreIds(): array
    {
        if (!$this->hasStoreIds()) {
            $storeIds = [];
            foreach ($this->getWebsiteIds() as $websiteId) {
                $storeIds = array_merge($storeIds, Mage::app()->getWebsite($websiteId)->getStoreIds());
            }
            $this->setStoreIds($storeIds);
        }
        return $this->getData('store_ids') ?? [];
    }

    /**
     * Retrieve product attributes
     * if $groupId is null - retrieve all product attributes
     *
     * @param ?int $groupId   Retrieve attributes of the specified group
     * @param bool $skipSuper Not used
     * @return array<int|string, Mage_Catalog_Model_Resource_Eav_Attribute> the attributes by attribute code, or a list when $groupId is set
     */
    public function getAttributes(?int $groupId = null, bool $skipSuper = false): array
    {
        /** @var Mage_Catalog_Model_Resource_Eav_Attribute[] $productAttributes */
        $productAttributes = $this->getTypeInstance(true)->getEditableAttributes($this);
        if ($groupId) {
            $attributes = [];
            foreach ($productAttributes as $attribute) {
                if ($attribute->isInGroup($this->getAttributeSetId(), $groupId)) {
                    $attributes[] = $attribute;
                }
            }
        } else {
            $attributes = $productAttributes;
        }

        return $attributes;
    }

    /**
     * @return string
     */
    public function getLinksTitle()
    {
        return (string) $this->_getData('links_title');
    }

    /**
     * @return Mage_CatalogInventory_Model_Stock_Item
     */
    public function getStockItem()
    {
        return $this->_stockItem;
    }

    /**
     * @return bool
     */
    public function hasStockItem()
    {
        return (bool) $this->_stockItem;
    }

    /**
     * @param Mage_CatalogInventory_Model_Stock_Item $stockItem
     * @return $this
     */
    public function setStockItem($stockItem)
    {
        $this->_stockItem = $stockItem;
        return $this;
    }

    /**
     * Check product options and type options and save them, too
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave()
    {
        $this->validateRecord()->throwIfErrors();
        $this->cleanCache();
        $this->setTypeHasOptions(false);
        $this->setTypeHasRequiredOptions(false);

        $singleStoreWebsiteIds = self::getSingleStoreWebsiteIds();
        if ($singleStoreWebsiteIds !== null) {
            $this->setWebsiteIds($singleStoreWebsiteIds);
        }

        $this->getTypeInstance(true)->beforeSave($this);

        $hasOptions         = false;
        $hasRequiredOptions = false;

        /**
         * $this->_canAffectOptions - set by type instance only
         * $this->getCanSaveCustomOptions() - set either in controller when "Custom Options" ajax tab is loaded,
         * or in type instance as well
         */
        $this->canAffectOptions($this->_canAffectOptions && $this->getCanSaveCustomOptions());
        if ($this->getCanSaveCustomOptions()) {
            $options = $this->getProductOptions();
            if (is_array($options)) {
                $this->setIsCustomOptionChanged();
                // The list of the product replaces a list that a failed save left in the option singleton
                $this->getOptionInstance()->unsetOptions();
                foreach ($this->getProductOptions() as $option) {
                    $this->getOptionInstance()->addOption($option);
                    if ((!isset($option['is_delete'])) || $option['is_delete'] != '1') {
                        if (!empty($option['file_extension'])) {
                            $fileExtension = $option['file_extension'];
                            if (strcmp($fileExtension, Mage::helper('core')->removeTags($fileExtension)) !== 0) {
                                Mage::throwException(Mage::helper('catalog')->__('Invalid custom option(s).'));
                            }
                        }
                        $hasOptions = true;
                    }
                }
                foreach ($this->getOptionInstance()->getOptions() as $option) {
                    if ($option['is_require'] == '1') {
                        $hasRequiredOptions = true;
                        break;
                    }
                }
            }
        }

        /**
         * Set true, if any
         * Set false, ONLY if options have been affected by Options tab and Type instance tab
         */
        if ($hasOptions || (bool) $this->getTypeHasOptions()) {
            $this->setHasOptions();
            if ($hasRequiredOptions || (bool) $this->getTypeHasRequiredOptions()) {
                $this->setRequiredOptions();
            } elseif ($this->canAffectOptions()) {
                $this->setRequiredOptions(false);
            }
        } elseif ($this->canAffectOptions()) {
            $this->setHasOptions(false);
            $this->setRequiredOptions(false);
        }
        return parent::_beforeSave();
    }

    /**
     * Check/set if options can be affected when saving product
     * If value specified, it will be set.
     *
     * @param   bool $value
     * @return  bool
     */
    public function canAffectOptions($value = null)
    {
        if ($value !== null) {
            $this->_canAffectOptions = (bool) $value;
        }
        return $this->_canAffectOptions;
    }

    /**
     * Saving product type related data and init index
     */
    #[\Override]
    protected function _afterSave()
    {
        $this->getLinkInstance()->saveProductRelations($this);
        $this->getTypeInstance(true)->save($this);

        /**
         * Product Options
         */
        $this->getOptionInstance()->setProduct($this)
            ->saveOptions();

        return parent::_afterSave();
    }

    /**
     * Clear cache related with product and protect delete from not admin
     * Register indexing event before delete product
     */
    #[\Override]
    protected function _beforeDelete()
    {
        $this->_protectFromNonAdmin();
        $this->cleanCache();

        return parent::_beforeDelete();
    }

    /**
     * Init indexing process after product delete commit
     */
    #[\Override]
    protected function _afterDeleteCommit()
    {
        parent::_afterDeleteCommit();

        /** @var \Mage_Index_Model_Indexer $indexer */
        $indexer = Mage::getSingleton('index/indexer');

        $indexer->processEntityAction($this, self::ENTITY, Mage_Index_Model_Event::TYPE_DELETE);
        return $this;
    }

    /**
     * Load product options if they exists
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad()
    {
        parent::_afterLoad();
        /**
         * Load product options
         */
        if ($this->getHasOptions()) {
            foreach ($this->getProductOptionsCollection() as $option) {
                $option->setProduct($this);
                $this->addOption($option);
            }
        }
        return $this;
    }

    /**
     * Clear cache related with product id
     */
    public function cleanCache(): static
    {
        if ($this->getId()) {
            Mage::app()->cleanCache(['catalog_product_' . $this->getId()]);
        }
        return $this;
    }

    /**
     * Get product price model
     */
    public function getPriceModel(): Mage_Catalog_Model_Product_Type_Price
    {
        return Mage::getSingleton('catalog/product_type')->priceFactory($this->getTypeId());
    }

    /**
     * Get product group price
     *
     * @return float
     */
    public function getGroupPrice()
    {
        return $this->getPriceModel()->getGroupPrice($this);
    }

    /**
     * Get product tier price by qty
     *
     * @return float|array<int, TierPrice>|null the tier price for $qty, or the tiers of the customer group when $qty is empty
     */
    public function getTierPrice(?float $qty = null): float|array|null
    {
        $price = $this->getPriceModel()->getTierPrice($qty, $this);
        return is_string($price) ? (float) $price : $price;
    }

    /**
     * Count how many tier prices we have for the product
     *
     * @return  int
     */
    public function getTierPriceCount()
    {
        return $this->getPriceModel()->getTierPriceCount($this);
    }

    /**
     * Get formatted by currency tier price
     *
     * @return array<int, TierPriceFormatted>|string the formatted tier price for $qty, or the tiers of the customer group when $qty is empty
     */
    public function getFormatedTierPrice(?float $qty = null): array|string
    {
        return $this->getPriceModel()->getFormatedTierPrice($qty, $this);
    }

    /**
     * Get formatted by currency product price
     */
    public function getFormatedPrice(): string
    {
        return $this->getPriceModel()->getFormatedPrice($this);
    }

    /**
     * Sets final price of product
     *
     * This func is equal to magic 'setFinalPrice()', but added as a separate func, because in cart with bundle
     * products it's called very often in Item->getProduct(). So removing chain of magic with more cpu consuming
     * algorithms gives nice optimization boost.
     *
     * @param float|null $price Price amount
     * @return $this
     */
    public function setFinalPrice($price)
    {
        $this->_data['final_price'] = $price;
        return $this;
    }

    /**
     * Get product final price
     *
     * @param double $qty
     * @return double
     */
    public function getFinalPrice($qty = null)
    {
        $price = $this->_getData('final_price');
        return $price ?? $this->getPriceModel()->getFinalPrice($qty, $this);
    }

    /**
     * Returns calculated final price
     *
     * @return float|null
     */
    public function getCalculatedFinalPrice()
    {
        return $this->_getData('calculated_final_price');
    }

    /**
     * Returns minimal price
     *
     * @return float
     */
    public function getMinimalPrice()
    {
        return max($this->_getData('minimal_price'), 0);
    }

    /**
     * Returns special price with proper float casting
     * DBAL returns DECIMAL as string, so we cast to float
     */
    public function getSpecialPrice(): ?float
    {
        if (!$this->getPriceModel()->isSpecialPriceFixed()) {
            $value = $this->_getData('special_price');
            return $value !== null ? (float) $value : null;
        }

        return $this->getPriceAttributeValue('special_price');
    }

    public function getMsrp(): ?float
    {
        return $this->getPriceAttributeValue('msrp');
    }

    /**
     * Returns starting date of the special price
     *
     * @return mixed
     */
    public function getSpecialFromDate()
    {
        return $this->_getData('special_from_date');
    }

    /**
     * Returns end date of the special price
     *
     * @return mixed
     */
    public function getSpecialToDate()
    {
        return $this->_getData('special_to_date');
    }

    /*******************************************************************************
     ** Linked products API
     */
    /**
     * Retrieve array of related roducts
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getRelatedProducts(): array
    {
        if (!$this->hasRelatedProducts()) {
            $products = [];
            $collection = $this->getRelatedProductCollection();
            foreach ($collection as $product) {
                $products[] = $product;
            }
            $this->setRelatedProducts($products);
        }
        return $this->getData('related_products') ?? [];
    }

    /**
     * Retrieve related products identifiers
     *
     * @return list<int>
     */
    public function getRelatedProductIds(): array
    {
        if (!$this->hasRelatedProductIds()) {
            $ids = [];
            foreach ($this->getRelatedProducts() as $product) {
                $ids[] = (int) $product->getId();
            }
            $this->setRelatedProductIds($ids);
        }
        return $this->getData('related_product_ids') ?? [];
    }

    /**
     * Retrieve collection related product
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Product_Collection
     */
    public function getRelatedProductCollection()
    {
        $collection = $this->getLinkInstance()->useRelatedLinks()
            ->getProductCollection()
            ->setIsStrongMode();
        $collection->setProduct($this);
        return $collection;
    }

    /**
     * Retrieve collection related link
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Collection
     */
    public function getRelatedLinkCollection()
    {
        $collection = $this->getLinkInstance()->useRelatedLinks()
            ->getLinkCollection();
        $collection->setProduct($this);
        $collection->addLinkTypeIdFilter();
        $collection->addProductIdFilter();
        $collection->joinAttributes();
        return $collection;
    }

    /**
     * Retrieve array of up sell products
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getUpSellProducts(): array
    {
        if (!$this->hasUpSellProducts()) {
            $products = [];
            foreach ($this->getUpSellProductCollection() as $product) {
                $products[] = $product;
            }
            $this->setUpSellProducts($products);
        }
        return $this->getData('up_sell_products') ?? [];
    }

    /**
     * Retrieve up sell products identifiers
     *
     * @return list<int>
     */
    public function getUpSellProductIds(): array
    {
        if (!$this->hasUpSellProductIds()) {
            $ids = [];
            foreach ($this->getUpSellProducts() as $product) {
                $ids[] = (int) $product->getId();
            }
            $this->setUpSellProductIds($ids);
        }
        return $this->getData('up_sell_product_ids') ?? [];
    }

    /**
     * Retrieve collection up sell product
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Product_Collection
     */
    public function getUpSellProductCollection()
    {
        $collection = $this->getLinkInstance()->useUpSellLinks()
            ->getProductCollection()
            ->setIsStrongMode();
        $collection->setProduct($this);
        return $collection;
    }

    /**
     * Retrieve collection up sell link
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Collection
     */
    public function getUpSellLinkCollection()
    {
        $collection = $this->getLinkInstance()->useUpSellLinks()
            ->getLinkCollection();
        $collection->setProduct($this);
        $collection->addLinkTypeIdFilter();
        $collection->addProductIdFilter();
        $collection->joinAttributes();
        return $collection;
    }

    /**
     * Retrieve array of cross sell products
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getCrossSellProducts(): array
    {
        if (!$this->hasCrossSellProducts()) {
            $products = [];
            foreach ($this->getCrossSellProductCollection() as $product) {
                $products[] = $product;
            }
            $this->setCrossSellProducts($products);
        }
        return $this->getData('cross_sell_products') ?? [];
    }

    /**
     * Retrieve cross sell products identifiers
     *
     * @return list<int>
     */
    public function getCrossSellProductIds(): array
    {
        if (!$this->hasCrossSellProductIds()) {
            $ids = [];
            foreach ($this->getCrossSellProducts() as $product) {
                $ids[] = (int) $product->getId();
            }
            $this->setCrossSellProductIds($ids);
        }
        return $this->getData('cross_sell_product_ids') ?? [];
    }

    /**
     * Retrieve collection cross sell product
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Product_Collection
     */
    public function getCrossSellProductCollection()
    {
        $collection = $this->getLinkInstance()->useCrossSellLinks()
            ->getProductCollection()
            ->setIsStrongMode();
        $collection->setProduct($this);
        return $collection;
    }

    /**
     * Retrieve collection cross sell link
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Collection
     */
    public function getCrossSellLinkCollection()
    {
        $collection = $this->getLinkInstance()->useCrossSellLinks()
            ->getLinkCollection();
        $collection->setProduct($this);
        $collection->addLinkTypeIdFilter();
        $collection->addProductIdFilter();
        $collection->joinAttributes();
        return $collection;
    }

    /**
     * Retrieve collection grouped link
     *
     * @return Mage_Catalog_Model_Resource_Product_Link_Collection
     */
    public function getGroupedLinkCollection()
    {
        $collection = $this->getLinkInstance()->useGroupedLinks()
            ->getLinkCollection();
        $collection->setProduct($this);
        $collection->addLinkTypeIdFilter();
        $collection->addProductIdFilter();
        $collection->joinAttributes();
        return $collection;
    }

    /*******************************************************************************
     ** Media API
     */
    /**
     * Retrieve attributes for media gallery
     *
     * @return array<string, Mage_Catalog_Model_Resource_Eav_Attribute>
     */
    public function getMediaAttributes(): array
    {
        if (!$this->hasMediaAttributes()) {
            $mediaAttributes = [];
            foreach ($this->getAttributes() as $attribute) {
                if ($attribute->getFrontend()->getInputType() == 'media_image') {
                    $mediaAttributes[$attribute->getAttributeCode()] = $attribute;
                }
            }
            $this->setMediaAttributes($mediaAttributes);
        }
        return $this->getData('media_attributes') ?? [];
    }

    /**
     * Retrieve media gallery images
     *
     * @return \Maho\Data\Collection
     */
    public function getMediaGalleryImages()
    {
        $gallery = $this->getMediaGallery();
        if (!$this->hasData('media_gallery_images') && is_array($gallery['images'] ?? null)) {
            $images = new \Maho\Data\Collection();
            foreach ($gallery['images'] as $image) {
                if ($image['disabled']) {
                    continue;
                }
                $image['url'] = $this->getMediaConfig()->getMediaUrl($image['file']);
                $image['id'] = $image['value_id'] ?? null;
                $image['path'] = $this->getMediaConfig()->getMediaPath($image['file']);
                $images->addItem(new \Maho\DataObject($image));
            }
            $this->setData('media_gallery_images', $images);
        }

        return $this->getData('media_gallery_images');
    }

    /**
     * Add image to media gallery
     *
     * @param string             $file           file path of image in file system
     * @param array<string>|null $mediaAttribute codes of attributes with type 'media_image',
     *                                           leave blank if image should be only in gallery
     * @param bool               $move           if true, it will move source file
     * @param bool               $exclude        mark image as disabled in product page view
     */
    public function addImageToMediaGallery(string $file, ?array $mediaAttribute = null, bool $move = false, bool $exclude = true): static
    {
        $attributes = $this->getTypeInstance(true)->getSetAttributes($this);
        if (!isset($attributes['media_gallery'])) {
            return $this;
        }
        $backend = $attributes['media_gallery']->getBackend();
        if ($backend instanceof Mage_Catalog_Model_Product_Attribute_Backend_Media) {
            $backend->addImage($this, $file, $mediaAttribute, $move, $exclude);
        }
        return $this;
    }

    /**
     * Retrieve product media config
     *
     * @return Mage_Catalog_Model_Product_Media_Config
     */
    public function getMediaConfig()
    {
        return Mage::getSingleton('catalog/product_media_config');
    }

    /**
     * Create duplicate
     *
     * @return Mage_Catalog_Model_Product
     */
    public function duplicate(bool $duplicateImages = true)
    {
        $this->getWebsiteIds();
        $this->getCategoryIds();

        /** @var Mage_Catalog_Model_Product $newProduct */
        $newProduct = Mage::getModel('catalog/product')->setData($this->getData())
            ->setIsDuplicate()
            ->setDuplicateImages($duplicateImages)
            ->setOriginalId($this->getId())
            ->setSku(null)
            ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_DISABLED)
            ->setCreatedAt(null)
            ->setUpdatedAt(null)
            ->setId(null)
            ->setStoreId(Mage::app()->getStore()->getId());

        // Clear image data if not duplicating images
        if (!$duplicateImages) {
            $newProduct->setMediaGallery(['images' => [], 'values' => []]);
            foreach ($newProduct->getMediaAttributes() as $mediaAttribute) {
                $newProduct->setData($mediaAttribute->getAttributeCode());
            }
        }

        Mage::dispatchEvent(
            'catalog_model_product_duplicate',
            ['current_product' => $this, 'new_product' => $newProduct],
        );

        /* Prepare Related*/
        $data = [];
        $this->getLinkInstance()->useRelatedLinks();
        $attributes = [];
        foreach ($this->getLinkInstance()->getAttributes() as $_attribute) {
            if (isset($_attribute['code'])) {
                $attributes[] = $_attribute['code'];
            }
        }
        foreach ($this->getRelatedLinkCollection() as $_link) {
            $data[$_link->getLinkedProductId()] = $_link->toArray($attributes);
        }
        $newProduct->setRelatedLinkData($data);

        /* Prepare UpSell*/
        $data = [];
        $this->getLinkInstance()->useUpSellLinks();
        $attributes = [];
        foreach ($this->getLinkInstance()->getAttributes() as $_attribute) {
            if (isset($_attribute['code'])) {
                $attributes[] = $_attribute['code'];
            }
        }
        foreach ($this->getUpSellLinkCollection() as $_link) {
            $data[$_link->getLinkedProductId()] = $_link->toArray($attributes);
        }
        $newProduct->setUpSellLinkData($data);

        /* Prepare Cross Sell */
        $data = [];
        $this->getLinkInstance()->useCrossSellLinks();
        $attributes = [];
        foreach ($this->getLinkInstance()->getAttributes() as $_attribute) {
            if (isset($_attribute['code'])) {
                $attributes[] = $_attribute['code'];
            }
        }
        foreach ($this->getCrossSellLinkCollection() as $_link) {
            $data[$_link->getLinkedProductId()] = $_link->toArray($attributes);
        }
        $newProduct->setCrossSellLinkData($data);

        /* Prepare Grouped */
        $data = [];
        $this->getLinkInstance()->useGroupedLinks();
        $attributes = [];
        foreach ($this->getLinkInstance()->getAttributes() as $_attribute) {
            if (isset($_attribute['code'])) {
                $attributes[] = $_attribute['code'];
            }
        }
        foreach ($this->getGroupedLinkCollection() as $_link) {
            $data[$_link->getLinkedProductId()] = $_link->toArray($attributes);
        }
        $newProduct->setGroupedLinkData($data);

        $newProduct->save();

        $this->getOptionInstance()->duplicate($this->getId(), $newProduct->getId());
        $this->getResource()->duplicate($this->getId(), $newProduct->getId());

        return $newProduct;
    }

    /**
     * Is product grouped
     *
     * @return bool
     */
    public function isSuperGroup()
    {
        return $this->getTypeId() == Mage_Catalog_Model_Product_Type::TYPE_GROUPED;
    }

    /**
     * Alias for isConfigurable()
     *
     * @return bool
     */
    public function isSuperConfig()
    {
        return $this->isConfigurable();
    }
    /**
     * Check is product grouped
     *
     * @return bool
     */
    public function isGrouped()
    {
        return $this->getTypeId() == Mage_Catalog_Model_Product_Type::TYPE_GROUPED;
    }

    /**
     * Check is product configurable
     *
     * @return bool
     */
    public function isConfigurable()
    {
        return $this->getTypeId() == Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE;
    }

    /**
     * Whether product configurable or grouped
     *
     * @return bool
     */
    public function isSuper()
    {
        return $this->isConfigurable() || $this->isGrouped();
    }

    /**
     * Returns visible status IDs in catalog
     *
     * @return list<int>
     */
    public function getVisibleInCatalogStatuses(): array
    {
        return Mage::getSingleton('catalog/product_status')->getVisibleStatusIds();
    }

    /**
     * Retrieve visible statuses
     *
     * @return list<int>
     */
    public function getVisibleStatuses(): array
    {
        return Mage::getSingleton('catalog/product_status')->getVisibleStatusIds();
    }

    /**
     * Check Product visilbe in catalog
     *
     * @return bool
     */
    public function isVisibleInCatalog()
    {
        return in_array($this->getStatus(), $this->getVisibleInCatalogStatuses());
    }

    /**
     * Retrieve visible in site visibilities
     *
     * @return list<int>
     */
    public function getVisibleInSiteVisibilities(): array
    {
        return Mage_Catalog_Model_Product_Visibility::getVisibleInSiteIds();
    }

    /**
     * Check Product visible in site
     *
     * @return bool
     */
    public function isVisibleInSiteVisibility()
    {
        return in_array($this->getVisibility(), $this->getVisibleInSiteVisibilities());
    }

    /**
     * Checks product can be duplicated
     *
     * @return bool
     */
    public function isDuplicable()
    {
        return $this->_isDuplicable;
    }

    /**
     * Set is duplicable flag
     *
     * @param bool $value
     * @return $this
     */
    public function setIsDuplicable($value)
    {
        $this->_isDuplicable = (bool) $value;
        return $this;
    }

    /**
     * Check is product available for sale
     *
     * @return bool
     */
    public function isSalable()
    {
        Mage::dispatchEvent('catalog_product_is_salable_before', [
            'product'   => $this,
        ]);

        $salable = $this->isAvailable();

        if ($salable && $this->getWebsitePriceRate() === null) {
            $salable = false;
        }

        $object = new \Maho\DataObject([
            'product'    => $this,
            'is_salable' => $salable,
        ]);
        Mage::dispatchEvent('catalog_product_is_salable_after', [
            'product'   => $this,
            'salable'   => $object,
        ]);
        return $object->getIsSalable();
    }

    /**
     * Check whether the product type or stock allows to purchase the product
     *
     * @return bool
     */
    public function isAvailable()
    {
        return $this->getTypeInstance(true)->isSalable($this)
            || Mage::helper('catalog/product')->getSkipSaleableCheck();
    }

    /**
     * Is product salable detecting by product type
     *
     * @return bool
     */
    public function getIsSalable()
    {
        $productType = $this->getTypeInstance(true);
        if (method_exists($productType, 'getIsSalable')) {
            return $productType->getIsSalable($this);
        }
        if ($this->hasData('is_salable')) {
            return $this->getData('is_salable');
        }

        return $this->isSalable();
    }

    /**
     * Check is a virtual product
     * Data helper wrapper
     *
     * @return bool
     */
    public function isVirtual()
    {
        return $this->getIsVirtual();
    }

    /**
     * Alias for isSalable()
     *
     * @return bool
     */
    public function isSaleable()
    {
        return $this->isSalable();
    }

    /**
     * Whether product available in stock
     *
     * @return bool
     */
    public function isInStock()
    {
        return $this->getStatus() == Mage_Catalog_Model_Product_Status::STATUS_ENABLED;
    }

    /**
     * Get attribute text by its code
     *
     * @param string $attributeCode of the attribute
     * @return string
     */
    public function getAttributeText($attributeCode)
    {
        return $this->getResource()
            ->getAttribute($attributeCode)
                ->getSource()
                    ->getOptionText($this->getData($attributeCode));
    }

    /**
     * Returns array with dates for custom design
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
     * Retrieve Product URL
     *
     * @return string
     */
    public function getProductUrl()
    {
        return $this->getUrlModel()->getProductUrl($this);
    }

    /**
     * Retrieve URL in current store
     *
     * @param array<string, mixed> $params the route params
     */
    public function getUrlInStore(array $params = []): string
    {
        return $this->getUrlModel()->getUrlInStore($this, $params);
    }

    /**
     * Formats URL key
     *
     * @param string $str
     * @param null|string $locale
     * @return string
     */
    public function formatUrlKey($str, $locale = null)
    {
        return $this->getUrlModel()->formatUrlKey($str, $locale);
    }

    /**
     * Retrieve Product Url Path (include category)
     *
     * @param Mage_Catalog_Model_Category $category
     * @return string
     */
    public function getUrlPath($category = null)
    {
        return $this->getUrlModel()->getUrlPath($this, $category);
    }

    /**
     * Save current attribute with code $code and assign new value
     *
     * @param string $code  Attribute code
     * @param mixed  $value New attribute value
     * @param int    $store Store ID
     */
    public function addAttributeUpdate($code, $value, $store): void
    {
        $oldValue = $this->getData($code);
        $oldStore = $this->getStoreId();

        $this->setData($code, $value);
        $this->setStoreId($store);
        $this->getResource()->saveAttribute($this, $code);

        $this->setData($code, $oldValue);
        $this->setStoreId($oldStore);
    }

    /**
     * Renders the object to array
     *
     * @param list<string> $arrAttributes Attribute array
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(array $arrAttributes = [])
    {
        $data = parent::toArray($arrAttributes);
        if ($stock = $this->getStockItem()) {
            $data['stock_item'] = $stock->toArray();
        }
        unset($data['stock_item']['product']);
        return $data;
    }

    /**
     * Same as setData(), but also initiates the stock item (if it is there)
     *
     * @param array<string, mixed> $data Array to form the object from
     */
    public function fromArray(array $data): static
    {
        if (isset($data['stock_item'])) {
            if ($this->isModuleEnabled('Mage_CatalogInventory', 'catalog')) {
                $stockItem = Mage::getModel('cataloginventory/stock_item')
                    ->setData($data['stock_item'])
                    ->setProduct($this);
                $this->setStockItem($stockItem);
            }
            unset($data['stock_item']);
        }
        $this->setData($data);
        return $this;
    }

    /**
     * Delete product
     *
     * @return $this
     */
    #[\Override]
    public function delete()
    {
        parent::delete();
        Mage::dispatchEvent($this->_eventPrefix . '_delete_after_done', [$this->_eventObject => $this]);
        return $this;
    }

    /**
     * Returns request path
     *
     * @return string
     */
    public function getRequestPath()
    {
        if (!$this->_getData('request_path')) {
            $this->getProductUrl();
        }
        return $this->_getData('request_path');
    }

    /**
     * Custom function for other modules
     * @return int
     */

    public function getGiftMessageAvailable()
    {
        return $this->_getData('gift_message_available');
    }

    /**
     * Returns rating summary
     *
     * @return mixed
     */
    public function getRatingSummary()
    {
        return $this->_getData('rating_summary');
    }

    /**
     * Check is product composite
     *
     * @return bool
     */
    public function isComposite()
    {
        return $this->getTypeInstance(true)->isComposite($this);
    }

    /**
     * Check if product can be configured
     *
     * @return bool
     */
    public function canConfigure()
    {
        $options = $this->getOptions();
        return !empty($options) || $this->getTypeInstance(true)->canConfigure($this);
    }

    /**
     * Retrieve sku through type instance
     *
     * @return string
     */
    public function getSku()
    {
        return $this->getTypeInstance(true)->getSku($this);
    }

    public function getWeight(): ?float
    {
        $value = $this->getTypeInstance(true)->getWeight($this);
        return $value === null ? null : (float) $value;
    }

    /**
     * Retrieve option instance
     *
     * @return Mage_Catalog_Model_Product_Option
     */
    public function getOptionInstance()
    {
        if (!$this->_optionInstance) {
            $this->_optionInstance = Mage::getSingleton('catalog/product_option');
        }
        return $this->_optionInstance;
    }

    /**
     * Retrieve options collection of product
     *
     * @return Mage_Catalog_Model_Resource_Product_Option_Collection
     */
    public function getProductOptionsCollection()
    {
        return $this->getOptionInstance()
            ->getProductOptionCollection($this);
    }

    /**
     * Add option to array of product options
     *
     * @return $this
     */
    public function addOption(Mage_Catalog_Model_Product_Option $option)
    {
        $this->_options[$option->getId()] = $option;
        return $this;
    }

    /**
     * Get option from options array of product by given option id
     *
     * @param string $optionId
     * @return Mage_Catalog_Model_Product_Option|null
     */
    public function getOptionById($optionId)
    {
        return $this->_options[$optionId] ?? null;
    }

    /**
     * Get all options of product
     *
     * @return array<int, Mage_Catalog_Model_Product_Option> the options by option ID
     */
    public function getOptions(): array
    {
        return $this->_options;
    }

    /**
     * Retrieve is a virtual product
     *
     * @return bool
     */
    public function getIsVirtual()
    {
        return $this->getTypeInstance(true)->isVirtual($this);
    }

    /**
     * Add custom option information to product
     */
    public function addCustomOption(string $code, ?string $value, ?Mage_Catalog_Model_Product $product = null): static
    {
        $product = $product ?: $this;
        $option = Mage::getModel('catalog/product_configuration_item_option')
            ->addData([
                'product_id' => $product->getId(),
                'product'   => $product,
                'code'      => $code,
                'value'     => $value,
            ]);
        $this->_customOptions[$code] = $option;
        return $this;
    }

    /**
     * Sets custom options for the product
     *
     * @param array<string, CustomOption> $options the options by code
     */
    public function setCustomOptions(array $options): void
    {
        $this->_customOptions = $options;
    }

    /**
     * Get all custom options of the product
     *
     * @return array<string, CustomOption>
     */
    public function getCustomOptions(): array
    {
        return $this->_customOptions;
    }

    /**
     * Get product custom option info
     *
     * @return CustomOption|null
     */
    public function getCustomOption(string $code): (\Maho\DataObject&Mage_Catalog_Model_Product_Configuration_Item_Option_Interface)|null
    {
        return $this->_customOptions[$code] ?? null;
    }

    /**
     * Checks if there custom option for this product
     *
     * @return bool
     */
    public function hasCustomOptions()
    {
        if (count($this->_customOptions)) {
            return true;
        }
        return false;
    }

    /**
     * Check availability display product in category
     *
     * @param   int $categoryId
     * @return  string
     */
    public function canBeShowInCategory($categoryId)
    {
        return $this->_getResource()->canBeShowInCategory($this, $categoryId);
    }

    /**
     * Get the category that the store shows for this product when the request names no category.
     */
    public function getPrimaryCategoryId(): ?int
    {
        return $this->_getResource()->getPrimaryCategoryId($this, (int) $this->getStoreId());
    }

    /**
     * Tell if the current category of the product page is the primary category, not a category of the request.
     */
    public function getUsesPrimaryCategory(): ?bool
    {
        $value = $this->getData('uses_primary_category');
        return $value === null ? null : (bool) $value;
    }

    public function setUsesPrimaryCategory(?bool $value = true): static
    {
        return $this->setData('uses_primary_category', $value);
    }

    /**
     * Retrieve category ids where product is available
     *
     * @return list<int>
     */
    public function getAvailableInCategories(): array
    {
        return array_map(\intval(...), $this->_getResource()->getAvailableInCategories($this));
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
     * Return Catalog Product Image helper instance
     *
     * @return Mage_Catalog_Helper_Image
     */
    protected function _getImageHelper()
    {
        return Mage::helper('catalog/image');
    }

    /**
     *  Returns system reserved attribute codes
     *
     *  @return list<string> Reserved attribute names
     */
    public function getReservedAttributes(): array
    {
        // A typed accessor reads the same data key as the attribute, so it must not reserve a code.
        return [
            'attribute_default_value', 'attribute_text', 'attributes', 'available_in_categories', 'billing_address',
            'cache_id_tags', 'cache_id_tags_with_categories', 'cache_tags', 'category', 'category_collection',
            'category_id', 'category_ids', 'collection', 'created_at', 'cross_sell_link_collection',
            'cross_sell_product_collection', 'cross_sell_product_ids', 'cross_sell_products', 'custom_design_date',
            'custom_option', 'custom_options', 'data', 'data_by_key', 'data_by_path', 'data_set_default',
            'data_using_method', 'default_attribute_set_id', 'entity_id', 'event', 'exists_store_value_flag',
            'final_price', 'formated_price', 'formated_tier_price', 'gift_message_available', 'group_price',
            'grouped_link_collection', 'id', 'id_by_sku', 'id_field_name', 'is_salable', 'is_virtual',
            'link_instance', 'links_title', 'locked_attributes', 'media_attributes', 'media_config',
            'media_gallery_images', 'minimal_price', 'msrp', 'name', 'option_by_id', 'option_instance', 'options',
            'orig_data', 'position', 'preconfigured_values', 'price', 'price_attribute_value', 'price_model',
            'price_store_id', 'product_entities_info', 'product_options_collection', 'product_url',
            'related_link_collection', 'related_product_collection', 'related_product_ids', 'related_products',
            'reserved_attributes', 'resource', 'resource_collection', 'resource_name', 'review_summary',
            'shipping_address', 'sku', 'special_from_date', 'special_price', 'special_to_date', 'status',
            'stock_item', 'store', 'store_id', 'store_ids', 'tier_price', 'tier_price_count', 'type_instance',
            'up_sell_link_collection', 'up_sell_product_collection', 'up_sell_product_ids', 'up_sell_products',
            'url_in_store', 'url_model', 'url_path', 'visible_in_catalog_statuses', 'visible_in_site_visibilities',
            'visible_statuses', 'website_ids', 'website_price_rate', 'website_store_ids', 'weight',
        ];
    }

    /**
     *  Check whether attribute reserved or not
     *
     *  @param Mage_Eav_Model_Entity_Attribute_Abstract $attribute Attribute model object
     *  @return bool
     */
    public function isReservedAttribute($attribute)
    {
        return $attribute->getIsUserDefined()
            && in_array($attribute->getAttributeCode(), $this->getReservedAttributes());
    }

    /**
     * Reset all model data
     *
     * @return $this
     */
    public function reset()
    {
        $this->unlockAttributes();
        $this->_clearData();
        return $this;
    }

    /**
     * Get cache tags associated with object id
     *
     * @return list<string>
     */
    public function getCacheIdTagsWithCategories(): array
    {
        $tags = $this->getCacheTags() ?: [];
        $affectedCategoryIds = $this->_getResource()->getCategoryIdsWithAnchors($this);
        foreach ($affectedCategoryIds as $categoryId) {
            $tags[] = Mage_Catalog_Model_Category::CACHE_TAG . '_' . $categoryId;
        }
        return $tags;
    }

    /**
     * Remove model object related cache
     *
     * @return $this
     */
    #[\Override]
    public function cleanModelCache()
    {
        Mage::app()->cleanCache($this->getCacheIdTagsWithCategories());
        return $this;
    }

    /**
     * Check for empty SKU on each product
     *
     * @param array<int> $productIds
     */
    public function isProductsHasSku(array $productIds): ?bool
    {
        $products = $this->_getResource()->getProductsSku($productIds);
        if (count($products)) {
            return array_all($products, fn($product) => $product['sku'] !== '');
        }
        return null;
    }

    /**
     * Parse buyRequest into options values used by product
     *
     * @return \Maho\DataObject
     */
    public function processBuyRequest(\Maho\DataObject $buyRequest)
    {
        $options = new \Maho\DataObject();

        /* add product custom options data */
        $customOptions = $buyRequest->getOptions();
        if (is_array($customOptions)) {
            foreach ($customOptions as $key => $value) {
                if ($value === '') {
                    unset($customOptions[$key]);
                }
            }
            $options->setOptions($customOptions);
        }

        /* add product type selected options data */
        $type = $this->getTypeInstance(true);
        $typeSpecificOptions = $type->processBuyRequest($this, $buyRequest);
        $options->addData($typeSpecificOptions);

        /* check correctness of product's options */
        $options->setErrors($type->checkProductConfiguration($this, $buyRequest));

        return $options;
    }

    /**
     * Get preconfigured values from product
     *
     * @return \Maho\DataObject
     */
    public function getPreconfiguredValues()
    {
        $preconfiguredValues = $this->getData('preconfigured_values');
        if (!$preconfiguredValues) {
            $preconfiguredValues = new \Maho\DataObject();
        }

        return $preconfiguredValues;
    }

    /**
     * Prepare product custom options.
     * To be sure that all product custom options does not has ID and has product instance
     *
     * @return $this
     */
    public function prepareCustomOptions()
    {
        foreach ($this->getCustomOptions() as $option) {
            if (!is_object($option->getProduct()) || $option->getId()) {
                $this->addCustomOption($option->getCode(), $option->getValue());
            }
        }

        return $this;
    }

    /**
     * Clearing references on product
     *
     * @return $this
     */
    #[\Override]
    protected function _clearReferences()
    {
        $this->_clearOptionReferences();
        return $this;
    }

    /**
     * Clearing product's data
     *
     * @return $this
     */
    #[\Override]
    protected function _clearData()
    {
        foreach ($this->_data as $data) {
            if (is_object($data) && method_exists($data, 'reset')) {
                $data->reset();
            }
        }

        $this->setData([]);
        $this->setOrigData();
        $this->_customOptions         = [];
        $this->_optionInstance        = null;
        $this->_options               = [];
        $this->_canAffectOptions      = false;
        $this->_defaultValues         = [];
        $this->_storeValuesFlags      = [];
        $this->_lockedAttributes      = [];
        $this->_typeInstance          = null;
        $this->_typeInstanceSingleton = null;
        $this->_linkInstance          = null;
        $this->_isDuplicable          = true;
        $this->_calculatePrice        = true;
        $this->_stockItem             = null;
        $this->_isDeleteable          = true;
        $this->_isReadonly            = false;

        return $this;
    }

    /**
     * Clearing references to product from product's options
     *
     * @return $this
     */
    protected function _clearOptionReferences()
    {
        /**
         * unload product options
         */
        if (!empty($this->_options)) {
            foreach ($this->_options as $option) {
                $option->setProduct();
                $option->clearInstance();
            }
        }

        return $this;
    }

    /**
     * Retrieve product entities info as array
     *
     * @param list<string>|null $columns the columns to read, or null for the default attributes
     * @return list<array<string, DbValue>>
     */
    public function getProductEntitiesInfo(?array $columns = null): array
    {
        return $this->_getResource()->getProductEntitiesInfo($columns);
    }

    /**
     * Checks whether product has disabled status
     *
     * @return bool
     */
    public function isDisabled()
    {
        return $this->getStatus() == Mage_Catalog_Model_Product_Status::STATUS_DISABLED;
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
     * Checks event attribute for initialization as an event object
     *
     * @return bool
     */
    public function getEvent()
    {
        $event = parent::getEvent();
        if (is_string($event)) {
            $event = false;
        }

        return $event;
    }

    /**
     * @param int $storeId
     * @return Mage_Review_Model_Review_Summary
     */
    public function getReviewSummary($storeId = null)
    {
        $storeId ??= Mage::app()->getStore()->getId();
        if (empty($this->_reviewSummary[$storeId])) {
            $this->_reviewSummary[$storeId] = Mage::getModel('review/review_summary')
                ->setStoreId($storeId)
                ->load($this->getId());
        }
        return $this->_reviewSummary[$storeId];
    }

    public function setAddToCartUrl(?string $value): static
    {
        return $this->setData('add_to_cart_url', $value);
    }

    public function getAllowedInRss(): ?bool
    {
        $value = $this->getData('allowed_in_rss');
        return $value === null ? null : (bool) $value;
    }

    public function setAllowedInRss(?bool $value = true): static
    {
        return $this->setData('allowed_in_rss', $value);
    }

    public function getAllowedPriceInRss(): ?bool
    {
        $value = $this->getData('allowed_price_in_rss');
        return $value === null ? null : (bool) $value;
    }

    public function setAllowedPriceInRss(?bool $value = true): static
    {
        return $this->setData('allowed_price_in_rss', $value);
    }

    /**
     * @param list<int|string>|null $value the IDs of the categories that the save adds or removes
     */
    public function setAffectedCategoryIds(?array $value): static
    {
        return $this->setData('affected_category_ids', $value);
    }

    /**
     * @return list<CalculationStep>|null
     */
    public function getAppliedRates(): ?array
    {
        return $this->getData('applied_rates');
    }

    /**
     * @param list<CalculationStep>|null $value
     */
    public function setAppliedRates(?array $value): static
    {
        return $this->setData('applied_rates', $value);
    }

    public function getAttributesConfigurationReadonly(): ?bool
    {
        $value = $this->getData('attributes_configuration_readonly');
        return $value === null ? null : (bool) $value;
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

    public function getBaseRowTotal(): ?float
    {
        $value = $this->getData('base_row_total');
        return $value === null ? null : (float) $value;
    }

    /**
     * @return array<int, BundleOptionData>|null the options by index
     */
    public function getBundleOptionsData(): ?array
    {
        return $this->getData('bundle_options_data');
    }

    /**
     * @param array<int, BundleOptionData>|null $value the options by index
     */
    public function setBundleOptionsData(?array $value): static
    {
        return $this->setData('bundle_options_data', $value);
    }

    /**
     * @return array<int, array<int, BundleSelectionData>>|null the selections by the index of their option, then by index
     */
    public function getBundleSelectionsData(): ?array
    {
        return $this->getData('bundle_selections_data');
    }

    /**
     * @param array<int, array<int, BundleSelectionData>>|null $value the selections by the index of their option, then by index
     */
    public function setBundleSelectionsData(?array $value): static
    {
        return $this->setData('bundle_selections_data', $value);
    }

    public function getCanSaveBundleSelections(): ?bool
    {
        $value = $this->getData('can_save_bundle_selections');
        return $value === null ? null : (bool) $value;
    }

    public function setCanSaveBundleSelections(?bool $value = true): static
    {
        return $this->setData('can_save_bundle_selections', $value);
    }

    public function getCanSaveCustomOptions(): ?bool
    {
        $value = $this->getData('can_save_custom_options');
        return $value === null ? null : (bool) $value;
    }

    public function setCanSaveCustomOptions(?bool $value = true): static
    {
        return $this->setData('can_save_custom_options', $value);
    }

    public function getCanSaveConfigurableAttributes(): ?bool
    {
        $value = $this->getData('can_save_configurable_attributes');
        return $value === null ? null : (bool) $value;
    }

    public function getCanShowPrice(): ?bool
    {
        $value = $this->getData('can_show_price');
        return $value === null ? null : (bool) $value;
    }

    public function getCategoriesReadonly(): ?bool
    {
        $value = $this->getData('categories_readonly');
        return $value === null ? null : (bool) $value;
    }

    public function setCartQty(?float $value): static
    {
        return $this->setData('cart_qty', $value);
    }

    public function setCategory(?Mage_Catalog_Model_Category $value): static
    {
        return $this->setData('category', $value);
    }

    /**
     * @return LabelMapping|null
     */
    public function getChildAttributeLabelMapping(): ?array
    {
        return $this->getData('child_attribute_label_mapping');
    }

    /**
     * @return array<int, list<int>>|null the IDs of the child products of each option of a swatch attribute
     */
    public function getChildOptionProductMapping(): ?array
    {
        return $this->getData('child_option_product_mapping');
    }

    /**
     * @param array<int, list<int>>|null $value
     */
    public function setChildOptionProductMapping(?array $value): static
    {
        return $this->setData('child_option_product_mapping', $value);
    }

    /**
     * @return list<Mage_Catalog_Model_Product>|null
     */
    public function getChildrenProducts(): ?array
    {
        return $this->getData('children_products');
    }

    /**
     * @param list<Mage_Catalog_Model_Product>|null $value
     */
    public function setChildrenProducts(?array $value): static
    {
        return $this->setData('children_products', $value);
    }

    public function getCompositeReadonly(): ?bool
    {
        $value = $this->getData('composite_readonly');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return list<ConfigurableAttributeData>|null
     */
    public function getConfigurableAttributesData(): ?array
    {
        return $this->getData('configurable_attributes_data');
    }

    /**
     * @return ImagesFallback|null
     */
    public function getConfigurableImagesFallbackArray(): ?array
    {
        return $this->getData('configurable_images_fallback_array');
    }

    /**
     * @param ImagesFallback|null $value
     */
    public function setConfigurableImagesFallbackArray(?array $value): static
    {
        return $this->setData('configurable_images_fallback_array', $value);
    }

    public function getConfigurablePrice(): ?float
    {
        $value = $this->getData('configurable_price');
        return $value === null ? null : (float) $value;
    }

    public function setConfigurablePrice(?float $value): static
    {
        return $this->setData('configurable_price', $value);
    }

    /**
     * @return array<int, list<array<string, scalar|null>>>|null the super attribute values of each child product, by product ID
     */
    public function getConfigurableProductsData(): ?array
    {
        return $this->getData('configurable_products_data');
    }

    public function getConfigureMode(): ?bool
    {
        $value = $this->getData('configure_mode');
        return $value === null ? null : (bool) $value;
    }

    public function setConfigureMode(?bool $value = true): static
    {
        return $this->setData('configure_mode', $value);
    }

    public function getCost(): ?float
    {
        $value = $this->getData('cost');
        return $value === null ? null : (float) $value;
    }

    public function getCustomLayoutUpdate(): ?string
    {
        $value = $this->getData('custom_layout_update');
        return $value === null ? null : (string) $value;
    }

    public function getCustomerGroupId(): ?int
    {
        $value = $this->getData('customer_group_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * @return LinkData|null
     */
    public function getCrossSellLinkData(): ?array
    {
        return $this->getData('cross_sell_link_data');
    }

    /**
     * @param LinkData|null $value
     */
    public function setCrossSellLinkData(?array $value): static
    {
        return $this->setData('cross_sell_link_data', $value);
    }

    /**
     * @param list<Mage_Catalog_Model_Product>|null $value
     */
    public function setCrossSellProducts(?array $value): static
    {
        return $this->setData('cross_sell_products', $value);
    }

    /**
     * @param list<int>|null $value
     */
    public function setCrossSellProductIds(?array $value): static
    {
        return $this->setData('cross_sell_product_ids', $value);
    }

    public function setCustomerGroupId(?int $value): static
    {
        return $this->setData('customer_group_id', $value);
    }

    public function getEntityTypeId(): ?int
    {
        $value = $this->getData('entity_type_id');
        return $value === null ? null : (int) $value;
    }

    public function setExcludeUrlRewrite(?bool $value = true): static
    {
        return $this->setData('exclude_url_rewrite', $value);
    }

    public function getDescription(): ?string
    {
        $value = $this->getData('description');
        return $value === null ? null : (string) $value;
    }

    public function getDisableAddToCart(): ?bool
    {
        $value = $this->getData('disable_add_to_cart');
        return $value === null ? null : (bool) $value;
    }

    public function setDisableAddToCart(?bool $value = true): static
    {
        return $this->setData('disable_add_to_cart', $value);
    }

    /**
     * @return array{link?: array<int, DownloadableLinkData>, sample?: array<int, DownloadableSampleData>}|null the links and the samples by index
     */
    public function getDownloadableData(): ?array
    {
        return $this->getData('downloadable_data');
    }

    /**
     * @param array{link?: array<int, DownloadableLinkData>, sample?: array<int, DownloadableSampleData>}|null $value the links and the samples by index
     */
    public function setDownloadableData(?array $value): static
    {
        return $this->setData('downloadable_data', $value);
    }

    /**
     * @return array<int, Mage_Downloadable_Model_Link>|null
     */
    public function getDownloadableLinks(): ?array
    {
        return $this->getData('downloadable_links');
    }

    /**
     * @param array<int, Mage_Downloadable_Model_Link>|null $value
     */
    public function setDownloadableLinks(?array $value): static
    {
        return $this->setData('downloadable_links', $value);
    }

    public function getDownloadableReadonly(): ?bool
    {
        $value = $this->getData('downloadable_readonly');
        return $value === null ? null : (bool) $value;
    }

    public function getDownloadableSamples(): ?Mage_Downloadable_Model_Resource_Sample_Collection
    {
        return $this->getData('downloadable_samples');
    }

    public function setDownloadableSamples(?Mage_Downloadable_Model_Resource_Sample_Collection $value): static
    {
        return $this->setData('downloadable_samples', $value);
    }

    public function getForceReindexRequired(): ?bool
    {
        $value = $this->getData('force_reindex_required');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return LinkData|null
     */
    public function getGroupedLinkData(): ?array
    {
        return $this->getData('grouped_link_data');
    }

    /**
     * @param LinkData|null $value
     */
    public function setGroupedLinkData(?array $value): static
    {
        return $this->setData('grouped_link_data', $value);
    }

    public function setHasError(?bool $value = true): static
    {
        return $this->setData('has_error', $value);
    }

    public function getHasError(): ?bool
    {
        $value = $this->getData('has_error');
        return $value === null ? null : (bool) $value;
    }

    public function getHasOptions(): ?bool
    {
        $value = $this->getData('has_options');
        return $value === null ? null : (bool) $value;
    }

    public function setHasOptions(?bool $value = true): static
    {
        return $this->setData('has_options', $value);
    }

    public function getImage(): ?string
    {
        $value = $this->getData('image');
        return $value === null ? null : (string) $value;
    }

    public function getInventoryReadonly(): ?bool
    {
        $value = $this->getData('inventory_readonly');
        return $value === null ? null : (bool) $value;
    }

    public function getIsChangedCategories(): ?bool
    {
        $value = $this->getData('is_changed_categories');
        return $value === null ? null : (bool) $value;
    }

    public function setIsChangedCategories(?bool $value = true): static
    {
        return $this->setData('is_changed_categories', $value);
    }

    public function getIsChangedWebsites(): ?bool
    {
        $value = $this->getData('is_changed_websites');
        return $value === null ? null : (bool) $value;
    }

    public function setIsChangedWebsites(?bool $value = true): static
    {
        return $this->setData('is_changed_websites', $value);
    }

    public function getIsCustomOptionChanged(): ?bool
    {
        $value = $this->getData('is_custom_option_changed');
        return $value === null ? null : (bool) $value;
    }

    public function setIsCustomOptionChanged(?bool $value = true): static
    {
        return $this->setData('is_custom_option_changed', $value);
    }

    public function getIsDefault(): ?bool
    {
        $value = $this->getData('is_default');
        return $value === null ? null : (bool) $value;
    }

    public function getIsRelationsChanged(): ?bool
    {
        $value = $this->getData('is_relations_changed');
        return $value === null ? null : (bool) $value;
    }

    public function setIsRelationsChanged(?bool $value = true): static
    {
        return $this->setData('is_relations_changed', $value);
    }

    public function getIsDuplicate(): ?bool
    {
        $value = $this->getData('is_duplicate');
        return $value === null ? null : (bool) $value;
    }

    public function setIsDuplicate(?bool $value = true): static
    {
        return $this->setData('is_duplicate', $value);
    }

    public function setIsQtyDecimal(?bool $value = true): static
    {
        return $this->setData('is_qty_decimal', $value);
    }

    public function setIsInStock(?bool $value = true): static
    {
        return $this->setData('is_in_stock', $value);
    }

    public function getIsMassupdate(): ?bool
    {
        $value = $this->getData('is_massupdate');
        return $value === null ? null : (bool) $value;
    }

    public function setIsMassupdate(?bool $value = true): static
    {
        return $this->setData('is_massupdate', $value);
    }

    public function setIsSalable(?bool $value = true): static
    {
        return $this->setData('is_salable', $value);
    }

    public function setIsSuperMode(?bool $value = true): static
    {
        return $this->setData('is_super_mode', $value);
    }

    public function setLinksExist(?bool $value = true): static
    {
        return $this->setData('links_exist', $value);
    }

    public function getLinksPurchasedSeparately(): ?int
    {
        $value = $this->getData('links_purchased_separately');
        return $value === null ? null : (int) $value;
    }

    /**
     * An int, not a bool: in catalog a false value is the "use default scope value"
     * sentinel, so a required attribute set to false is read as missing.
     */
    public function setLinksPurchasedSeparately(?int $value): static
    {
        return $this->setData('links_purchased_separately', $value);
    }

    public function getListSwatchAttrId(): ?int
    {
        $value = $this->getData('list_swatch_attr_id');
        return $value === null ? null : (int) $value;
    }

    public function setListSwatchAttrId(?int $value): static
    {
        return $this->setData('list_swatch_attr_id', $value);
    }

    /**
     * @return array<int, string>|null the labels of the options of the list swatch attribute, by option ID
     */
    public function getListSwatchAttrValues(): ?array
    {
        return $this->getData('list_swatch_attr_values');
    }

    /**
     * @param array<string, Mage_Catalog_Model_Resource_Eav_Attribute>|null $value
     */
    public function setMediaAttributes(?array $value): static
    {
        return $this->setData('media_attributes', $value);
    }

    /**
     * @return MediaGallery|null
     */
    public function getMediaGallery(): ?array
    {
        return $this->getData('media_gallery');
    }

    /**
     * @param MediaGallery|null $value
     */
    public function setMediaGallery(?array $value): static
    {
        return $this->setData('media_gallery', $value);
    }

    public function getMessage(): ?string
    {
        $value = $this->getData('message');
        return $value === null ? null : (string) $value;
    }

    public function getMetaDescription(): ?string
    {
        $value = $this->getData('meta_description');
        return $value === null ? null : (string) $value;
    }

    public function getMetaKeyword(): ?string
    {
        $value = $this->getData('meta_keyword');
        return $value === null ? null : (string) $value;
    }

    public function getMetaTitle(): ?string
    {
        $value = $this->getData('meta_title');
        return $value === null ? null : (string) $value;
    }

    public function getMsrpEnabled(): ?int
    {
        $value = $this->getData('msrp_enabled');
        return $value === null ? null : (int) $value;
    }

    public function getMsrpDisplayActualPriceType(): ?string
    {
        $value = $this->getData('msrp_display_actual_price_type');
        return $value === null ? null : (string) $value;
    }

    public function setNeedStoreForReindex(?bool $value = true): static
    {
        return $this->setData('need_store_for_reindex', $value);
    }

    public function getOption(): ?Mage_Bundle_Model_Option
    {
        return $this->getData('option');
    }

    public function setOption(?Mage_Bundle_Model_Option $value): static
    {
        return $this->setData('option', $value);
    }

    public function getOptionId(): ?int
    {
        $value = $this->getData('option_id');
        return $value === null ? null : (int) $value;
    }

    public function getOptionsReadonly(): ?bool
    {
        $value = $this->getData('options_readonly');
        return $value === null ? null : (bool) $value;
    }

    public function setOptionsValidationFail(?bool $value = true): static
    {
        return $this->setData('options_validation_fail', $value);
    }

    public function getOriginalId(): ?int
    {
        $value = $this->getData('original_id');
        return $value === null ? null : (int) $value;
    }

    public function setOriginalId(?int $value): static
    {
        return $this->setData('original_id', $value);
    }

    public function getPageLayout(): ?string
    {
        $value = $this->getData('page_layout');
        return $value === null ? null : (string) $value;
    }

    /**
     * A product has no parent_id column. The configurable price path stores a flag
     * here, and Mage_Eav_Model_Entity_Abstract::save() stores an int. Every reader
     * only tests the value for truth.
     */
    public function getParentId(): bool|int|null
    {
        return $this->getData('parent_id');
    }

    public function setParentId(bool|int|null $value): static
    {
        return $this->setData('parent_id', $value);
    }

    public function getParentProductId(): ?int
    {
        $value = $this->getData('parent_product_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * @return list<int>|null
     */
    public function getParentProductIds(): ?array
    {
        return $this->getData('parent_product_ids');
    }

    /**
     * @param list<int>|null $value
     */
    public function setParentProductIds(?array $value): static
    {
        return $this->setData('parent_product_ids', $value);
    }

    public function getPopularity(): ?int
    {
        $value = $this->getData('popularity');
        return $value === null ? null : (int) $value;
    }

    public function getPosition(): ?int
    {
        $value = $this->getData('position');
        return $value === null ? null : (int) $value;
    }

    public function setPrice(float|false|null $value): static
    {
        return $this->setData('price', $value);
    }

    public function getPriceType(): ?int
    {
        $value = $this->getData('price_type');
        return $value === null ? null : (int) $value;
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    /**
     * @return array<int, ProductOptionData>|null the custom options by index
     */
    public function getProductOptions(): ?array
    {
        return $this->getData('product_options');
    }

    /**
     * @param array<int, ProductOptionData>|null $value the custom options by index
     */
    public function setProductOptions(?array $value): static
    {
        return $this->setData('product_options', $value);
    }

    public function setProductTags(?Mage_Tag_Model_Resource_Tag_Collection $value): static
    {
        return $this->setData('product_tags', $value);
    }

    public function setProductUrl(?string $value): static
    {
        return $this->setData('product_url', $value);
    }

    public function setQuoteItemPrice(?float $value): static
    {
        return $this->setData('quote_item_price', $value);
    }

    public function setQuoteItemRowTotal(?float $value): static
    {
        return $this->setData('quote_item_row_total', $value);
    }

    public function setQuoteItemQty(?int $value): static
    {
        return $this->setData('quote_item_qty', $value);
    }

    public function setQuoteQty(?float $value): static
    {
        return $this->setData('quote_qty', $value);
    }

    public function getQty(): ?float
    {
        $value = $this->getData('qty');
        return $value === null ? null : (float) $value;
    }

    public function setQty(?float $value): static
    {
        return $this->setData('qty', $value);
    }

    public function setRatingSummary(?\Maho\DataObject $value): static
    {
        return $this->setData('rating_summary', $value);
    }

    public function setRatingVotes(?Mage_Rating_Model_Resource_Rating_Option_Vote_Collection $value): static
    {
        return $this->setData('rating_votes', $value);
    }

    public function getRealPriceHtml(): ?string
    {
        $value = $this->getData('real_price_html');
        return $value === null ? null : (string) $value;
    }

    public function setRealPriceHtml(?string $value): static
    {
        return $this->setData('real_price_html', $value);
    }

    public function getRelatedReadonly(): ?bool
    {
        $value = $this->getData('related_readonly');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @param LinkData|null $value
     */
    public function setRelatedLinkData(?array $value): static
    {
        return $this->setData('related_link_data', $value);
    }

    /**
     * @return LinkData|null
     */
    public function getRelatedLinkData(): ?array
    {
        return $this->getData('related_link_data');
    }

    /**
     * @param list<Mage_Catalog_Model_Product>|null $value
     */
    public function setRelatedProducts(?array $value): static
    {
        return $this->setData('related_products', $value);
    }

    /**
     * @param list<int>|null $value
     */
    public function setRelatedProductIds(?array $value): static
    {
        return $this->setData('related_product_ids', $value);
    }

    public function getRequiredOptions(): ?bool
    {
        $value = $this->getData('required_options');
        return $value === null ? null : (bool) $value;
    }

    public function setRequiredOptions(?bool $value = true): static
    {
        return $this->setData('required_options', $value);
    }

    public function getReviewId(): ?int
    {
        $value = $this->getData('review_id');
        return $value === null ? null : (int) $value;
    }

    public function getSamplesTitle(): ?string
    {
        $value = $this->getData('samples_title');
        return $value === null ? null : (string) $value;
    }

    public function getSelectionCanChangeQty(): ?bool
    {
        $value = $this->getData('selection_can_change_qty');
        return $value === null ? null : (bool) $value;
    }

    public function getSelectionId(): ?int
    {
        $value = $this->getData('selection_id');
        return $value === null ? null : (int) $value;
    }

    public function getSelectionPriceType(): ?int
    {
        $value = $this->getData('selection_price_type');
        return $value === null ? null : (int) $value;
    }

    public function getSelectionPriceValue(): ?float
    {
        $value = $this->getData('selection_price_value');
        return $value === null ? null : (float) $value;
    }

    public function getSelectionQty(): ?float
    {
        $value = $this->getData('selection_qty');
        return $value === null ? null : (float) $value;
    }

    public function getShipmentType(): ?int
    {
        $value = $this->getData('shipment_type');
        return $value === null ? null : (int) $value;
    }

    public function getShortDescription(): ?string
    {
        $value = $this->getData('short_description');
        return $value === null ? null : (string) $value;
    }

    public function setShortDescription(string|false|null $value): static
    {
        return $this->setData('short_description', $value);
    }

    public function getSkipCheckRequiredOption(): ?bool
    {
        $value = $this->getData('skip_check_required_option');
        return $value === null ? null : (bool) $value;
    }

    public function setSkipCheckRequiredOption(?bool $value = true): static
    {
        return $this->setData('skip_check_required_option', $value);
    }

    public function setSku(?string $value): static
    {
        return $this->setData('sku', $value);
    }

    #[\Deprecated(message: 'a product has one image, use getImage()', since: '26.11')]
    public function getSmallImage(): ?string
    {
        return $this->getImage();
    }

    #[\Deprecated(message: 'a product has one image, use getData(\'image_label\')', since: '26.11')]
    public function getSmallImageLabel(): ?string
    {
        $value = $this->getData('image_label');
        return $value === null ? null : (string) $value;
    }

    public function setStatus(int|false|null $value): static
    {
        return $this->setData('status', $value);
    }

    public function getStickWithinParent(): ?Mage_Sales_Model_Quote_Item
    {
        return $this->getData('stick_within_parent');
    }

    /**
     * @return array<string, scalar|null>|null the fields of the stock item that the save writes, by field name
     */
    public function getStockData(): ?array
    {
        return $this->getData('stock_data');
    }

    /**
     * @param array<string, scalar|null>|null $value
     */
    public function setStockData(?array $value): static
    {
        return $this->setData('stock_data', $value);
    }

    public function setStore(Mage_Core_Model_Store|int|null $value): static
    {
        return $this->setData('store', $value);
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    /**
     * @param list<int>|null $value
     */
    public function setStoreIds(?array $value): static
    {
        return $this->setData('store_ids', $value);
    }

    /**
     * @return array<string, array{price: float|null, oldPrice: string}>|null the price change of each swatch of the list, by the normalized option label
     */
    public function getSwatchPrices(): ?array
    {
        return $this->getData('swatch_prices');
    }

    public function getTaxClassId(): ?int
    {
        $value = $this->getData('tax_class_id');
        return $value === null ? null : (int) $value;
    }

    #[\Deprecated(message: 'a product has one image, use getImage()', since: '26.11')]
    public function getThumbnail(): ?string
    {
        return $this->getImage();
    }

    #[\Deprecated(message: 'a product has one image, use getData(\'image_label\')', since: '26.11')]
    public function getThumbnailLabel(): ?string
    {
        $value = $this->getData('image_label');
        return $value === null ? null : (string) $value;
    }

    public function getTaxPercent(): ?float
    {
        $value = $this->getData('tax_percent');
        return $value === null ? null : (float) $value;
    }

    public function setTaxPercent(?float $value): static
    {
        return $this->setData('tax_percent', $value);
    }

    public function setTypeId(?string $value): static
    {
        return $this->setData('type_id', $value);
    }

    public function getTypeHasOptions(): ?bool
    {
        $value = $this->getData('type_has_options');
        return $value === null ? null : (bool) $value;
    }

    public function setTypeHasOptions(?bool $value = true): static
    {
        return $this->setData('type_has_options', $value);
    }

    public function getTypeHasRequiredOptions(): ?bool
    {
        $value = $this->getData('type_has_required_options');
        return $value === null ? null : (bool) $value;
    }

    public function setTypeHasRequiredOptions(?bool $value = true): static
    {
        return $this->setData('type_has_required_options', $value);
    }

    public function getUpsellReadonly(): ?bool
    {
        $value = $this->getData('upsell_readonly');
        return $value === null ? null : (bool) $value;
    }

    /**
     * @return LinkData|null
     */
    public function getUpSellLinkData(): ?array
    {
        return $this->getData('up_sell_link_data');
    }

    /**
     * @param LinkData|null $value
     */
    public function setUpSellLinkData(?array $value): static
    {
        return $this->setData('up_sell_link_data', $value);
    }

    /**
     * @param list<Mage_Catalog_Model_Product>|null $value
     */
    public function setUpSellProducts(?array $value): static
    {
        return $this->setData('up_sell_products', $value);
    }

    /**
     * @param list<int>|null $value
     */
    public function setUpSellProductIds(?array $value): static
    {
        return $this->setData('up_sell_product_ids', $value);
    }

    public function getUrlDataObject(): ?\Maho\DataObject
    {
        return $this->getData('url_data_object');
    }

    public function setUrlDataObject(?\Maho\DataObject $value): static
    {
        return $this->setData('url_data_object', $value);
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

    public function getVisibility(): ?int
    {
        $value = $this->getData('visibility');
        return $value === null ? null : (int) $value;
    }

    public function setVisibility(int|false|null $value): static
    {
        return $this->setData('visibility', $value);
    }

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }

    /**
     * @param array<int|string>|null $value the website IDs. getWebsiteIds() casts them to int.
     */
    public function setWebsiteIds(?array $value): static
    {
        return $this->setData('website_ids', $value);
    }

    public function getWebsitesReadonly(): ?bool
    {
        $value = $this->getData('websites_readonly');
        return $value === null ? null : (bool) $value;
    }

    public function getWeightType(): ?int
    {
        $value = $this->getData('weight_type');
        return $value === null ? null : (int) $value;
    }

    public function getWishlistItemId(): ?int
    {
        $value = $this->getData('wishlist_item_id');
        return $value === null ? null : (int) $value;
    }

    public function getWishlistStoreId(): ?int
    {
        $value = $this->getData('wishlist_store_id');
        return $value === null ? null : (int) $value;
    }

    public function setWishlistStoreId(?int $value): static
    {
        return $this->setData('wishlist_store_id', $value);
    }
}
