<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Product_Type_Grouped extends Mage_Catalog_Model_Product_Type_Abstract
{
    public const string TYPE_CODE = 'grouped';

    /**
     * Cache key for Associated Products
     *
     * @var string
     */
    protected $_keyAssociatedProducts = '_cache_instance_associated_products';

    /**
     * Cache key for Associated Product Ids
     *
     * @var string
     */
    protected $_keyAssociatedProductIds = '_cache_instance_associated_product_ids';

    /**
     * Cache key for Status Filters
     *
     * @var string
     */
    protected $_keyStatusFilters = '_cache_instance_status_filters';

    /**
     * Product is composite properties
     *
     * @var bool
     */
    #[\Override]
    protected $_isComposite = true;

    /**
     * Product is configurable
     *
     * @var bool
     */
    #[\Override]
    protected $_canConfigure = true;

    /**
     * Attributes used in associated products
     *
     * @var string|string[]
     */
    protected $_attributesUsedInAssociatedProducts = '*';

    /**
     * @return string|string[]
     */
    public function getAttributesUsedInAssociatedProducts()
    {
        return $this->_attributesUsedInAssociatedProducts;
    }

    /**
     * @param string|string[] $attribute
     * @return $this
     */
    public function setAttributesUsedInAssociatedProducts(array|string $attribute): static
    {
        $this->_attributesUsedInAssociatedProducts = $attribute;
        return $this;
    }

    /**
     * Return relation info about used products
     *
     * @return \Maho\DataObject Object with information data
     */
    #[\Override]
    public function getRelationInfo(): \Maho\DataObject
    {
        $info = new \Maho\DataObject();
        $info->setTable('catalog/product_link')
            ->setParentFieldName('product_id')
            ->setChildFieldName('linked_product_id')
            ->setWhere('link_type_id=' . Mage_Catalog_Model_Product_Link::LINK_TYPE_GROUPED);
        return $info;
    }

    /**
     * Retrieve Required children ids
     * Return grouped array, ex [
     *   group => [ids]
     * ]
     *
     * @param int $parentId
     * @return array<int, array<int, int|string>>
     */
    #[\Override]
    public function getChildrenIds($parentId, bool $required = true): array
    {
        return Mage::getResourceSingleton('catalog/product_link')
            ->getChildrenIds(
                $parentId,
                Mage_Catalog_Model_Product_Link::LINK_TYPE_GROUPED,
            );
    }

    /**
     * @param int|array<int|string> $childId the product ID, or a list of product IDs
     * @return list<int>
     */
    #[\Override]
    public function getParentIdsByChild(int|array $childId): array
    {
        return array_values(array_map(intval(...), Mage::getResourceSingleton('catalog/product_link')
            ->getParentIdsByChild(
                $childId,
                Mage_Catalog_Model_Product_Link::LINK_TYPE_GROUPED,
            )));
    }

    /**
     * Retrieve array of associated products
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getAssociatedProducts(?Mage_Catalog_Model_Product $product = null): array
    {
        if (!$this->getProduct($product)->hasData($this->_keyAssociatedProducts)) {
            $associatedProducts = [];

            if (!Mage::app()->getStore()->isAdmin()) {
                $this->setSaleableStatus($product);
            }

            $collection = $this->getAssociatedProductCollection($product)
                ->addAttributeToSelect($this->getAttributesUsedInAssociatedProducts())
                ->addFilterByRequiredOptions()
                ->setPositionOrder()
                ->addStoreFilter($this->getStoreFilter($product))
                ->addAttributeToFilter('status', ['in' => $this->getStatusFilters($product)]);

            foreach ($collection as $item) {
                $associatedProducts[] = $item;
            }

            $this->getProduct($product)->setData($this->_keyAssociatedProducts, $associatedProducts);
        }
        return $this->getProduct($product)->getData($this->_keyAssociatedProducts);
    }

    /**
     * Add status filter to collection
     */
    public function addStatusFilter(int $status, ?Mage_Catalog_Model_Product $product = null): static
    {
        $statusFilters = $this->getProduct($product)->getData($this->_keyStatusFilters) ?? [];
        $statusFilters[] = $status;
        $this->getProduct($product)->setData($this->_keyStatusFilters, $statusFilters);

        return $this;
    }

    /**
     * Set only saleable filter
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return $this
     */
    public function setSaleableStatus(?Mage_Catalog_Model_Product $product = null): static
    {
        $this->getProduct($product)->setData(
            $this->_keyStatusFilters,
            Mage::getSingleton('catalog/product_status')->getSaleableStatusIds(),
        );
        return $this;
    }

    /**
     * Return all assigned status filters
     *
     * @return list<int>
     */
    public function getStatusFilters(?Mage_Catalog_Model_Product $product = null): array
    {
        if (!$this->getProduct($product)->hasData($this->_keyStatusFilters)) {
            return [
                Mage_Catalog_Model_Product_Status::STATUS_ENABLED,
                Mage_Catalog_Model_Product_Status::STATUS_DISABLED,
            ];
        }
        return $this->getProduct($product)->getData($this->_keyStatusFilters);
    }

    /**
     * Check the products that the grouped link data adds: each must exist and have an allowed type.
     *
     * @param Mage_Catalog_Model_Product|null $product
     * @return $this
     * @throws Mage_Core_Exception_Input
     */
    #[\Override]
    public function beforeSave($product = null): static
    {
        parent::beforeSave($product);
        $product = $this->getProduct($product);
        $data = $product->getGroupedLinkData();
        if (is_array($data)) {
            $existing = $product->getId() ? ($this->getChildrenIds($product->getId(), false)[Mage_Catalog_Model_Product_Link::LINK_TYPE_GROUPED] ?? []) : [];
            $this->_validateChildProducts(
                array_values(array_diff(array_map(intval(...), array_keys($data)), array_map(intval(...), $existing))),
                array_keys((array) Mage::getConfig()->getNode('global/catalog/product/type/grouped/allow_product_types')?->asArray()),
                'child_product_id',
            );
        }
        return $this;
    }

    /**
     * Retrieve related products identifiers
     *
     * @return list<int>
     */
    public function getAssociatedProductIds(?Mage_Catalog_Model_Product $product = null): array
    {
        if (!$this->getProduct($product)->hasData($this->_keyAssociatedProductIds)) {
            $associatedProductIds = [];
            foreach ($this->getAssociatedProducts($product) as $item) {
                $associatedProductIds[] = (int) $item->getId();
            }
            $this->getProduct($product)->setData($this->_keyAssociatedProductIds, $associatedProductIds);
        }
        return $this->getProduct($product)->getData($this->_keyAssociatedProductIds);
    }

    /**
     * Retrieve collection of associated products
     *
     * @param Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Resource_Product_Link_Product_Collection
     */
    public function getAssociatedProductCollection(?Mage_Catalog_Model_Product $product = null)
    {
        $collection = $this->getProduct($product)->getLinkInstance()->useGroupedLinks()
            ->getProductCollection()
            ->setFlag('require_stock_items', true)
            ->setFlag('product_children', true)
            ->setIsStrongMode();
        $collection->setProduct($this->getProduct($product));
        return $collection;
    }

    /**
     * Check is product available for sale
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function isSalable($product = null): bool
    {
        $salable = parent::isSalable($product);
        if (!is_null($salable)) {
            return $salable;
        }

        $salable = false;
        foreach ($this->getAssociatedProducts($product) as $associatedProduct) {
            $salable = $salable || $associatedProduct->isSalable();
        }
        return $salable;
    }

    /**
     * Save type related data
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function save($product = null): static
    {
        parent::save($product);
        $this->getProduct($product)->getLinkInstance()->saveGroupedLinks($this->getProduct($product));
        return $this;
    }

    /**
     * Prepare product and its configuration to be added to some products list.
     * Perform standard preparation process and add logic specific to Grouped product type.
     *
     * @return list<Mage_Catalog_Model_Product>|string The products to add, or an error message
     */
    #[\Override]
    protected function _prepareProduct(\Maho\DataObject $buyRequest, ?Mage_Catalog_Model_Product $product, string $processMode): array|string
    {
        $product = $this->getProduct($product);
        $productsInfo = $buyRequest->getSuperGroup();
        $isStrictProcessMode = $this->_isStrictProcessMode($processMode);

        if (!$isStrictProcessMode || (!empty($productsInfo) && is_array($productsInfo))) {
            $products = [];
            $associatedProductsInfo = [];
            $associatedProducts = $this->getAssociatedProducts($product);
            if ($associatedProducts || !$isStrictProcessMode) {
                foreach ($associatedProducts as $subProduct) {
                    $subProductId = $subProduct->getId();
                    if (isset($productsInfo[$subProductId])) {
                        $qty = $productsInfo[$subProductId];
                        if (!empty($qty) && is_numeric($qty)) {
                            $_result = $subProduct->getTypeInstance(true)
                                ->_prepareProduct($buyRequest, $subProduct, $processMode);
                            if (is_string($_result)) {
                                return $_result;
                            }

                            if (!isset($_result[0])) {
                                return Mage::helper('checkout')->__('Cannot process the item.');
                            }

                            if ($isStrictProcessMode) {
                                $_result[0]->setCartQty($qty);
                                $_result[0]->addCustomOption('product_type', self::TYPE_CODE, $product);
                                $_result[0]->addCustomOption(
                                    'info_buyRequest',
                                    Mage::helper('core')->jsonEncode([
                                        'super_product_config' => [
                                            'product_type'  => self::TYPE_CODE,
                                            'product_id'    => $product->getId(),
                                        ],
                                    ]),
                                );
                                $products[] = $_result[0];
                            } else {
                                $associatedProductsInfo[] = [$subProductId => $qty];
                                $product->addCustomOption('associated_product_' . $subProductId, (string) $qty);
                            }
                        }
                    }
                }
            }

            if (!$isStrictProcessMode || count($associatedProductsInfo)) {
                $product->addCustomOption('product_type', self::TYPE_CODE, $product);
                $product->addCustomOption('info_buyRequest', Mage::helper('core')->jsonEncode($buyRequest->getData()));

                $products[] = $product;
            }

            if (count($products)) {
                return $products;
            }
        }

        return Mage::helper('catalog')->__('Please specify the quantity of product(s).');
    }

    /**
     * Retrieve products divided into groups required to purchase
     * At least one product in each group has to be purchased
     *
     * @param Mage_Catalog_Model_Product $product
     * @return list<list<Mage_Catalog_Model_Product>>
     */
    #[\Override]
    public function getProductsToPurchaseByReqGroups(?Mage_Catalog_Model_Product $product = null): array
    {
        $product = $this->getProduct($product);
        return [$this->getAssociatedProducts($product)];
    }

    /**
     * Prepare selected qty for grouped product's options
     *
     * @return array{super_group: array<int, mixed>} the quantities of the buy request by product ID
     */
    #[\Override]
    public function processBuyRequest(Mage_Catalog_Model_Product $product, Maho\DataObject $buyRequest): array
    {
        $superGroup = $buyRequest->getSuperGroup();
        // Keep only values that are non-zero when cast to int
        $superGroup = (is_array($superGroup)) ? array_filter($superGroup, fn(mixed $o) => (int) $o !== 0) : [];

        return ['super_group' => $superGroup];
    }
}
