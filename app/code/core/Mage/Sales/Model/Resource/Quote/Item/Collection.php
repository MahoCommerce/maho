<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Sales_Model_Quote_Item>
 */
class Mage_Sales_Model_Resource_Quote_Item_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Collection quote instance
     */
    protected ?Mage_Sales_Model_Quote $_quote = null;

    /**
     * Product Ids array
     *
     * @var list<int>
     */
    protected array $_productIds = [];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/quote_item');
    }

    /**
     * Retrieve store Id (From Quote)
     */
    public function getStoreId(): int
    {
        return (int) $this->_quote->getStoreId();
    }

    /**
     * Set Quote object to Collection
     */
    public function setQuote(Mage_Sales_Model_Quote $quote): static
    {
        $this->_quote = $quote;
        $quoteId      = $quote->getId();
        if ($quoteId) {
            // A parent item has a lower ID than its children. Converting a quote to an order needs the parent first.
            $this->addFieldToFilter('quote_id', $quote->getId())
                ->addOrder('item_id', self::SORT_ORDER_ASC);
        } else {
            $this->_totalRecords = 0;
            $this->_setIsLoaded(true);
        }
        return $this;
    }

    /**
     * Reset the collection and inner join it to quotes table
     * Optionally can select items with specified product id only
     */
    public function resetJoinQuotes(string $quotesTableName, ?int $productId = null): static
    {
        $this->getSelect()->reset()
            ->from(
                ['qi' => $this->getResource()->getMainTable()],
                ['item_id', 'qty', 'quote_id'],
            )
            ->joinInner(
                ['q' => $quotesTableName],
                'qi.quote_id = q.entity_id',
                ['store_id', 'items_qty', 'items_count'],
            );
        if ($productId) {
            $this->getSelect()->where('qi.product_id = ?', (int) $productId);
        }
        return $this;
    }

    /**
     * After load processing
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        /**
         * Assign parent items
         */
        foreach ($this as $item) {
            if ($item->getParentItemId()) {
                $item->setParentItem($this->getItemById($item->getParentItemId()));
            }
            if ($this->_quote) {
                $item->setQuote($this->_quote);
            }
        }

        /**
         * Assign options and products
         */
        $this->_assignOptions();
        $this->_assignProducts();
        $this->resetItemsDataChanged();

        return $this;
    }

    /**
     * Add options to items
     */
    protected function _assignOptions(): static
    {
        $itemIds = array_keys($this->_items);
        /** @var Mage_Sales_Model_Resource_Quote_Item_Option_Collection $optionCollection */
        $optionCollection = Mage::getModel('sales/quote_item_option')->getCollection();
        $optionCollection->addItemFilter($itemIds);

        /** @var Mage_Sales_Model_Quote_Item $item */
        foreach ($this as $item) {
            $item->setOptions($optionCollection->getOptionsByItem($item));
        }
        $productIds = $optionCollection->getProductIds();
        $this->_productIds = array_merge($this->_productIds, $productIds);

        return $this;
    }

    /**
     * Add products to items and item options
     */
    protected function _assignProducts(): static
    {
        \Maho\Profiler::start('QUOTE:' . __METHOD__);
        $productIds = [];
        foreach ($this as $item) {
            $productIds[] = (int) $item->getProductId();
        }
        $this->_productIds = array_merge($this->_productIds, $productIds);

        $productCollection = Mage::getModel('catalog/product')->getCollection()
            ->setStoreId($this->getStoreId())
            ->addIdFilter($this->_productIds)
            ->addAttributeToSelect(Mage::getSingleton('sales/quote_config')->getProductAttributes())
            ->addStoreFilter()
            // Loads the collection, so a filter must come before it
            ->addOptionsToResult()
            ->addUrlRewrite()
            ->addTierGroupAndRulePrices();

        Mage::dispatchEvent('sales_quote_item_collection_products_after_load', [
            'product_collection'    => $productCollection,
        ]);

        $recollectQuote = false;
        // Remove the items before checkData() below, because its stock check counts the other items of the cart
        foreach ($this as $item) {
            // Check the top item only: a child must stay in the cart, so the order has it when its product returns
            $topItem = $item->getParentItem() ?: $item;
            if (!$item->isCustomItem() && !$productCollection->getItemById($topItem->getProductId())) {
                $item->isDeleted(true);
                $recollectQuote = true;
            }
        }
        foreach ($this as $item) {
            if ($item->isCustomItem()) {
                $item->checkData();
                continue;
            }
            if ($item->isDeleted()) {
                continue;
            }
            $product = $productCollection->getItemById($item->getProductId());
            if ($product) {
                $product->setCustomOptions([]);
                $qtyOptions         = [];
                $optionProductIds   = [];
                foreach ($item->getOptions() as $option) {
                    // Call type-specific logic for product associated with quote item
                    $product->getTypeInstance(true)->assignProductToOption(
                        $productCollection->getItemById($option->getProductId()),
                        $option,
                        $product,
                    );

                    if (is_object($option->getProduct()) && $option->getProduct()->getId() != $product->getId()) {
                        $optionProductIds[$option->getProduct()->getId()] = $option->getProduct()->getId();
                    }
                }

                if ($optionProductIds !== []) {
                    foreach ($optionProductIds as $optionProductId) {
                        $qtyOption = $item->getOptionByCode('product_qty_' . $optionProductId);
                        if ($qtyOption) {
                            $qtyOptions[$optionProductId] = $qtyOption;
                        }
                    }
                }

                $item->setQtyOptions($qtyOptions)->setProduct($product);
            }
            $item->checkData();
        }

        if ($recollectQuote && $this->_quote) {
            // The caller can still change the cart, so its own collectTotals() call must calculate again
            $this->_quote->collectTotals()->resetCollectedTotals();
            // Only that call asks the carriers for new rates, so that a page that only reads the cart does not wait
            foreach ($this->_quote->getAllShippingAddresses() as $address) {
                $address->setCollectShippingRates();
            }
        }

        \Maho\Profiler::stop('QUOTE:' . __METHOD__);
        return $this;
    }
}
