<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 *
 * The default models of an attribute input type, as class aliases.
 * @phpstan-type InputTypeModels array{backend_model?: string, source_model?: string, frontend_model?: string}
 */
class Mage_Catalog_Helper_Product extends Mage_Core_Helper_Url
{
    public const string XML_PATH_PRODUCT_URL_SUFFIX           = 'catalog/seo/product_url_suffix';
    public const string XML_PATH_PRODUCT_URL_USE_CATEGORY     = 'catalog/seo/product_use_categories';
    public const string XML_PATH_USE_PRODUCT_CANONICAL_TAG    = 'catalog/seo/product_canonical_tag';

    public const int DEFAULT_QTY                           = 1;

    #[\Override]
    protected $_moduleName = 'Mage_Catalog';

    /**
     * Flag that shows if Maho has to check product to be salable (enabled and/or inStock)
     *
     * @var bool
     */
    protected $_skipSaleableCheck = false;

    /**
     * Cache for product rewrite suffix
     *
     * @var array<int, string> the URL suffixes, by store ID
     */
    protected array $_productUrlSuffix = [];

    /**
     * @var array{}|null
     */
    protected ?array $_statuses = null;

    protected ?Mage_Core_Block_Abstract $_priceBlock = null;

    /**
     * Retrieve product view page url
     *
     * @param   Mage_Catalog_Model_Product|string|int $product
     * @return  string|false
     */
    public function getProductUrl($product)
    {
        if ($product instanceof Mage_Catalog_Model_Product) {
            return $product->getProductUrl();
        }
        if (is_numeric($product)) {
            return Mage::getModel('catalog/product')->load($product)->getProductUrl();
        }
        return false;
    }

    /**
     * Retrieve product view page url including provided category Id
     *
     * @param   int $productId
     * @param   int $categoryId
     * @return  string
     */
    public function getFullProductUrl($productId, $categoryId = null)
    {
        $product = Mage::getModel('catalog/product')->load($productId);
        if ($categoryId && $product->canBeShowInCategory($categoryId)) {
            $category = Mage::getModel('catalog/category')->load($categoryId);
            $product->setCategory($category);
        }
        return $product->getProductUrl();
    }

    /**
     * Retrieve product price
     *
     * @param   Mage_Catalog_Model_Product $product
     * @return  float
     */
    public function getPrice($product)
    {
        return $product->getPrice();
    }

    /**
     * Retrieve product final price
     *
     * @param   Mage_Catalog_Model_Product $product
     * @return  float
     */
    public function getFinalPrice($product)
    {
        return $product->getFinalPrice();
    }

    /**
     * Retrieve base image url
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return string
     */
    public function getImageUrl($product)
    {
        $url = false;
        if (!$product->getImage()) {
            $url = Mage::getDesign()->getSkinUrl('images/no_image.jpg');
        } else {
            $attribute = $product->getResource()->getAttribute('image');
            $frontend = $attribute ? $attribute->getFrontend() : null;
            if ($frontend instanceof Mage_Catalog_Model_Product_Attribute_Frontend_Image) {
                $url = $frontend->getUrl($product);
            }
        }
        return $url;
    }

    /**
     * @param  Mage_Catalog_Model_Product $product
     * @return string
     */
    #[\Deprecated(message: 'a product has one image, use getImageUrl()', since: '26.11')]
    public function getSmallImageUrl($product)
    {
        return $this->getImageUrl($product);
    }

    /**
     * @param  Mage_Catalog_Model_Product $product
     * @return string
     */
    #[\Deprecated(message: 'a product has one image, use getImageUrl()', since: '26.11')]
    public function getThumbnailUrl($product)
    {
        return $this->getImageUrl($product);
    }

    /**
     * @return array{}
     */
    public function getStatuses(): array
    {
        if (is_null($this->_statuses)) {
            $this->_statuses = [];//Mage::getModel('catalog/product_status')->getResourceCollection()->load();
        }

        return $this->_statuses;
    }

    /**
     * Check if a product can be shown
     *
     * @param Mage_Catalog_Model_Product|int $product
     * @param string $where
     * @return bool
     */
    public function canShow($product, $where = 'catalog')
    {
        if (is_int($product)) {
            $product = Mage::getModel('catalog/product')->load($product);
        }

        /** @var Mage_Catalog_Model_Product $product */

        if (!$product->getId()) {
            return false;
        }

        return $product->isVisibleInCatalog() && $product->isVisibleInSiteVisibility();
    }

    /**
     * Return whether the storefront of the store $storeId shows $product: canShow(), and the product is in the website.
     */
    public function isVisibleInStore(Mage_Catalog_Model_Product $product, int $storeId): bool
    {
        return $this->canShow($product)
            && in_array((int) Mage::app()->getStore($storeId)->getWebsiteId(), array_map(intval(...), $product->getWebsiteIds()), true);
    }

    /**
     * Retrieve product rewrite sufix for store
     *
     * @param int $storeId
     * @return string
     */
    public function getProductUrlSuffix($storeId = null)
    {
        $storeId ??= Mage::app()->getStore()->getId();

        $this->_productUrlSuffix[$storeId] ??= (string) Mage::getStoreConfig(self::XML_PATH_PRODUCT_URL_SUFFIX, $storeId);
        return $this->_productUrlSuffix[$storeId];
    }

    /**
     * Check if <link rel="canonical"> can be used for product
     *
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     * @return bool
     */
    public function canUseCanonicalTag($store = null)
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_USE_PRODUCT_CANONICAL_TAG, $store);
    }

    /**
     * Return information array of product attribute input types
     * Only a small number of settings returned, so we won't break anything in current dataflow
     * As soon as development process goes on we need to add there all possible settings
     *
     * @return ($inputType is null ? array<string, InputTypeModels> : InputTypeModels) the models by input type, or the models of $inputType
     */
    public function getAttributeInputTypes(?string $inputType = null): array
    {
        $inputTypes = [
            'multiselect'   => [
                'backend_model'     => 'eav/entity_attribute_backend_array',
            ],
            'boolean'       => [
                'source_model'      => 'eav/entity_attribute_source_boolean',
            ],
            'file'          => [
                'backend_model'     => 'catalog/product_attribute_backend_file',
                'frontend_model'    => 'catalog/product_attribute_frontend_file',
            ],
        ];

        if (is_null($inputType)) {
            return $inputTypes;
        }
        return $inputTypes[$inputType] ?? [];
    }

    /**
     * Return default attribute backend model by input type
     *
     * @param string $inputType
     * @return string|null
     */
    public function getAttributeBackendModelByInputType($inputType)
    {
        $inputTypes = $this->getAttributeInputTypes();
        if (!empty($inputTypes[$inputType]['backend_model'])) {
            return $inputTypes[$inputType]['backend_model'];
        }
        return null;
    }

    /**
     * Return default attribute source model by input type
     *
     * @param string $inputType
     * @return string|null
     */
    public function getAttributeSourceModelByInputType($inputType)
    {
        $inputTypes = $this->getAttributeInputTypes();
        if (!empty($inputTypes[$inputType]['source_model'])) {
            return $inputTypes[$inputType]['source_model'];
        }
        return null;
    }

    /**
     * Return default attribute frontend model by input type
     *
     * @param string $inputType
     * @return string|null
     */
    public function getAttributeFrontendModelByInputType($inputType)
    {
        $inputTypes = $this->getAttributeInputTypes();
        if (!empty($inputTypes[$inputType]['frontend_model'])) {
            return $inputTypes[$inputType]['frontend_model'];
        }
        return null;
    }

    /**
     * Inits product to be used for product controller actions and layouts
     * $params can have following data:
     *   'category_id' - id of category to check and append to product as current.
     *     If empty, the store uses the last visited category, then the primary category of the product.
     *     If not valid, the store uses the primary category. FALSE gives no category.
     *
     * @param int $productId
     * @param Mage_Core_Controller_Front_Action $controller
     * @param \Maho\DataObject $params
     *
     * @return false|Mage_Catalog_Model_Product
     */
    public function initProduct($productId, $controller, $params = null)
    {
        // Prepare data for routine
        if (!$params) {
            $params = new \Maho\DataObject();
        }

        if (!$productId) {
            return false;
        }

        $product = Mage::getModel('catalog/product')
            ->setStoreId(Mage::app()->getStore()->getId())
            ->load($productId);

        // Init and load product
        Mage::dispatchEvent('catalog_controller_product_init_before', [
            'controller_action' => $controller,
            'params' => $params,
            'product' => $product,
        ]);

        if (!$this->isVisibleInStore($product, (int) Mage::app()->getStore()->getId())) {
            return false;
        }

        // Load product current category
        $categoryId = $params->getCategoryId();
        $useCategory = $categoryId !== false;
        if (!$categoryId && $useCategory) {
            $lastId = Mage::getSingleton('catalog/session')->getLastVisitedCategoryId();
            if ($product->canBeShowInCategory($lastId)) {
                $categoryId = $lastId;
            }
        } elseif (!$product->canBeShowInCategory($categoryId)) {
            $categoryId = null;
        }
        if (!$categoryId && $useCategory) {
            $categoryId = $product->getPrimaryCategoryId();
            // The request named no category, so the URL and the page title of the product get no category
            $product->setDoNotUseCategoryId(true);
            $product->setUsesPrimaryCategory($categoryId !== null);
        }

        if ($categoryId) {
            $category = Mage::getModel('catalog/category')->load($categoryId);
            $product->setCategory($category);
            Mage::register('current_category', $category);
            Mage::register('current_entity_key', $category->getPath());
        }

        // Register current data and dispatch final events
        Mage::register('current_product', $product);
        Mage::register('product', $product);

        try {
            Mage::dispatchEvent('catalog_controller_product_init', ['product' => $product]);
            Mage::dispatchEvent(
                'catalog_controller_product_init_after',
                ['product' => $product,
                    'controller_action' => $controller,
                ],
            );
        } catch (Mage_Core_Exception $e) {
            Mage::logException($e);
            return false;
        }

        return $product;
    }

    /**
     * Prepares product options by buyRequest: retrieves values and assigns them as default.
     * Also parses and adds product management related values - e.g. qty
     *
     * @param  Mage_Catalog_Model_Product $product
     * @param \Maho\DataObject $buyRequest
     * @return $this
     */
    public function prepareProductOptions($product, $buyRequest)
    {
        $optionValues = $product->processBuyRequest($buyRequest);
        $optionValues->setQty($buyRequest->getQty());
        $product->setPreconfiguredValues($optionValues);

        return $this;
    }

    /**
     * Process $buyRequest and sets its options before saving configuration to some product item.
     * This method is used to attach additional parameters to processed buyRequest.
     *
     * $params holds parameters of what operation must be performed:
     * - 'current_config', \Maho\DataObject or array - current buyRequest that configures product in this item,
     *   used to restore currently attached files
     * - 'files_prefix': string[a-z0-9_] - prefix that was added at frontend to names of file inputs,
     *   so they won't intersect with other submitted options
     *
     * @param \Maho\DataObject|StringTree $buyRequest
     * @param \Maho\DataObject|array{current_config?: \Maho\DataObject|StringTree, files_prefix?: string} $params
     */
    public function addParamsToBuyRequest(\Maho\DataObject|array $buyRequest, \Maho\DataObject|array $params): \Maho\DataObject
    {
        if (is_array($buyRequest)) {
            $buyRequest = new \Maho\DataObject($buyRequest);
        }
        if (is_array($params)) {
            $params = new \Maho\DataObject($params);
        }

        // Ensure that currentConfig goes as \Maho\DataObject - for easier work with it later
        $currentConfig = $params->getCurrentConfig();
        if ($currentConfig) {
            if (is_array($currentConfig)) {
                $params->setCurrentConfig(new \Maho\DataObject($currentConfig));
            } elseif (!($currentConfig instanceof \Maho\DataObject)) {
                $params->unsCurrentConfig();
            }
        }

        /*
         * Notice that '_processing_params' must always be object to protect processing forged requests
         * where '_processing_params' comes in $buyRequest as array from user input
         */
        $processingParams = $buyRequest->getData('_processing_params');
        if (!$processingParams || !($processingParams instanceof \Maho\DataObject)) {
            $processingParams = new \Maho\DataObject();
            $buyRequest->setData('_processing_params', $processingParams);
        }
        $processingParams->addData($params->getData());

        return $buyRequest;
    }

    /**
     * Return loaded product instance
     *
     * @param  int|string $productId (SKU or ID)
     * @param  int|null $store
     * @param  string $identifierType
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct($productId, $store, $identifierType = null)
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product = Mage::getModel('catalog/product')->setStoreId(Mage::app()->getStore($store)->getId());

        $expectedIdType = false;
        if ($identifierType === null) {
            if (is_string($productId) && !preg_match('/^[+-]?[1-9][0-9]*$|^0$/', $productId)) {
                $expectedIdType = 'sku';
            }
        }

        if ($identifierType == 'sku' || $expectedIdType == 'sku') {
            $idBySku = $product->getIdBySku($productId);
            if ($idBySku) {
                $productId = $idBySku;
            } elseif ($identifierType == 'sku') {
                // Return empty product because it was not found by originally specified SKU identifier
                return $product;
            }
        }

        if ($productId && is_numeric($productId)) {
            $product->load((int) $productId);
        }

        return $product;
    }

    /**
     * Set flag that shows if Maho has to check product to be saleable (enabled and/or inStock)
     *
     * For instance, during order creation in the backend admin has ability to add any products to order
     *
     * @param bool $skipSaleableCheck
     * @return $this
     */
    public function setSkipSaleableCheck($skipSaleableCheck = false)
    {
        $this->_skipSaleableCheck = $skipSaleableCheck;
        return $this;
    }

    /**
     * Get flag that shows if Maho has to check product to be saleable (enabled and/or inStock)
     *
     * @return bool
     */
    public function getSkipSaleableCheck()
    {
        return $this->_skipSaleableCheck;
    }

    /**
     * Gets minimal sales quantity
     *
     * @param Mage_Catalog_Model_Product $product
     * @return float|null
     */
    public function getMinimalQty($product)
    {
        $stockItem = $product->getStockItem();
        if ($stockItem && $stockItem->getMinSaleQty()) {
            return $stockItem->getMinSaleQty() * 1;
        }
        return null;
    }

    /**
     * Get default qty - either as preconfigured, or as 1.
     * Also restricts it by minimal qty.
     *
     * @param Mage_Catalog_Model_Product $product
     * @return int|float
     */
    public function getDefaultQty($product)
    {
        $qty = $this->getMinimalQty($product);
        $configQty = $product->getPreconfiguredValues()->getQty();

        if ($product->isConfigurable() || $configQty > $qty) {
            $qty = $configQty;
        }

        $qty ??= self::DEFAULT_QTY;

        return $qty;
    }

    /**
     * Get default product value by field name
     *
     * @param string $fieldName
     * @param string $productType
     * @return int
     */
    public function getDefaultProductValue($fieldName, $productType)
    {
        $fieldData = $this->getFieldset($fieldName) ? (array) $this->getFieldset($fieldName) : null;
        if (!empty($fieldData)
            && ((is_array($fieldData['product_type']) && array_key_exists($productType, $fieldData['product_type'])) || (is_object($fieldData['product_type']) && property_exists($fieldData['product_type'], $productType)))
            && (bool) $fieldData['use_config']
        ) {
            return $fieldData['inventory'];
        }
        return self::DEFAULT_QTY;
    }

    /**
     * Return the node of $field in the fieldset $fieldset of the area $area of the config
     */
    public function getFieldset(?string $field = null, string $fieldset = 'catalog_product_dataflow', string $area = 'admin'): ?Mage_Core_Model_Config_Element
    {
        $fieldsetData = Mage::getConfig()->getFieldset($fieldset, $area);
        if ($fieldsetData) {
            return $fieldsetData->$field;
        }
        return $fieldsetData;
    }
}
