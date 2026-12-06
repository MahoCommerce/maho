<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

declare(strict_types=1);

/**
 * CatalogInventory Stock Status per website Model
 *
 * @package    Mage_CatalogInventory
 *
 * @method Mage_CatalogInventory_Model_Resource_Stock_Status _getResource()
 * @method Mage_CatalogInventory_Model_Resource_Stock_Status getResource()
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogInventory_Model_Stock_Status extends Mage_Core_Model_Abstract
{
    public const int STATUS_OUT_OF_STOCK       = 0;
    public const int STATUS_IN_STOCK           = 1;

    /**
     * Product Type Instances cache
     *
     * @var array<string, Mage_Catalog_Model_Product_Type_Abstract>|null
     */
    protected ?array $_productTypes = null;

    /**
     * Websites cache
     *
     * @var array<int|string, DbValue>|null
     */
    protected ?array $_websites = null;

    /**
     * Init resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('cataloginventory/stock_status');
    }

    /**
     * Retrieve Product Type Instances
     * as key - type code, value - instance model
     *
     * @return array<string, Mage_Catalog_Model_Product_Type_Abstract>
     */
    public function getProductTypeInstances(): array
    {
        if (is_null($this->_productTypes)) {
            $this->_productTypes = [];
            $productEmulator     = Mage::getModel('catalog/product');

            foreach (array_keys(Mage_Catalog_Model_Product_Type::getTypes()) as $typeId) {
                $productEmulator->setTypeId($typeId);
                $this->_productTypes[$typeId] = Mage::getSingleton('catalog/product_type')
                    ->factory($productEmulator);
            }
        }
        return $this->_productTypes;
    }

    /**
     * Retrieve Product Type Instance By Product Type
     *
     * @param string $productType
     * @return Mage_Catalog_Model_Product_Type_Abstract|false
     */
    public function getProductTypeInstance($productType): Mage_Catalog_Model_Product_Type_Abstract|false
    {
        $types = $this->getProductTypeInstances();
        return $types[$productType] ?? false;
    }

    /**
     * Retrieve website models
     *
     * @param string|int|null $websiteId
     * @return array<int|string, DbValue>
     */
    public function getWebsites($websiteId = null): array
    {
        $this->_websites ??= $this->getResource()->getWebsiteStores();

        $websites = $this->_websites;
        if (!is_null($websiteId) && isset($this->_websites[$websiteId])) {
            $websites = [$websiteId => $this->_websites[$websiteId]];
        }

        return $websites;
    }

    /**
     * Retrieve Default website store Id
     *
     * @param int $websiteId
     * @return int
     */
    public function getWebsiteDefaultStoreId($websiteId)
    {
        $websites = $this->getWebsites();
        return $websites[$websiteId] ?? 0;
    }

    /**
     * Retrieve Catalog Product Status Model
     */
    public function getProductStatusModel(): Mage_Catalog_Model_Product_Status
    {
        return Mage::getSingleton('catalog/product_status');
    }

    /**
     * Retrieve CatalogInventory empty Stock Item model
     */
    public function getStockItemModel(): Mage_CatalogInventory_Model_Stock_Item
    {
        return Mage::getModel('cataloginventory/stock_item');
    }

    /**
     * Retrieve Product Status Enabled Constant
     */
    public function getProductStatusEnabled(): int
    {
        return Mage_Catalog_Model_Product_Status::STATUS_ENABLED;
    }

    /**
     * Change Stock Item status process
     *
     * @return $this
     */
    public function changeItemStatus(Mage_CatalogInventory_Model_Stock_Item $item): static
    {
        $productId  = (int) $item->getProductId();
        if (!$productType = $item->getProductTypeId()) {
            $productType    = $this->getProductType($productId);
        }

        $status     = (int) $item->getIsInStock();
        $qty        = (int) $item->getQty();

        $this->_processChildren($productId, $productType, $qty, $status, $item->getStockId());
        $this->_processParents($productId, $item->getStockId());

        return $this;
    }

    /**
     * Assign Stock Status to Product
     *
     * @param int $stockId
     * @param bool|int|null $stockStatus
     * @return $this
     */
    public function assignProduct(Mage_Catalog_Model_Product $product, $stockId = 1, $stockStatus = null): static
    {
        if (is_null($stockStatus)) {
            $productId = $product->getId();
            if ($productId !== null) {
                $websiteId = $product->getStore()->getWebsiteId();
                $status = $this->getProductStatus($productId, $websiteId, $stockId);
                $stockStatus = $status[$productId] ?? null;
            }
        }

        $product->setIsSalable($stockStatus === null ? null : (bool) $stockStatus);

        return $this;
    }

    /**
     * Rebuild stock status for all products
     *
     * @param int $websiteId
     * @return $this
     */
    public function rebuild($websiteId = null): static
    {
        $lastProductId = 0;
        while (true) {
            $productCollection = $this->getResource()->getProductCollection($lastProductId);
            if (!$productCollection) {
                break;
            }

            foreach ($productCollection as $productId => $productType) {
                $lastProductId = $productId;
                $this->updateStatus($productId, $productType, $websiteId);
            }
        }

        return $this;
    }

    /**
     * Update product status from stock item
     */
    public function updateStatus(int $productId, ?string $productType = null, ?int $websiteId = null): static
    {
        $productType ??= $this->getProductType($productId);

        $item = $this->getStockItemModel()->loadByProduct($productId);

        $status  = self::STATUS_IN_STOCK;
        $qty     = 0;
        if ($item->getId()) {
            $status = $item->getIsInStock();
            $qty    = $item->getQty();
        }

        $this->_processChildren($productId, $productType, $qty, $status, $item->getStockId(), $websiteId);
        $this->_processParents($productId, $item->getStockId(), $websiteId);

        return $this;
    }

    /**
     * Process children stock status
     *
     * @param int $productId
     * @param string $productType
     * @param int|float $qty
     * @param int $status
     * @param int $stockId
     * @param int $websiteId
     *
     * @return $this
     */
    protected function _processChildren(
        $productId,
        $productType,
        $qty = 0,
        $status = self::STATUS_IN_STOCK,
        $stockId = 1,
        $websiteId = null,
    ): static {
        if ($status == self::STATUS_OUT_OF_STOCK) {
            $this->saveProductStatus($productId, $status, $qty, $stockId, $websiteId);
            return $this;
        }

        $statuses   = [];
        $websites   = $this->getWebsites($websiteId);

        foreach (array_keys($websites) as $websiteId) {
            $statuses[$websiteId] = $status;
        }

        if (!$typeInstance = $this->getProductTypeInstance($productType)) {
            return $this;
        }

        $requiredChildrenIds = $typeInstance->getChildrenIds($productId, true);
        if ($requiredChildrenIds) {
            $childrenIds = [];
            foreach ($requiredChildrenIds as $groupedChildrenIds) {
                $childrenIds = array_merge($childrenIds, $groupedChildrenIds);
            }
            $childrenIds = array_map(intval(...), $childrenIds);
            $childrenWebsites = Mage::getSingleton('catalog/product_website')
                ->getWebsites($childrenIds);
            foreach ($websites as $websiteId => $storeId) {
                $childrenStatus = $this->getProductStatusModel()
                    ->getProductStatus($childrenIds, (int) $storeId);
                $childrenStock  = $this->getProductStatus($childrenIds, $websiteId, $stockId);

                $websiteStatus = $statuses[$websiteId];
                foreach ($requiredChildrenIds as $groupedChildrenIds) {
                    $optionStatus = false;
                    foreach ($groupedChildrenIds as $childId) {
                        if (isset($childrenStatus[$childId])
                            && isset($childrenWebsites[$childId])
                            && in_array($websiteId, $childrenWebsites[$childId])
                            && $childrenStatus[$childId] == $this->getProductStatusEnabled()
                            && isset($childrenStock[$childId])
                            && $childrenStock[$childId] == self::STATUS_IN_STOCK
                        ) {
                            $optionStatus = true;
                        }
                    }
                    $websiteStatus = $websiteStatus && $optionStatus;
                }
                $statuses[$websiteId] = (int) $websiteStatus;
            }
        }

        foreach ($statuses as $websiteId => $websiteStatus) {
            $this->saveProductStatus($productId, $websiteStatus, $qty, $stockId, $websiteId);
        }

        return $this;
    }

    /**
     * Process Parents by child
     */
    protected function _processParents(int $productId, int $stockId = 1, ?int $websiteId = null): static
    {
        $parentIds = [];
        foreach ($this->getProductTypeInstances() as $typeInstance) {
            /** @var Mage_Catalog_Model_Product_Type_Abstract $typeInstance */
            $parentIds = array_merge($parentIds, $typeInstance->getParentIdsByChild($productId));
        }

        if (!$parentIds) {
            return $this;
        }

        $productTypes = $this->getProductsType($parentIds);
        $item         = $this->getStockItemModel();

        foreach ($parentIds as $parentId) {
            $parentType = $productTypes[$parentId] ?? null;
            $item->setData(['stock_id' => $stockId])
                ->setOrigData()
                ->loadByProduct((int) $parentId);
            $status  = self::STATUS_IN_STOCK;
            $qty     = 0;
            if ($item->getId()) {
                $status = $item->getIsInStock();
                $qty    = $item->getQty();
            }

            $this->_processChildren($parentId, $parentType, $qty, $status, $item->getStockId(), $websiteId);
        }

        return $this;
    }

    /**
     * Save product status per website
     * if website is null, saved for all websites
     *
     * @param int $productId
     * @param int $status
     * @param int|float $qty
     * @param int $stockId
     * @param int|null $websiteId
     * @return $this
     */
    public function saveProductStatus($productId, $status, $qty = 0, $stockId = 1, $websiteId = null): static
    {
        $this->getResource()->saveProductStatus($this, $productId, $status, $qty, $stockId, $websiteId);
        return $this;
    }

    /**
     * Retrieve Product(s) status
     *
     * @param int|string|array<int|string> $productIds
     * @param int $websiteId
     * @param int $stockId
     * @return array<int|string, DbValue>
     */
    public function getProductStatus($productIds, $websiteId, $stockId = 1): array
    {
        return $this->getResource()->getProductStatus($productIds, $websiteId, $stockId);
    }

    /**
     * Retrieve Product(s) Data array
     *
     * @param int|string|array<int|string> $productIds
     * @param int $websiteId
     * @param int $stockId
     * @return array<int|string, array<string, DbValue>>
     */
    public function getProductData($productIds, $websiteId, $stockId = 1): array
    {
        return $this->getResource()->getProductData($productIds, $websiteId, $stockId);
    }

    /**
     * Retrieve Product Type
     *
     * @param int $productId
     * @return string|false
     */
    public function getProductType($productId)
    {
        $types = $this->getResource()->getProductsType($productId);
        return $types[$productId] ?? false;
    }

    /**
     * Retrieve Products Type as array
     * Return array as key product_id, value type
     *
     * @param int|string|array<int|string> $productIds
     * @return array<int|string, DbValue>
     */
    public function getProductsType($productIds): array
    {
        return $this->getResource()->getProductsType($productIds);
    }

    /**
     * Add information about stock status to product collection
     *
     * @param   Mage_Catalog_Model_Resource_Product_Collection $productCollection
     * @param   int|null $websiteId
     * @param   int|null $stockId
     */
    public function addStockStatusToProducts($productCollection, $websiteId = null, $stockId = null): static
    {
        $stockId ??= Mage_CatalogInventory_Model_Stock::DEFAULT_STOCK_ID;
        if ($websiteId === null) {
            $websiteId = Mage::app()->getStore()->getWebsiteId();
            if ((int) $websiteId == 0 && $productCollection->getStoreId()) {
                $websiteId = Mage::app()->getStore($productCollection->getStoreId())->getWebsiteId();
            }
        }
        $productIds = [];
        /** @var Mage_Catalog_Model_Product $product */
        foreach ($productCollection as $product) {
            $productIds[] = $product->getId();
        }

        if (!empty($productIds)) {
            $stockStatuses = $this->_getResource()->getProductStatus($productIds, $websiteId, $stockId);
            foreach ($stockStatuses as $productId => $status) {
                if ($product = $productCollection->getItemById($productId)) {
                    $product->setIsSalable((bool) $status);
                }
            }
        }

        /* back compatible stock item */
        foreach ($productCollection as $product) {
            $object = Mage::getModel('cataloginventory/stock_item', ['is_in_stock' => $product->getData('is_salable')]);
            $product->setStockItem($object);
        }

        return $this;
    }

    /**
     * Add stock status to prepare index select
     *
     * @return $this
     */
    public function addStockStatusToSelect(\Maho\Db\Select $select, Mage_Core_Model_Website $website): static
    {
        $this->_getResource()->addStockStatusToSelect($select, $website);
        return $this;
    }

    /**
     * Add stock status limitation to catalog product price index select object
     *
     * @param string|Maho\Db\Expr $entityField
     * @param string|Maho\Db\Expr $websiteField
     * @return $this
     */
    public function prepareCatalogProductIndexSelect(\Maho\Db\Select $select, $entityField, $websiteField): static
    {
        if (Mage::helper('cataloginventory')->isShowOutOfStock()) {
            return $this;
        }

        $this->_getResource()->prepareCatalogProductIndexSelect($select, $entityField, $websiteField);

        return $this;
    }

    /**
     * Add only is in stock products filter to product collection
     *
     * @param Mage_Catalog_Model_Resource_Product_Collection $collection
     * @return $this
     */
    public function addIsInStockFilterToCollection($collection): static
    {
        $this->_getResource()->addIsInStockFilterToCollection($collection);
        return $this;
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setProductId(?int $value): static
    {
        return $this->setData('product_id', $value);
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

    public function getStockId(): ?int
    {
        $value = $this->getData('stock_id');
        return $value === null ? null : (int) $value;
    }

    public function setStockId(?int $value): static
    {
        return $this->setData('stock_id', $value);
    }

    public function getStockStatus(): ?int
    {
        $value = $this->getData('stock_status');
        return $value === null ? null : (int) $value;
    }

    public function setStockStatus(?int $value): static
    {
        return $this->setData('stock_status', $value);
    }

    public function getWebsiteId(): ?int
    {
        $value = $this->getData('website_id');
        return $value === null ? null : (int) $value;
    }

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }

}
