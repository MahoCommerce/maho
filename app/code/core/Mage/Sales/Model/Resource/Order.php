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
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Sales_Model_Resource_Order extends Mage_Sales_Model_Resource_Order_Abstract
{
    #[\Override]
    protected string $_eventPrefix                  = 'sales_order_resource';

    #[\Override]
    protected string $_eventObject                  = 'resource';

    /**
     * Is grid
     */
    #[\Override]
    protected bool $_grid                         = true;

    #[\Override]
    protected bool $_useIncrementId               = true;

    /**
     * Entity code for increment id
     */
    protected string $_entityCodeForIncrementId     = 'order';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/order', 'entity_id');
    }

    /**
     * Init virtual grid records for entity
     */
    #[\Override]
    protected function _initVirtualGridColumns(): static
    {
        parent::_initVirtualGridColumns();
        $adapter       = $this->getReadConnection();
        $ifnullFirst   = $adapter->getIfNullSql('{{table}}.firstname', $adapter->quote(''));
        $ifnullMiddle  = $adapter->getIfNullSql('{{table}}.middlename', $adapter->quote(''));
        $ifnullLast    = $adapter->getIfNullSql('{{table}}.lastname', $adapter->quote(''));
        $concatAddress = $adapter->getConcatSql([
            $ifnullFirst,
            $adapter->quote(' '),
            $ifnullMiddle,
            $adapter->quote(' '),
            $ifnullLast,
        ]);
        $concatAddress = new Maho\Db\Expr("TRIM(REPLACE($concatAddress,'  ', ' '))");

        $this->addVirtualGridColumn(
            'billing_name',
            'sales/order_address',
            ['billing_address_id' => 'entity_id'],
            $concatAddress,
        )
            ->addVirtualGridColumn(
                'shipping_name',
                'sales/order_address',
                ['shipping_address_id' => 'entity_id'],
                $concatAddress,
            );

        return $this;
    }

    /**
     * Count existent products of order items by specified product types
     *
     * @param array<int|string> $productTypeIds
     * @return array<int|string, DbValue> The number of items of each product type
     */
    public function aggregateProductsByTypes(int $orderId, array $productTypeIds = [], bool $isProductTypeIn = false): array
    {
        $adapter = $this->getReadConnection();
        $select  = $adapter->select()
            ->from(
                ['o' => $this->getTable('sales/order_item')],
                ['o.product_type', new Maho\Db\Expr('COUNT(*)')],
            )
            ->joinInner(
                ['p' => $this->getTable('catalog/product')],
                'o.product_id=p.entity_id',
                [],
            )
            ->where('o.order_id=?', $orderId)
            ->group('o.product_type')
        ;
        if ($productTypeIds) {
            $select->where(
                sprintf('(o.product_type %s (?))', ($isProductTypeIn ? 'IN' : 'NOT IN')),
                $productTypeIds,
            );
        }
        return $adapter->fetchPairs($select);
    }

    /**
     * Retrieve order_increment_id by order_id
     */
    public function getIncrementId(int $orderId): ?string
    {
        $adapter = $this->getReadConnection();
        $bind    = [':entity_id' => $orderId];
        $select  = $adapter->select()
            ->from($this->getMainTable(), ['increment_id'])
            ->where('entity_id = :entity_id');
        $incrementId = $adapter->fetchOne($select, $bind);
        return $incrementId === null ? null : (string) $incrementId;
    }
}
