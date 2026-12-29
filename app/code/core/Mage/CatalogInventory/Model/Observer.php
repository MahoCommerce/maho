<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

declare(strict_types=1);

/**
 * @phpstan-import-type ProductQty from Mage_CatalogInventory_Model_Stock
 */
class Mage_CatalogInventory_Model_Observer
{
    /**
     * Array of items that need to be reindexed
     *
     * @var list<Mage_CatalogInventory_Model_Stock_Item>
     */
    protected array $_itemsForReindex = [];

    /**
     * Array, indexed by product's id to contain stockItems of already loaded products
     * Some kind of singleton for product's stock item
     *
     * @var array<int, Mage_CatalogInventory_Model_Stock_Item>
     */
    protected array $_stockItemsArray = [];

    /**
     * Add stock information to product
     */
    #[Maho\Config\Observer('catalog_product_load_after', type: 'singleton')]
    public function addInventoryData(Maho\Event\Observer $observer): static
    {
        $product = $observer->getEvent()->getProduct();
        if ($product instanceof Mage_Catalog_Model_Product) {
            $productId = (int) $product->getId();
            $this->_stockItemsArray[$productId] ??= Mage::getModel('cataloginventory/stock_item');
            $productStockItem = $this->_stockItemsArray[$productId];
            $productStockItem->assignProduct($product);
        }
        return $this;
    }

    /**
     * Remove stock information from static variable
     */
    #[Maho\Config\Observer('catalog_product_clear', type: 'singleton')]
    public function removeInventoryData(Maho\Event\Observer $observer): static
    {
        $product = $observer->getEvent()->getProduct();
        if (($product instanceof Mage_Catalog_Model_Product)
            && $product->getId()
            && isset($this->_stockItemsArray[$product->getId()])
        ) {
            unset($this->_stockItemsArray[$product->getId()]);
        }
        return $this;
    }

    /**
     * Add information about producs stock status to collection
     * Used in for product collection after load
     */
    #[Maho\Config\Observer('catalog_product_collection_load_after', type: 'singleton')]
    public function addStockStatusToCollection(Maho\Event\Observer $observer): static
    {
        /** @var Mage_Catalog_Model_Resource_Product_Collection $productCollection */
        $productCollection = $observer->getEvent()->getCollection();
        if ($productCollection->hasFlag('no_stock_data')) {
            return $this;
        }
        if ($productCollection->hasFlag('require_stock_items')) {
            Mage::getModel('cataloginventory/stock')->addItemsToProducts($productCollection);
        } else {
            Mage::getModel('cataloginventory/stock_status')->addStockStatusToProducts($productCollection);
        }
        return $this;
    }

    /**
     * Add Stock items to product collection
     */
    #[Maho\Config\Observer('sales_quote_item_collection_products_after_load', type: 'singleton')]
    public function addInventoryDataToCollection(Maho\Event\Observer $observer): static
    {
        $productCollection = $observer->getEvent()->getProductCollection();
        Mage::getModel('cataloginventory/stock')->addItemsToProducts($productCollection);
        return $this;
    }

    /**
     * Saving product inventory data. Product qty calculated dynamically.
     */
    #[Maho\Config\Observer('catalog_product_save_after', type: 'singleton')]
    public function saveInventoryData(Maho\Event\Observer $observer): static
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product = $observer->getEvent()->getProduct();

        if (is_null($product->getStockData())) {
            if ($product->getIsChangedWebsites() || $product->dataHasChangedFor('status')) {
                Mage::getSingleton('cataloginventory/stock_status')
                    ->updateStatus((int) $product->getId());
            }
            return $this;
        }

        $item = $product->getStockItem();
        if (!$item) {
            $item = Mage::getModel('cataloginventory/stock_item');
        }
        $this->_prepareItemForSave($item, $product);
        $item->save();
        return $this;
    }

    /**
     * Copy product inventory data (used for product duplicate functionality)
     */
    #[Maho\Config\Observer('catalog_model_product_duplicate', type: 'singleton')]
    public function copyInventoryData(Maho\Event\Observer $observer): static
    {
        /** @var Mage_Catalog_Model_Product $currentProduct */
        $currentProduct = $observer->getEvent()->getCurrentProduct();
        /** @var Mage_Catalog_Model_Product $newProduct */
        $newProduct = $observer->getEvent()->getNewProduct();

        $newProduct->unsStockItem();
        $stockData = [
            'use_config_min_qty'        => 1,
            'use_config_min_sale_qty'   => 1,
            'use_config_max_sale_qty'   => 1,
            'use_config_backorders'     => 1,
            'use_config_notify_stock_qty' => 1,
        ];
        $currentStockItem = $currentProduct->getStockItem();
        if ($currentStockItem) {
            $stockData += [
                'use_config_enable_qty_inc'  => $currentStockItem->getData('use_config_enable_qty_inc'),
                'enable_qty_increments'             => $currentStockItem->getData('enable_qty_increments'),
                'use_config_qty_increments'         => $currentStockItem->getData('use_config_qty_increments'),
                'qty_increments'                    => $currentStockItem->getData('qty_increments'),
            ];
        }
        $newProduct->setStockData($stockData);

        return $this;
    }

    /**
     * Prepare stock item data for save
     */
    protected function _prepareItemForSave(Mage_CatalogInventory_Model_Stock_Item $item, Mage_Catalog_Model_Product $product): static
    {
        /** @var Mage_CatalogInventory_Service_Stock $service */
        $service = Mage::getService('cataloginventory/stock');
        $service->applyTo($item, $product->getStockData());
        $item->setProduct($product)
            ->setProductId($product->getId() === null ? null : (int) $product->getId())
            ->setStockId($item->getStockId());
        $originalQty = $product->getData('stock_data/original_inventory_qty');
        if (is_numeric($originalQty)) {
            $item->setQtyCorrection($item->getQty() - $originalQty);
        }
        return $this;
    }

    /**
     * Removes error statuses from quote and item, set by this observer
     */
    protected function _removeErrorsFromQuoteAndItem(Mage_Sales_Model_Quote_Item $item, int $code): static
    {
        if ($item->getHasError()) {
            $params = [
                'origin' => 'cataloginventory',
                'code' => $code,
            ];
            $item->removeErrorInfosByParams($params);
        }

        $quote = $item->getQuote();
        $quoteItems = $quote->getItemsCollection();
        $canRemoveErrorFromQuote = true;

        /** @var Mage_Sales_Model_Quote_Item $quoteItem */
        foreach ($quoteItems as $quoteItem) {
            if ($quoteItem === $item || $quoteItem->isDeleted()) {
                continue;
            }

            $errorInfos = $quoteItem->getErrorInfos();
            foreach ($errorInfos as $errorInfo) {
                if ($errorInfo['code'] == $code) {
                    $canRemoveErrorFromQuote = false;
                    break;
                }
            }

            if (!$canRemoveErrorFromQuote) {
                break;
            }
        }

        if ($quote->getHasError() && $canRemoveErrorFromQuote) {
            $params = [
                'origin' => 'cataloginventory',
                'code' => $code,
            ];
            $quote->removeErrorInfosByParams(null, $params);
        }

        return $this;
    }

    /**
     * Check product inventory data when quote item quantity declaring
     *
     * @throws Mage_Core_Exception
     */
    #[Maho\Config\Observer('sales_quote_item_qty_set_after', type: 'singleton')]
    public function checkQuoteItemQty(Maho\Event\Observer $observer): static
    {
        /** @var Mage_Sales_Model_Quote_Item $quoteItem */
        $quoteItem = $observer->getEvent()->getItem();
        if (!$quoteItem || !$quoteItem->getProductId() || !$quoteItem->getQuote()
            || $quoteItem->getQuote()->getIsSuperMode()
        ) {
            return $this;
        }

        $this->_checkItemQty($quoteItem);
        // The load of a cart checks each line anyway, and a second check for each line is slow in a large cart
        if ($quoteItem->isDeleted() || $quoteItem->dataHasChangedFor('qty')) {
            $this->_recheckItemsWithQtyError($quoteItem);
        }

        return $this;
    }

    /**
     * Check the other lines again when a line leaves the cart
     */
    #[Maho\Config\Observer('sales_quote_remove_item', type: 'singleton')]
    public function recheckQuoteItemsAfterRemoval(Maho\Event\Observer $observer): static
    {
        /** @var Mage_Sales_Model_Quote_Item $quoteItem */
        $quoteItem = $observer->getEvent()->getQuoteItem();
        if (!$quoteItem->getQuote()->getIsSuperMode()) {
            $this->_removeErrorsFromQuoteAndItem($quoteItem, Mage_CatalogInventory_Helper_Data::ERROR_QTY);
            $this->_recheckItemsWithQtyError($quoteItem);
        }

        return $this;
    }

    /**
     * Check the stock of one quote item, and set or remove its errors
     *
     * @throws Mage_Core_Exception
     */
    protected function _checkItemQty(Mage_Sales_Model_Quote_Item $quoteItem): void
    {
        /**
         * Get Qty
         */
        $qty = $quoteItem->getQty();

        /**
         * Check if product in stock. For composite products check base (parent) item stosk status
         */
        $stockItem = $quoteItem->getProduct()->getStockItem();
        $parentStockItem = false;
        if ($quoteItem->getParentItem()) {
            $parentStockItem = $quoteItem->getParentItem()->getProduct()->getStockItem();
        }
        if ($stockItem) {
            if (!$stockItem->getIsInStock() || ($parentStockItem && !$parentStockItem->getIsInStock())) {
                $quoteItem->addErrorInfo(
                    'cataloginventory',
                    Mage_CatalogInventory_Helper_Data::ERROR_QTY,
                    Mage::helper('cataloginventory')->__('This product is currently out of stock.'),
                );
                $quoteItem->getQuote()->addErrorInfo(
                    'stock',
                    'cataloginventory',
                    Mage_CatalogInventory_Helper_Data::ERROR_QTY,
                    Mage::helper('cataloginventory')->__('Some of the products are currently out of stock.'),
                );
                return;
            }
            // Delete error from item and its quote, if it was set due to item out of stock
            $this->_removeErrorsFromQuoteAndItem($quoteItem, Mage_CatalogInventory_Helper_Data::ERROR_QTY);
        }

        /**
         * Check item for options
         */
        $options = $quoteItem->getQtyOptions();
        if ($options && $qty > 0) {
            $qty = $quoteItem->getProduct()->getTypeInstance(true)->prepareQuoteItemQty($qty, $quoteItem->getProduct());
            $quoteItem->setData('qty', $qty);

            if ($stockItem) {
                $result = $stockItem->checkQtyIncrements($qty);
                if ($result->getHasError()) {
                    $quoteItem->addErrorInfo(
                        'cataloginventory',
                        Mage_CatalogInventory_Helper_Data::ERROR_QTY_INCREMENTS,
                        $result->getMessage() === null ? null : (string) $result->getMessage(),
                    );

                    $quoteItem->getQuote()->addErrorInfo(
                        $result->getQuoteMessageIndex() === null ? null : (string) $result->getQuoteMessageIndex(),
                        'cataloginventory',
                        Mage_CatalogInventory_Helper_Data::ERROR_QTY_INCREMENTS,
                        $result->getQuoteMessage() === null ? null : (string) $result->getQuoteMessage(),
                    );
                } else {
                    // Delete error from item and its quote, if it was set due to qty problems
                    $this->_removeErrorsFromQuoteAndItem(
                        $quoteItem,
                        Mage_CatalogInventory_Helper_Data::ERROR_QTY_INCREMENTS,
                    );
                }
            }

            $quoteItemHasErrors = false;
            foreach ($options as $option) {
                /** @var Mage_Sales_Model_Quote_Item_Option $option */
                $optionValue = $option->getValue();
                $optionQty = $qty * $optionValue;

                $stockItem = $option->getProduct()->getStockItem();

                if ($quoteItem->getProductType() == Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE) {
                    $stockItem->setParentItem($quoteItem);
                    $stockItem->setProductName($quoteItem->getName());
                }

                /** @var Mage_CatalogInventory_Model_Stock_Item $stockItem */
                if (!$stockItem instanceof Mage_CatalogInventory_Model_Stock_Item) {
                    Mage::throwException(
                        Mage::helper('cataloginventory')->__('The stock item for Product in option is not valid.'),
                    );
                }

                /**
                 * define that stock item is child for composite product
                 */
                $stockItem->setIsChildItem();
                /**
                 * don't check qty increments value for option product
                 */
                $stockItem->setSuppressCheckQtyIncrements();

                [$cartQty, $qtyBefore] = $this->_getCartQty($quoteItem, (int) $option->getProduct()->getId());
                $result = $stockItem->setOrderedItems($qtyBefore)->checkQuoteItemQty($optionQty, $cartQty, $optionValue);

                if (!is_null($result->getItemIsQtyDecimal())) {
                    $option->setIsQtyDecimal((bool) $result->getItemIsQtyDecimal());
                }

                if ($result->getHasQtyOptionUpdate()) {
                    $option->setHasQtyOptionUpdate();
                    $quoteItem->updateQtyOption($option, (float) $result->getOrigQty());
                    $option->setValue((string) $result->getOrigQty());
                    /**
                     * if option's qty was updates we also need to update quote item qty
                     */
                    $quoteItem->setData('qty', (int) $qty);
                }
                if (!is_null($result->getMessage())) {
                    $option->setMessage((string) $result->getMessage());
                    $quoteItem->setMessage((string) $result->getMessage());
                }
                if (!is_null($result->getItemBackorders())) {
                    $option->setBackorders((float) $result->getItemBackorders());
                }

                if ($result->getHasError()) {
                    $option->setHasError();
                    $quoteItemHasErrors = true;

                    $quoteItem->addErrorInfo(
                        'cataloginventory',
                        Mage_CatalogInventory_Helper_Data::ERROR_QTY,
                        $result->getMessage() === null ? null : (string) $result->getMessage(),
                    );

                    $quoteItem->getQuote()->addErrorInfo(
                        $result->getQuoteMessageIndex() === null ? null : (string) $result->getQuoteMessageIndex(),
                        'cataloginventory',
                        Mage_CatalogInventory_Helper_Data::ERROR_QTY,
                        $result->getQuoteMessage() === null ? null : (string) $result->getQuoteMessage(),
                    );
                } elseif (!$quoteItemHasErrors) {
                    // Delete error from item and its quote, if it was set due to qty lack
                    $this->_removeErrorsFromQuoteAndItem($quoteItem, Mage_CatalogInventory_Helper_Data::ERROR_QTY);
                }

                $stockItem->unsIsChildItem();
            }
        } else {
            /** @var Mage_CatalogInventory_Model_Stock_Item $stockItem */
            if (!$stockItem instanceof Mage_CatalogInventory_Model_Stock_Item) {
                Mage::throwException(Mage::helper('cataloginventory')->__('The stock item for Product is not valid.'));
            }

            /**
             * When we work with subitem (as subproduct of bundle or configurable product)
             */
            if ($quoteItem->getParentItem()) {
                $rowQty = $quoteItem->getParentItem()->getQty() * $qty;
            } else {
                $rowQty = $qty;
            }

            $productTypeCustomOption = $quoteItem->getProduct()->getCustomOption('product_type');
            if (!is_null($productTypeCustomOption)) {
                // Check if product related to current item is a part of grouped product
                if ($productTypeCustomOption->getValue() == Mage_Catalog_Model_Product_Type_Grouped::TYPE_CODE) {
                    $stockItem->setProductName($quoteItem->getProduct()->getName());
                    $stockItem->setIsChildItem();
                }
            }

            // The check of an option turns off the increments rule, and two lines can share this stock item
            $stockItem->setSuppressCheckQtyIncrements((bool) $quoteItem->getParentItem());

            [$cartQty, $qtyBefore] = $this->_getCartQty($quoteItem, (int) $quoteItem->getProduct()->getId());
            $result = $stockItem->setOrderedItems($qtyBefore)->checkQuoteItemQty($rowQty, $cartQty, $qty);

            if ($stockItem->hasIsChildItem()) {
                $stockItem->unsIsChildItem();
            }

            if (!is_null($result->getItemIsQtyDecimal())) {
                $quoteItem->setIsQtyDecimal((bool) $result->getItemIsQtyDecimal());
                if ($quoteItem->getParentItem()) {
                    $quoteItem->getParentItem()->setIsQtyDecimal((bool) $result->getItemIsQtyDecimal());
                }
            }

            /**
             * Just base (parent) item qty can be changed
             * qty of child products are declared just during add process
             * exception for updating also managed by product type
             */
            if ($result->getHasQtyOptionUpdate()
                && (
                    !$quoteItem->getParentItem()
                    || $quoteItem->getParentItem()->getProduct()->getTypeInstance(true)
                        ->getForceChildItemQtyChanges($quoteItem->getParentItem()->getProduct())
                )
            ) {
                $quoteItem->setData('qty', $result->getOrigQty());
            }

            if (!is_null($result->getItemUseOldQty())) {
                $quoteItem->setUseOldQty($result->getItemUseOldQty());
            }
            if (!is_null($result->getMessage())) {
                $quoteItem->setMessage((string) $result->getMessage());
            }

            if (!is_null($result->getItemBackorders())) {
                $quoteItem->setBackorders((int) $result->getItemBackorders());
            }

            if ($result->getHasError()) {
                $quoteItem->addErrorInfo(
                    'cataloginventory',
                    Mage_CatalogInventory_Helper_Data::ERROR_QTY,
                    $result->getMessage() === null ? null : (string) $result->getMessage(),
                );

                $quoteItem->getQuote()->addErrorInfo(
                    $result->getQuoteMessageIndex() === null ? null : (string) $result->getQuoteMessageIndex(),
                    'cataloginventory',
                    Mage_CatalogInventory_Helper_Data::ERROR_QTY,
                    $result->getQuoteMessage() === null ? null : (string) $result->getQuoteMessage(),
                );
            } else {
                // Delete error from item and its quote, if it was set due to qty lack
                $this->_removeErrorsFromQuoteAndItem($quoteItem, Mage_CatalogInventory_Helper_Data::ERROR_QTY);
            }
        }
    }

    /**
     * Check again the items that have a stock error and share a product with the line of $changedItem.
     * The change of one line can give them enough stock.
     */
    protected function _recheckItemsWithQtyError(Mage_Sales_Model_Quote_Item $changedItem): void
    {
        /** @var Mage_Sales_Model_Quote_Item $changedLine */
        $changedLine = $changedItem->getParentItem() ?: $changedItem;
        foreach ($changedItem->getQuote()->getItemsCollection() as $item) {
            if ($item === $changedItem || $item->isDeleted() || !$this->_hasQtyError($item)) {
                continue;
            }
            $productIds = array_keys($item->getQtyOptions()) ?: [(int) $item->getProductId()];
            if (array_any($productIds, fn(int $productId): bool => $this->_getLineQty($changedLine, $productId) !== null)) {
                $this->_checkItemQty($item);
            }
        }
    }

    protected function _hasQtyError(Mage_Sales_Model_Quote_Item $item): bool
    {
        return array_any($item->getErrorInfos(), static fn(array $error): bool => $error['origin'] === 'cataloginventory'
            && $error['code'] === Mage_CatalogInventory_Helper_Data::ERROR_QTY);
    }

    /**
     * Get the qty of a product in all lines of the cart, and its qty in the lines before the line of $quoteItem.
     * Read the lines on each call: a total kept between calls is wrong after a change, and for a second cart.
     *
     * @return array{float, float}
     */
    protected function _getCartQty(Mage_Sales_Model_Quote_Item $quoteItem, int $productId): array
    {
        /** @var Mage_Sales_Model_Quote_Item $currentLine */
        $currentLine = $quoteItem->getParentItem() ?: $quoteItem;
        $cartQty = 0.0;
        $qtyBefore = null;
        foreach ($quoteItem->getQuote()->getItemsCollection() as $line) {
            if ($line === $currentLine) {
                $qtyBefore = $cartQty;
            } elseif ($line->getParentItem() || $line->isDeleted()) {
                continue;
            }
            $cartQty += (float) $this->_getLineQty($line, $productId);
        }
        if ($qtyBefore === null) {
            $qtyBefore = $cartQty;
            $cartQty += (float) $this->_getLineQty($currentLine, $productId);
        }
        // A bundle can contain the same product in two options, and the first one takes the stock first
        foreach ($quoteItem->getParentItem()?->getChildren() ?? [] as $child) {
            if ($child === $quoteItem) {
                break;
            }
            if ($child->getProductId() === $productId) {
                $qtyBefore += $currentLine->getQty() * $child->getQty();
            }
        }

        return [$cartQty, $qtyBefore];
    }

    /**
     * Get the qty of a product that a cart line takes from the stock, or null when the line does not take it.
     * Read the option code, not getQtyOptions(): while a cart loads, the later lines have no products yet.
     */
    protected function _getLineQty(Mage_Sales_Model_Quote_Item $line, int $productId): ?float
    {
        $option = $line->getOptionByCode('product_qty_' . $productId);
        if ($option) {
            return $line->getQty() * (float) $option->getValue();
        }

        return (int) $line->getProductId() === $productId ? (float) $line->getQty() : null;
    }

    /**
     * Subtract qtys of quote item products after checkout
     */
    #[Maho\Config\Observer('checkout_submit_all_after', type: 'singleton')]
    public function checkoutAllSubmitAfter(\Maho\Event\Observer $observer): static
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getEvent()->getQuote();
        if (!$quote->getInventoryProcessed()) {
            $this->subtractQuoteInventory($observer);
            $this->reindexQuoteInventory($observer);
        }
        return $this;
    }

    /**
     * Subtract quote items qtys from stock items related with quote items products.
     *
     * Used before order placing to make order save/place transaction smaller
     * Also called after every successful order placement to ensure subtraction of inventory
     */
    #[Maho\Config\Observer('sales_model_service_quote_submit_before', type: 'singleton')]
    public function subtractQuoteInventory(\Maho\Event\Observer $observer): ?static
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getEvent()->getQuote();

        // Maybe we've already processed this quote in some event during order placement
        // e.g. call in event 'sales_model_service_quote_submit_before' and later in 'checkout_submit_all_after'
        if ($quote->getInventoryProcessed()) {
            return null;
        }
        $items = $this->_getProductsQty($quote->getAllItems());

        /**
         * Remember items
         */
        $this->_itemsForReindex = Mage::getSingleton('cataloginventory/stock')->registerProductsSale($items);

        $quote->setInventoryProcessed();
        return $this;
    }

    /**
     * Revert quote items inventory data (cover not success order place case)
     */
    #[Maho\Config\Observer('sales_model_service_quote_submit_failure', type: 'singleton')]
    public function revertQuoteInventory(Maho\Event\Observer $observer): void
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getEvent()->getQuote();
        $items = $this->_getProductsQty($quote->getAllItems());
        Mage::getSingleton('cataloginventory/stock')->revertProductsSale($items);

        // Clear flag, so if order placement retried again with success - it will be processed
        $quote->setInventoryProcessed(false);
    }

    /**
     * Adds stock item qty to $items (creates new entry or increments existing one)
     * $items is array with following structure:
     * [
     *  $productId  => [
     *      'qty'   => $qty,
     *      'item'  => $stockItems|null
     *  ]
     * ]
     *
     * @param array<int, ProductQty> $items
     */
    protected function _addItemToQtyArray(Mage_Sales_Model_Quote_Item $quoteItem, array &$items): void
    {
        $productId = $quoteItem->getProductId();
        if (!$productId) {
            return;
        }
        if (isset($items[$productId])) {
            $items[$productId]['qty'] += $quoteItem->getTotalQty();
        } else {
            $stockItem = null;
            if ($quoteItem->getProduct()) {
                $stockItem = $quoteItem->getProduct()->getStockItem();
            }
            $items[$productId] = [
                'item' => $stockItem,
                'qty'  => $quoteItem->getTotalQty(),
            ];
        }
    }

    /**
     * Prepare array with information about used product qty and product stock item
     * result is:
     * [
     *  $productId  => [
     *      'qty'   => $qty,
     *      'item'  => $stockItems|null
     *  ]
     * ]
     * @param array<Mage_Sales_Model_Quote_Item> $relatedItems
     * @return array<int, ProductQty>
     */
    protected function _getProductsQty(array $relatedItems): array
    {
        $items = [];
        foreach ($relatedItems as $item) {
            $productId  = $item->getProductId();
            if (!$productId) {
                continue;
            }
            $children = $item->getChildrenItems();
            if ($children) {
                foreach ($children as $childItem) {
                    $this->_addItemToQtyArray($childItem, $items);
                }
            } else {
                $this->_addItemToQtyArray($item, $items);
            }
        }
        return $items;
    }

    /**
     * Refresh stock index for specific stock items after successful order placement
     */
    #[Maho\Config\Observer('sales_model_service_quote_submit_success', type: 'singleton')]
    public function reindexQuoteInventory(Maho\Event\Observer $observer): static
    {
        // Reindex quote ids
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getEvent()->getQuote();
        $productIds = [];
        foreach ($quote->getAllItems() as $item) {
            $productId = $item->getProductId();
            if ($productId === null) {
                continue;
            }
            $productIds[$productId] = $productId;
            $children   = $item->getChildrenItems();
            if ($children) {
                foreach ($children as $childItem) {
                    $childItemProductId = $childItem->getProductId();
                    $productIds[$childItemProductId] = $childItemProductId;
                }
            }
        }

        /**
         * ref: https://github.com/OpenMage/magento-lts/issues/152
         *
         * get product stock setup.
         * We only want to re-index products that actually have stock management setup.
         * This limits the number of stock re-indexing that takes place,
         * especially in stores where stock is not managed
         **/
        $productIds = array_map(\intval(...), $productIds);
        $stockCollection = Mage::getModel('cataloginventory/stock_item')->getCollection()
            ->addFieldToFilter('product_id', ['in' => $productIds])
            ->addFieldToFilter('manage_stock', ['eq' => 1]);
        $stockCollection->getSelect()->reset(Maho\Db\Select::COLUMNS)->columns(['product_id']);
        $productIds = $stockCollection->getColumnValues('product_id');

        if (count($productIds)) {
            Mage::getResourceSingleton('cataloginventory/indexer_stock')->reindexProducts($productIds);
        }

        // Reindex previously remembered items
        $productIds = [];
        foreach ($this->_itemsForReindex as $item) {
            $item->save();
            $productIds[] = (int) $item->getProductId();
        }
        Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds($productIds);

        $this->_itemsForReindex = []; // Clear list of remembered items - we don't need it anymore

        return $this;
    }

    /**
     * Return the items of a new credit memo to stock. A later save of the credit memo, such as a cancel, does not
     * return them again.
     */
    #[Maho\Config\Observer('sales_order_creditmemo_save_after', type: 'singleton')]
    public function refundOrderInventory(Maho\Event\Observer $observer): void
    {
        /** @var Mage_Sales_Model_Order_Creditmemo $creditmemo */
        $creditmemo = $observer->getEvent()->getCreditmemo();
        if (!$creditmemo->isCreatedInCurrentSave()) {
            return;
        }
        $items = [];
        foreach ($creditmemo->getAllItems() as $item) {
            /** @var Mage_Sales_Model_Order_Creditmemo_Item $item */
            $return = false;
            if ($item->hasBackToStock()) {
                if ($item->getBackToStock() && $item->getQty()) {
                    $return = true;
                }
            } elseif (Mage::helper('cataloginventory')->isAutoReturnEnabled()) {
                $return = true;
            }
            if ($return && $item->getProductId() !== null) {
                $parentOrderId = $item->getOrderItem()->getParentItemId();
                /** @var Mage_Sales_Model_Order_Creditmemo_Item $parentItem */
                $parentItem = $parentOrderId ? $creditmemo->getItemByOrderId($parentOrderId) : false;
                $qty = $parentItem ? ($parentItem->getQty() * $item->getQty()) : $item->getQty();
                if (isset($items[$item->getProductId()])) {
                    $items[$item->getProductId()]['qty'] += $qty;
                } else {
                    $items[$item->getProductId()] = [
                        'qty'  => $qty,
                        'item' => null,
                    ];
                }
            }
        }
        Mage::getSingleton('cataloginventory/stock')->revertProductsSale($items);
    }

    #[Maho\Config\Observer('sales_order_item_cancel', type: 'singleton')]
    public function cancelOrderItem(Maho\Event\Observer $observer): static
    {
        /** @var Mage_Sales_Model_Order_Item $item */
        $item = $observer->getEvent()->getItem();

        $children = $item->getChildrenItems();
        $qty = $item->getQtyOrdered() - max($item->getQtyShipped(), $item->getQtyInvoiced()) - $item->getQtyCanceled();

        $productId = $item->getProductId();
        if ($item->getId() && $productId && empty($children) && $qty) {
            Mage::getSingleton('cataloginventory/stock')->backItemQty($productId, $qty);
        }

        return $this;
    }

    /**
     * Update items stock status and low stock date.
     */
    #[Maho\Config\Observer('admin_system_config_changed_section_cataloginventory', type: 'singleton')]
    public function updateItemsStockUponConfigChange(Maho\Event\Observer $observer): static
    {
        Mage::getResourceSingleton('cataloginventory/stock')->updateSetOutOfStock();
        Mage::getResourceSingleton('cataloginventory/stock')->updateSetInStock();
        Mage::getResourceSingleton('cataloginventory/stock')->updateLowStockDate();
        return $this;
    }

    /**
     * Update Only product status observer
     */
    public function productStatusUpdate(\Maho\Event\Observer $observer): static
    {
        $productId = $observer->getEvent()->getProductId();
        Mage::getSingleton('cataloginventory/stock_status')
            ->updateStatus((int) $productId);
        return $this;
    }

    public function catalogProductWebsiteUpdate(\Maho\Event\Observer $observer): static
    {
        $websiteIds = $observer->getEvent()->getWebsiteIds();
        $productIds = $observer->getEvent()->getProductIds();

        foreach ($websiteIds as $websiteId) {
            foreach ($productIds as $productId) {
                Mage::getSingleton('cataloginventory/stock_status')
                    ->updateStatus((int) $productId, null, (int) $websiteId);
            }
        }

        return $this;
    }

    public function addStockStatusToPrepareIndexSelect(\Maho\Event\Observer $observer): static
    {
        $website    = $observer->getEvent()->getWebsite();
        $select     = $observer->getEvent()->getSelect();

        Mage::getSingleton('cataloginventory/stock_status')
            ->addStockStatusToSelect($select, $website);

        return $this;
    }

    /**
     * Add stock status limitation to catalog product price index select object
     */
    #[Maho\Config\Observer('catalog_product_prepare_index_select', type: 'singleton')]
    #[Maho\Config\Observer('prepare_catalog_product_index_select', type: 'singleton')]
    #[Maho\Config\Observer('prepare_product_children_id_list_select', type: 'singleton')]
    public function prepareCatalogProductIndexSelect(\Maho\Event\Observer $observer): static
    {
        $select     = $observer->getEvent()->getSelect();
        $entity     = $observer->getEvent()->getEntityField();
        $website    = $observer->getEvent()->getWebsiteField();

        Mage::getSingleton('cataloginventory/stock_status')
            ->prepareCatalogProductIndexSelect($select, $entity instanceof Maho\Db\Expr ? $entity : (string) $entity, $website);

        return $this;
    }

    public function addStockStatusFilterToSelect(\Maho\Event\Observer $observer): static
    {
        $select         = $observer->getEvent()->getSelect();
        $entityField    = $observer->getEvent()->getEntityField();
        $websiteField   = $observer->getEvent()->getWebsiteField();

        if ($entityField === null || $websiteField === null) {
            return $this;
        }

        if (!($entityField instanceof Maho\Db\Expr)) {
            $entityField = new Maho\Db\Expr((string) $entityField);
        }
        if (!($websiteField instanceof Maho\Db\Expr)) {
            $websiteField = new Maho\Db\Expr((string) $websiteField);
        }

        Mage::getResourceSingleton('cataloginventory/stock_status')
            ->prepareCatalogProductIndexSelect($select, $entityField, $websiteField);

        return $this;
    }

    /**
     * Reindex all events of product-massAction type
     *
     * @throws Exception
     */
    #[Maho\Config\Observer('end_index_events_cataloginventory_stock_item_save', type: 'singleton')]
    #[Maho\Config\Observer('end_process_event_cataloginventory_stock_item_save', type: 'singleton')]
    #[Maho\Config\Observer('after_reindex_process_cataloginventory_stock', type: 'singleton')]
    public function reindexProductsMassAction(Maho\Event\Observer $observer): void
    {
        Mage::getSingleton('index/indexer')->indexEvents(
            Mage_Catalog_Model_Product::ENTITY,
            Mage_Index_Model_Event::TYPE_MASS_ACTION,
        );
    }

    /**
     * Detects whether product status should be shown
     */
    #[Maho\Config\Observer('catalog_block_product_status_display', type: 'singleton')]
    public function displayProductStatusInfo(Maho\Event\Observer $observer): static
    {
        $info = $observer->getEvent()->getStatus();
        $info->setDisplayStatus(Mage::helper('cataloginventory')->isDisplayProductStockStatus());
        return $this;
    }
}
