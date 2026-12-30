<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @extends Mage_Sales_Model_Resource_Abstract<Mage_Sales_Model_Quote>
 */
class Mage_Sales_Model_Resource_Quote extends Mage_Sales_Model_Resource_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/quote', 'entity_id');
    }

    /**
     * @param Mage_Sales_Model_Quote $object
     */
    #[\Override]
    protected function _getLoadSelect(string $field, int|string $value, Mage_Core_Model_Abstract $object): \Maho\Db\Select
    {
        $select   = parent::_getLoadSelect($field, $value, $object);
        $storeIds = $object->getSharedStoreIds();
        if ($storeIds) {
            $select->where('store_id IN (?)', $storeIds);
        } else {
            /**
             * For empty result
             */
            $select->where('store_id < ?', 0);
        }

        return $select;
    }

    /**
     * Load quote data by customer identifier
     */
    public function loadByCustomerId(Mage_Sales_Model_Quote $quote, ?int $customerId): static
    {
        if ($customerId !== null) {
            $select = $this->_getLoadSelect('customer_id', $customerId, $quote)
                ->where('is_active = ?', 1)
                ->order('updated_at ' . Maho\Db\Select::SQL_DESC)
                ->limit(1);
            $data = $this->_getReadAdapter()->fetchRow($select);
            if ($data) {
                $quote->setData($data);
            }
        }

        $this->_afterLoad($quote);

        return $this;
    }

    /**
     * Load only active quote
     */
    public function loadActive(Mage_Sales_Model_Quote $quote, ?int $quoteId): static
    {
        if ($quoteId !== null) {
            $select = $this->_getLoadSelect('entity_id', $quoteId, $quote)
                ->where('is_active = ?', 1);
            $data = $this->_getReadAdapter()->fetchRow($select);
            if ($data) {
                $quote->setData($data);
            }
        }

        $this->_afterLoad($quote);

        return $this;
    }

    /**
     * Load quote data by identifier without store
     */
    public function loadByIdWithoutStore(Mage_Sales_Model_Quote $quote, ?int $quoteId): static
    {
        $read = $this->_getReadAdapter();
        if ($read && $quoteId !== null) {
            $select = parent::_getLoadSelect('entity_id', $quoteId, $quote);

            $data = $read->fetchRow($select);

            if ($data) {
                $quote->setData($data);
            }
        }

        $this->_afterLoad($quote);
        return $this;
    }

    public function getReservedOrderId(Mage_Sales_Model_Quote $quote): false|string
    {
        $storeId = (int) $quote->getStoreId();
        return Mage::getSingleton('eav/config')->getEntityType(Mage_Sales_Model_Order::ENTITY)
            ->fetchNewIncrementId($storeId);
    }

    /**
     * Check is order increment id use in sales/order table
     */
    public function isOrderIncrementIdUsed(int|string $orderIncrementId): bool
    {
        $adapter   = $this->_getReadAdapter();
        $bind      = [':increment_id' => (string) $orderIncrementId];
        $select    = $adapter->select();
        $select->from($this->getTable('sales/order'), 'entity_id')
            ->where('increment_id = :increment_id');
        $entityId = $adapter->fetchOne($select, $bind);
        if ($entityId > 0) {
            return true;
        }

        return false;
    }

    /**
     * Mark quotes - that depend on catalog price rules - to be recollected on demand
     *
     * @param array<int|string>|null $productIdList When null, mark the quotes of every product that has a catalog rule price
     */
    public function markQuotesRecollectByAffectedProduct(?array $productIdList = null): static
    {
        $writeAdapter = $this->_getWriteAdapter();
        $select = $writeAdapter->select();
        $subSelect = clone $select;

        $subSelect
            ->distinct()
            ->from(
                ['qi' => $this->getTable('sales/quote_item')],
                ['entity_id' => 'quote_id'],
            )
            ->join(
                ['pp' => $this->getTable('catalogrule/rule_product_price')],
                'qi.product_id = pp.product_id',
                [],
            );
        if ($productIdList !== null) {
            $subSelect->where('qi.product_id IN (?)', $productIdList);
        }

        $select
            ->join(
                ['tmp' => $subSelect],
                'q.entity_id = tmp.entity_id',
                ['trigger_recollect' => new Maho\Db\Expr('1')],
            )
             ->where('q.is_active = ?', 1);
        $sql = $writeAdapter->updateFromSelect($select, ['q' => $this->getTable('sales/quote')]);
        $writeAdapter->query($sql);

        return $this;
    }

    /**
     * Mark quotes - that depend on catalog price rules - to be recollected on demand
     */
    public function markQuotesRecollectOnCatalogRules(): static
    {
        return $this->markQuotesRecollectByAffectedProduct();
    }

    /**
     * Subtract product from all quotes quantities
     */
    public function substractProductFromQuotes(Mage_Catalog_Model_Product $product): static
    {
        $productId = (int) $product->getId();
        if (!$productId) {
            return $this;
        }
        $adapter   = $this->_getWriteAdapter();
        $subSelect = $adapter->select();

        $subSelect->columns([
            'items_qty'   => new Maho\Db\Expr(
                $adapter->quoteIdentifier('q.items_qty') . ' - ' . $adapter->quoteIdentifier('qi.qty'),
            ),
            'items_count' => new Maho\Db\Expr($adapter->quoteIdentifier('q.items_count') . ' - 1'),
        ])
        ->where('q.items_count > 0')
        ->join(
            ['qi' => $this->getTable('sales/quote_item')],
            implode(' AND ', [
                'q.entity_id = qi.quote_id',
                'qi.parent_item_id IS NULL',
                $adapter->quoteInto('qi.product_id = ?', $productId),
            ]),
            [],
        );

        $updateQuery = $adapter->updateFromSelect($subSelect, ['q' => $this->getTable('sales/quote')]);

        $adapter->query($updateQuery);

        return $this;
    }

    /**
     * Mark the quotes that contain one of $productIds to be recollected
     *
     * @param int|list<int> $productIds
     */
    public function markQuotesRecollect(int|array $productIds): static
    {
        $tableQuote = $this->getTable('sales/quote');
        $tableItem = $this->getTable('sales/quote_item');
        $subSelect = $this->_getReadAdapter()
            ->select()
            ->from($tableItem, ['entity_id' => 'quote_id'])
            ->where('product_id IN (?)', $productIds)
            ->group('quote_id');

        $select = $this->_getReadAdapter()->select()->join(
            ['t2' => $subSelect],
            't1.entity_id = t2.entity_id',
            ['trigger_recollect' => new Maho\Db\Expr('1')],
        );
        $updateQuery = $select->crossUpdateFromSelect(['t1' => $tableQuote]);
        $this->_getWriteAdapter()->query($updateQuery);

        return $this;
    }

    /**
     * Copies the uploaded option files of the items of $quote that an order was placed from to their
     * order path, where the order has no copy yet
     */
    public function copyOrderedItemFiles(Mage_Sales_Model_Quote $quote): void
    {
        if (!$quote->getId()) {
            return;
        }
        // The item collection must not load here: it loads the products too, and can collect the totals of the quote
        $adapter = $this->_getReadAdapter();
        $values = $adapter->fetchCol(
            $adapter->select()
                ->from(['o' => $this->getTable('sales/order')], [])
                ->join(['oi' => $this->getTable('sales/order_item')], 'oi.order_id = o.entity_id', [])
                ->join(['qio' => $this->getTable('sales/quote_item_option')], 'qio.item_id = oi.quote_item_id', ['value'])
                ->where('o.quote_id = ?', (int) $quote->getId())
                ->where('qio.code LIKE ?', Mage::getResourceHelper('core')->addLikeEscape(
                    Mage_Catalog_Model_Product_Type_Abstract::OPTION_PREFIX,
                    ['position' => 'start'],
                ))
                ->where('qio.value LIKE ?', '%quote_path%'),
        );
        $fileType = Mage::getModel('catalog/product_option_type_file');
        $stringHelper = Mage::helper('core/string');
        foreach ($values as $value) {
            $value = $stringHelper->unserialize((string) $value);
            if (is_array($value)) {
                $fileType->copyQuoteFileToOrder($value);
            }
        }
    }

    /**
     * Deletes the uploaded option files of quotes that no quote item or wishlist item names, and
     * returns how many it deleted
     *
     * The file name is the hash of the file content, so a merged cart, a cart with the same upload or
     * a wishlist item can name the file of another cart. A file younger than $minAge seconds is kept,
     * since its upload may not be saved to an item yet.
     */
    public function deleteUnusedOptionFiles(int $minAge = 86400): int
    {
        // Until the Sales 2.0.2 data upgrade ran, old orders can have only the quote copy of a file
        $dataVersion = (string) Mage::getResourceSingleton('core/resource')->getDataVersion('sales_setup');
        if (version_compare($dataVersion, '2.0.2', '<')) {
            return 0;
        }

        $used = $this->getUsedOptionFiles();
        $mount = Mage::getStorage('custom_options');
        $quoteDir = Mage::getModel('catalog/product_option_type_file')->getQuoteTargetStoragePath();
        $before = time() - $minAge;
        $deleted = 0;
        foreach ($mount->listFiles($quoteDir) as $file) {
            $path = $file->path();
            if (isset($used[$path]) || ($file->lastModified() ?? $mount->lastModified($path)) > $before) {
                continue;
            }
            $mount->delete($path);
            $deleted++;
        }
        return $deleted;
    }

    /**
     * Mount paths of the uploaded option files that a quote item or a wishlist item names
     *
     * @return array<string, true>
     */
    protected function getUsedOptionFiles(): array
    {
        $fileType = Mage::getModel('catalog/product_option_type_file');
        $stringHelper = Mage::helper('core/string');
        $adapter = $this->_getReadAdapter();
        $used = [];
        $sources = [
            'sales/quote_item_option' => ['option_id', 'value'],
            'wishlist/item_option' => ['option_id', 'value'],
        ];
        foreach ($sources as $tableAlias => [$idColumn, $valueColumn]) {
            try {
                $table = $this->getTable($tableAlias);
            } catch (Mage_Core_Exception) {
                continue;
            }
            if (!$adapter->isTableExists($table)) {
                continue;
            }
            $lastId = 0;
            do {
                $rows = $adapter->fetchPairs(
                    $adapter->select()
                        ->from($table, [$idColumn, $valueColumn])
                        ->where("{$idColumn} > ?", $lastId)
                        ->where("{$valueColumn} LIKE ?", '%quote_path%')
                        ->order($idColumn)
                        ->limit(5000),
                );
                foreach ($rows as $id => $value) {
                    $lastId = (int) $id;
                    foreach ($this->findQuotePaths($stringHelper->unserialize((string) $value), $fileType) as $path) {
                        $used[$path] = true;
                    }
                }
            } while (count($rows) === 5000);
        }
        return $used;
    }

    /**
     * Mount paths of the quote copies that an option value names, at any depth
     *
     * @return list<string>
     */
    protected function findQuotePaths(mixed $value, Mage_Catalog_Model_Product_Option_Type_File $fileType): array
    {
        if (is_string($value) && str_contains($value, 'quote_path')) {
            $value = Mage::helper('core/string')->unserialize($value);
        }
        if (!is_array($value)) {
            return [];
        }
        if (isset($value['quote_path'])) {
            $path = $fileType->resolveStoragePath($value, 'quote_path');
            return $path === null ? [] : [$path];
        }
        $paths = [];
        foreach ($value as $child) {
            array_push($paths, ...$this->findQuotePaths($child, $fileType));
        }
        return $paths;
    }
}
